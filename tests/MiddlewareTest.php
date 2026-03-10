<?php

namespace Bretterer\VarlockLaravel\Tests;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\Test;
use Bretterer\VarlockLaravel\Middleware\PreventSensitiveLeaks;
use Bretterer\VarlockLaravel\VarlockManager;

class MiddlewareTest extends TestCase
{
    protected function makeLoadedManager(): VarlockManager
    {
        $manager = new VarlockManager;

        $reflection = new \ReflectionClass($manager);
        $method = $reflection->getMethod('parseGraph');
        $method->invoke($manager, [
            'settings' => [],
            'config' => [
                'API_KEY' => [
                    'value' => 'sk-secret-api-key-12345',
                    'isSensitive' => true,
                ],
            ],
        ]);

        return $manager;
    }

    #[Test]
    public function it_redacts_sensitive_values_in_responses(): void
    {
        $manager = $this->makeLoadedManager();
        $middleware = new PreventSensitiveLeaks($manager);

        $request = Request::create('/test');
        $response = $middleware->handle($request, function () {
            return new Response(
                'Your API key is sk-secret-api-key-12345',
                200,
                ['Content-Type' => 'text/html']
            );
        });

        $this->assertStringNotContainsString('sk-secret-api-key-12345', $response->getContent());
        $this->assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function it_passes_through_clean_responses(): void
    {
        $manager = $this->makeLoadedManager();
        $middleware = new PreventSensitiveLeaks($manager);

        $request = Request::create('/test');
        $response = $middleware->handle($request, function () {
            return new Response('Hello world', 200, ['Content-Type' => 'text/html']);
        });

        $this->assertSame('Hello world', $response->getContent());
    }

    #[Test]
    public function it_scans_json_responses(): void
    {
        $manager = $this->makeLoadedManager();
        $middleware = new PreventSensitiveLeaks($manager);

        $request = Request::create('/api/test');
        $response = $middleware->handle($request, function () {
            return new Response(
                json_encode(['key' => 'sk-secret-api-key-12345']),
                200,
                ['Content-Type' => 'application/json']
            );
        });

        $this->assertStringNotContainsString('sk-secret-api-key-12345', $response->getContent());
    }

    #[Test]
    public function it_skips_binary_responses(): void
    {
        $manager = $this->makeLoadedManager();
        $middleware = new PreventSensitiveLeaks($manager);

        $request = Request::create('/image');
        $response = $middleware->handle($request, function () {
            return new Response('binary-content', 200, ['Content-Type' => 'image/png']);
        });

        $this->assertSame('binary-content', $response->getContent());
    }

    #[Test]
    public function it_aborts_when_configured_to_abort(): void
    {
        config(['varlock.leak_response' => 'abort']);

        $manager = $this->makeLoadedManager();
        $middleware = new PreventSensitiveLeaks($manager);

        $request = Request::create('/test');

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        $middleware->handle($request, function () {
            return new Response(
                'Leaked sk-secret-api-key-12345',
                200,
                ['Content-Type' => 'text/html']
            );
        });
    }
}
