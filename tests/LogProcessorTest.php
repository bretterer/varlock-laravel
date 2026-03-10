<?php

namespace Bretterer\VarlockLaravel\Tests;

use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\Test;
use Bretterer\VarlockLaravel\Log\RedactSensitiveProcessor;
use Bretterer\VarlockLaravel\VarlockManager;

class LogProcessorTest extends TestCase
{
    protected function makeLoadedManager(): VarlockManager
    {
        $manager = new VarlockManager;

        $reflection = new \ReflectionClass($manager);
        $method = $reflection->getMethod('parseGraph');
        $method->invoke($manager, [
            'settings' => [],
            'config' => [
                'SECRET_TOKEN' => [
                    'value' => 'my-super-secret-token',
                    'isSensitive' => true,
                ],
            ],
        ]);

        return $manager;
    }

    #[Test]
    public function it_redacts_sensitive_values_in_log_messages(): void
    {
        $manager = $this->makeLoadedManager();
        $processor = new RedactSensitiveProcessor($manager);

        $record = new LogRecord(
            datetime: new \DateTimeImmutable,
            channel: 'test',
            level: Level::Info,
            message: 'Token is my-super-secret-token',
        );

        $result = $processor($record);

        $this->assertStringNotContainsString('my-super-secret-token', $result->message);
    }

    #[Test]
    public function it_redacts_sensitive_values_in_context(): void
    {
        $manager = $this->makeLoadedManager();
        $processor = new RedactSensitiveProcessor($manager);

        $record = new LogRecord(
            datetime: new \DateTimeImmutable,
            channel: 'test',
            level: Level::Info,
            message: 'Auth failed',
            context: [
                'token' => 'my-super-secret-token',
                'nested' => [
                    'value' => 'contains my-super-secret-token here',
                ],
            ],
        );

        $result = $processor($record);

        $this->assertStringNotContainsString('my-super-secret-token', $result->context['token']);
        $this->assertStringNotContainsString('my-super-secret-token', $result->context['nested']['value']);
    }

    #[Test]
    public function it_leaves_non_sensitive_content_alone(): void
    {
        $manager = $this->makeLoadedManager();
        $processor = new RedactSensitiveProcessor($manager);

        $record = new LogRecord(
            datetime: new \DateTimeImmutable,
            channel: 'test',
            level: Level::Info,
            message: 'User logged in successfully',
            context: ['user_id' => 42],
        );

        $result = $processor($record);

        $this->assertSame('User logged in successfully', $result->message);
        $this->assertSame(42, $result->context['user_id']);
    }
}
