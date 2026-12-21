<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Boost Master Switch
    |--------------------------------------------------------------------------
    |
    | Dinonaktifkan secara default demi keamanan agar endpoint development
    | (/_boost/browser-logs) tidak aktif otomatis di staging/production.
    | Developer lokal dapat mengaktifkannya secara eksplisit lewat .env.
    |
    */

    'enabled' => filter_var(env('BOOST_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'rules' => [
        'enabled' => filter_var(env('BOOST_RULES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'scoped_guidelines' => filter_var(env('BOOST_RULES_SCOPED_GUIDELINES', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'guidelines' => [
        'exclude' => [],
    ],

    'skills' => [
        'exclude' => [],
    ],

    'executable_paths' => [
        'php' => env('BOOST_PHP_EXECUTABLE_PATH'),
        'composer' => env('BOOST_COMPOSER_EXECUTABLE_PATH'),
        'npm' => env('BOOST_NPM_EXECUTABLE_PATH'),
        'vendor_bin' => env('BOOST_VENDOR_BIN_EXECUTABLE_PATH'),
        'current_directory' => env('BOOST_CURRENT_DIRECTORY_EXECUTABLE_PATH'),
    ],

    'browser_logs_watcher' => filter_var(env('BOOST_BROWSER_LOGS_WATCHER', false), FILTER_VALIDATE_BOOLEAN),

    'browser_log_levels' => explode(',', (string) env('BOOST_BROWSER_LOG_LEVELS', 'error,warning,info,debug')),

];
