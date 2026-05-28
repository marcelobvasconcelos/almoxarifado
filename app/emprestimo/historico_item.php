<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$item_id = isset($_GET['item_id']) ? intval($_GET['item_id']) : 0;

$sql = "SELECT i.*, u.nome as responsavel_nome
    FROM itens i
    JOIN usuarios u ON i.responsavel_id = u.id
    WHERE i.id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$item_id]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

// Garantir que a coluna exista; caso contrário, definir campo vazio para evitar notices
$col_check = $pdo->query("SHOW COLUMNS FROM itens LIKE 'historico_emprestimos'")->fetchAll(PDO::FETCH_ASSOC);
if(count($col_check) == 0){
    $item['historico_emprestimos'] = null;
}

if(!$item){
    header("location: ../itens.php");
    exit;
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-history"></i> Histórico de Empréstimos</h2>

<div class="card mb-3">
    <div class="card-body">
        <h5>Informações do Item</h5>
        <p><strong>Nome:</strong> <?php echo htmlspecialchars($item['nome']); ?></p>
        <p><strong>Patrimônio:</strong> <?php echo htmlspecialchars($item['patrimonio_novo']); ?></p>
        <p><strong>Responsável:</strong> <?php echo htmlspecialchars($item['responsavel_nome']); ?></p>
    </div>
</div>

<?php if(!empty($item['historico_emprestimos'])): ?>
<div class="card">
    <div class="card-header">Histórico de Movimentações</div>
    <div class="card-body">
        <div class="timeline">
            <?php 
                $historico = $item['historico_emprestimos'];
                $eventos = preg_split('/\n(?=\[)/', $historico);
                foreach($eventos as $evento):
                    $evento = trim($evento);
                    if(empty($evento)) continue;
            ?>
            <div class="mb-3 p-3" style="border-left: 3px solid #ddd; background: #f9f9f9;">
                <?php if(strpos($evento, '[EMPRESTADO') !== false): ?>
                    <span class="badge badge-info">EMPRESTADO</span>
                    <?php echo nl2br(htmlspecialchars($evento)); ?>
                <?php elseif(strpos($evento, '[DEVOLVIDO') !== false): ?>
                    <span class="badge badge-success">DEVOLVIDO</span>
                    <?php echo nl2br(htmlspecialchars($evento)); ?>
                <?php else: ?>
                    <?php echo nl2br(htmlspecialchars($evento)); ?>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php else: ?>
<div class="alert alert-info">Nenhum histórico de empréstimo registrado para este item.</div>
<?php endif; ?>

<div class="mt-3">
    <button onclick="history.back()" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</button>
</div>

<?php require_once '../includes/footer.php'; ?>
