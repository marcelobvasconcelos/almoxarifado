<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$emprestimo_id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);

// Buscar empréstimo e item
$sql = "SELECT e.*, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$emprestimo_id]);
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emprestimo){
    header("location: index.php");
    exit;
}

// Apenas o responsável atual do item pode confirmar o recebimento
if($emprestimo['responsavel_id'] != $_SESSION['id']){
    header("location: emprestimo/detalhes.php?id=" . $emprestimo_id);
    exit;
}

if($_SERVER['REQUEST_METHOD'] == 'POST'){
    // Atualizar emprestimo para Devolvido e set data_devolucao_real
    $sql_update = "UPDATE emprestimos SET status = 'Devolvido', data_devolucao_real = NOW() WHERE id = ?";
    $stmt_update = $pdo->prepare($sql_update);
    if($stmt_update->execute([$emprestimo_id])){
        // Registrar no histórico do item
        date_default_timezone_set('America/Sao_Paulo');
        $historico = "[DEVOLVIDO confirmado em " . date('d/m/Y H:i') . "] Recebido por: " . $_SESSION['nome'];
        // Verificar se a coluna historico_emprestimos existe antes de tentar atualizar
        $col_check = $pdo->query("SHOW COLUMNS FROM itens LIKE 'historico_emprestimos'")->fetchAll(PDO::FETCH_ASSOC);
        if(count($col_check) > 0){
            $sql_hist = "UPDATE itens SET historico_emprestimos = CONCAT(COALESCE(historico_emprestimos, ''), '\n', ?) WHERE id = ?";
            $stmt_hist = $pdo->prepare($sql_hist);
            $stmt_hist->execute([$historico, $emprestimo['item_id']]);
        }

        // Adicionar observação de confirmação
        $msg = "Responsável confirmou recebimento em " . date('d/m/Y H:i') . ".";
        $sql_obs = "UPDATE emprestimos SET observacao = CONCAT(COALESCE(observacao, ''), IF(observacao IS NULL OR observacao = '', '', '\n\n'), ?) WHERE id = ?";
        $stmt_obs = $pdo->prepare($sql_obs);
        $stmt_obs->execute([$msg, $emprestimo_id]);

        header("location: detalhes.php?id=" . $emprestimo_id . "&msg=confirmado");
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
        <p><strong>Solicitante:</strong> <?php echo htmlspecialchars($emprestimo['solicitante_id']); ?></p>
        <p>Confirme que recebeu o item devolvido pelo solicitante.</p>

        <form method="post">
            <button type="submit" class="btn btn-success">Confirmar Recebimento</button>
            <a href="detalhes.php?id=<?php echo $emprestimo_id; ?>" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
