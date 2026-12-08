
<?php

require_once __DIR__ . '/db.php';

function authCookieOptions(int $expires): array
{
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || getenv('VERCEL') === '1'
    );

    return [
        'expires' => $expires,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ];
}

function createAdminSession(int $adminId): void
{
    global $pdo;

    // Créer un token aléatoire
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    // Supprimer les anciennes sessions expirées
    $pdo->exec("
        DELETE FROM admin_sessions
        WHERE expires_at <= UTC_TIMESTAMP()
    ");

    // Enregistrer uniquement le hash du token
    $stmt = $pdo->prepare("
        INSERT INTO admin_sessions
            (token_hash, admin_id, expires_at)
        VALUES
            (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 8 HOUR))
    ");

    $stmt->execute([$tokenHash, $adminId]);

    // Envoyer le cookie sécurisé
    setcookie(
        'chriwbie_admin_session',
        $token,
        authCookieOptions(time() + (8 * 60 * 60))
    );
}

function currentAdmin(): ?array
{
    global $pdo;

    $token = $_COOKIE['chriwbie_admin_session'] ?? '';

    if (
        !is_string($token)
        || !preg_match('/^[a-f0-9]{64}$/', $token)
    ) {
        return null;
    }

    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare("
        SELECT
            a.id,
            a.nom,
            a.prenom,
            a.email,
            a.nom_utilisateur
        FROM admin_sessions s
        INNER JOIN admins a ON a.id = s.admin_id
        WHERE s.token_hash = ?
          AND s.expires_at > UTC_TIMESTAMP()
        LIMIT 1
    ");

    $stmt->execute([$tokenHash]);

    $admin = $stmt->fetch();

    return $admin ?: null;
}

function requireAdmin(): array
{
    $admin = currentAdmin();

    if (!$admin) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode([
            'error' => 'Authentification requise.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    return $admin;
}

function destroyAdminSession(): void
{
    global $pdo;

    $token = $_COOKIE['chriwbie_admin_session'] ?? '';

    if (
        is_string($token)
        && preg_match('/^[a-f0-9]{64}$/', $token)
    ) {
        $stmt = $pdo->prepare("
            DELETE FROM admin_sessions
            WHERE token_hash = ?
        ");

        $stmt->execute([hash('sha256', $token)]);
    }

    setcookie(
        'chriwbie_admin_session',
        '',
        authCookieOptions(time() - 3600)
    );
}
