<?php
// Script de diagnóstico para listar todos os status de notificações existentes no banco
require_once 'config/db.php';

echo "<h1>Diagnóstico de Status de Notificações</h1>";

try {
    $sql = "SELECT status_notificacao, COUNT(*) as quantidade FROM almoxarifado_requisicoes GROUP BY status_notificacao";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Status (Banco de Dados)</th><th>Quantidade</th><th>Length</th><th>Hex Dump</th></tr>";
    
    foreach ($resultados as $row) {
        $status = $row['status_notificacao'];
        $hex = bin2hex($status);
        echo "<tr>";
        echo "<td>'" . htmlspecialchars($status) . "'</td>";
        echo "<td>" . $row['quantidade'] . "</td>";
        echo "<td>" . strlen($status) . "</td>";
        echo "<td>" . $hex . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<br><hr><br>";
    
    // Teste da query de contagem
    echo "<h2>Teste da Query de Contagem</h2>";
    $sql_count = "SELECT COUNT(id) FROM almoxarifado_requisicoes WHERE LOWER(status_notificacao) IN ('pendente', 'aprovada', 'em discussão', 'em discussao', 'em discursão', 'em_discussao')";
    $stmt_count = $pdo->prepare($sql_count);
    $stmt_count->execute();
    $count = $stmt_count->fetchColumn();
    echo "<strong>Contagem retornada pela query 'IN':</strong> " . $count;

} catch (Exception $e) {
    echo "Erro: " . $e->getMessage();
}
?>
