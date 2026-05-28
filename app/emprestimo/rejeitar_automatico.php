<?php
require_once '../config/db.php';

date_default_timezone_set('America/Sao_Paulo');

// Buscar solicitações pendentes que passaram da data prevista
$sql_buscar = "SELECT e.id, e.item_id, i.nome as item_nome 
               FROM emprestimos e 
               JOIN itens i ON e.item_id = i.id
               WHERE e.status = 'Pendente' 
               AND DATE(e.data_devolucao_prevista) < CURDATE()";
$stmt_buscar = $pdo->prepare($sql_buscar);
$stmt_buscar->execute();
$emprestimos = $stmt_buscar->fetchAll(PDO::FETCH_ASSOC);

$count = 0;
foreach($emprestimos as $emp){
    $obs = "\n\n[REJEITADO AUTOMATICAMENTE em " . date('d/m/Y H:i') . "] Motivo: Solicitação não respondida pelo responsável no prazo";
    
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
        $count++;
    }

echo "Solicitações ignoradas rejeitadas automaticamente: " . $count;
