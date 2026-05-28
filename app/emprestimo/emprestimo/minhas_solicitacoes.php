<?php
require_once '../includes/header.php';
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, i.responsavel_id, s.nome as solicitante_nome, 
        a.nome as aprovador_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        LEFT JOIN usuarios a ON e.aprovador_id = a.id
        LEFT JOIN usuarios s ON e.solicitante_id = s.id
        WHERE i.responsavel_id = ?
        ORDER BY e.data_solicitacao DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute([$_SESSION['id']]);
$emprestimos = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<h2><i class="fas fa-handshake"></i> Meus Itens</h2>

<div class="emprestimo-menu mb-4">
    <a href="dashboard.php" class="btn btn-success"><i class="fas fa-chart-line"></i> Dashboard</a>
    <a href="solicitar.php" class="btn btn-primary"><i class="fas fa-plus"></i> Nova Solicitação</a>
    <a href="minhas_solicitacoes.php" class="btn btn-secondary active"><i class="fas fa-user"></i> Meus Itens</a>
    <a href="meus_emprestimos.php" class="btn btn-warning"><i class="fas fa-box"></i> Empréstimos Ativos</a>
    <?php if($_SESSION['permissao']=='Administrador' || $_SESSION['permissao']=='Dev'): ?>
        <a href="index.php" class="btn btn-secondary"><i class="fas fa-tasks"></i> Gerenciar Solicitações</a>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header">
        <strong>Pedidos de Empréstimo para Meus Itens</strong>
    </div>
    <div class="card-body">
        <?php if(isset($_SESSION['flash_message'])): ?>
            <div class="alert alert-<?php echo htmlspecialchars($_SESSION['flash_message_type'] ?? 'info'); ?>"><?php echo htmlspecialchars($_SESSION['flash_message']); ?></div>
            <?php unset($_SESSION['flash_message'], $_SESSION['flash_message_type']); ?>
        <?php endif; ?>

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
                        <td colspan="7" class="text-center text-muted">Não há solicitações para os seus itens no momento.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach($emprestimos as $emp): ?>
                    <?php
                        // Determine if this empréstimo is overdue: has a predicted return date in the past
                        // and the status is not a finalized one.
                        $isOverdue = false;
                        if(!empty($emp['data_devolucao_prevista'])){
                            $dueDate = strtotime(date('Y-m-d', strtotime($emp['data_devolucao_prevista'])));
                            $today = strtotime(date('Y-m-d'));
                            $finalStatuses = array('Devolvido', 'Cancelado', 'Rejeitado');
                            if($dueDate < $today && !in_array($emp['status'], $finalStatuses, true)){
                                $isOverdue = true;
                            }
                        }
                    ?>
                    <tr class="<?php echo $isOverdue ? 'table-danger' : ''; ?>">
                        <td><?php echo $emp['id']; ?></td>
                        <td><?php echo htmlspecialchars($emp['item_nome']); ?> (<?php echo $emp['patrimonio_novo']; ?>)</td>
                        <td><?php echo htmlspecialchars($emp['solicitante_nome'] ?? '-'); ?></td>
                        <td><?php echo date('d/m/Y H:i', strtotime($emp['data_solicitacao'])); ?></td>
                        <td><?php echo $emp['data_devolucao_prevista'] ? date('d/m/Y', strtotime($emp['data_devolucao_prevista'])) : '-'; ?></td>
                        <td>
                            <span class="badge badge-<?php 
                                echo $emp['status']=='Pendente'?'warning':
                                    ($emp['status']=='Aprovado'?'info':
                                    ($emp['status']=='Em Uso'?'primary':
                                    ($emp['status']=='Devolvido'?'success':'danger'))); 
                            ?>"><?php echo $emp['status']; ?></span>
                            <?php if($isOverdue): ?>
                                <span class="badge badge-danger ml-2" title="Devolução prevista: <?php echo $emp['data_devolucao_prevista'] ? date('d/m/Y', strtotime($emp['data_devolucao_prevista'])) : '-'; ?>">Atrasado</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="detalhes.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-info">Ver Detalhes</a>
                            <?php if($emp['status'] == 'Pendente'): ?>
                                <a href="aprovar.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-success">Aprovar</a>
                                <a href="rejeitar.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-danger">Rejeitar</a>
                            <?php endif; ?>
                            <?php 
                                // Be permissive when checking for the 'awaiting confirmation' status because some DBs
                                // or historical values may have accents or underscores.
                                $awaitingVariants = array('Aguardando Confirmacao','Aguardando Confirmação','Aguardando_Confirmacao','Aguardando');
                                $isAwaitingConfirm = false;
                                foreach($awaitingVariants as $v){
                                    if(strcasecmp(trim($emp['status']), $v) === 0){ $isAwaitingConfirm = true; break; }
                                }
                                if(!$isAwaitingConfirm && stripos($emp['status'], 'Aguardando') !== false){
                                    $isAwaitingConfirm = true;
                                }
                                // Fallback: some flows append an observacao like "... Aguarda confirmação do responsável.".
                                // If observacao contains both 'aguard' and 'confirm' (case-insensitive), treat as awaiting confirmation.
                                if(!$isAwaitingConfirm && !empty($emp['observacao'])){
                                    $obs = $emp['observacao'];
                                    if((stripos($obs, 'aguard') !== false || stripos($obs, 'aguarda') !== false) && stripos($obs, 'confirm') !== false){
                                        $isAwaitingConfirm = true;
                                    }
                                }
                            ?>
                            <?php 
                                // Show Confirm button if awaiting confirmation OR approved OR overdue
                                $showConfirmButton = $isAwaitingConfirm || strcasecmp(trim($emp['status']), 'Aprovado') === 0 || !empty($isOverdue) && $isOverdue;
                            ?>
                            <?php if($showConfirmButton): ?>
                                <!-- Confirmar recebimento (ação rápida): envia POST para confirmar_recebimento.php -->
                                <form method="post" action="confirmar_recebimento.php" class="fast-confirm-form" style="display:inline;margin:0;padding:0;">
                                    <input type="hidden" name="id" value="<?php echo $emp['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-primary">Recebi</button>
                                </form>
                            <?php endif; ?>
                            <?php if(!empty($emp['prorrogacao_solicitada'])): ?>
                                <a href="aprovar_prorrogacao.php?id=<?php echo $emp['id']; ?>&acao=aprovar" class="btn btn-sm btn-success" onclick="return confirm('Aprovar prorrogação para este empréstimo?');">Aprovar Prorrogação</a>
                                <a href="rejeitar_prorrogacao.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Rejeitar prorrogação para este empréstimo?');">Rejeitar Prorrogação</a>
                                <?php
                                    // extrair a justificativa SOLICITADO mais recente para o botão
                                    $hist = $emp['justificativa_prorrogacao'];
                                    $events = preg_split('/\n(?=\[)/', $hist);
                                    $solicitado_text = '';
                                    foreach($events as $ev){
                                        if(strpos($ev, '[SOLICITADO') !== false){
                                            $solicitado_text = trim($ev);
                                        }
                                    }
                                    $btn_text = $solicitado_text ? $solicitado_text : 'Sem justificativa disponível';
                                    $json = json_encode($btn_text);
                                ?>
                                <button class="btn btn-sm btn-outline-primary" onclick='showJustificativa("Justificativa da Prorrogação", <?php echo $json; ?>)'>Ver justificativa</button>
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
