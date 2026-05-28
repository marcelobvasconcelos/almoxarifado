<?php
require_once '../includes/header.php';
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

// Buscar empréstimos de itens sob responsabilidade do usuário
$sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, i.responsavel_id,
        s.nome as solicitante_nome, a.nome as aprovador_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        JOIN usuarios s ON e.solicitante_id = s.id
        LEFT JOIN usuarios a ON e.aprovador_id = a.id
        WHERE i.responsavel_id = ?
        ORDER BY e.data_solicitacao DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute([$_SESSION['id']]);
$emprestimos = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<h2><i class="fas fa-handshake"></i> Gestão de Empréstimos</h2>

<?php if(isset($_GET['msg'])): ?>
    <?php if($_GET['msg'] == 'aprovado'): ?>
        <div class="alert alert-success">Empréstimo aprovado com sucesso!</div>
    <?php elseif($_GET['msg'] == 'rejeitado'): ?>
        <div class="alert alert-info">Empréstimo rejeitado.</div>
    <?php endif; ?>
<?php endif; ?>

<div class="emprestimo-menu mb-4">
    <a href="dashboard.php" class="btn btn-success"><i class="fas fa-chart-line"></i> Dashboard</a>
    <a href="solicitar.php" class="btn btn-primary"><i class="fas fa-plus"></i> Nova Solicitação</a>
    <a href="minhas_solicitacoes.php" class="btn btn-info"><i class="fas fa-user"></i> Minhas Solicitações</a>
    <a href="aprovar_meus_itens.php" class="btn btn-warning active"><i class="fas fa-check-circle"></i> Aprovar Empréstimos</a>
    <?php if($_SESSION['permissao']=='Administrador' || $_SESSION['permissao']=='Dev'): ?>
        <a href="index.php" class="btn btn-secondary"><i class="fas fa-tasks"></i> Gerenciar Solicitações</a>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header">
        <strong>Solicitações de Empréstimo dos Meus Itens</strong>
    </div>
    <div class="card-body">
        <table class="table table-striped table-hover">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Item</th>
                    <th>Solicitante</th>
                    <th>Data Solicitação</th>
                    <th>Devolução Prevista</th>
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if(empty($emprestimos)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted">Nenhuma solicitação de empréstimo para seus itens.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach($emprestimos as $emp): ?>
                    <tr>
                        <td><?php echo $emp['id']; ?></td>
                        <td><?php echo htmlspecialchars($emp['item_nome']); ?> (<?php echo $emp['patrimonio_novo']; ?>)</td>
                        <td><?php echo htmlspecialchars($emp['solicitante_nome']); ?></td>
                        <td><?php echo date('d/m/Y H:i', strtotime($emp['data_solicitacao'])); ?></td>
                        <td><?php echo $emp['data_devolucao_prevista'] ? date('d/m/Y', strtotime($emp['data_devolucao_prevista'])) : '-'; ?></td>
                        <td><span class="badge badge-<?php 
                            echo $emp['status']=='Pendente'?'warning':
                                ($emp['status']=='Aprovado'?'info':
                                ($emp['status']=='Em Uso'?'primary':
                                ($emp['status']=='Devolvido'?'success':'danger'))); 
                        ?>"><?php echo $emp['status']; ?></span></td>
                        <td>
                            <?php if($emp['status']=='Pendente'): ?>
                                <a href="aprovar.php?emp_id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-success">Aprovar</a>
                                <a href="rejeitar.php?emp_id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-danger">Rejeitar</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
