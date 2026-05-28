<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$emprestimo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Buscar dados do empréstimo
$sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, i.responsavel_id,
        s.nome as solicitante_nome, l.nome as local_uso_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        JOIN usuarios s ON e.solicitante_id = s.id
        LEFT JOIN locais l ON e.local_uso_id = l.id
        WHERE e.id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$emprestimo_id]);
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emprestimo){
    header("location: index.php");
    exit;
}

// Verificar permissão - apenas o responsável do item pode rejeitar
if($emprestimo['responsavel_id'] != $_SESSION['id']){
    header("location: index.php");
    exit;
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $motivo = trim($_POST['motivo']);
    
    $sql_update = "UPDATE emprestimos SET status = 'Cancelado', observacao = CONCAT(observacao, '\n\nMotivo da rejeição: ', ?) WHERE id = ?";
    $stmt_update = $pdo->prepare($sql_update);
    
    if($stmt_update->execute([$motivo, $emprestimo_id])){
        header("location: index.php?msg=rejeitado");
        exit;
    }
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-times-circle"></i> Rejeitar Empréstimo</h2>

<div class="card">
    <div class="card-header">
        <strong>Confirmar Rejeição</strong>
    </div>
    <div class="card-body">
        <p><strong>Item:</strong> <?php echo htmlspecialchars($emprestimo['item_nome']); ?> (<?php echo $emprestimo['patrimonio_novo']; ?>)</p>
        <p><strong>Solicitante:</strong> <?php echo htmlspecialchars($emprestimo['solicitante_nome']); ?></p>
        <p><strong>Local de Uso:</strong> <?php echo htmlspecialchars($emprestimo['local_uso_nome']); ?></p>
        <p><strong>Data de Devolução Prevista:</strong> <?php echo date('d/m/Y', strtotime($emprestimo['data_devolucao_prevista'])); ?></p>
        
        <form method="post">
            <div class="form-group">
                <label>Motivo da Rejeição</label>
                <textarea name="motivo" class="form-control" rows="3" required></textarea>
            </div>
            
            <button type="submit" class="btn btn-danger">Rejeitar Empréstimo</button>
            <a href="aprovar_meus_itens.php" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
