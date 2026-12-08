<?php
// ─── Placement AI Frontend — Configuration ────────────────────────────────
define('API_BASE',    'http://127.0.0.1:8000/api');
define('DB_HOST',     '127.0.0.1');
define('DB_PORT',     3307);
define('DB_NAME',     'email_agent');
define('DB_USER',     'root');
define('DB_PASS',     '');
define('APP_NAME',    'Placement AI');
define('COLLEGE',     'GSSSIETW Mysore — AIML Department');

// ── Encryption secret — change this to a long random string in production ────
define('ENC_SECRET', 'placement-ai-enc-secret-gsssietw-2026!!');

function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $dsn = "mysql:host=".DB_HOST.";port=".DB_PORT.";dbname=".DB_NAME.";charset=utf8mb4";
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function api(string $method, string $path, array $body = []): mixed {
    $ctx = ['http' => [
        'method'        => strtoupper($method),
        'header'        => "Content-Type: application/json\r\nAccept: application/json\r\n",
        'timeout'       => 20,
        'ignore_errors' => true,
    ]];
    if ($body) $ctx['http']['content'] = json_encode($body);
    $r = @file_get_contents(API_BASE.$path, false, stream_context_create($ctx));
    return $r ? json_decode($r, true) : null;
}
