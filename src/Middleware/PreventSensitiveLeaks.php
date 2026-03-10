<?php

namespace Bretterer\VarlockLaravel\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Bretterer\VarlockLaravel\VarlockManager;

class PreventSensitiveLeaks
{
    public function __construct(
        protected VarlockManager $varlock,
    ) {}

    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $response = $next($request);

        if (! $this->shouldScan($response)) {
            return $response;
        }

        $content = $response->getContent();

        if ($content === false || $content === '') {
            return $response;
        }

        if (! $this->varlock->containsSensitiveValues($content)) {
            return $response;
        }

        $leakResponse = config('varlock.leak_response', 'redact');

        if ($leakResponse === 'abort') {
            abort(500, 'Response contained sensitive values and was blocked by Varlock leak prevention.');
        }

        $response->setContent($this->varlock->redact($content));

        return $response;
    }

    protected function shouldScan(SymfonyResponse $response): bool
    {
        if (! $response instanceof Response) {
            return false;
        }

        $contentType = $response->headers->get('Content-Type', '');

        // Only scan text-based responses
        return str_contains($contentType, 'text/')
            || str_contains($contentType, 'application/json')
            || str_contains($contentType, 'application/xml')
            || $contentType === '';
    }
}
