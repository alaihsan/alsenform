<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Local CI/CD
    |--------------------------------------------------------------------------
    |
    | This folder is the school's exam server, so the checks do not run here:
    | php artisan ci:run copies the code to storage/ci/workspace and checks it
    | there (Pint, ESLint, Prettier, the Vite build and every Pest test, on an
    | in-memory SQLite database). php artisan deploy puts a version that passed
    | live without breaking the exam pages that are open. Git runs ci:run after
    | each commit and before each push (php artisan ci:hooks).
    |
    */

    // Runs, logs, the copy that is tested and the build that is put live.
    'path' => env('CI_PATH', storage_path('ci')),

    // Runs kept (each a record and its log); older ones are removed.
    'keep_runs' => (int) env('CI_KEEP_RUNS', 30),

    // The longest a step may take, in seconds.
    'step_timeout' => (int) env('CI_STEP_TIMEOUT', 900),

    // The tests together need more than PHP's usual 128 MB.
    'php_memory_limit' => env('CI_PHP_MEMORY_LIMIT', '1G'),

    // Where the hooks of "php artisan ci:hooks" are written.
    'git_hooks' => env('CI_GIT_HOOKS', base_path('.git/hooks')),

    // Deploy: the bundle the server gives, and where the manifest it replaces is kept.
    'public_build' => public_path('build'),
    'manifest_backups' => env('DEPLOY_MANIFEST_BACKUPS', storage_path('app/backups')),

    // Deploy: the server asked afterwards, and the LaunchAgent that keeps lan:serve running.
    'server_url' => env('DEPLOY_SERVER_URL', 'http://127.0.0.1:2026'),
    'lan_agent' => env('DEPLOY_LAN_AGENT', 'com.alsenform.lan'),

    // Seconds the server may take to answer with the new pages: after a restart it starts again.
    'health_wait' => 15,
    'restart_wait' => 90,

    /*
    | Automatic (php artisan ci:auto): a LaunchAgent runs php artisan ci:watch every minute. Code
    | that stopped changing for quiet_seconds is checked once; a commit on deploy_branch that
    | passed goes live when no student is working. Never while an exam runs.
    */
    'quiet_seconds' => (int) env('CI_QUIET_SECONDS', 120),
    'auto_deploy' => (bool) env('CI_AUTO_DEPLOY', true),
    'deploy_branch' => env('CI_DEPLOY_BRANCH', 'main'),
    'notify' => (bool) env('CI_NOTIFY', true),
    'launch_agents' => env('CI_LAUNCH_AGENTS', (getenv('HOME') ?: sys_get_temp_dir()).'/Library/LaunchAgents'),

];
