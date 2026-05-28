<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../config/db.php';

$emprestimo_id = 13;

echo "<h3>Debug Aprovação - ID: $emprestimo_id</h3>";

try {
    // Buscar dados do empréstimo
    $sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, i.responsavel_id,
            s.nome as solicitante_nome, l.nome as local_uso_nome
            FROM emprestimos e
            JOIN itens i ON e.item_id = i.id
            JOIN usuarios s ON e.solicitante_id = s.id
            LEFT JOIN locais l ON e.local_uso_id = l.id
            WHERE e.id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$emprestimo_id]);
    $emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if(!$emprestimo) {
        die("Empréstimo não encontrado!");
    }
    
    echo "<pre>";
    print_r($emprestimo);
    echo "</pre>";
    
    echo "<hr>";
    echo "<h4>Verificando campos novos:</h4>";
    echo "uso_externo: " . (isset($emprestimo['uso_externo']) ? $emprestimo['uso_externo'] : 'NÃO EXISTE') . "<br>";
    echo "local_uso_externo: " . (isset($emprestimo['local_uso_externo']) ? $emprestimo['local_uso_externo'] : 'NÃO EXISTE') . "<br>";
    echo "finalidade_uso_externo: " . (isset($emprestimo['finalidade_uso_externo']) ? $emprestimo['finalidade_uso_externo'] : 'NÃO EXISTE') . "<br>";
    echo "termo_aceito_tipo: " . (isset($emprestimo['termo_aceito_tipo']) ? $emprestimo['termo_aceito_tipo'] : 'NÃO EXISTE') . "<br>";
    echo "termo_aceito_data: " . (isset($emprestimo['termo_aceito_data']) ? $emprestimo['termo_aceito_data'] : 'NÃO EXISTE') . "<br>";
    
} catch(Exception $e) {
    echo "ERRO: " . $e->getMessage();
    echo "<br>Stack trace:<br>";
    echo nl2br($e->getTraceAsString());
}
?>
