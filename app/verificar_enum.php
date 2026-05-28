<?php
require_once 'config/db.php';

try {
    // Verificar estrutura da tabela itens
    $sql = "SHOW COLUMNS FROM itens WHERE Field = 'status_confirmacao'";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "<h3>Estrutura do campo status_confirmacao na tabela itens:</h3>";
    echo "<pre>";
    print_r($result);
    echo "</pre>";
    
    // Verificar valores únicos existentes
    $sql2 = "SELECT DISTINCT status_confirmacao FROM itens WHERE status_confirmacao IS NOT NULL ORDER BY status_confirmacao";
    $stmt2 = $pdo->prepare($sql2);
    $stmt2->execute();
    $valores = $stmt2->fetchAll(PDO::FETCH_COLUMN);
    
    echo "<h3>Valores únicos encontrados no banco:</h3>";
    echo "<pre>";
    foreach($valores as $valor) {
        echo "'" . $valor . "'\n";
    }
    echo "</pre>";
    
} catch(Exception $e) {
    echo "Erro: " . $e->getMessage();
}
?>