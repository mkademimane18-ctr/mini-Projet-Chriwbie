
<?php

require_once __DIR__ . '/../vendor/autoload.php';

// Charger les variables du fichier .env
$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$uri = $_ENV['MONGODB_URI'] ?? getenv('MONGODB_URI');

if (!$uri) {
    die("Erreur : MONGODB_URI introuvable dans .env");
}

try {
   $client = new MongoDB\Client($uri, [
    'tlsCAFile' => dirname(__DIR__) . '/certs/cacert.pem'
]);
    $database = $client->selectDatabase('quickannonces');

    // Tester réellement la connexion
    $database->command(['ping' => 1]);

    echo "Connexion MongoDB Atlas réussie !";

} catch (Throwable $e) {
    die("Erreur de connexion MongoDB : " . $e->getMessage());
}
