<?php

header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../config/security.php';
    require_once __DIR__ . '/../config/auth.php';

    // Vérifier que l'utilisateur est administrateur.
    requireAdmin();

    $method = $_SERVER['REQUEST_METHOD'];

    // GET : récupérer les annonces en attente.
    if ($method === 'GET') {

        $stmt = $pdo->query("
            SELECT id, titre, description, prix, ville, categorie,
                   photo, date_creation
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

        if (!$id || $id < 1 ||
            !in_array($action, ['approve', 'reject'], true)) {

            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Identifiant ou action invalide.'
            ]);
            exit;
        }

        // Vérifier que l'annonce existe et est encore en attente.
        $stmt = $pdo->prepare("
            SELECT
                a.id AS annonce_id,
                a.titre,
                a.categorie,
                a.ville,
                a.prix,
                CONCAT(ann.prenom, ' ', ann.nom) AS vendeur
            FROM annonces a
            LEFT JOIN annonceurs ann
                ON a.annonceur_id = ann.id
            WHERE a.id = :id
              AND a.statut = 'En attente'
            LIMIT 1
        ");

        $stmt->execute(['id' => $id]);
        $annonce = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$annonce) {
            http_response_code(409);
            echo json_encode([
                'success' => false,
                'error' => 'Annonce introuvable ou déjà traitée.'
            ]);
            exit;
        }

        // Si l'annonce est acceptée, commencer par MongoDB.
        if ($action === 'approve') {

            require_once __DIR__ . '/../config/mongodb.php';

            $document = [
                'annonce_id' => (int) $annonce['annonce_id'],
                'titre' => $annonce['titre'],
                'categorie' => $annonce['categorie'],
                'ville' => $annonce['ville'],
                'prix' => $annonce['prix'] !== null
                    ? (float) $annonce['prix']
                    : null,
                'vendeur' => $annonce['vendeur'],
                'date_validation' => new MongoDB\BSON\UTCDateTime(),
                'statut' => 'Active'
            ];

            // Insérer ou mettre à jour l'annonce dans MongoDB.
            $result = $collection->updateOne(
                ['annonce_id' => (int) $id],
                ['$set' => $document],
                ['upsert' => true]
            );
        }

        // Modifier le statut dans MySQL après le traitement MongoDB.
        $newStatus = $action === 'approve' ? 'Active' : 'Refusée';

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
            throw new RuntimeException(
                "Impossible de modifier le statut dans MySQL."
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

    // Enregistrer le détail de l'erreur dans les logs Vercel.
    error_log(
        'Admin moderation error: ' .
        get_class($e) . ' - ' .
        $e->getMessage()
    );

    http_response_code(500);

    // Garder un message générique pour le visiteur.
    echo json_encode([
        'success' => false,
        'error' => 'Erreur du service de modération.'
    ], JSON_UNESCAPED_UNICODE);
}
?>