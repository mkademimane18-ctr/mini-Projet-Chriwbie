
<?php

function requireSameOrigin(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';

    if ($origin === '' || $host === '') {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode([
            'error' => 'Origine non autorisée.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    $originHost = parse_url($origin, PHP_URL_HOST);

    if (
        !is_string($originHost)
        || strcasecmp($originHost, $host) !== 0
    ) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode([
            'error' => 'Origine non autorisée.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }
}
