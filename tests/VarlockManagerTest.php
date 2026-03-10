<?php

namespace Bretterer\VarlockLaravel\Tests;

use PHPUnit\Framework\Attributes\Test;
use Bretterer\VarlockLaravel\VarlockManager;

class VarlockManagerTest extends TestCase
{
    protected function sampleGraph(): array
    {
        return [
            'settings' => [
                'redactLogs' => true,
                'preventLeaks' => true,
            ],
            'config' => [
                'APP_NAME' => [
                    'value' => 'MyApp',
                    'isSensitive' => false,
                ],
                'APP_KEY' => [
                    'value' => 'base64:abc123secretkey456',
                    'isSensitive' => true,
                ],
                'DB_PASSWORD' => [
                    'value' => 'super-secret-password',
                    'isSensitive' => true,
                ],
                'DB_HOST' => [
                    'value' => 'localhost',
                    'isSensitive' => false,
                ],
                'BOOL_VALUE' => [
                    'value' => true,
                    'isSensitive' => false,
                ],
                'NULL_VALUE' => [
                    'value' => null,
                    'isSensitive' => false,
                ],
                'SHORT_SECRET' => [
                    'value' => 'ab',
                    'isSensitive' => true,
                ],
            ],
        ];
    }

    protected function makeLoadedManager(): VarlockManager
    {
        $manager = new VarlockManager;

        // Use reflection to call parseGraph directly
        $reflection = new \ReflectionClass($manager);
        $method = $reflection->getMethod('parseGraph');
        $method->invoke($manager, $this->sampleGraph());

        return $manager;
    }

    #[Test]
    public function it_starts_unloaded(): void
    {
        $manager = new VarlockManager;

        $this->assertFalse($manager->isLoaded());
        $this->assertNull($manager->graph());
    }

    #[Test]
    public function it_parses_graph_correctly(): void
    {
        $manager = $this->makeLoadedManager();

        $this->assertTrue($manager->isLoaded());
        $this->assertNotNull($manager->graph());
    }

    #[Test]
    public function it_gets_config_values(): void
    {
        $manager = $this->makeLoadedManager();

        $this->assertSame('MyApp', $manager->get('APP_NAME'));
        $this->assertSame('localhost', $manager->get('DB_HOST'));
        $this->assertNull($manager->get('NONEXISTENT'));
        $this->assertSame('default', $manager->get('NONEXISTENT', 'default'));
    }

    #[Test]
    public function it_identifies_sensitive_keys(): void
    {
        $manager = $this->makeLoadedManager();

        $this->assertTrue($manager->isSensitive('APP_KEY'));
        $this->assertTrue($manager->isSensitive('DB_PASSWORD'));
        $this->assertFalse($manager->isSensitive('APP_NAME'));
        $this->assertFalse($manager->isSensitive('DB_HOST'));
    }

    #[Test]
    public function it_returns_all_sensitive_keys(): void
    {
        $manager = $this->makeLoadedManager();

        $keys = $manager->sensitiveKeys();

        $this->assertContains('APP_KEY', $keys);
        $this->assertContains('DB_PASSWORD', $keys);
        $this->assertNotContains('APP_NAME', $keys);
    }

    #[Test]
    public function it_redacts_sensitive_values(): void
    {
        $manager = $this->makeLoadedManager();

        $input = 'Database password is super-secret-password';
        $redacted = $manager->redact($input);

        $this->assertStringNotContainsString('super-secret-password', $redacted);
        $this->assertStringContainsString('su', $redacted); // First 2 chars shown
    }

    #[Test]
    public function it_skips_redaction_for_short_values(): void
    {
        $manager = $this->makeLoadedManager();

        // "ab" is too short to redact (< 3 chars)
        $input = 'Value is ab here';
        $redacted = $manager->redact($input);

        $this->assertSame($input, $redacted);
    }

    #[Test]
    public function it_detects_sensitive_values_in_content(): void
    {
        $manager = $this->makeLoadedManager();

        $this->assertTrue($manager->containsSensitiveValues('my super-secret-password is here'));
        $this->assertFalse($manager->containsSensitiveValues('nothing sensitive here'));
    }

    #[Test]
    public function it_reads_settings(): void
    {
        $manager = $this->makeLoadedManager();

        $this->assertTrue($manager->shouldRedactLogs());
        $this->assertTrue($manager->shouldPreventLeaks());
    }

    #[Test]
    public function it_applies_values_to_environment(): void
    {
        $manager = $this->makeLoadedManager();
        $manager->applyToEnvironment();

        $this->assertSame('MyApp', getenv('APP_NAME'));
        $this->assertSame('localhost', getenv('DB_HOST'));
        $this->assertSame('true', getenv('BOOL_VALUE'));
        $this->assertSame('', getenv('NULL_VALUE'));

        // Clean up
        putenv('APP_NAME');
        putenv('DB_HOST');
        putenv('BOOL_VALUE');
        putenv('NULL_VALUE');
        putenv('APP_KEY');
        putenv('DB_PASSWORD');
        putenv('SHORT_SECRET');
    }

    #[Test]
    public function it_loads_from_varlock_env_variable(): void
    {
        $graph = $this->sampleGraph();
        putenv('__VARLOCK_ENV=' . json_encode($graph));

        $manager = new VarlockManager;
        $result = $manager->loadFromEnvironment();

        $this->assertTrue($result);
        $this->assertTrue($manager->isLoaded());
        $this->assertSame('MyApp', $manager->get('APP_NAME'));

        putenv('__VARLOCK_ENV');
    }

    #[Test]
    public function it_returns_false_when_no_varlock_env(): void
    {
        putenv('__VARLOCK_ENV');

        $manager = new VarlockManager;
        $result = $manager->loadFromEnvironment();

        $this->assertFalse($result);
        $this->assertFalse($manager->isLoaded());
    }

    #[Test]
    public function it_returns_sensitive_values_map(): void
    {
        $manager = $this->makeLoadedManager();

        $values = $manager->sensitiveValues();

        $this->assertArrayHasKey('APP_KEY', $values);
        $this->assertArrayHasKey('DB_PASSWORD', $values);
        $this->assertArrayNotHasKey('APP_NAME', $values);
        // Short secret "ab" should still be in the map even though it's skipped during redaction
        $this->assertArrayHasKey('SHORT_SECRET', $values);
    }
}
