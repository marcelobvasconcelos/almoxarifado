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
try {
    $pdo->beginTransaction();

    $sql_up = "UPDATE emprestimos SET status = 'Cancelado' WHERE id = ?";
    $stmt_up = $pdo->prepare($sql_up);
    $stmt_up->execute([$emprestimo_id]);

    // Verificar se existem outros emprestimos ativos para o item (Aprovado/Em Uso)
    $sql_active = "SELECT COUNT(*) FROM emprestimos WHERE item_id = ? AND status IN ('Aprovado','Em Uso')";
    $stmt_active = $pdo->prepare($sql_active);
    $stmt_active->execute([$emp['item_id']]);
    $count_active = (int)$stmt_active->fetchColumn();

    // Se não houver empréstimos ativos, marcar item como disponível para empréstimo
    if($count_active === 0){
        $sql_item = "UPDATE itens SET disponivel_emprestimo = 1 WHERE id = ?";
        $stmt_item = $pdo->prepare($sql_item);
        $stmt_item->execute([$emp['item_id']]);
    }

    $pdo->commit();
    header("location: meus_emprestimos.php?msg=cancelado");
    exit;
} catch (Exception $e){
    $pdo->rollBack();
    header("location: meus_emprestimos.php?msg=erro");
    exit;
}

?>
