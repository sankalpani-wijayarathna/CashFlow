<?php
// Database connection – edit these values if your MySQL setup is different.
const DB = ['host' => '127.0.0.1', 'name' => 'cashflow', 'user' => 'root', 'pass' => ''];

session_name('cashflow_sid'); // separate cookie so other local apps don't share this session
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json');

try {
    $pdo = new PDO('mysql:host=' . DB['host'] . ';dbname=' . DB['name'] . ';charset=utf8mb4', DB['user'], DB['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (Exception $e) {
    http_response_code(500);
    die(json_encode(['error' => 'Database connection failed. Start MySQL, import schema.sql and check api/db.php.']));
}
function out($d) { echo json_encode($d); exit; }
function q($sql, $p = []) { global $pdo; $s = $pdo->prepare($sql); $s->execute($p); return $s; }
