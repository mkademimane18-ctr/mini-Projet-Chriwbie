<?php

require_once __DIR__ . '/../vendor/autoload.php';

// Charger les variables du fichier .env
$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$uri = $_ENV['MONGODB_URI'] ?? getenv('MONGODB_URI');

if (!$uri) {
    throw new RuntimeException("MONGODB_URI introuvable dans .env");
}

$client = new MongoDB\Client($uri, [
    'tlsCAFile' => dirname(__DIR__) . '/certs/cacert.pem'
]);

$database = $client->selectDatabase('quickannonces');

// Vérifier la connexion
$database->command(['ping' => 1]);

$collection = $database->selectCollection('annonces_validees');
?>