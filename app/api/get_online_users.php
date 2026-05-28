<?php
// api/get_online_users.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// Acesso restrito
$is_dev_user = isset($_SESSION['permissao']) && $_SESSION['permissao'] === 'Dev';
$is_temp_dev = isset($_SESSION['is_dev']) && $_SESSION['is_dev'] === true;

if (!$is_dev_user && !$is_temp_dev) {
    http_response_code(403);
    echo json_encode(['error' => 'Acesso negado.']);
    exit;
}

require_once '../config/db.php';
require_once '../includes/functions.php'; // Inclui o novo arquivo de funções

$online_users_data = get_online_users($pdo);

echo json_encode([
    'user_count' => $online_users_data['count'],
    'user_names' => $online_users_data['names']
]);
