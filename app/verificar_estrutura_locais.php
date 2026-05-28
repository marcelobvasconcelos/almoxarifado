<?php
session_start();
require_once 'config/db.php';

if(!isset($_SESSION['permissao']) || $_SESSION['permissao'] != 'Administrador'){
    die("Acesso negado.");
}

echo "<h2>Verificação da Estrutura da Tabela 'locais'</h2>";

// Verificar colunas da tabela
$sql = "SHOW COLUMNS FROM locais";
$result = mysqli_query($link, $sql);

echo "<h3>Colunas existentes:</h3>";
echo "<ul>";
while($row = mysqli_fetch_assoc($result)){
    echo "<li><strong>{$row['Field']}</strong> - {$row['Type']} - {$row['Null']} - {$row['Key']}</li>";
}
echo "</ul>";

// Verificar se coluna status existe
$sql_check = "SHOW COLUMNS FROM locais LIKE 'status'";
$result_check = mysqli_query($link, $sql_check);

if(mysqli_num_rows($result_check) == 0){
    echo "<div style='background: #fff3cd; padding: 15px; border-left: 4px solid #ffc107; margin: 20px 0;'>";
    echo "<h3>⚠️ Coluna 'status' não existe!</h3>";
    echo "<p>A tabela 'locais' não possui a coluna 'status'. Isso pode causar erros.</p>";
    
    if(isset($_GET['adicionar_status']) && $_GET['adicionar_status'] == 'sim'){
        $sql_alter = "ALTER TABLE locais ADD COLUMN status ENUM('aprovado', 'pendente', 'rejeitado') DEFAULT 'aprovado' AFTER nome";
        if(mysqli_query($link, $sql_alter)){
            echo "<p style='color: green; font-weight: bold;'>✓ Coluna 'status' adicionada com sucesso!</p>";
            echo "<p><a href='locais.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Ir para Locais</a></p>";
        } else {
            echo "<p style='color: red;'>✗ Erro ao adicionar coluna: " . mysqli_error($link) . "</p>";
        }
    } else {
        echo "<p><strong>SQL para corrigir:</strong></p>";
        echo "<pre>ALTER TABLE locais ADD COLUMN status ENUM('aprovado', 'pendente', 'rejeitado') DEFAULT 'aprovado' AFTER nome;</pre>";
        echo "<p><a href='?adicionar_status=sim' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Adicionar Coluna 'status'</a></p>";
    }
    echo "</div>";
} else {
    echo "<p style='color: green; font-weight: bold;'>✓ Coluna 'status' existe!</p>";
}

// Verificar se coluna solicitado_por existe
$sql_check2 = "SHOW COLUMNS FROM locais LIKE 'solicitado_por'";
$result_check2 = mysqli_query($link, $sql_check2);

if(mysqli_num_rows($result_check2) == 0){
    echo "<div style='background: #fff3cd; padding: 15px; border-left: 4px solid #ffc107; margin: 20px 0;'>";
    echo "<h3>⚠️ Coluna 'solicitado_por' não existe!</h3>";
    
    if(isset($_GET['adicionar_solicitado']) && $_GET['adicionar_solicitado'] == 'sim'){
        $sql_alter2 = "ALTER TABLE locais ADD COLUMN solicitado_por INT NULL AFTER status";
        if(mysqli_query($link, $sql_alter2)){
            echo "<p style='color: green; font-weight: bold;'>✓ Coluna 'solicitado_por' adicionada com sucesso!</p>";
        } else {
            echo "<p style='color: red;'>✗ Erro ao adicionar coluna: " . mysqli_error($link) . "</p>";
        }
    } else {
        echo "<p><strong>SQL para corrigir:</strong></p>";
        echo "<pre>ALTER TABLE locais ADD COLUMN solicitado_por INT NULL AFTER status;</pre>";
        echo "<p><a href='?adicionar_solicitado=sim' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Adicionar Coluna 'solicitado_por'</a></p>";
    }
    echo "</div>";
} else {
    echo "<p style='color: green; font-weight: bold;'>✓ Coluna 'solicitado_por' existe!</p>";
}

mysqli_close($link);
?>
