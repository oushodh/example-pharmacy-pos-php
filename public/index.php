<?php

declare(strict_types=1);

use App\{Db, Env, Pos};

require __DIR__ . '/../vendor/autoload.php';

Env::load(__DIR__ . '/../.env');

$pos = new Pos(Db::open(getenv('POS_DB') ?: __DIR__ . '/../data/pos.sqlite'), Env::client());
[$status, $data] = $pos->handle(
    $_SERVER['REQUEST_METHOD'],
    parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),
    $_GET,
    (string) file_get_contents('php://input'),
);

http_response_code($status);
header('Content-Type: application/json');
echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
