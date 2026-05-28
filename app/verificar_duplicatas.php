<?php
require_once 'config/db.php';
session_start();

if(!isset($_SESSION['permissao']) || $_SESSION['permissao'] != 'Administrador'){
    die("Acesso negado.");
}

echo "<h2>Verificar Notificações Duplicadas</h2>";

// Buscar itens com múltiplas notificações pendentes
$sql = "SELECT item_id, COUNT(*) as total
        FROM notificacoes_movimentacao
        WHERE status_confirmacao = 'Pendente'
        GROUP BY item_id
        HAVING COUNT(*) > 1";

$result = mysqli_query($link, $sql);

if($result && mysqli_num_rows($result) > 0) {
    echo "<p>Encontrados itens com múltiplas notificações pendentes:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Item ID</th><th>Qtd Notificações</th><th>Detalhes</th></tr>";
    
    while($row = mysqli_fetch_assoc($result)) {
        echo "<tr>";
        echo "<td>" . $row['item_id'] . "</td>";
        echo "<td>" . $row['total'] . "</td>";
        
        // Buscar detalhes das notificações
        $sql_det = "SELECT nm.id, nm.movimentacao_id, i.nome, i.patrimonio_novo
                    FROM notificacoes_movimentacao nm
                    LEFT JOIN itens i ON nm.item_id = i.id
                    WHERE nm.item_id = " . $row['item_id'] . " AND nm.status_confirmacao = 'Pendente'";
        $result_det = mysqli_query($link, $sql_det);
        
        echo "<td><ul>";
        while($det = mysqli_fetch_assoc($result_det)) {
            echo "<li>Notif ID: " . $det['id'] . " | Mov ID: " . $det['movimentacao_id'] . " | " . htmlspecialchars($det['nome']) . " (" . htmlspecialchars($det['patrimonio_novo']) . ")</li>";
        }
        echo "</ul></td>";
        echo "</tr>";
    }
    echo "</table>";
    
    if(isset($_GET['limpar'])) {
        // Manter apenas a notificação mais recente para cada item
        $sql_clean = "DELETE nm1 FROM notificacoes_movimentacao nm1
                      INNER JOIN notificacoes_movimentacao nm2 
                      WHERE nm1.item_id = nm2.item_id 
                      AND nm1.id < nm2.id 
                      AND nm1.status_confirmacao = 'Pendente'";
        
        if(mysqli_query($link, $sql_clean)) {
            echo "<p style='color:green;'>✓ Notificações duplicadas removidas!</p>";
        } else {
            echo "<p style='color:red;'>✗ Erro: " . mysqli_error($link) . "</p>";
        }
    } else {
        echo "<p><a href='?limpar=1' style='background:red;color:white;padding:10px 20px;text-decoration:none;border-radius:5px;'>Remover Duplicatas</a></p>";
    }
} else {
    echo "<p>Nenhuma duplicata encontrada.</p>";
}

mysqli_close($link);
?>
