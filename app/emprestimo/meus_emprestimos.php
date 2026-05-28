<?php
require_once '../includes/header.php';
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

// Buscar empréstimos ativos do usuário
$sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, 
        u.nome as responsavel_original, l.nome as local_uso_nome,
        e.prorrogacao_solicitada
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        JOIN usuarios u ON i.responsavel_id = u.id
        LEFT JOIN locais l ON e.local_uso_id = l.id
        WHERE e.solicitante_id = :user_id 
            AND e.status IN ('Pendente', 'Aprovado', 'Em Uso', 'Aguardando Confirmacao')
        ORDER BY e.data_devolucao_prevista ASC";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':user_id', $_SESSION['id']);
$stmt->execute();
$emprestimos = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<h2><i class="fas fa-box"></i> Empréstimos Ativos</h2>

<?php if(isset($_GET['msg'])): ?>
    <?php if($_GET['msg'] == 'devolucao_registrada'): ?>
        <div class="alert alert-success">Devolução registrada! Aguardando confirmação do responsável.</div>
    <?php elseif($_GET['msg'] == 'cancelado'): ?>
        <div class="alert alert-success">Solicitação cancelada com sucesso.</div>
    <?php elseif($_GET['msg'] == 'erro'): ?>
        <div class="alert alert-danger">Erro ao processar a solicitação. Tente novamente.</div>
    <?php elseif($_GET['msg'] == 'nao_permitido'): ?>
        <div class="alert alert-warning">Não é possível cancelar este empréstimo.</div>
    <?php elseif($_GET['msg'] == 'solicitado'): ?>
        <div class="alert alert-success">Prorrogação solicitada! Aguardando aprovação do responsável.</div>
    <?php endif; ?>
<?php endif; ?>

<div class="emprestimo-menu mb-4">
    <a href="dashboard.php" class="btn btn-success"><i class="fas fa-chart-line"></i> Dashboard</a>
    <a href="solicitar.php" class="btn btn-primary"><i class="fas fa-plus"></i> Nova Solicitação</a>
    <a href="minhas_solicitacoes.php" class="btn btn-secondary"><i class="fas fa-user"></i> Meus Itens</a>
    <a href="meus_emprestimos.php" class="btn btn-warning active"><i class="fas fa-box"></i> Empréstimos Ativos</a>
    <?php if($_SESSION['permissao']=='Administrador' || $_SESSION['permissao']=='Dev'): ?>
        <a href="index.php" class="btn btn-secondary"><i class="fas fa-tasks"></i> Gerenciar Solicitações</a>
    <?php endif; ?>
</div>

<?php if(empty($emprestimos)): ?>
<div class="alert alert-info">Você não possui empréstimos ativos no momento.</div>
<?php else: ?>
<table class="table table-striped table-hover">
    <thead>
        <tr>
            <th>Item</th>
            <th>Responsável Original</th>
            <th>Local de Uso</th>
            <th>Devolução Prevista</th>
            <th>Status</th>
            <th>Prorrogação</th>
            <th>Ações</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach($emprestimos as $emp): 
            // Safe calculation of remaining days and overdue status
            $isOverdue = false;
            $dias_restantes = null;
            if(!empty($emp['data_devolucao_prevista'])){
                $due = strtotime($emp['data_devolucao_prevista']);
                if($due !== false){
                    $dias_restantes = floor(($due - strtotime(date('Y-m-d')))/86400);
                    $finalStatuses = array('Devolvido', 'Cancelado', 'Rejeitado');
                    if($dias_restantes < 0 && !in_array($emp['status'], $finalStatuses, true)){
                        $isOverdue = true;
                    }
                }
            }
        ?>
        <tr class="<?php echo $isOverdue ? 'table-danger' : ''; ?>">
            <td><?php echo htmlspecialchars($emp['item_nome']); ?> (<?php echo $emp['patrimonio_novo']; ?>)</td>
            <td><?php echo htmlspecialchars($emp['responsavel_original']); ?></td>
            <td><?php echo htmlspecialchars($emp['local_uso_nome']); ?></td>
            <td>
                <?php echo $emp['data_devolucao_prevista'] ? date('d/m/Y', strtotime($emp['data_devolucao_prevista'])) : '-'; ?>
                <?php if($isOverdue): ?>
                    <span class="badge badge-danger">Atrasado</span>
                <?php elseif($dias_restantes !== null && $dias_restantes <= 2): ?>
                    <span class="badge badge-warning"><?php echo $dias_restantes; ?> dia(s)</span>
                <?php endif; ?>
            </td>
            <td><span class="badge badge-<?php echo $emp['status']=='Aprovado'?'info':'primary'; ?>"><?php echo $emp['status']; ?></span></td>
            <td>
                <?php if(!empty($emp['prorrogacao_solicitada'])): ?>
                    <span class="badge badge-warning"><i class="fas fa-clock"></i> Aguardando</span><br>
                    <small><?php echo date('d/m/Y', strtotime($emp['prorrogacao_solicitada'])); ?></small>
                <?php elseif(strpos($emp['justificativa_prorrogacao'], '[APROVADO]') !== false): ?>
                    <span class="badge badge-success"><i class="fas fa-check"></i> Aprovada</span>
                <?php elseif(!empty($emp['justificativa_prorrogacao']) && preg_match('/\[?\s*REJEITADO[^\n\r]*/i', $emp['justificativa_prorrogacao'], $m)): ?>
                    <span class="badge badge-danger"><i class="fas fa-times"></i> Rejeitada</span>
                    <?php
                        // Captura a primeira linha/trecho contendo 'REJEITADO' (mais permissivo)
                        $rejeitado_text = trim($m[0]);
                        if($rejeitado_text){
                            $jsonr = json_encode($rejeitado_text);
                            echo " <button class=\"btn btn-sm btn-outline-danger\" onclick='showJustificativa(\"Motivo da Rejeição\", $jsonr)'>Ver justificativa</button>";
                        }
                    ?>
                <?php else: ?>
                    <span class="text-muted">-</span>
                <?php endif; ?>
            </td>
            <?php 
                $acoes_permitidas = in_array($emp['status'], ['Aprovado', 'Em Uso']); 
                $is_pendente = ($emp['status'] === 'Pendente');
                $is_aguardando = ($emp['status'] === 'Aguardando Confirmacao');
            ?>
            <td>
                <a href="detalhes.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-info">Ver</a>
                <?php if($acoes_permitidas): ?>
                    <a href="devolver.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-success">Devolver</a>
                    <?php if(empty($emp['prorrogacao_solicitada'])): ?>
                        <a href="prorrogar.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-warning">Prorrogar</a>
                    <?php else: ?>
                        <button class="btn btn-sm btn-secondary" disabled title="Prorrogação pendente">Prorrogar</button>
                    <?php endif; ?>
                <?php elseif($is_aguardando): ?>
                    <span class="badge badge-info">Aguardando Confirmação</span>
                <?php elseif($is_pendente): ?>
                    <a href="cancelar.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Deseja realmente cancelar esta solicitação?');">Cancelar</a>
                <?php endif; ?>
                <!-- justificativa button removed from Ações column; displayed in Prorrogação column as 'Negada' -->
            </td>
        </tr>
        
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<?php require_once '../includes/footer.php'; ?>
