<?php
require_once 'config/db.php';
session_start();

// Apenas administradores podem executar este script
if(!isset($_SESSION['permissao']) || $_SESSION['permissao'] != 'Administrador'){
    die("Acesso negado. Apenas administradores podem executar este script.");
}

echo "<h2>Limpeza de Itens sem Local</h2>";

// Verificar quantos itens serão deletados
$sql_count = "SELECT COUNT(*) as total FROM itens WHERE local_id IS NULL OR local_id = 0";
$result = mysqli_query($link, $sql_count);
$row = mysqli_fetch_assoc($result);
$total = $row['total'];

echo "<p>Encontrados <strong>$total</strong> itens sem local.</p>";

if($total > 0) {
    if(isset($_GET['confirmar']) && $_GET['confirmar'] == 'sim') {
        // Deletar os itens
        $sql_delete = "DELETE FROM itens WHERE local_id IS NULL OR local_id = 0";
        if(mysqli_query($link, $sql_delete)) {
            echo "<div style='color: green; font-weight: bold;'>✓ $total itens foram deletados com sucesso!</div>";
        } else {
            echo "<div style='color: red; font-weight: bold;'>✗ Erro ao deletar itens: " . mysqli_error($link) . "</div>";
        }
    } else {
        echo "<p><a href='?confirmar=sim' style='background: red; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Confirmar Exclusão</a></p>";
        echo "<p style='color: red;'><strong>ATENÇÃO:</strong> Esta ação não pode ser desfeita!</p>";
    }
} else {
    echo "<p>Nenhum item para deletar.</p>";
}

mysqli_close($link);
?>
