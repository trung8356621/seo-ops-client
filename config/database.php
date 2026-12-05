<?php

use Illuminate\Support\Str;

/*
 * Builds one logical service connection. Driver: <PREFIX>_DRIVER (core: DB_DRIVER),
 * default mysql. Service connections inherit core host/port/credentials when unset.
 */
$serviceConnection = static function (string $prefix, mixed $database): array {
    $isCore = $prefix === 'DB';
    $inherit = static fn (string $key, mixed $default = null): mixed => $isCore
        ? env('DB_'.$key, $default)
        : env($prefix.'_'.$key, env('DB_'.$key, $default));
    $driver = strtolower((string) ($isCore ? env('DB_DRIVER', 'mysql') : env($prefix.'_DRIVER', env('DB_DRIVER', 'mysql'))));

    if ($driver === 'pgsql') {
        return [
            'driver' => 'pgsql',
            'url' => env($isCore ? 'DB_URL' : $prefix.'_URL'),
            'host' => $inherit('HOST', '127.0.0.1'),
            'port' => $inherit('PORT', '5432'),
            'database' => $database,
            'username' => $inherit('USERNAME', 'postgres'),
            'password' => $inherit('PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => $inherit('SSLMODE', 'prefer'),
        ];
    }

    return [
        'driver' => $driver,
        'url' => env($isCore ? 'DB_URL' : $prefix.'_URL'),
        'host' => $inherit('HOST', '127.0.0.1'),
        'port' => $inherit('PORT', '3306'),
        'database' => $database,
        'username' => $inherit('USERNAME', 'root'),
        'password' => $inherit('PASSWORD', ''),
        'unix_socket' => $inherit('SOCKET', ''),
        'charset' => env('DB_CHARSET', 'utf8mb4'),
        'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
        'prefix' => '',
        'prefix_indexes' => true,
        'strict' => true,
        'engine' => null,
        'options' => extension_loaded('pdo_mysql') ? array_filter([
            (PHP_VERSION_ID >= 80500 ? \Pdo\Mysql::ATTR_SSL_CA : \PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
        ]) : [],
    ];
};

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'sqlite'),

    /*
    |--------------------------------------------------------------------------
    | Core Application Connection
    |--------------------------------------------------------------------------
    |
    | Bảng core (users, sites, site_services, …) luôn dùng connection này,
    | tách khỏi database.default khi addon SEO/WP Headless được bootstrap runtime.
    |
    */

    'core_connection' => env('DB_CORE_CONNECTION', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        // F28: logical connection names (core / SEO / seeding / social automation) are kept;
        // each one's driver comes from env so the same boundaries run on MySQL or PostgreSQL.
        'mysql' => $serviceConnection('DB', env('DB_DATABASE', 'laravel')),

        /*
        | Fallback SEO addon connection; runtime có thể ghi đè qua SeoDatabaseConnectionService.
        */
        'omi_seo_ai' => $serviceConnection('SEO_DB', env('SEO_DB_DATABASE', env('SEO_TEST_DATABASE', 'omi_seo_ai'))),

        /*
        | Seeding service DB plane. Physical database name must never fall back to omi_seo_ai.
        */
        'omi_seeding' => $serviceConnection('SEEDING_DB', env('SEEDING_DB_DATABASE', env('SEEDING_TEST_DATABASE', 'omi_seeding'))),

        /*
        | Social Automation service DB plane (independent peer service).
        | Physical database name must never fall back to omi_seo_ai / omi_seeding.
        */
        'omi_social_automation' => $serviceConnection('SOCIAL_AUTOMATION_DB', env('SOCIAL_AUTOMATION_DB_DATABASE', env('SOCIAL_AUTOMATION_TEST_DATABASE', 'omi_social_automation'))),

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                (PHP_VERSION_ID >= 80500 ? \Pdo\Mysql::ATTR_SSL_CA : \PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
