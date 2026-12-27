<?php

return [

    // Path to modules directory, relative to app/
    'path' => 'Modules',

    // Base namespace for all modules
    'namespace' => 'App\\Modules',

    // 'auto'   — scan modules path and register all providers
    // 'manual' — only register providers listed below
    // All modes always register providers listed in 'providers'
    'discovery' => 'auto',

    // Optional path to compiled provider manifest written by `php artisan modulate:cache`.
    // Defaults to bootstrap/cache/modulate.php when null.
    'cache_path' => null,

    'providers' => [
        // \App\Modules\Legacy\LegacyServiceProvider::class,
    ],

    // Contracts folder name inside each module
    'contracts_folder' => 'Contracts',

    // 'split' — Controllers/Web/ + Controllers/Api/ (default)
    // 'flat'  — Controllers/ with no subfolders
    // 'http'  — Http/Controllers/ (default Laravel style)
    'controllers_structure' => 'split',

    // 'pest'    — generate Pest test stubs
    // 'phpunit' — generate PHPUnit test stubs
    'testing' => 'pest',

    // Generate E2E test folders by default
    'e2e' => true,

    // Warn on coupling violations
    'check_violations' => true,

    // Directories excluded from violation scanning and dependency graphing (e.g. tests, migrations, views)
    'exclude_paths' => ['Tests', 'Migrations', 'Resources'],

    // Enable AST-based scanning (requires nikic/php-parser)
    'use_ast' => true,

    // Architecture linting belongs in CI by default. Set to true to opt in to
    // running modulate:check during php artisan optimize.
    'check_on_optimize' => false,

    // Optional module dependency allowlist matrix.
    // Modules listed here may only depend on modules in their allowlist.
    // Example: ['Shared' => [], 'Auth' => ['Shared'], 'Course' => ['Shared', 'Auth']]
    'allowed_dependencies' => [],

    // Optional explicit database table ownership map for DB::table() checks.
    // Overrides model $table inspection and naming convention heuristics.
    // Example: ['payments' => 'Payment', 'subscription_items' => 'Subscription']
    'table_ownership' => [],

    // Infrastructure modules exempt from Routes/, Migrations/, and Tests/ requirements in modulate:health.
    'infrastructure_modules' => ['Shared'],

    // Sub-namespaces inside infrastructure modules that other modules are allowed to import directly.
    // Anything outside this allowlist (e.g. Shared\Actions, Shared\Controllers, Shared\Models, Shared\Services)
    // is reported as a cross-module coupling violation.
    'infrastructure_allowed_namespaces' => [
        'DTOs',
        'Enums',
        'Exceptions',
        'Traits',
        'Http',
        'Support',
        'ValueObjects',
    ],

    // Health check directory requirements for non-infrastructure modules.
    'module_migrations' => true,
    'module_routes' => true,
    'module_tests' => true,

];
