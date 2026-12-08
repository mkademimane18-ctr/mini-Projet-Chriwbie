
<?php

header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../config/auth.php';
    require_once __DIR__ . '/../config/security.php';

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Méthode non autorisée.']);
        exit;
    }

    // Vérifier l'origine de la requête
    requireSameOrigin();

    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode(['error' => 'Données invalides.']);
        exit;
    }

    $email = $data['email'] ?? '';
    $password = $data['password'] ?? '';

    if (!is_string($email) || !is_string($password)) {
        http_response_code(422);
        echo json_encode(['error' => 'Identifiants invalides.']);
        exit;
    }

    $email = strtolower(trim($email));

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL)
        || $password === ''
        || strlen($password) > 1024
    ) {
        http_response_code(422);
        echo json_encode(['error' => 'Identifiants invalides.']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT id, nom, prenom, email, mot_de_passe
        FROM admins
        WHERE email = ?
        LIMIT 1
    ");

    $stmt->execute([$email]);
    $admin = $stmt->fetch();

    if (
        !$admin
        || !password_verify($password, $admin['mot_de_passe'])
    ) {
        http_response_code(401);
        echo json_encode([
            'error' => 'Email ou mot de passe incorrect.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    createAdminSession((int) $admin['id']);

    echo json_encode([
        'success' => true,
        'admin' => [
            'nom' => $admin['nom'],
            'prenom' => $admin['prenom'],
            'email' => $admin['email']
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    error_log('Admin login failed: ' . get_class($e));

    http_response_code(500);

    echo json_encode([
        'error' => 'Erreur serveur.'
    ], JSON_UNESCAPED_UNICODE);
}
