<?php

declare(strict_types=1);

use App\{Csrf, Db, Env, Pos, Response};

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

// PHP's own server hands every request to this file. A real web server sends these files itself.
if (PHP_SAPI === 'cli-server' && preg_match('#^/[a-z]+\.(css|js)$#', $path) && is_file(__DIR__ . $path)) {
    return false;
}

require __DIR__ . '/../vendor/autoload.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !Csrf::passes($_SERVER)) {
    (new Response('This request was sent from another site.', 403))->send();
    exit;
}

Env::load(__DIR__ . '/../.env');

$pos = new Pos(Db::open(getenv('POS_DB') ?: __DIR__ . '/../data/pos.sqlite'), Env::client());
$method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD']; // PHP drops the body itself
$pos->handle($method, $path, $_GET, (string) file_get_contents('php://input'))->send();
