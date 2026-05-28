<?php
require_once 'config/db.php';
session_start();

echo "<h2>Teste da Query do Dashboard</h2>";
echo "<p>Seu ID: " . $_SESSION['id'] . " | Permissão: " . $_SESSION['permissao'] . "</p>";

// Query do dashboard para notificações pendentes
$sql = "SELECT COUNT(*) as total FROM notificacoes_movimentacao WHERE status_confirmacao = 'Pendente'";
$result = mysqli_query($link, $sql);
$row = mysqli_fetch_assoc($result);
echo "<h3>Total de notificações pendentes (geral): " . $row['total'] . "</h3>";

// Buscar todas as notificações pendentes
$sql_all = "SELECT nm.*, i.nome as item_nome, i.patrimonio_novo, u.nome as usuario_nome 
            FROM notificacoes_movimentacao nm
            LEFT JOIN itens i ON nm.item_id = i.id
            LEFT JOIN usuarios u ON nm.usuario_notificado_id = u.id
            WHERE nm.status_confirmacao = 'Pendente'
            ORDER BY nm.id DESC";

$result_all = mysqli_query($link, $sql_all);

echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
echo "<tr><th>ID Notif</th><th>Item ID</th><th>Item Nome</th><th>Patrimônio</th><th>Usuário Notificado ID</th><th>Usuário Notificado</th><th>Status</th><th>Data</th></tr>";

while ($row = mysqli_fetch_assoc($result_all)) {
    echo "<tr>";
    echo "<td>" . $row['id'] . "</td>";
    echo "<td>" . $row['item_id'] . "</td>";
    echo "<td>" . htmlspecialchars($row['item_nome']) . "</td>";
    echo "<td>" . htmlspecialchars($row['patrimonio_novo']) . "</td>";
    echo "<td>" . $row['usuario_notificado_id'] . "</td>";
    echo "<td>" . htmlspecialchars($row['usuario_nome']) . "</td>";
    echo "<td>" . htmlspecialchars($row['status_confirmacao']) . "</td>";
    echo "<td>" . $row['data_notificacao'] . "</td>";
    echo "</tr>";
}

echo "</table>";

mysqli_close($link);
?>
