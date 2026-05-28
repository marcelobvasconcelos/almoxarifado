<?php
require_once '../config/db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método não permitido']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$item_ids = $input['item_ids'] ?? [];

if (empty($item_ids)) {
    echo json_encode(['all_have_user_anterior' => false]);
    exit;
}

try {
    $placeholders = str_repeat('?,', count($item_ids) - 1) . '?';
    $sql = "SELECT COUNT(*) as count_without_user 
            FROM notificacoes_movimentacao nm 
            JOIN movimentacoes m ON nm.movimentacao_id = m.id 
            WHERE nm.item_id IN ($placeholders) 
            AND (m.usuario_anterior_id IS NULL OR m.usuario_anterior_id = 0)";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($item_ids);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $all_have_user_anterior = $result['count_without_user'] == 0;
    
    echo json_encode(['all_have_user_anterior' => $all_have_user_anterior]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Erro interno do servidor']);
}
?>