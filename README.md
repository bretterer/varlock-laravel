# Varlock for Laravel

![Status: Beta](https://img.shields.io/badge/status-beta-orange)

> **This package is under active development.** APIs may change before a stable release. Feedback and contributions are welcome!

A Laravel integration for [Varlock](https://github.com/dmno-dev/varlock) — AI-safe `.env` files with schema validation, secret redaction, and leak prevention.

Varlock replaces the traditional `.env` + `.env.example` workflow with a single `.env.schema` file that serves as the source of truth. AI agents can read your schema and validation rules without ever accessing secret values.

This package brings Varlock's runtime protections into Laravel:

- **Log redaction** — Sensitive values are automatically masked in log output
- **Leak prevention** — HTTP responses are scanned for accidentally exposed secrets
- **Sensitivity metadata** — Query which env vars are sensitive at runtime
- **Artisan commands** — Inspect resolved config and scan for leaked secrets

## Requirements

- PHP 8.1+
- Laravel 10, 11, or 12
- [Varlock CLI](https://github.com/dmno-dev/varlock) installed (`npm install -g varlock` or available via `npx`)

## Installation

```bash
composer require bretterer/varlock-laravel
```

The service provider and facade are registered automatically via Laravel's package discovery.

Publish the config file:

```bash
php artisan vendor:publish --tag=varlock-config
```

## Setting Up Varlock

If you haven't already initialized Varlock in your project:

```bash
npx varlock init
```

This creates a `.env.schema` file. Here's an example:

```env
# @defaultSensitive=false @defaultRequired=infer @currentEnv=$APP_ENV
# @redactLogs=true @preventLeaks=true
# ---

# @type=enum(local, production, staging, testing)
APP_ENV=local

# @type=string
APP_NAME=Laravel

# @required @sensitive
APP_KEY=

# @type=url
APP_URL=http://localhost

# @type=string @sensitive
DB_PASSWORD=

# @type=port
DB_PORT=3306

# @required @sensitive @type=string(startsWith=sk-)
OPENAI_API_KEY=
```

Key decorators:
- `@sensitive` — Marks a value as secret (enables redaction and leak scanning)
- `@required` — Value must be set
- `@type=...` — Validates the value (string, number, boolean, port, url, email, enum, etc.)
- `@redactLogs=true` — Enable log redaction globally (root decorator)
- `@preventLeaks=true` — Enable response leak scanning globally (root decorator)

## Usage

Once installed, the package automatically calls `varlock load` when your application boots. It resolves your `.env.schema`, validates all values, and populates the environment — no changes to your workflow needed. `php artisan serve`, `composer dev`, Laravel Herd, Valet, and any other way you run your app all work out of the box.

```bash
# All of these just work — no wrapper commands needed
php artisan serve
composer dev
php artisan queue:work
php artisan migrate
```

### Alternative: `varlock run`

If you prefer to use the Varlock CLI to launch your processes directly (bypassing the auto-load), you can disable auto-load and use `varlock run` instead:

```env
VARLOCK_AUTO_LOAD=false
```

```bash
varlock run -- php artisan serve
varlock run -- php artisan queue:work
```

The package automatically detects when it's running inside `varlock run` (via the `__VARLOCK_ENV` environment variable) and loads the sensitivity metadata without calling the CLI again.

#### Using `varlock run` with `composer dev`

If you go this route, wrap each PHP process in your `composer.json` scripts:

```json
{
    "scripts": {
        "dev": [
            "Composer\\Config::disableProcessTimeout",
            "npx concurrently -c \"#93c5fd,#c4b5fd,#fb923c,#65a30d\" \"varlock run -- php artisan serve\" \"varlock run -- php artisan queue:listen --tries=1\" \"varlock run -- php artisan pail --timeout=0\" \"npm run dev\" --names=server,queue,logs,vite"
        ]
    }
}
```

Non-PHP processes like Vite don't need `varlock run` since they have their own Varlock integrations.

## Configuration

After publishing the config (`php artisan vendor:publish --tag=varlock-config`), you can customize behavior in `config/varlock.php`:

```php
return [
    // Path to the varlock CLI binary
    'binary' => env('VARLOCK_BINARY', 'npx varlock'),

    // Call `varlock load` at boot (disable if using `varlock run`)
    'auto_load' => env('VARLOCK_AUTO_LOAD', true),

    // Path to the directory containing .env.schema
    'schema_path' => env('VARLOCK_SCHEMA_PATH', base_path()),

    // Override log redaction (null = use @redactLogs from .env.schema)
    'redact_logs' => null,

    // Override leak prevention (null = use @preventLeaks from .env.schema)
    'prevent_leaks' => null,

    // How to handle detected leaks: 'redact' or 'abort'
    'leak_response' => env('VARLOCK_LEAK_RESPONSE', 'redact'),

    // Environment name to pass to varlock (null = use schema's @currentEnv)
    'environment' => env('VARLOCK_ENV'),
];
```

## Features

### Log Redaction

When enabled (via `@redactLogs=true` in your schema or `'redact_logs' => true` in config), sensitive values are automatically masked in all Monolog log output:

```php
// If DB_PASSWORD is "super-secret-123" and marked @sensitive
Log::info("Connecting with password: super-secret-123");
// Output: "Connecting with password: su▒▒▒▒▒"
```

This works across log messages, context arrays, and extra data — at any nesting depth.

### Leak Prevention Middleware

When enabled (via `@preventLeaks=true` in your schema or `'prevent_leaks' => true` in config), all text-based HTTP responses (HTML, JSON, XML) are scanned for sensitive values before being sent to the client.

The behavior when a leak is detected depends on the `leak_response` config:

- **`'redact'`** (default) — The sensitive value is replaced with a masked version in the response
- **`'abort'`** — A 500 error is thrown, blocking the response entirely

The middleware only scans text-based content types and skips binary responses (images, downloads, etc.).

You can also apply the middleware manually to specific routes instead of globally:

```php
use Bretterer\VarlockLaravel\Middleware\PreventSensitiveLeaks;

Route::middleware(PreventSensitiveLeaks::class)->group(function () {
    Route::get('/api/config', [ConfigController::class, 'show']);
});
```

### Facade API

The `Varlock` facade provides access to the full manager API:

```php
use Bretterer\VarlockLaravel\Facades\Varlock;

// Get a resolved config value
$apiKey = Varlock::get('OPENAI_API_KEY');
$port = Varlock::get('DB_PORT', 3306);

// Check if a key is sensitive
if (Varlock::isSensitive('DB_PASSWORD')) {
    // handle accordingly
}

// Get all sensitive keys
$sensitiveKeys = Varlock::sensitiveKeys();
// ['APP_KEY', 'DB_PASSWORD', 'OPENAI_API_KEY']

// Redact sensitive values from a string
$safe = Varlock::redact("Key is sk-abc123...");
// "Key is sk▒▒▒▒▒"

// Check if content contains sensitive values
if (Varlock::containsSensitiveValues($userInput)) {
    // warn or block
}

// Check if varlock is loaded
Varlock::isLoaded(); // true or false

// Access schema settings
Varlock::shouldRedactLogs();   // bool
Varlock::shouldPreventLeaks(); // bool
```

### Dependency Injection

You can also inject `VarlockManager` directly:

```php
use Bretterer\VarlockLaravel\VarlockManager;

class MyController extends Controller
{
    public function index(VarlockManager $varlock)
    {
        if ($varlock->isSensitive('API_TOKEN')) {
            // ...
        }
    }
}
```

### Artisan Commands

#### `varlock:load`

Display the resolved environment configuration:

```bash
# Pretty table (default)
php artisan varlock:load

# JSON output
php artisan varlock:load --format=json

# Env file format
php artisan varlock:load --format=env

# Show actual sensitive values (careful!)
php artisan varlock:load --show-sensitive
```

Example output:

```
+----------------+------------------+-----------+
| Key            | Value            | Sensitive |
+----------------+------------------+-----------+
| APP_ENV        | local            | No        |
| APP_KEY        | ba▒▒▒▒▒          | Yes       |
| APP_URL        | http://localhost | No        |
| DB_PASSWORD    | su▒▒▒▒▒          | Yes       |
| OPENAI_API_KEY | sk▒▒▒▒▒          | Yes       |
+----------------+------------------+-----------+

Settings:
  redactLogs: true
  preventLeaks: true
```

#### `varlock:scan`

Scan project files for accidentally committed secrets:

```bash
# Scan all files
php artisan varlock:scan

# Scan only staged files (useful in CI)
php artisan varlock:scan --staged

# Install a git pre-commit hook
php artisan varlock:scan --install-hook
```

## How It Works

1. **Auto-load (default)**: During the service provider's `register` phase, the package calls `varlock load --format json-full --compact`, parses the JSON response, and applies the resolved values to `$_ENV`, `$_SERVER`, and `putenv()`. This happens once at application boot.

2. **`varlock run` mode**: If the package detects the `__VARLOCK_ENV` environment variable (set by `varlock run`), it skips calling the CLI and reads the serialized config graph directly. This avoids a redundant CLI call when varlock already resolved everything.

3. **At runtime**: The package uses the sensitivity metadata to power log redaction (via a Monolog processor) and leak prevention (via HTTP middleware).

## Testing

```bash
composer test
```

Or run PHPUnit directly:

```bash
vendor/bin/phpunit
```

## License

MIT
