<?php
require_once '../config/db.php';

date_default_timezone_set('America/Sao_Paulo');

// Buscar solicitações pendentes que já passaram da data prevista
$sql_buscar = "SELECT e.id, e.item_id, i.nome as item_nome, e.data_devolucao_prevista
               FROM emprestimos e 
               JOIN itens i ON e.item_id = i.id
               WHERE e.status = 'Pendente' 
               AND DATE(e.data_devolucao_prevista) < CURDATE()";
$stmt_buscar = $pdo->prepare($sql_buscar);
$stmt_buscar->execute();
$emprestimos = $stmt_buscar->fetchAll(PDO::FETCH_ASSOC);

echo "<h2>Corrigindo Solicitações Atrasadas/Ignoradas</h2>";
echo "<p>Total encontrado: " . count($emprestimos) . "</p>";

if(count($emprestimos) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Item</th><th>Data Prevista</th><th>Status</th></tr>";
    
    $count = 0;
    foreach($emprestimos as $emp){
        $obs = "\n\n[REJEITADO AUTOMATICAMENTE em " . date('d/m/Y H:i') . "] Motivo: Solicitação não respondida pelo responsável no prazo (Data prevista: " . date('d/m/Y', strtotime($emp['data_devolucao_prevista'])) . ")";
        
        $sql_update = "UPDATE emprestimos 
                       SET status = 'Rejeitado', 
                           observacao = CONCAT(COALESCE(observacao, ''), ?)
                       WHERE id = ?";
        $stmt_update = $pdo->prepare($sql_update);
        
        if($stmt_update->execute([$obs, $emp['id']])){
            // Registrar no histórico do item
            $hist = "[REJEITADO AUTOMATICAMENTE em " . date('d/m/Y H:i') . "] Item: " . $emp['item_nome'] . " - Solicitação ignorada pelo responsável";
            $col_check = $pdo->query("SHOW COLUMNS FROM itens LIKE 'historico_emprestimos'")->fetchAll(PDO::FETCH_ASSOC);
            if(count($col_check) > 0){
                $sql_hist = "UPDATE itens SET historico_emprestimos = CONCAT(COALESCE(historico_emprestimos, ''), '\n\n', ?) WHERE id = ?";
                $stmt_hist = $pdo->prepare($sql_hist);
                $stmt_hist->execute([$hist, $emp['item_id']]);
            }
            
            echo "<tr>";
            echo "<td>" . $emp['id'] . "</td>";
            echo "<td>" . htmlspecialchars($emp['item_nome']) . "</td>";
            echo "<td>" . date('d/m/Y', strtotime($emp['data_devolucao_prevista'])) . "</td>";
            echo "<td style='color: green;'>✓ Rejeitado</td>";
            echo "</tr>";
            
            $count++;
        }
    }
    
    echo "</table>";
    echo "<p><strong>Total corrigido: $count</strong></p>";
} else {
    echo "<p>Nenhuma solicitação atrasada encontrada.</p>";
}

echo "<br><a href='minhas_solicitacoes.php'>← Voltar para Meus Itens</a>";
?>
