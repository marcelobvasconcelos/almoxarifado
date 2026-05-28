<?php
session_start();
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$emprestimo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$acao = isset($_GET['acao']) ? $_GET['acao'] : '';

$sql = "SELECT e.*, i.responsavel_id, i.nome as item_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        WHERE e.id = ? AND i.responsavel_id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$emprestimo_id, $_SESSION['id']]);
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emprestimo || empty($emprestimo['prorrogacao_solicitada'])){
    header("location: index.php");
    exit;
}

if($acao == 'aprovar'){
    date_default_timezone_set('America/Sao_Paulo');
    $resposta = "\n\n[APROVADO por " . $_SESSION['nome'] . " em " . date('d/m/Y H:i') . "] Nova data de devolução: " . date('d/m/Y', strtotime($emprestimo['prorrogacao_solicitada']));
    $sql_update = "UPDATE emprestimos SET data_devolucao_prevista = ?, prorrogacao_solicitada = NULL, justificativa_prorrogacao = CONCAT(COALESCE(justificativa_prorrogacao, ''), ?), data_resposta_prorrogacao = NOW() WHERE id = ?";
    $stmt_update = $pdo->prepare($sql_update);
    $stmt_update->execute([$emprestimo['prorrogacao_solicitada'], $resposta, $emprestimo_id]);
    
    // Registrar no histórico do item
    $hist_item = "[PRORROGAÇÃO APROVADA em " . date('d/m/Y H:i') . "] Nova devolução: " . date('d/m/Y', strtotime($emprestimo['prorrogacao_solicitada'])) . " | Aprovado por: " . $_SESSION['nome'];
    $col_check = $pdo->query("SHOW COLUMNS FROM itens LIKE 'historico_emprestimos'")->fetchAll(PDO::FETCH_ASSOC);
    if(count($col_check) > 0){
        $sql_hist = "UPDATE itens SET historico_emprestimos = CONCAT(COALESCE(historico_emprestimos, ''), '\n\n', ?) WHERE id = ?";
        $stmt_hist = $pdo->prepare($sql_hist);
        $stmt_hist->execute([$hist_item, $emprestimo['item_id']]);
    }
    
    header("location: minhas_solicitacoes.php?msg=prorrogacao_aprovada");
} elseif($acao == 'rejeitar'){
    header("location: rejeitar_prorrogacao.php?id=" . $emprestimo_id);
}
exit;
?>
