<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Debug Dashboard</h2>";

try {
    require_once '../config/db.php';
    echo "<p style='color: green;'>✓ Conexão com banco OK</p>";
    
    // Testar query de pendentes
    echo "<h3>1. Testando Solicitações Pendentes</h3>";
    $sql = "SELECT COUNT(*) as total FROM emprestimos WHERE status = 'Pendente'";
    $stmt = $pdo->query($sql);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "<p>Total pendentes: " . $result['total'] . "</p>";
    
    // Testar query de aprovados/uso (inclui Aguardando Confirmacao)
    echo "<h3>2. Testando Empréstimos Em Uso / Aguardando Confirmação</h3>";
    $sql = "SELECT COUNT(*) as total FROM emprestimos WHERE status IN ('Aprovado','Em Uso','Aguardando Confirmacao') AND (data_devolucao_real IS NULL OR data_devolucao_real = '0000-00-00')";
    $stmt = $pdo->query($sql);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "<p>Total em uso (inclui aguardando confirmação): " . $result['total'] . "</p>";
    
    // Testar query de atrasados (inclui Aguardando Confirmacao)
    echo "<h3>3. Testando Empréstimos Atrasados</h3>";
    $sql = "SELECT COUNT(*) as total FROM emprestimos WHERE status IN ('Aprovado','Em Uso','Aguardando Confirmacao') AND data_devolucao_prevista < CURDATE() AND (data_devolucao_real IS NULL OR data_devolucao_real = '0000-00-00')";
    $stmt = $pdo->query($sql);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "<p>Total atrasados: " . $result['total'] . "</p>";

    // Testar query de aguardando confirmacao especificamente
    echo "<h3>3.b Testando Empréstimos Aguardando Confirmação</h3>";
    $sql = "SELECT COUNT(*) as total FROM emprestimos WHERE status = 'Aguardando Confirmacao'";
    $stmt = $pdo->query($sql);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "<p>Total aguardando confirmação: " . $result['total'] . "</p>";
    
    // Testar query de devolvidos
    echo "<h3>4. Testando Empréstimos Devolvidos</h3>";
    $sql = "SELECT COUNT(*) as total FROM emprestimos WHERE status = 'Devolvido'";
    $stmt = $pdo->query($sql);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "<p>Total devolvidos: " . $result['total'] . "</p>";
    
    // Testar query de prorrogações
    echo "<h3>5. Testando Prorrogações Pendentes</h3>";
    $sql = "SELECT COUNT(*) as total FROM emprestimos WHERE prorrogacao_solicitada IS NOT NULL";
    $stmt = $pdo->query($sql);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "<p>Total prorrogações: " . $result['total'] . "</p>";
    
    // Verificar colunas
    echo "<h3>6. Verificando Colunas</h3>";
    $sql = "SHOW COLUMNS FROM emprestimos";
    $stmt = $pdo->query($sql);
    $colunas = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $colunas_necessarias = ['prorrogacao_solicitada', 'data_resposta_prorrogacao', 'responsavel_temporario_id', 'data_aprovacao', 'local_uso_id', 'rejeitado_automaticamente'];
    
    foreach($colunas_necessarias as $col) {
        if(in_array($col, $colunas)) {
            echo "<p style='color: green;'>✓ Coluna '$col' existe</p>";
        } else {
            echo "<p style='color: red;'>✗ Coluna '$col' NÃO existe</p>";
        }
    }
    
    echo "<h3>7. Teste Completo (resumo)</h3>";
    echo "<p style='color: green;'>✓ Consultas executadas. Verifique os números acima para confirmar comportamento esperado.</p>";
    echo "<p><a href='dashboard.php'>Ir para Dashboard</a></p>";
    
} catch(Exception $e) {
    echo "<p style='color: red;'><strong>ERRO:</strong> " . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
?>
