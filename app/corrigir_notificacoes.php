<?php
require_once 'config/db.php';

// Contar itens realmente pendentes
$sql_pendentes = "SELECT COUNT(id) FROM itens WHERE status_confirmacao = 'Pendente'";
$stmt_pendentes = $pdo->prepare($sql_pendentes);
$stmt_pendentes->execute();
$total_pendentes = $stmt_pendentes->fetchColumn();

// Contar requisições pendentes do almoxarifado
$sql_req_pendentes = "SELECT COUNT(id) FROM almoxarifado_requisicoes WHERE status IN ('discussao', 'aprovada')";
$stmt_req_pendentes = $pdo->prepare($sql_req_pendentes);
$stmt_req_pendentes->execute();
$total_req_pendentes = $stmt_req_pendentes->fetchColumn();

$total_real = $total_pendentes + $total_req_pendentes;

echo "Itens pendentes: $total_pendentes\n";
echo "Requisições pendentes: $total_req_pendentes\n";
echo "Total real de notificações: $total_real\n";

// Limpar notificações antigas/incorretas se necessário
$sql_limpar = "DELETE FROM notificacoes WHERE status = 'processada' AND data_criacao < DATE_SUB(NOW(), INTERVAL 30 DAY)";
$stmt_limpar = $pdo->prepare($sql_limpar);
$stmt_limpar->execute();
$limpas = $stmt_limpar->rowCount();

echo "Notificações antigas removidas: $limpas\n";
echo "Script executado com sucesso!\n";
?>