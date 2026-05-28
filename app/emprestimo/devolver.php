<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$emprestimo_id = isset($_GET['emp_id']) ? (int)$_GET['emp_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);

$sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo 
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        WHERE e.id = ? AND e.solicitante_id = ? AND e.status IN ('Aprovado', 'Em Uso')";
$stmt = $pdo->prepare($sql);
$stmt->execute([$emprestimo_id, $_SESSION['id']]);
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emprestimo){
    header("location: meus_emprestimos.php");
    exit;
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    // Ao devolver, marcar como aguardando confirmação do responsável. Só após confirmação o status vira 'Devolvido' e o item é liberado.
    $sql_update = "UPDATE emprestimos SET status = 'Aguardando Confirmacao' WHERE id = ?";
    $stmt_update = $pdo->prepare($sql_update);
    
    if($stmt_update->execute([$emprestimo_id])){
        // Registrar no histórico do item que o solicitante realizou a devolução (aguardando confirmação)
        date_default_timezone_set('America/Sao_Paulo');
        $historico = "[DEVOLVIDO (aguardando confirmação) em " . date('d/m/Y H:i') . "] Por: " . $_SESSION['nome'];
        // Verificar se a coluna historico_emprestimos existe antes de tentar atualizar
        $col_check = $pdo->query("SHOW COLUMNS FROM itens LIKE 'historico_emprestimos'")->fetchAll(PDO::FETCH_ASSOC);
        if(count($col_check) > 0){
            $sql_hist = "UPDATE itens SET historico_emprestimos = CONCAT(COALESCE(historico_emprestimos, ''), '\n', ?) WHERE id = ?";
            $stmt_hist = $pdo->prepare($sql_hist);
            $stmt_hist->execute([$historico, $emprestimo['item_id']]);
        }

        // Adicionar observação no empréstimo para o responsável confirmar
        $msg = "Solicitante registrou devolução em " . date('d/m/Y H:i') . ". Aguarda confirmação do responsável.";
        $sql_obs = "UPDATE emprestimos SET observacao = CONCAT(COALESCE(observacao, ''), IF(observacao IS NULL OR observacao = '', '', '\n\n'), ?) WHERE id = ?";
        $stmt_obs = $pdo->prepare($sql_obs);
        $stmt_obs->execute([$msg, $emprestimo_id]);

        header("location: meus_emprestimos.php?msg=devolucao_registrada");
        exit;
    } else {
        die("Erro ao atualizar status do empréstimo");
    }
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-undo"></i> Devolver Item</h2>

<div class="card">
    <div class="card-header">Confirmar Devolução</div>
    <div class="card-body">
        <p><strong>Item:</strong> <?php echo htmlspecialchars($emprestimo['item_nome']); ?> (<?php echo $emprestimo['patrimonio_novo']; ?>)</p>
        <p><strong>Data de Devolução Prevista:</strong> <?php echo date('d/m/Y', strtotime($emprestimo['data_devolucao_prevista'])); ?></p>
        
        <form method="post">
            <button type="submit" class="btn btn-success">Confirmar Devolução</button>
            <a href="meus_emprestimos.php" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
