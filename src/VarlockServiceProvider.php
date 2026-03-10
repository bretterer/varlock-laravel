<?php

namespace Bretterer\VarlockLaravel;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\ServiceProvider;
use Bretterer\VarlockLaravel\Console\LoadCommand;
use Bretterer\VarlockLaravel\Console\ScanCommand;
use Bretterer\VarlockLaravel\Log\RedactSensitiveProcessor;
use Bretterer\VarlockLaravel\Middleware\PreventSensitiveLeaks;

class VarlockServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/varlock.php', 'varlock');

        $this->app->singleton(VarlockManager::class, function ($app) {
            return new VarlockManager(
                binary: $app['config']->get('varlock.binary', 'npx varlock'),
                schemaPath: $app['config']->get('varlock.schema_path', base_path()),
                environment: $app['config']->get('varlock.environment'),
            );
        });

        $this->app->alias(VarlockManager::class, 'varlock');

        $this->loadVarlockEnvironment();
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/varlock.php' => config_path('varlock.php'),
            ], 'varlock-config');

            $this->commands([
                LoadCommand::class,
                ScanCommand::class,
            ]);
        }

        $this->configureLogRedaction();
        $this->configureLeakPrevention();
    }

    /**
     * Load the varlock environment early in the boot process.
     */
    protected function loadVarlockEnvironment(): void
    {
        $manager = $this->app->make(VarlockManager::class);

        // First, try to load from __VARLOCK_ENV (set by `varlock run`)
        if ($manager->loadFromEnvironment()) {
            return;
        }

        // If auto_load is enabled, call the CLI directly
        if ($this->app['config']->get('varlock.auto_load', true)) {
            try {
                $manager->load();
                $manager->applyToEnvironment();
            } catch (\RuntimeException $e) {
                // Silently skip if varlock CLI is not available or no schema found.
                // This prevents the app from crashing when varlock isn't set up yet.
            }
        }
    }

    /**
     * Configure log redaction if enabled.
     */
    protected function configureLogRedaction(): void
    {
        $manager = $this->app->make(VarlockManager::class);

        if (! $manager->isLoaded()) {
            return;
        }

        $configValue = $this->app['config']->get('varlock.redact_logs');
        $shouldRedact = $configValue ?? $manager->shouldRedactLogs();

        if (! $shouldRedact) {
            return;
        }

        // Tap into all log channels to add the redaction processor
        $this->app->make('log')->getLogger()->pushProcessor(
            new RedactSensitiveProcessor($manager)
        );
    }

    /**
     * Configure leak prevention middleware if enabled.
     */
    protected function configureLeakPrevention(): void
    {
        $manager = $this->app->make(VarlockManager::class);

        if (! $manager->isLoaded()) {
            return;
        }

        $configValue = $this->app['config']->get('varlock.prevent_leaks');
        $shouldPrevent = $configValue ?? $manager->shouldPreventLeaks();

        if (! $shouldPrevent) {
            return;
        }

        if ($this->app->bound(HttpKernel::class)) {
            $kernel = $this->app->make(HttpKernel::class);

            if (method_exists($kernel, 'pushMiddleware')) {
                $kernel->pushMiddleware(PreventSensitiveLeaks::class);
            }
        }
    }
}
