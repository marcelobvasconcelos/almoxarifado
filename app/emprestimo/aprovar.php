<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$emprestimo_id = isset($_GET['emp_id']) ? (int)$_GET['emp_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);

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

// Verificar permissão - responsável do item ou administrador pode aprovar
if($emprestimo['responsavel_id'] != $_SESSION['id'] && !in_array($_SESSION['permissao'], ['Administrador', 'Dev'])){
    header("location: index.php");
    exit;
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    require_once 'criar_notificacao.php';
    
    // Verificar se já existe empréstimo aprovado/em uso para este item
    $sql_check = "SELECT COUNT(*) FROM emprestimos WHERE item_id = ? AND status IN ('Aprovado', 'Em Uso') AND data_devolucao_real IS NULL";
    $stmt_check = $pdo->prepare($sql_check);
    $stmt_check->execute([$emprestimo['item_id']]);
    
    if($stmt_check->fetchColumn() > 0){
        header("location: minhas_solicitacoes.php?msg=item_ja_emprestado");
        exit;
    }
    
    $sql_update = "UPDATE emprestimos SET status = 'Aprovado', aprovador_id = ?, responsavel_temporario_id = ?, data_aprovacao = NOW() WHERE id = ?";
    $stmt_update = $pdo->prepare($sql_update);
    
    if($stmt_update->execute([$_SESSION['id'], $emprestimo['solicitante_id'], $emprestimo_id])){
        // Registrar no histórico do item e informar local de recolhimento
        date_default_timezone_set('America/Sao_Paulo');
        $historico = "[EMPRESTADO em " . date('d/m/Y H:i') . "] Para: " . $emprestimo['solicitante_nome'] . " | Devolução prevista: " . date('d/m/Y', strtotime($emprestimo['data_devolucao_prevista'])) . " | Aprovado por: " . $_SESSION['nome'];

        if(!empty($emprestimo['local_uso_nome'])){
            $historico .= " | Recolhimento: " . $emprestimo['local_uso_nome'];
        }

        // Verificar se a coluna historico_emprestimos existe antes de tentar atualizar
        $col_check = $pdo->query("SHOW COLUMNS FROM itens LIKE 'historico_emprestimos'")->fetchAll(PDO::FETCH_ASSOC);
        if(count($col_check) > 0){
            $sql_hist = "UPDATE itens SET historico_emprestimos = CONCAT(COALESCE(historico_emprestimos, ''), IF(historico_emprestimos IS NULL OR historico_emprestimos = '', '', '\n\n'), ?) WHERE id = ?";
            $stmt_hist = $pdo->prepare($sql_hist);
            $stmt_hist->execute([$historico, $emprestimo['item_id']]);
        }

        // Gravar também a informação do local na observação do empréstimo
        if(!empty($emprestimo['local_uso_nome'])){
            $msg_local = "Local de recolhimento: " . $emprestimo['local_uso_nome'];
            $sql_obs = "UPDATE emprestimos SET observacao = CONCAT(COALESCE(observacao, ''), IF(observacao IS NULL OR observacao = '', '', '\n\n'), ?) WHERE id = ?";
            $stmt_obs = $pdo->prepare($sql_obs);
            $stmt_obs->execute([$msg_local, $emprestimo_id]);
        }

        // Criar notificação para o solicitante
        criarNotificacaoEmprestimo(
            $pdo,
            $emprestimo['solicitante_id'],
            'emprestimo_aprovado',
            'Seu empréstimo do item ' . $emprestimo['item_nome'] . ' foi aprovado!',
            'emprestimo/meus_emprestimos.php'
        );
        
        header("location: minhas_solicitacoes.php?msg=aprovado");
        exit;
    }
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-check-circle"></i> Aprovar Empréstimo</h2>

<div class="card">
    <div class="card-header">
        <strong>Confirmar Aprovação</strong>
    </div>
    <div class="card-body">
        <p><strong>Item:</strong> <?php echo htmlspecialchars($emprestimo['item_nome']); ?> (<?php echo $emprestimo['patrimonio_novo']; ?>)</p>
        <p><strong>Solicitante:</strong> <?php echo htmlspecialchars($emprestimo['solicitante_nome']); ?></p>
        
        <?php if($emprestimo['uso_externo']): ?>
        <p><strong>Tipo de Uso:</strong> <span class="badge badge-danger">Uso Externo</span></p>
        <p><strong>Local de Uso Externo:</strong> <?php echo htmlspecialchars($emprestimo['local_uso_externo']); ?></p>
        <p><strong>Finalidade:</strong> <?php echo htmlspecialchars($emprestimo['finalidade_uso_externo']); ?></p>
        <?php else: ?>
        <p><strong>Tipo de Uso:</strong> <span class="badge badge-success">Uso Interno</span></p>
        <?php endif; ?>
        
        <p><strong>Local de Uso (Setor):</strong> <?php echo htmlspecialchars($emprestimo['local_uso_nome'] ?? '-'); ?></p>
        <p><strong>Data de Devolução Prevista:</strong> <?php echo date('d/m/Y', strtotime($emprestimo['data_devolucao_prevista'])); ?></p>
        <p><strong>Observação:</strong> <?php echo nl2br(htmlspecialchars($emprestimo['observacao'] ?? '-')); ?></p>
        
        <?php if(!empty($emprestimo['termo_aceito_tipo'])): ?>
        <p><strong>Termo Aceito:</strong> <?php echo ucfirst($emprestimo['termo_aceito_tipo']); ?> 
            <?php if(!empty($emprestimo['termo_aceito_data'])): ?>
            <small class="text-muted">(<?php echo date('d/m/Y H:i', strtotime($emprestimo['termo_aceito_data'])); ?>)</small>
            <?php endif; ?>
        </p>
        <?php endif; ?>
        
        <form method="post" onsubmit="showGlobalLoading('Aprovando empréstimo e enviando notificação...');">
            <button type="submit" class="btn btn-success">Aprovar Empréstimo</button>
            <a href="aprovar_meus_itens.php" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
