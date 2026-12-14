<?php

header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../config/security.php';
    require_once __DIR__ . '/../config/auth.php';
    requireAdmin();

    $method = $_SERVER['REQUEST_METHOD'];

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

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Méthode non autorisée.']);
        exit;
    }

    requireSameOrigin();
    $data = json_decode(file_get_contents('php://input'), true);
    $id = is_array($data) ? filter_var($data['id'] ?? null, FILTER_VALIDATE_INT) : false;
    $action = is_array($data) ? ($data['action'] ?? '') : '';

    if (!$id || $id < 1 || !in_array($action, ['approve', 'reject'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Identifiant ou action invalide.']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT a.id AS annonce_id, a.titre, a.categorie, a.ville, a.prix,
               CONCAT(ann.prenom, ' ', ann.nom) AS vendeur, a.statut
        FROM annonces a
        LEFT JOIN annonceurs ann ON a.annonceur_id = ann.id
        WHERE a.id = :id
        LIMIT 1
    ");
    $stmt->execute(['id' => $id]);
    $annonce = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$annonce) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Annonce introuvable.']);
        exit;
    }

    // A prior attempt may have changed MySQL before MongoDB failed.
    // Allow an active announcement to be approved again to resync MongoDB.
    if ($action === 'approve') {
        if (!in_array($annonce['statut'], ['En attente', 'Active'], true)) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'Cette annonce a déjà été refusée.']);
            exit;
        }

        require_once __DIR__ . '/../config/mongodb.php';

        $document = [
            'annonce_id' => (int) $annonce['annonce_id'],
            'titre' => $annonce['titre'],
            'categorie' => $annonce['categorie'],
            'ville' => $annonce['ville'],
            'prix' => $annonce['prix'] !== null ? (float) $annonce['prix'] : null,
            'vendeur' => $annonce['vendeur'],
            'date_validation' => date('Y-m-d H:i:s'),
            'statut' => 'Active'
        ];

        $collection->updateOne(
            ['annonce_id' => (int) $id],
            ['$set' => $document],
            ['upsert' => true]
        );
        $newStatus = 'Active';
    } else {
        if ($annonce['statut'] !== 'En attente') {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'Annonce introuvable ou déjà traitée.']);
            exit;
        }
        $newStatus = 'Refusée';
    }

    if ($annonce['statut'] === 'En attente') {
        $stmt = $pdo->prepare("
            UPDATE annonces SET statut = :statut
            WHERE id = :id AND statut = 'En attente'
        ");
        $stmt->execute(['statut' => $newStatus, 'id' => $id]);

        if ($stmt->rowCount() !== 1) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'Annonce déjà traitée. Recharge la page.']);
            exit;
        }
    }

    echo json_encode([
        'success' => true,
        'message' => $action === 'approve'
            ? 'Annonce enregistrée dans MongoDB et activée.'
            : 'Annonce refusée.',
        'statut' => $newStatus
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (Throwable $e) {
    error_log('Admin moderation API failed: ' . get_class($e) . ' - ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Erreur du service de modération.'
    ], JSON_UNESCAPED_UNICODE);
}
