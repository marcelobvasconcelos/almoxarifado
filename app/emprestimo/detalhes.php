<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, i.responsavel_id,
        s.nome as solicitante_nome, a.nome as aprovador_nome,
        l.nome as local_uso_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        JOIN usuarios s ON e.solicitante_id = s.id
        LEFT JOIN usuarios a ON e.aprovador_id = a.id
        LEFT JOIN locais l ON e.local_uso_id = l.id
        WHERE e.id = :id";

if($_SESSION['permissao'] != 'Administrador'){
    $sql .= " AND (e.solicitante_id = :user_id OR i.responsavel_id = :user_id)";
}

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':id', $id);
if($_SESSION['permissao'] != 'Administrador'){
    $stmt->bindValue(':user_id', $_SESSION['id']);
}
$stmt->execute();
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emprestimo){
    header("location: index.php");
    exit;
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-info-circle"></i> Detalhes do Empréstimo #<?php echo $emprestimo['id']; ?></h2>

<div class="card">
    <div class="card-body">
        <h5>Informações do Item</h5>
        <p><strong>Item:</strong> <?php echo htmlspecialchars($emprestimo['item_nome']); ?> 
        <a href="historico_item.php?item_id=<?php echo $emprestimo['item_id']; ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-history"></i> Ver Histórico</a></p>
        <p><strong>Patrimônio:</strong> <?php echo htmlspecialchars($emprestimo['patrimonio_novo']); ?></p>
        
        <hr>
        
        <h5>Informações da Solicitação</h5>
        <p><strong>Solicitante:</strong> <?php echo htmlspecialchars($emprestimo['solicitante_nome']); ?></p>
        <p><strong>Data da Solicitação:</strong> <?php echo date('d/m/Y H:i', strtotime($emprestimo['data_solicitacao'])); ?></p>
        <p><strong>Devolução Prevista:</strong> <?php echo $emprestimo['data_devolucao_prevista'] ? date('d/m/Y', strtotime($emprestimo['data_devolucao_prevista'])) : '-'; ?></p>
        <p><strong>Tipo de Uso:</strong> 
            <?php if($emprestimo['uso_externo']): ?>
                <span class="badge badge-danger">Uso Externo</span>
            <?php else: ?>
                <span class="badge badge-success">Uso Interno</span>
            <?php endif; ?>
        </p>
        
        <?php if($emprestimo['uso_externo']): ?>
        <p><strong>Local de Uso Externo:</strong> <?php echo htmlspecialchars($emprestimo['local_uso_externo'] ?? '-'); ?></p>
        <p><strong>Finalidade:</strong><br><?php echo nl2br(htmlspecialchars($emprestimo['finalidade_uso_externo'] ?? '-')); ?></p>
        <?php endif; ?>
        
        <p><strong>Local de Uso (Setor):</strong> <?php echo htmlspecialchars($emprestimo['local_uso_nome'] ?? '-'); ?></p>
        <p><strong>Observação:</strong><br><?php echo nl2br(htmlspecialchars($emprestimo['observacao'] ?? '-')); ?></p>
        
        <?php if($emprestimo['termo_aceito_tipo']): ?>
        <p><strong>Termo Aceito:</strong> <?php echo ucfirst($emprestimo['termo_aceito_tipo']); ?> 
            <small class="text-muted">(<?php echo date('d/m/Y H:i', strtotime($emprestimo['termo_aceito_data'])); ?>)</small>
        </p>
        <?php endif; ?>
        <p><strong>Status:</strong> <span class="badge badge-<?php 
            echo $emprestimo['status']=='Pendente'?'warning':
                ($emprestimo['status']=='Aprovado'?'info':
                ($emprestimo['status']=='Em Uso'?'primary':
                ($emprestimo['status']=='Devolvido'?'success':'danger'))); 
        ?>"><?php echo $emprestimo['status']; ?></span></p>
        
        <?php if($emprestimo['aprovador_nome']): ?>
        <hr>
        <h5>Informações de Aprovação</h5>
        <p><strong>Aprovado por:</strong> <?php echo htmlspecialchars($emprestimo['aprovador_nome']); ?></p>
        <p><strong>Data de Aprovação:</strong> <?php echo $emprestimo['data_aprovacao'] ? date('d/m/Y H:i', strtotime($emprestimo['data_aprovacao'])) : '-'; ?></p>
        <?php endif; ?>
        
        <?php if(!empty($emprestimo['motivo_rejeicao'])): ?>
        <hr>
        <h5>Motivo da Rejeição</h5>
        <p><?php echo htmlspecialchars($emprestimo['motivo_rejeicao']); ?></p>
        <?php if(isset($emprestimo['rejeitado_automaticamente']) && $emprestimo['rejeitado_automaticamente']): ?>
        <p class="text-muted"><em>Rejeição automática por falta de resposta do responsável</em></p>
        <?php endif; ?>
        <?php endif; ?>
        
    <?php if(!empty($emprestimo['justificativa_prorrogacao'])): ?>
        <hr>
        <h5>Histórico de Prorrogação</h5>
        <div class="timeline">
            <?php 
                $historico = $emprestimo['justificativa_prorrogacao'];
                $eventos = preg_split('/\n(?=\[)/', $historico);
                foreach($eventos as $evento):
                    $evento = trim($evento);
                    if(empty($evento)) continue;
            ?>
            <div class="mb-3 p-3" style="border-left: 3px solid #ddd; background: #f9f9f9;">
                <?php if(strpos($evento, '[SOLICITADO') !== false): ?>
                    <span class="badge badge-warning">SOLICITADO</span>
                <?php elseif(strpos($evento, '[APROVADO') !== false): ?>
                    <span class="badge badge-success">APROVADO</span>
                <?php elseif(strpos($evento, '[REJEITADO') !== false): ?>
                    <span class="badge badge-danger">REJEITADO</span>
                <?php endif; ?>
                <?php echo nl2br(htmlspecialchars($evento)); ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if($emprestimo['status'] == 'Aguardando Confirmacao'): ?>
    <div class="mt-3 card">
        <div class="card-body">
            <?php if($_SESSION['id'] == $emprestimo['responsavel_id']): ?>
                <p>O solicitante registrou a devolução. Confirme o recebimento para finalizar o empréstimo.</p>
                <a href="confirmar_recebimento.php?emp_id=<?php echo $emprestimo['id']; ?>" class="btn btn-success">Confirmar Recebimento</a>
            <?php elseif($_SESSION['id'] == $emprestimo['solicitante_id']): ?>
                <p class="text-info">Você registrou a devolução. Aguardando confirmação do responsável (<?php echo htmlspecialchars($emprestimo['responsavel_id']); ?>).</p>
            <?php else: ?>
                <p class="text-muted">Devolução registrada e aguardando confirmação do responsável.</p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="mt-3">
    <a href="index.php" class="btn btn-secondary">Voltar</a>
</div>

<?php require_once '../includes/footer.php'; ?>
