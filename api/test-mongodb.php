<?php
header('Content-Type: application/json; charset=utf-8');

echo json_encode([
    'php_version' => PHP_VERSION,
    'mongodb_extension' => extension_loaded('mongodb'),
    'mongodb_version' => phpversion('mongodb'),
    'utc_class' => class_exists('MongoDB\\BSON\\UTCDateTime')
]);
?>