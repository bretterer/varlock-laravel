<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Varlock Binary Path
    |--------------------------------------------------------------------------
    |
    | The path to the varlock CLI binary. If varlock is installed globally
    | or available in your PATH, the default 'npx varlock' should work.
    | You can also set this to an absolute path to the binary.
    |
    */

    'binary' => env('VARLOCK_BINARY', 'npx varlock'),

    /*
    |--------------------------------------------------------------------------
    | Auto-load Environment
    |--------------------------------------------------------------------------
    |
    | When enabled, the package will call `varlock load` during the boot
    | phase and populate the environment with resolved values. Disable
    | this if you're using `varlock run` to launch your application,
    | since the env vars will already be injected by the CLI.
    |
    */

    'auto_load' => env('VARLOCK_AUTO_LOAD', true),

    /*
    |--------------------------------------------------------------------------
    | Schema Path
    |--------------------------------------------------------------------------
    |
    | The path to the directory containing your .env.schema file.
    | Defaults to the application's base path.
    |
    */

    'schema_path' => env('VARLOCK_SCHEMA_PATH', base_path()),

    /*
    |--------------------------------------------------------------------------
    | Redact Logs
    |--------------------------------------------------------------------------
    |
    | When enabled, sensitive values will be redacted from log output.
    | This can be overridden by the @redactLogs setting in your
    | .env.schema file. Set to null to use the schema setting.
    |
    */

    'redact_logs' => null,

    /*
    |--------------------------------------------------------------------------
    | Prevent Leaks
    |--------------------------------------------------------------------------
    |
    | When enabled, outgoing HTTP responses will be scanned for sensitive
    | values. This can be overridden by the @preventLeaks setting in your
    | .env.schema file. Set to null to use the schema setting.
    |
    */

    'prevent_leaks' => null,

    /*
    |--------------------------------------------------------------------------
    | Leak Response
    |--------------------------------------------------------------------------
    |
    | How to handle detected leaks in HTTP responses.
    | Options: 'redact' (replace with masked value), 'abort' (throw 500)
    |
    */

    'leak_response' => env('VARLOCK_LEAK_RESPONSE', 'redact'),

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    |
    | The environment name to pass to varlock. If null, varlock will
    | use its own @currentEnv resolution from .env.schema.
    |
    */

    'environment' => env('VARLOCK_ENV'),

];
