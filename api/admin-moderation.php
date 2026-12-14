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

        // Si l'annonce est acceptée, l'enregistrer dans MongoDB.
        if ($action === 'approve') {

            // Charger la connexion MongoDB.
            require_once __DIR__ . '/../config/mongodb.php';

            // Récupérer l'annonce et les informations du vendeur.
            $stmt = $pdo->prepare("
                SELECT
                    a.id AS annonce_id,
                    a.titre,
                    a.categorie,
                    a.ville,
                    a.prix,
                    CONCAT(ann.prenom, ' ', ann.nom) AS vendeur,
                    a.date_creation
                FROM annonces a
                LEFT JOIN annonceurs ann
                    ON a.annonceur_id = ann.id
                WHERE a.id = :id
                LIMIT 1
            ");

            $stmt->execute(['id' => $id]);
            $annonce = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$annonce) {
                throw new RuntimeException("Annonce introuvable.");
            }

            // Préparer le document MongoDB.
            $document = [
                'annonce_id' => (int) $annonce['annonce_id'],
                'titre' => $annonce['titre'],
                'categorie' => $annonce['categorie'],
                'ville' => $annonce['ville'],
                'prix' => $annonce['prix'] !== null
                    ? (float) $annonce['prix']
                    : null,
                'vendeur' => $annonce['vendeur'],
                'date_validation' => date('Y-m-d H:i:s'),
                'statut' => 'Active'
            ];

            // Éviter les doublons avec annonce_id.
            $collection->updateOne(
                ['annonce_id' => (int) $id],
                ['$set' => $document],
                ['upsert' => true]
            );
        }

        echo json_encode([
            'success' => true,
            'message' => $action === 'approve'
                ? 'Annonce acceptée et enregistrée dans MongoDB.'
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
    error_log('Admin moderation API failed: ' . get_class($e) . ' - ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error' => 'Erreur du service de modération.'
    ], JSON_UNESCAPED_UNICODE);
}
?>
