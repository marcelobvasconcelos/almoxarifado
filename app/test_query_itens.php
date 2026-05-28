<?php
require_once 'config/db.php';
session_start();

echo "<h2>Teste da Query de itens.php</h2>";
echo "<p>Seu ID: " . $_SESSION['id'] . " | Permissão: " . $_SESSION['permissao'] . "</p>";

// Query exata do itens.php
$sql_base = "SELECT i.id, i.nome, i.patrimonio_novo, i.patrimonio_secundario, l.id as local_id, l.nome AS local, u.nome AS responsavel, i.estado, i.responsavel_id, i.status_confirmacao FROM itens i JOIN locais l ON i.local_id = l.id JOIN usuarios u ON i.responsavel_id = u.id WHERE i.estado != 'Excluido'";

// Se não for admin, adiciona filtro
if ($_SESSION['permissao'] != 'Administrador') {
    $sql_base .= " AND i.responsavel_id = " . $_SESSION['id'];
}

$sql_base .= " ORDER BY i.id DESC LIMIT 10";

echo "<h3>Query executada:</h3>";
echo "<pre>" . htmlspecialchars($sql_base) . "</pre>";

$result = mysqli_query($link, $sql_base);

if ($result) {
    echo "<h3>Resultados (" . mysqli_num_rows($result) . " itens):</h3>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Nome</th><th>Patrimônio</th><th>Local</th><th>Responsável</th><th>Estado</th><th>Status</th></tr>";
    
    while ($row = mysqli_fetch_assoc($result)) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['nome']) . "</td>";
        echo "<td>" . htmlspecialchars($row['patrimonio_novo']) . "</td>";
        echo "<td>" . htmlspecialchars($row['local']) . "</td>";
        echo "<td>" . htmlspecialchars($row['responsavel']) . "</td>";
        echo "<td>" . htmlspecialchars($row['estado']) . "</td>";
        echo "<td>" . htmlspecialchars($row['status_confirmacao']) . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
} else {
    echo "<p style='color:red;'>Erro: " . mysqli_error($link) . "</p>";
}

mysqli_close($link);
?>
