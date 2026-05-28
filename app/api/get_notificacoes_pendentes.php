<?php
// Retorna o número de notificações pendentes para o usuário logado (AJAX)
require_once '../config/db.php';
session_start();
header('Content-Type: application/json');

$response = ['count' => 0];
if (isset($_SESSION['id'])) {
    // Conta apenas itens pendentes que o usuário logado é responsável (recebeu)
    $sql = "SELECT COUNT(DISTINCT nm.id) 
            FROM notificacoes_movimentacao nm
            JOIN itens i ON nm.item_id = i.id
            WHERE nm.usuario_notificado_id = ? 
            AND i.responsavel_id = ? 
            AND i.status_confirmacao = 'Pendente'";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_SESSION['id'], $_SESSION['id']]);
    $response['count'] = (int)$stmt->fetchColumn();
}
echo json_encode($response);
