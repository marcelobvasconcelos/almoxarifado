<?php
session_start();
require_once 'config/db.php';

// Apenas administradores
if(!isset($_SESSION['permissao']) || $_SESSION['permissao'] != 'Administrador'){
    die("Acesso negado.");
}

echo "<h2>Correção: Itens sem Local</h2>";

// Contar itens sem local
$sql_count = "SELECT COUNT(*) as total FROM itens WHERE (local_id IS NULL OR local_id = 0 OR local_id NOT IN (SELECT id FROM locais)) AND estado != 'Excluido'";
$result = mysqli_query($link, $sql_count);
$row = mysqli_fetch_assoc($result);
$total = $row['total'];

echo "<p>Encontrados <strong>$total</strong> itens sem local válido.</p>";

if($total > 0) {
    if(isset($_GET['acao']) && $_GET['acao'] == 'criar_local') {
        // Criar local "Sem Local Definido"
        $sql_check = "SELECT id FROM locais WHERE nome = 'Sem Local Definido'";
        $result_check = mysqli_query($link, $sql_check);
        
        if(mysqli_num_rows($result_check) > 0) {
            $local_padrao = mysqli_fetch_assoc($result_check);
            $local_id = $local_padrao['id'];
            echo "<p style='color: orange;'>Local 'Sem Local Definido' já existe (ID: $local_id).</p>";
        } else {
            $sql_insert = "INSERT INTO locais (nome, status) VALUES ('Sem Local Definido', 'aprovado')";
            if(mysqli_query($link, $sql_insert)) {
                $local_id = mysqli_insert_id($link);
                echo "<p style='color: green;'>✓ Local 'Sem Local Definido' criado (ID: $local_id).</p>";
            } else {
                die("<p style='color: red;'>✗ Erro ao criar local: " . mysqli_error($link) . "</p>");
            }
        }
        
        // Atualizar itens sem local
        $sql_update = "UPDATE itens SET local_id = ? WHERE (local_id IS NULL OR local_id = 0 OR local_id NOT IN (SELECT id FROM locais)) AND estado != 'Excluido'";
        $stmt = mysqli_prepare($link, $sql_update);
        mysqli_stmt_bind_param($stmt, "i", $local_id);
        
        if(mysqli_stmt_execute($stmt)) {
            $affected = mysqli_stmt_affected_rows($stmt);
            echo "<p style='color: green; font-weight: bold;'>✓ $affected itens foram atualizados com sucesso!</p>";
            echo "<p><a href='itens.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Ver Itens</a></p>";
        } else {
            echo "<p style='color: red;'>✗ Erro ao atualizar itens: " . mysqli_error($link) . "</p>";
        }
        mysqli_stmt_close($stmt);
        
    } else {
        echo "<p><strong>Solução:</strong> Criar um local padrão 'Sem Local Definido' e atribuir aos itens órfãos.</p>";
        echo "<p><a href='?acao=criar_local' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Criar Local e Corrigir Itens</a></p>";
        
        // Mostrar alguns itens afetados
        echo "<h3>Itens Afetados (primeiros 10):</h3>";
        $sql_preview = "SELECT id, nome, patrimonio_novo FROM itens WHERE (local_id IS NULL OR local_id = 0 OR local_id NOT IN (SELECT id FROM locais)) AND estado != 'Excluido' LIMIT 10";
        $result_preview = mysqli_query($link, $sql_preview);
        echo "<ul>";
        while($item = mysqli_fetch_assoc($result_preview)) {
            echo "<li>ID: {$item['id']} - {$item['nome']} (Patrimônio: {$item['patrimonio_novo']})</li>";
        }
        echo "</ul>";
    }
} else {
    echo "<p style='color: green;'>✓ Todos os itens possuem local válido!</p>";
    echo "<p><a href='itens.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Ver Itens</a></p>";
}

mysqli_close($link);
?>
