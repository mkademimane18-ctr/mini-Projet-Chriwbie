<?php

require_once __DIR__ . '/../vendor/autoload.php';

try {
    Dotenv\Dotenv::createMutable(__DIR__ . '/..')->safeLoad();
} catch (Throwable $e) {
    error_log('Unable to load MongoDB environment configuration.');
    throw new RuntimeException('MongoDB configuration is unavailable.');
}

$readMongoEnvironment = static function (string $name): string {
    foreach ([
        $_ENV[$name] ?? null,
        $_SERVER[$name] ?? null,
        getenv($name),
    ] as $value) {
        if ($value !== false && $value !== null && trim((string) $value) !== '') {
            return trim((string) $value);
        }
    }

    return '';
};

$mongoUri = $readMongoEnvironment('MONGODB_URI');
$mongoDatabase = $readMongoEnvironment('MONGODB_DATABASE');

if ($mongoUri === '' || $mongoDatabase === '') {
    error_log('MongoDB configuration is missing MONGODB_URI or MONGODB_DATABASE.');
    throw new RuntimeException('MongoDB configuration is missing.');
}

try {
    $mongoClient = new MongoDB\Client($mongoUri);
    $mongoDb = $mongoClient->selectDatabase($mongoDatabase);
    $collection = $mongoDb->selectCollection('annonces_validees');
} catch (Throwable $e) {
    error_log('MongoDB connection failed: ' . get_class($e) . ' - ' . $e->getMessage());
    throw new RuntimeException('MongoDB connection failed.', 0, $e);
}
