<?php

namespace Bretterer\VarlockLaravel\Facades;

use Illuminate\Support\Facades\Facade;
use Bretterer\VarlockLaravel\VarlockManager;

/**
 * @method static \Bretterer\VarlockLaravel\VarlockManager load()
 * @method static bool loadFromEnvironment()
 * @method static void applyToEnvironment()
 * @method static mixed get(string $key, mixed $default = null)
 * @method static bool isSensitive(string $key)
 * @method static array sensitiveKeys()
 * @method static array sensitiveValues()
 * @method static string redact(string $content)
 * @method static bool containsSensitiveValues(string $content)
 * @method static array settings()
 * @method static bool shouldRedactLogs()
 * @method static bool shouldPreventLeaks()
 * @method static array|null graph()
 * @method static bool isLoaded()
 *
 * @see \Bretterer\VarlockLaravel\VarlockManager
 */
class Varlock extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return VarlockManager::class;
    }
}
