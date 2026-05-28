<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$emprestimo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Buscar empréstimo e verificar se o usuário é o solicitante
$sql = "SELECT e.*, i.id as item_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ? AND e.solicitante_id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$emprestimo_id, $_SESSION['id']]);
$emp = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emp){
    header("location: meus_emprestimos.php");
    exit;
}

// Só permitir cancelar se ainda não estiver em estado final
if(in_array($emp['status'], ['Devolvido','Cancelado','Rejeitado'])){
    header("location: meus_emprestimos.php?msg=nao_permitido");
    exit;
}

// Proceder com cancelamento
date_default_timezone_set('America/Sao_Paulo');
$obs = "\n\n[CANCELADO em " . date('d/m/Y H:i') . " por " . $_SESSION['nome'] . "]";

$sql_up = "UPDATE emprestimos SET status = 'Cancelado', observacao = CONCAT(COALESCE(observacao, ''), ?) WHERE id = ?";
$stmt_up = $pdo->prepare($sql_up);

if($stmt_up->execute([$obs, $emprestimo_id])){
    header("location: meus_emprestimos.php?msg=cancelado");
    exit;
} else {
    header("location: meus_emprestimos.php?msg=erro");
    exit;
}

?>
