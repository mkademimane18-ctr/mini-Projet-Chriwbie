
<?php

header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../config/auth.php';
    require_once __DIR__ . '/../config/security.php';

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'error' => 'Méthode non autorisée.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Vérifier l'origine de la requête
    requireSameOrigin();

    // Détruire la session
    destroyAdminSession();

    echo json_encode([
        'success' => true,
        'message' => 'Déconnexion réussie.'
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    error_log('Admin logout failed: ' . get_class($e));

    http_response_code(500);

    echo json_encode([
        'error' => 'Erreur serveur.'
    ], JSON_UNESCAPED_UNICODE);
}
