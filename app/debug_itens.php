<?php
require_once 'config/db.php';
session_start();

echo "<h2>Debug - Itens Pendentes</h2>";

// Buscar itens pendentes
$sql = "SELECT i.*, l.nome as local_nome, u.nome as responsavel_nome 
        FROM itens i 
        LEFT JOIN locais l ON i.local_id = l.id 
        LEFT JOIN usuarios u ON i.responsavel_id = u.id 
        WHERE i.status_confirmacao = 'Pendente'
        ORDER BY i.id DESC";

$result = mysqli_query($link, $sql);

if ($result) {
    $total = mysqli_num_rows($result);
    echo "<p>Total de itens pendentes: <strong>$total</strong></p>";
    
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Nome</th><th>Patrimônio</th><th>Local ID</th><th>Local</th><th>Responsável ID</th><th>Responsável</th><th>Estado</th><th>Status</th><th>Data Cadastro</th></tr>";
    
    while ($row = mysqli_fetch_assoc($result)) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['nome']) . "</td>";
        echo "<td>" . htmlspecialchars($row['patrimonio_novo']) . "</td>";
        echo "<td>" . $row['local_id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['local_nome']) . "</td>";
        echo "<td>" . $row['responsavel_id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['responsavel_nome']) . "</td>";
        echo "<td>" . htmlspecialchars($row['estado']) . "</td>";
        echo "<td>" . htmlspecialchars($row['status_confirmacao']) . "</td>";
        echo "<td>" . $row['data_cadastro'] . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
} else {
    echo "Erro: " . mysqli_error($link);
}

echo "<h2>Seu ID de Usuário</h2>";
echo "<p>Você está logado como ID: <strong>" . $_SESSION['id'] . "</strong></p>";
echo "<p>Permissão: <strong>" . $_SESSION['permissao'] . "</strong></p>";

echo "<h2>Últimas Notificações</h2>";
$sql_not = "SELECT * FROM notificacoes_movimentacao ORDER BY id DESC LIMIT 10";
$result_not = mysqli_query($link, $sql_not);

if ($result_not) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Movimentação ID</th><th>Item ID</th><th>Usuário Notificado</th><th>Status</th><th>Data</th></tr>";
    
    while ($row = mysqli_fetch_assoc($result_not)) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . $row['movimentacao_id'] . "</td>";
        echo "<td>" . $row['item_id'] . "</td>";
        echo "<td>" . $row['usuario_notificado_id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['status_confirmacao']) . "</td>";
        echo "<td>" . $row['data_notificacao'] . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
} else {
    echo "Erro: " . mysqli_error($link);
}

mysqli_close($link);
?>
