<?php
require_once 'config/db.php';
session_start();

if(!isset($_SESSION['permissao']) || $_SESSION['permissao'] != 'Administrador'){
    die("Acesso negado.");
}

echo "<h2>Criar Notificações Faltantes</h2>";

// Buscar itens pendentes sem notificação
$sql = "SELECT i.id, i.nome, i.patrimonio_novo, i.local_id, i.responsavel_id, u.nome as responsavel_nome
        FROM itens i
        LEFT JOIN notificacoes_movimentacao nm ON i.id = nm.item_id
        LEFT JOIN usuarios u ON i.responsavel_id = u.id
        WHERE i.status_confirmacao = 'Pendente'
        AND nm.id IS NULL";

$result = mysqli_query($link, $sql);

if($result && mysqli_num_rows($result) > 0) {
    echo "<p>Encontrados " . mysqli_num_rows($result) . " itens pendentes sem notificação:</p>";
    echo "<table border='1' style='border-collapse: collapse;'>";
    echo "<tr><th>Item ID</th><th>Nome</th><th>Patrimônio</th><th>Responsável</th></tr>";
    
    $itens_sem_notif = [];
    while($row = mysqli_fetch_assoc($result)) {
        $itens_sem_notif[] = $row;
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['nome']) . "</td>";
        echo "<td>" . htmlspecialchars($row['patrimonio_novo']) . "</td>";
        echo "<td>" . htmlspecialchars($row['responsavel_nome']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    if(isset($_GET['criar'])) {
        mysqli_begin_transaction($link);
        try {
            foreach($itens_sem_notif as $item) {
                // Criar movimentação
                $sql_mov = "INSERT INTO movimentacoes (item_id, local_origem_id, local_destino_id, usuario_id, usuario_destino_id) 
                            VALUES (?, ?, ?, ?, ?)";
                $stmt_mov = mysqli_prepare($link, $sql_mov);
                mysqli_stmt_bind_param($stmt_mov, "iiiii", 
                    $item['id'], $item['local_id'], $item['local_id'], $_SESSION['id'], $item['responsavel_id']);
                mysqli_stmt_execute($stmt_mov);
                $mov_id = mysqli_insert_id($link);
                mysqli_stmt_close($stmt_mov);
                
                // Criar notificação
                $sql_not = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) 
                            VALUES (?, ?, ?, 'Pendente')";
                $stmt_not = mysqli_prepare($link, $sql_not);
                mysqli_stmt_bind_param($stmt_not, "iii", $mov_id, $item['id'], $item['responsavel_id']);
                mysqli_stmt_execute($stmt_not);
                mysqli_stmt_close($stmt_not);
            }
            mysqli_commit($link);
            echo "<p style='color:green;'>✓ Notificações criadas com sucesso!</p>";
        } catch (Exception $e) {
            mysqli_rollback($link);
            echo "<p style='color:red;'>✗ Erro: " . $e->getMessage() . "</p>";
        }
    } else {
        echo "<p><a href='?criar=1' style='background:green;color:white;padding:10px 20px;text-decoration:none;border-radius:5px;'>Criar Notificações</a></p>";
    }
} else {
    echo "<p>Todos os itens pendentes têm notificações.</p>";
}

mysqli_close($link);
?>
