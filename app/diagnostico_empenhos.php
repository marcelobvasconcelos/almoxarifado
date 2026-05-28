<?php
require_once 'config/db.php';

echo "<h2>Diagnóstico de Histórico de Empenhos</h2>";

// 1. Check if table exists
try {
    $check = $pdo->query("SHOW TABLES LIKE 'empenhos_saldo_historico'");
    if($check->rowCount() > 0) {
        echo "<p style='color:green'>[OK] Tabela 'empenhos_saldo_historico' existe.</p>";
    } else {
        echo "<p style='color:red'>[ERRO] Tabela 'empenhos_saldo_historico' NÃO existe.</p>";
        exit;
    }
} catch (PDOException $e) {
    echo "Erro ao verificar tabela: " . $e->getMessage();
    exit;
}

// 2. Count total rows
$count = $pdo->query("SELECT COUNT(*) FROM empenhos_saldo_historico")->fetchColumn();
echo "<p>Total de registros na tabela: <strong>$count</strong></p>";

if ($count > 0) {
    // 3. Compare JOINs
    $sql_inner = "SELECT COUNT(*) FROM empenhos_saldo_historico h JOIN usuarios u ON h.usuario_id = u.id";
    $count_inner = $pdo->query($sql_inner)->fetchColumn();
    
    echo "<p>Registros com INNER JOIN (usuário existe): <strong>$count_inner</strong></p>";
    
    if ($count != $count_inner) {
        echo "<p style='color:orange'>[ALERTA] Diferença encontrada! " . ($count - $count_inner) . " registros estão sem usuário válido.</p>";
    }

    // 4. Show sample data
    echo "<h3>Amostra de Dados (Top 5)</h3>";
    $stmt = $pdo->query("SELECT * FROM empenhos_saldo_historico ORDER BY id DESC LIMIT 5");
    echo "<table border='1' cellpadding='5'><tr><th>ID</th><th>Empenho</th><th>Valor Alteração</th><th>Tipo</th><th>Usuario ID</th><th>Data</th></tr>";
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>{$row['id']}</td>";
        echo "<td>{$row['empenho_numero']}</td>";
        echo "<td>{$row['valor_alteracao']}</td>";
        echo "<td>{$row['tipo_alteracao']}</td>";
        echo "<td>{$row['usuario_id']}</td>";
        echo "<td>{$row['data_alteracao']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color:red'>A tabela está vazia. Nenhuma alteração de saldo foi registrada ainda.</p>";
}
?>
