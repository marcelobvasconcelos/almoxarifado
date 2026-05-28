<?php
require_once 'config/db.php';
session_start();

if(!isset($_SESSION['permissao']) || ($_SESSION['permissao'] != 'Administrador' && $_SESSION['permissao_original'] != 'Dev')){
    die("Acesso negado.");
}

echo "<h2>Sincronizar Status de Itens e Notificações</h2>";
echo "<p><strong>Regra:</strong> O status do item é a fonte da verdade. Notificações serão atualizadas para corresponder.</p>";

$sql = "SELECT i.id, i.nome, i.status_confirmacao as item_status, nm.id as notif_id, nm.status_confirmacao as notif_status
        FROM itens i
        JOIN notificacoes_movimentacao nm ON i.id = nm.item_id
        WHERE i.status_confirmacao != nm.status_confirmacao";

$result = mysqli_query($link, $sql);

if($result && mysqli_num_rows($result) > 0) {
    echo "<p>Encontrados " . mysqli_num_rows($result) . " registros inconsistentes:</p>";
    echo "<table border='1' style='border-collapse: collapse;'>";
    echo "<tr><th>Item ID</th><th>Nome</th><th>Status Item</th><th>Notif ID</th><th>Status Notif</th><th>Ação</th></tr>";
    
    while($row = mysqli_fetch_assoc($result)) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['nome']) . "</td>";
        echo "<td><strong>" . $row['item_status'] . "</strong></td>";
        echo "<td>" . $row['notif_id'] . "</td>";
        echo "<td>" . $row['notif_status'] . "</td>";
        echo "<td>Atualizar notif para <strong>" . $row['item_status'] . "</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
    
    if(isset($_GET['corrigir'])) {
        $sql_update = "UPDATE notificacoes_movimentacao nm
                       JOIN itens i ON nm.item_id = i.id
                       SET nm.status_confirmacao = i.status_confirmacao
                       WHERE nm.status_confirmacao != i.status_confirmacao";
        
        if(mysqli_query($link, $sql_update)) {
            $affected = mysqli_affected_rows($link);
            echo "<p style='color:green;'>✓ $affected notificações sincronizadas com sucesso!</p>";
            echo "<p><a href='sincronizar_status.php'>Verificar novamente</a></p>";
        } else {
            echo "<p style='color:red;'>✗ Erro: " . mysqli_error($link) . "</p>";
        }
    } else {
        echo "<p><a href='?corrigir=1' style='background:blue;color:white;padding:10px 20px;text-decoration:none;border-radius:5px;'>Sincronizar Agora</a></p>";
    }
} else {
    echo "<p style='color:green;'>✓ Nenhuma inconsistência encontrada. Todos os status estão sincronizados.</p>";
}

mysqli_close($link);
?>
