
<?php

header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../config/security.php';
    require_once __DIR__ . '/../config/auth.php';

    // Seul un administrateur connecté peut accéder à cette API.
    requireAdmin();

    $method = $_SERVER['REQUEST_METHOD'];

    // GET : récupérer les annonces en attente.
    if ($method === 'GET') {
        $stmt = $pdo->query("
            SELECT id, titre, description, prix, ville, categorie, photo, date_creation
            FROM annonces
            WHERE statut = 'En attente'
            ORDER BY date_creation DESC
        ");

        echo json_encode([
            'success' => true,
            'annonces' => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        exit;
    }

    // POST : accepter ou refuser une annonce.
    if ($method === 'POST') {
        requireSameOrigin();

        $data = json_decode(file_get_contents('php://input'), true);

        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Données invalides.'
            ]);
            exit;
        }

        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $action = $data['action'] ?? '';

        if (!$id || $id < 1 || !in_array($action, ['approve', 'reject'], true)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Identifiant ou action invalide.'
            ]);
            exit;
        }

        $newStatus = $action === 'approve' ? 'Active' : 'Refusée';

        // Modifier uniquement une annonce encore en attente.
        $stmt = $pdo->prepare("
            UPDATE annonces
            SET statut = :statut
            WHERE id = :id
              AND statut = 'En attente'
        ");

        $stmt->execute([
            'statut' => $newStatus,
            'id' => $id
        ]);

        if ($stmt->rowCount() !== 1) {
            http_response_code(409);
            echo json_encode([
                'success' => false,
                'error' => 'Annonce introuvable ou déjà traitée.'
            ]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'message' => $action === 'approve'
                ? 'Annonce acceptée.'
                : 'Annonce refusée.',
            'statut' => $newStatus
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    header('Allow: GET, POST');
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'error' => 'Méthode non autorisée.'
    ]);

} catch (Throwable $e) {
    error_log('Admin moderation API failed: ' . get_class($e));

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error' => 'Erreur du service de modération.'
    ], JSON_UNESCAPED_UNICODE);
}
