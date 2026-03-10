<?php

namespace Bretterer\VarlockLaravel;

use RuntimeException;

class VarlockManager
{
    protected ?array $serializedGraph = null;

    protected array $sensitiveKeys = [];

    protected array $sensitiveValues = [];

    protected array $settings = [];

    public function __construct(
        protected string $binary = 'npx varlock',
        protected ?string $schemaPath = null,
        protected ?string $environment = null,
    ) {}

    /**
     * Load the varlock environment graph by calling the CLI.
     */
    public function load(): static
    {
        $command = $this->buildLoadCommand();

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, $this->schemaPath);

        if (! is_resource($process)) {
            throw new RuntimeException('Failed to execute varlock CLI. Ensure varlock is installed.');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            throw new RuntimeException(
                "Varlock CLI exited with code {$exitCode}: {$stderr}"
            );
        }

        $graph = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);

        $this->parseGraph($graph);

        return $this;
    }

    /**
     * Initialize from the __VARLOCK_ENV environment variable (set by `varlock run`).
     */
    public function loadFromEnvironment(): bool
    {
        $envJson = getenv('__VARLOCK_ENV') ?: ($_ENV['__VARLOCK_ENV'] ?? null);

        if ($envJson === null || $envJson === false) {
            return false;
        }

        $graph = json_decode($envJson, true, 512, JSON_THROW_ON_ERROR);

        $this->parseGraph($graph);

        return true;
    }

    /**
     * Parse the serialized env graph from varlock.
     */
    protected function parseGraph(array $graph): void
    {
        $this->serializedGraph = $graph;
        $this->settings = $graph['settings'] ?? [];
        $this->sensitiveKeys = [];
        $this->sensitiveValues = [];

        $config = $graph['config'] ?? [];

        foreach ($config as $key => $item) {
            if (! empty($item['isSensitive'])) {
                $this->sensitiveKeys[] = $key;

                if (isset($item['value']) && $item['value'] !== '' && $item['value'] !== null) {
                    $this->sensitiveValues[$key] = (string) $item['value'];
                }
            }
        }
    }

    /**
     * Apply resolved varlock values to the environment.
     */
    public function applyToEnvironment(): void
    {
        if ($this->serializedGraph === null) {
            return;
        }

        $config = $this->serializedGraph['config'] ?? [];

        foreach ($config as $key => $item) {
            if (! array_key_exists('value', $item)) {
                continue;
            }

            $value = $item['value'];

            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif (is_null($value)) {
                $value = '';
            } else {
                $value = (string) $value;
            }

            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv("{$key}={$value}");
        }
    }

    /**
     * Get a resolved config value.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if ($this->serializedGraph === null) {
            return $default;
        }

        $config = $this->serializedGraph['config'] ?? [];

        if (! isset($config[$key])) {
            return $default;
        }

        return $config[$key]['value'] ?? $default;
    }

    /**
     * Check if a key is marked as sensitive.
     */
    public function isSensitive(string $key): bool
    {
        return in_array($key, $this->sensitiveKeys, true);
    }

    /**
     * Get all sensitive keys.
     */
    public function sensitiveKeys(): array
    {
        return $this->sensitiveKeys;
    }

    /**
     * Get all sensitive values (for redaction).
     */
    public function sensitiveValues(): array
    {
        return $this->sensitiveValues;
    }

    /**
     * Redact sensitive values from a string.
     */
    public function redact(string $content): string
    {
        foreach ($this->sensitiveValues as $key => $value) {
            if (strlen($value) < 3) {
                continue;
            }

            $masked = $this->mask($value);
            $content = str_replace($value, $masked, $content);
        }

        return $content;
    }

    /**
     * Check if a string contains any sensitive values.
     */
    public function containsSensitiveValues(string $content): bool
    {
        foreach ($this->sensitiveValues as $value) {
            if (strlen($value) < 3) {
                continue;
            }

            if (str_contains($content, $value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mask a sensitive value, showing only the first 2 characters.
     */
    protected function mask(string $value): string
    {
        if (strlen($value) <= 4) {
            return str_repeat("\u{2592}", strlen($value));
        }

        return substr($value, 0, 2) . str_repeat("\u{2592}", min(5, strlen($value) - 2));
    }

    /**
     * Get the varlock settings from the schema.
     */
    public function settings(): array
    {
        return $this->settings;
    }

    /**
     * Check if log redaction should be enabled.
     */
    public function shouldRedactLogs(): bool
    {
        return $this->settings['redactLogs'] ?? false;
    }

    /**
     * Check if leak prevention should be enabled.
     */
    public function shouldPreventLeaks(): bool
    {
        return $this->settings['preventLeaks'] ?? false;
    }

    /**
     * Get the full serialized graph.
     */
    public function graph(): ?array
    {
        return $this->serializedGraph;
    }

    /**
     * Check if varlock has been loaded.
     */
    public function isLoaded(): bool
    {
        return $this->serializedGraph !== null;
    }

    /**
     * Build the varlock load command string.
     */
    protected function buildLoadCommand(): string
    {
        $command = "{$this->binary} load --format json-full --compact";

        if ($this->environment !== null) {
            $command .= ' --env ' . escapeshellarg($this->environment);
        }

        return $command;
    }
}
