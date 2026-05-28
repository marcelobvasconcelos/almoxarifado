<?php
// Retorna o número de notificações pendentes para o usuário logado no módulo de empréstimo (AJAX)
require_once '../../config/db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

$response = ['count' => 0];
if (isset($_SESSION['id'])) {
    // Contar empréstimos com status 'Aguardando Confirmacao' onde o usuário é o responsável
    $sql = "SELECT COUNT(e.id) as count FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE i.responsavel_id = ? AND e.status = 'Aguardando Confirmacao'";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_SESSION['id']]);
    $response['count'] = (int)$stmt->fetchColumn();
}
echo json_encode($response);