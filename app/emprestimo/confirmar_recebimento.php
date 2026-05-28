<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$emprestimo_id = isset($_GET['emp_id']) ? (int)$_GET['emp_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);

// Buscar empréstimo e item
$sql = "SELECT e.*, i.id as item_id, i.nome as item_nome, i.responsavel_id, u.nome as solicitante_nome FROM emprestimos e JOIN itens i ON e.item_id = i.id JOIN usuarios u ON e.solicitante_id = u.id WHERE e.id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$emprestimo_id]);
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emprestimo){
    header("location: minhas_solicitacoes.php");
    exit;
}

// Responsável do item ou administrador pode confirmar o recebimento
if($emprestimo['responsavel_id'] != $_SESSION['id'] && !in_array($_SESSION['permissao'], ['Administrador', 'Dev'])){
    header("location: detalhes.php?emp_id=" . $emprestimo_id);
    exit;
}

// Verificar se o status permite confirmação
if(!in_array($emprestimo['status'], ['Aguardando Confirmacao', 'Aprovado', 'Em Uso'])){
    header("location: minhas_solicitacoes.php?msg=status_invalido");
    exit;
}

if($_SERVER['REQUEST_METHOD'] == 'POST'){
    date_default_timezone_set('America/Sao_Paulo');
    
    // Atualizar emprestimo para Devolvido e set data_devolucao_real
    $sql_update = "UPDATE emprestimos SET status = 'Devolvido', data_devolucao_real = NOW() WHERE id = ?";
    $stmt_update = $pdo->prepare($sql_update);
    
    if($stmt_update->execute([$emprestimo_id])){
        // Registrar no histórico do item
        $status_anterior = $emprestimo['status'];
        $historico = "[DEVOLVIDO confirmado em " . date('d/m/Y H:i') . "] Recebido por: " . $_SESSION['nome'];
        if($status_anterior != 'Aguardando Confirmacao'){
            $historico .= " (confirmação direta pelo responsável)";
        }
        
        $col_check = $pdo->query("SHOW COLUMNS FROM itens LIKE 'historico_emprestimos'")->fetchAll(PDO::FETCH_ASSOC);
        if(count($col_check) > 0){
            $sql_hist = "UPDATE itens SET historico_emprestimos = CONCAT(COALESCE(historico_emprestimos, ''), '\n\n', ?) WHERE id = ?";
            $stmt_hist = $pdo->prepare($sql_hist);
            $stmt_hist->execute([$historico, $emprestimo['item_id']]);
        }

        // Adicionar observação de confirmação
        $msg = "\n\n[RECEBIMENTO CONFIRMADO em " . date('d/m/Y H:i') . " por " . $_SESSION['nome'] . "]";
        if($status_anterior != 'Aguardando Confirmacao'){
            $msg .= " - Confirmação direta pelo responsável (solicitante não registrou devolução)";
        }
        $sql_obs = "UPDATE emprestimos SET observacao = CONCAT(COALESCE(observacao, ''), ?) WHERE id = ?";
        $stmt_obs = $pdo->prepare($sql_obs);
        $stmt_obs->execute([$msg, $emprestimo_id]);

        header("location: minhas_solicitacoes.php?msg=recebimento_confirmado");
        exit;
    }
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-check"></i> Confirmar Recebimento</h2>

<div class="card">
    <div class="card-header">Confirmar recebimento do item</div>
    <div class="card-body">
        <p><strong>Item:</strong> <?php echo htmlspecialchars($emprestimo['item_nome']); ?></p>
        <p><strong>Solicitante:</strong> <?php echo htmlspecialchars($emprestimo['solicitante_nome']); ?></p>
        <p><strong>Status Atual:</strong> <span class="badge badge-info"><?php echo $emprestimo['status']; ?></span></p>
        
        <?php if($emprestimo['status'] == 'Aguardando Confirmacao'): ?>
            <p>O solicitante registrou a devolução. Confirme que você recebeu o item de volta.</p>
        <?php else: ?>
            <p>Confirme que você recebeu o item de volta do solicitante. Esta ação finalizará o empréstimo.</p>
        <?php endif; ?>

        <form method="post">
            <button type="submit" class="btn btn-success" onclick="return confirm('Confirmar que você recebeu o item de volta?');">Confirmar Recebimento</button>
            <a href="minhas_solicitacoes.php" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
