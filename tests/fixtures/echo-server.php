<?php

header('Content-Type: application/json');

echo json_encode([
    'status' => true,
    'data' => [
        'method' => $_SERVER['REQUEST_METHOD'],
        'uri' => $_SERVER['REQUEST_URI'],
        'body' => file_get_contents('php://input'),
    ],
]);
