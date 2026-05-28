<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$emprestimo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, i.responsavel_id,
        u.nome as responsavel_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        JOIN usuarios u ON i.responsavel_id = u.id
        WHERE e.id = ? AND e.solicitante_id = ? AND e.status IN ('Aprovado', 'Em Uso')";
$stmt = $pdo->prepare($sql);
$stmt->execute([$emprestimo_id, $_SESSION['id']]);
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emprestimo){
    header("location: meus_emprestimos.php");
    exit;
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $nova_data = $_POST['nova_data_devolucao'];
    $justificativa = trim($_POST['justificativa_prorrogacao']);
    
    $data_nova = strtotime($nova_data);
    $data_atual_dev = strtotime($emprestimo['data_devolucao_prevista']);
    $data_hoje = strtotime(date('Y-m-d'));
    
    if(empty($justificativa)){
        $erro = "A justificativa é obrigatória.";
    } elseif($data_nova < $data_hoje){
        $erro = "A nova data não pode ser anterior à data atual.";
    } elseif($data_nova <= $data_atual_dev){
        $erro = "A nova data deve ser posterior à data atual de devolução.";
    } elseif($data_nova > strtotime('+6 months', $data_hoje)){
        $erro = "A prorrogação não pode exceder 6 meses a partir de hoje.";
    } else {
        // Salvar solicitação de prorrogação
        date_default_timezone_set('America/Sao_Paulo');
        $historico = "[SOLICITADO por " . $_SESSION['nome'] . " em " . date('d/m/Y H:i') . "] Nova data: " . date('d/m/Y', strtotime($nova_data)) . " - " . $justificativa;
        $sql_update = "UPDATE emprestimos SET prorrogacao_solicitada = ?, justificativa_prorrogacao = CONCAT(COALESCE(justificativa_prorrogacao, ''), IF(justificativa_prorrogacao IS NULL OR justificativa_prorrogacao = '', '', '\n\n'), ?) WHERE id = ?";
        $stmt_update = $pdo->prepare($sql_update);
        
        if($stmt_update->execute([$nova_data, $historico, $emprestimo_id])){
            header("location: meus_emprestimos.php?msg=solicitado");
            exit;
        }
    }
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-calendar-plus"></i> Prorrogar Empréstimo</h2>

<div class="card">
    <div class="card-header">Solicitar Prorrogação</div>
    <div class="card-body">
        <?php if(isset($erro)): ?>
        <div class="alert alert-danger"><?php echo $erro; ?></div>
        <?php endif; ?>
        
        <p><strong>Item:</strong> <?php echo htmlspecialchars($emprestimo['item_nome']); ?> (<?php echo $emprestimo['patrimonio_novo']; ?>)</p>
        <p><strong>Responsável:</strong> <?php echo htmlspecialchars($emprestimo['responsavel_nome']); ?></p>
        <p><strong>Data de Devolução Atual:</strong> <?php echo date('d/m/Y', strtotime($emprestimo['data_devolucao_prevista'])); ?></p>
        
        <form method="post">
            <div class="form-group">
                <label>Nova Data de Devolução</label>
                <input type="date" name="nova_data_devolucao" class="form-control" 
                       min="<?php echo date('Y-m-d', strtotime(max(strtotime($emprestimo['data_devolucao_prevista']), strtotime(date('Y-m-d'))) . ' +1 day')); ?>" 
                       max="<?php echo date('Y-m-d', strtotime('+6 months')); ?>" required>
            </div>
            
            <div class="form-group">
                <label>Justificativa</label>
                <textarea name="justificativa_prorrogacao" class="form-control" rows="3" required></textarea>
            </div>
            
            <button type="submit" class="btn btn-warning">Solicitar Prorrogação</button>
            <a href="meus_emprestimos.php" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
