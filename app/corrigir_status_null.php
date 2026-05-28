<?php
require_once 'config/db.php';

echo "<h2>Corrigir Status NULL/Vazio</h2>";

// 1. Identificar itens com status NULL ou vazio
$sql_check = "SELECT COUNT(*) as total FROM itens WHERE (status_confirmacao IS NULL OR status_confirmacao = '') AND estado != 'Excluido'";
$stmt_check = $pdo->query($sql_check);
$total_anomalias = $stmt_check->fetchColumn();

echo "<p><strong>Itens com status NULL/vazio encontrados:</strong> $total_anomalias</p>";

if ($total_anomalias == 0) {
    echo "<p style='color:green;'>Nenhuma anomalia encontrada! Sistema OK.</p>";
    exit;
}

// 2. Mostrar alguns exemplos
$sql_exemplos = "SELECT id, nome, patrimonio_novo, responsavel_id, status_confirmacao FROM itens WHERE (status_confirmacao IS NULL OR status_confirmacao = '') AND estado != 'Excluido' LIMIT 10";
$stmt_exemplos = $pdo->query($sql_exemplos);
$exemplos = $stmt_exemplos->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Exemplos de itens com anomalia:</h3>";
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>ID</th><th>Nome</th><th>Patrimonio</th><th>Responsavel ID</th><th>Status Atual</th></tr>";
foreach ($exemplos as $item) {
    $status_display = empty($item['status_confirmacao']) ? 'NULL/Vazio' : $item['status_confirmacao'];
    echo "<tr><td>{$item['id']}</td><td>{$item['nome']}</td><td>{$item['patrimonio_novo']}</td><td>{$item['responsavel_id']}</td><td>$status_display</td></tr>";
}
echo "</table>";

// 3. Botao para executar correcao
if (!isset($_POST['executar'])) {
    echo "<form method='POST'>";
    echo "<p><strong>Acao:</strong> Atualizar todos os itens com status NULL/vazio para 'Confirmado' (assumindo que sao itens antigos ja aceitos)</p>";
    echo "<button type='submit' name='executar' value='1' style='padding:10px 20px; background:#28a745; color:white; border:none; cursor:pointer;'>Executar Correcao</button>";
    echo "</form>";
} else {
    // 4. Executar correcao
    try {
        $pdo->beginTransaction();
        
        $sql_update = "UPDATE itens SET status_confirmacao = 'Confirmado' WHERE (status_confirmacao IS NULL OR status_confirmacao = '') AND estado != 'Excluido'";
        $stmt_update = $pdo->prepare($sql_update);
        $stmt_update->execute();
        $affected = $stmt_update->rowCount();
        
        $pdo->commit();
        
        echo "<p style='color:green; font-weight:bold;'>SUCESSO! $affected itens foram atualizados para status 'Confirmado'.</p>";
        echo "<p><a href='diagnostico_notificacoes.php'>Ver diagnostico atualizado</a></p>";
        
    } catch (Exception $e) {
        $pdo->rollBack();
        echo "<p style='color:red;'>ERRO: " . $e->getMessage() . "</p>";
    }
}
?>
