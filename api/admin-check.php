
<?php

header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../config/auth.php';

    $admin = currentAdmin();

    if (!$admin) {
        http_response_code(401);
        echo json_encode([
            'authenticated' => false
        ]);
        exit;
    }

    echo json_encode([
        'authenticated' => true,
        'admin' => [
            'nom' => $admin['nom'],
            'prenom' => $admin['prenom'],
            'email' => $admin['email']
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log('Admin check failed: ' . get_class($e));

    http_response_code(500);
    echo json_encode([
        'error' => 'Erreur serveur.'
    ]);
}
