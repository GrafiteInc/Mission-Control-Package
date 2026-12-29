<?php

/**
 * Router for PHP's built in server. Records each request it is sent,
 * and responds with the status which is in the path before "/api".
 */

file_put_contents(getenv('RECORD_TO'), json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'key' => $_SERVER['HTTP_KEY'] ?? null,
    'body' => json_decode(file_get_contents('php://input'), true),
]) . "\n", FILE_APPEND);

http_response_code(preg_match('#^/(\d{3})/api/#', $_SERVER['REQUEST_URI'], $match) ? (int) $match[1] : 200);
