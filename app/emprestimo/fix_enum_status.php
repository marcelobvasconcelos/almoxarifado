<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    die("Acesso negado. Faça login.");
}

if($_SESSION['permissao'] != 'Administrador' && $_SESSION['permissao'] != 'Dev'){
    die("Acesso negado. Apenas administradores podem executar esta correção.");
}

echo "<h2>Corrigindo ENUM de Status</h2>";

try {
    $sql = "ALTER TABLE `emprestimos` 
            MODIFY COLUMN `status` ENUM('Pendente','Aprovado','Em Uso','Devolvido','Atrasado','Cancelado','Aguardando Confirmacao') 
            COLLATE utf8mb4_unicode_ci DEFAULT 'Pendente'";
    
    $pdo->exec($sql);
    
    echo "<p style='color: green;'>✓ ENUM de status atualizado com sucesso!</p>";
    echo "<p>Agora o status 'Aguardando Confirmacao' está disponível.</p>";
    
} catch(PDOException $e) {
    echo "<p style='color: red;'>✗ Erro: " . $e->getMessage() . "</p>";
}
?>
