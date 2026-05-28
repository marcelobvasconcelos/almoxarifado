<?php
require_once 'config/db.php';
session_start();

if(!isset($_SESSION['permissao']) || $_SESSION['permissao'] != 'Administrador'){
    die("Acesso negado.");
}

echo "<h2>Corrigir Sincronização de Status</h2>";

try {
    // 1. Sincronizar notificações com itens
    echo "<h3>1. Sincronizando notificações com status dos itens...</h3>";
    $sql_sync = "UPDATE notificacoes_movimentacao nm 
                 JOIN itens i ON nm.item_id = i.id 
                 SET nm.status_confirmacao = i.status_confirmacao 
                 WHERE nm.status_confirmacao != i.status_confirmacao";
    $stmt = $pdo->exec($sql_sync);
    echo "<p style='color:green;'>✓ $stmt notificações sincronizadas</p>";
    
    // 2. Verificar itens pendentes sem notificação
    echo "<h3>2. Verificando itens pendentes...</h3>";
    $sql_check = "SELECT i.id, i.nome, i.status_confirmacao, i.responsavel_id
                  FROM itens i
                  WHERE i.status_confirmacao = 'Pendente' 
                  AND i.estado != 'Excluido'";
    $stmt = $pdo->query($sql_check);
    $pendentes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<p>Total de itens pendentes: " . count($pendentes) . "</p>";
    
    if(count($pendentes) > 0) {
        echo "<table border='1' style='border-collapse:collapse;'>";
        echo "<tr><th>ID</th><th>Nome</th><th>Status</th><th>Responsável ID</th><th>Tem Notificação?</th></tr>";
        
        foreach($pendentes as $item) {
            $sql_notif = "SELECT COUNT(*) FROM notificacoes_movimentacao WHERE item_id = ?";
            $stmt_notif = $pdo->prepare($sql_notif);
            $stmt_notif->execute([$item['id']]);
            $tem_notif = $stmt_notif->fetchColumn() > 0 ? 'Sim' : 'Não';
            
            echo "<tr>";
            echo "<td>{$item['id']}</td>";
            echo "<td>" . htmlspecialchars($item['nome']) . "</td>";
            echo "<td>{$item['status_confirmacao']}</td>";
            echo "<td>{$item['responsavel_id']}</td>";
            echo "<td>$tem_notif</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    // 3. Contar por status
    echo "<h3>3. Contagem por Status</h3>";
    $sql_count = "SELECT status_confirmacao, COUNT(*) as total 
                  FROM itens 
                  WHERE estado != 'Excluido' 
                  GROUP BY status_confirmacao";
    $stmt = $pdo->query($sql_count);
    $counts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1' style='border-collapse:collapse;'>";
    echo "<tr><th>Status</th><th>Total</th></tr>";
    foreach($counts as $count) {
        $status = empty($count['status_confirmacao']) ? '(vazio)' : $count['status_confirmacao'];
        echo "<tr><td>$status</td><td>{$count['total']}</td></tr>";
    }
    echo "</table>";
    
    echo "<p style='color:green;margin-top:20px;'><strong>✓ Sincronização concluída!</strong></p>";
    echo "<p><a href='dashboard.php'>Voltar ao Dashboard</a> | <a href='notificacoes_admin.php'>Gerenciar Notificações</a></p>";
    
} catch(Exception $e) {
    echo "<p style='color:red;'>Erro: " . $e->getMessage() . "</p>";
}
?>
