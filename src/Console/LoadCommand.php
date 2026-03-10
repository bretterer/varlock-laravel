<?php

namespace Bretterer\VarlockLaravel\Console;

use Illuminate\Console\Command;
use Bretterer\VarlockLaravel\VarlockManager;

class LoadCommand extends Command
{
    protected $signature = 'varlock:load
        {--format=pretty : Output format (pretty, json, env)}
        {--show-sensitive : Show sensitive values instead of masking them}';

    protected $description = 'Load and display the resolved varlock environment';

    public function handle(VarlockManager $varlock): int
    {
        if (! $varlock->isLoaded()) {
            try {
                $varlock->load();
            } catch (\RuntimeException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }

        $graph = $varlock->graph();
        $config = $graph['config'] ?? [];
        $format = $this->option('format');
        $showSensitive = $this->option('show-sensitive');

        if ($format === 'json') {
            $output = $showSensitive ? $config : $this->maskConfig($config, $varlock);
            $this->line(json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        if ($format === 'env') {
            foreach ($config as $key => $item) {
                $value = $item['value'] ?? '';
                if (! $showSensitive && ! empty($item['isSensitive'])) {
                    $value = $varlock->redact((string) $value);
                }
                $this->line("{$key}={$value}");
            }

            return self::SUCCESS;
        }

        // Pretty format
        $rows = [];
        foreach ($config as $key => $item) {
            $value = $item['value'] ?? '';
            $sensitive = ! empty($item['isSensitive']);

            if ($sensitive && ! $showSensitive) {
                $value = $varlock->redact((string) $value);
            }

            $rows[] = [
                $key,
                $value,
                $sensitive ? 'Yes' : 'No',
            ];
        }

        $this->table(['Key', 'Value', 'Sensitive'], $rows);

        $settings = $varlock->settings();
        if ($settings) {
            $this->newLine();
            $this->info('Settings:');
            foreach ($settings as $setting => $value) {
                $this->line("  {$setting}: " . ($value ? 'true' : 'false'));
            }
        }

        return self::SUCCESS;
    }

    protected function maskConfig(array $config, VarlockManager $varlock): array
    {
        foreach ($config as $key => &$item) {
            if (! empty($item['isSensitive']) && isset($item['value'])) {
                $item['value'] = $varlock->redact((string) $item['value']);
            }
        }

        return $config;
    }
}
