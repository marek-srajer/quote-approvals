<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Prague');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

if (($_GET['r'] ?? '') === 'ping') { echo '{"ok":true}'; exit; }

foreach (['Money', 'Db', 'Sandbox', 'Seed', 'Validate', 'Auth', 'Quotes', 'Http'] as $c) require_once __DIR__ . "/lib/$c.php";

$raw = file_get_contents('php://input');
$body = null;
if ($raw !== '' && $raw !== false) {
    $body = json_decode($raw, true);
    if (!is_array($body)) { http_response_code(400); echo '{"error":"bad_json"}'; exit; }
}
$headers = [];
foreach (getallheaders() as $k => $v) $headers[strtolower($k)] = $v;
$dir = getenv('NAB_DATA') ?: __DIR__ . '/data';
$https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off' || ($headers['x-forwarded-proto'] ?? '') === 'https';

$res = Http::handle([
    'method' => $_SERVER['REQUEST_METHOD'], 'route' => $_GET['r'] ?? '', 'query' => $_GET, 'body' => $body,
    'headers' => $headers, 'cookies' => $_COOKIE, 'host' => $_SERVER['HTTP_HOST'] ?? '', 'data_dir' => $dir,
]);
if ($res['cookie']) {
    setcookie('nab_sb', $res['cookie'], ['expires' => time() + 86400, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}
http_response_code($res['status']);
echo json_encode($res['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
