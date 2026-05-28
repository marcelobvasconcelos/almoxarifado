<?php
require_once '../config/db.php';

echo "<h2>Verificação de Colunas do Módulo de Empréstimo</h2>";

// Verificar colunas da tabela itens
echo "<h3>Tabela: itens</h3>";
$sql = "SHOW COLUMNS FROM itens WHERE Field IN ('disponivel_emprestimo', 'historico_emprestimos')";
$result = $pdo->query($sql);
$colunas_itens = $result->fetchAll(PDO::FETCH_ASSOC);

if(count($colunas_itens) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Campo</th><th>Tipo</th><th>Nulo</th><th>Padrão</th></tr>";
    foreach($colunas_itens as $col) {
        echo "<tr>";
        echo "<td>{$col['Field']}</td>";
        echo "<td>{$col['Type']}</td>";
        echo "<td>{$col['Null']}</td>";
        echo "<td>{$col['Default']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'><strong>ERRO:</strong> Colunas 'disponivel_emprestimo' e 'historico_emprestimos' NÃO encontradas na tabela itens!</p>";
    echo "<p>Execute o script SQL: emprestimo/atualizar_bd_emprestimos.sql</p>";
}

// Verificar colunas da tabela emprestimos
echo "<h3>Tabela: emprestimos</h3>";
$sql = "SHOW COLUMNS FROM emprestimos WHERE Field IN ('responsavel_temporario_id', 'data_aprovacao', 'local_uso_id', 'rejeitado_automaticamente', 'prorrogacao_solicitada', 'data_resposta_prorrogacao')";
$result = $pdo->query($sql);
$colunas_emprestimos = $result->fetchAll(PDO::FETCH_ASSOC);

if(count($colunas_emprestimos) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Campo</th><th>Tipo</th><th>Nulo</th><th>Padrão</th></tr>";
    foreach($colunas_emprestimos as $col) {
        echo "<tr>";
        echo "<td>{$col['Field']}</td>";
        echo "<td>{$col['Type']}</td>";
        echo "<td>{$col['Null']}</td>";
        echo "<td>{$col['Default']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'><strong>ERRO:</strong> Colunas do módulo de empréstimo NÃO encontradas na tabela emprestimos!</p>";
    echo "<p>Execute o script SQL: emprestimo/atualizar_bd_emprestimos.sql</p>";
}

echo "<hr>";
echo "<h3>Instruções:</h3>";
echo "<ol>";
echo "<li>Acesse o phpMyAdmin do seu servidor de produção</li>";
echo "<li>Selecione o banco de dados 'inventario'</li>";
echo "<li>Clique na aba 'SQL'</li>";
echo "<li>Cole o conteúdo do arquivo emprestimo/atualizar_bd_emprestimos.sql</li>";
echo "<li>Clique em 'Executar'</li>";
echo "<li>Recarregue esta página para verificar</li>";
echo "</ol>";
?>
