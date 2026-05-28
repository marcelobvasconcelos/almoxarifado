<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

// Bloquear acesso ao gerenciador geral para usuários comuns
if(!in_array($_SESSION['permissao'], ['Administrador','Dev'])){
    // Redireciona para a página de Pedidos/Minhas Solicitações sem exibir banner de aviso
    header('Location: minhas_solicitacoes.php');
    exit;
}

require_once '../includes/header.php';

// Buscar empréstimos aprovados/em uso
$where_aprovados = "WHERE e.status IN ('Aprovado', 'Em Uso') AND e.solicitante_id = :user_id";
$sql_aprovados = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, 
        s.nome as solicitante_nome, a.nome as aprovador_nome, r.nome as responsavel_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        JOIN usuarios s ON e.solicitante_id = s.id
        JOIN usuarios r ON i.responsavel_id = r.id
        LEFT JOIN usuarios a ON e.aprovador_id = a.id
        $where_aprovados
        ORDER BY e.data_solicitacao DESC";
$stmt_aprovados = $pdo->prepare($sql_aprovados);
$stmt_aprovados->bindValue(':user_id', $_SESSION['id']);
$stmt_aprovados->execute();
$emprestimos_aprovados = $stmt_aprovados->fetchAll(PDO::FETCH_ASSOC);

// Buscar solicitações de prorrogação pendentes
$sql_prorrogacoes = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, 
        s.nome as solicitante_nome, r.nome as responsavel_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        JOIN usuarios s ON e.solicitante_id = s.id
        JOIN usuarios r ON i.responsavel_id = r.id
        WHERE e.prorrogacao_solicitada IS NOT NULL AND i.responsavel_id = :user_id
        ORDER BY e.data_solicitacao DESC";
$stmt_prorrogacoes = $pdo->prepare($sql_prorrogacoes);
$stmt_prorrogacoes->bindValue(':user_id', $_SESSION['id']);
$stmt_prorrogacoes->execute();
$prorrogacoes = $stmt_prorrogacoes->fetchAll(PDO::FETCH_ASSOC);

// Buscar outras solicitações
$filtro = isset($_GET['filtro']) ? $_GET['filtro'] : 'Todos';
$where = "";
$params = [];

if($filtro != 'Todos') {
    if ($filtro === 'Rejeitado') {
        // Mapir filtro 'Rejeitado' para todas as variantes armazenadas no DB
        $where = "WHERE e.status IN ('Cancelado','Rejeitado','Rejeitado (Ignorado)')";
    } else {
        $where = "WHERE e.status = :filtro";
        $params[':filtro'] = $filtro;
    }
}

if($_SESSION['permissao'] != 'Administrador'){
    $where .= ($where ? ' AND' : 'WHERE') . ' i.responsavel_id = :user_id';
    $params[':user_id'] = $_SESSION['id'];
}

$sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, i.responsavel_id,
        s.nome as solicitante_nome, a.nome as aprovador_nome, r.nome as responsavel_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        JOIN usuarios s ON e.solicitante_id = s.id
        JOIN usuarios r ON i.responsavel_id = r.id
        LEFT JOIN usuarios a ON e.aprovador_id = a.id
        $where
        ORDER BY e.data_solicitacao DESC";

$stmt = $pdo->prepare($sql);
foreach($params as $key => $value){
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$emprestimos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Buscar itens disponíveis para empréstimo com status de empréstimo
$sql_disponiveis = "SELECT i.id, i.nome, i.patrimonio_novo, i.estado, u.nome as responsavel_nome,
                    CASE 
                        WHEN EXISTS(SELECT 1 FROM emprestimos e WHERE e.item_id = i.id AND e.status IN ('Aprovado', 'Em Uso')) THEN 'Emprestado'
                        WHEN EXISTS(SELECT 1 FROM emprestimos e WHERE e.item_id = i.id AND e.status = 'Pendente') THEN 'Solicitado'
                        ELSE 'Disponível'
                    END as status_emprestimo
                    FROM itens i 
                    JOIN usuarios u ON i.responsavel_id = u.id 
                    WHERE i.disponivel_emprestimo = TRUE AND i.estado != 'Excluido' 
                    ORDER BY i.nome";
$stmt_disponiveis = $pdo->prepare($sql_disponiveis);
$stmt_disponiveis->execute();
$itens_disponiveis = $stmt_disponiveis->fetchAll(PDO::FETCH_ASSOC);
?>

<h2><i class="fas fa-handshake"></i> Gerenciar Solicitações</h2>

<div class="emprestimo-menu mb-4">
    <a href="dashboard.php" class="btn btn-success"><i class="fas fa-chart-line"></i> Dashboard</a>
    <a href="solicitar.php" class="btn btn-primary"><i class="fas fa-plus"></i> Nova Solicitação</a>
    <a href="minhas_solicitacoes.php" class="btn btn-info"><i class="fas fa-user"></i> Pedidos Pendentes</a>
    <a href="meus_emprestimos.php" class="btn btn-warning"><i class="fas fa-box"></i> Empréstimos Ativos</a>
    <?php if($_SESSION['permissao']=='Administrador' || $_SESSION['permissao']=='Dev'): ?>
        <a href="index.php" class="btn btn-secondary active"><i class="fas fa-tasks"></i> Gerenciar Solicitações</a>
    <?php endif; ?>
</div>

<?php if(isset($_GET['msg'])): ?>
    <?php if($_GET['msg'] == 'prorrogacao_aprovada'): ?>
        <div class="alert alert-success">Prorrogação aprovada com sucesso!</div>
    <?php elseif($_GET['msg'] == 'prorrogacao_rejeitada'): ?>
        <div class="alert alert-info">Prorrogação rejeitada. O solicitante foi informado.</div>
    <?php endif; ?>
<?php endif; ?>

<?php if(!empty($prorrogacoes)): ?>
<h3><i class="fas fa-calendar-plus"></i> Solicitações de Prorrogação Pendentes (<?php echo count($prorrogacoes); ?>)</h3>
<table class="table table-striped table-hover mb-5">
    <thead>
        <tr>
            <th>ID</th>
            <th>Item</th>
            <th>Solicitante</th>
            <th>Devolução Atual</th>
            <th>Nova Data Solicitada</th>
            <th>Justificativa</th>
            <th>Ações</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach($prorrogacoes as $pror): 
            // Extrair apenas a última solicitação (a pendente)
            $historico = $pror['justificativa_prorrogacao'];
            $eventos = preg_split('/\\n(?=\\[)/', $historico);
            $ultima_solicitacao = '';
            foreach($eventos as $evento){
                if(strpos($evento, '[SOLICITADO') !== false){
                    // Extrair apenas a justificativa, sem o cabeçalho
                    if(preg_match('/\\] Nova data: [^-]+ - (.+)/', $evento, $matches)){
                        $ultima_solicitacao = trim($matches[1]);
                    }
                }
            }
        ?>
        <tr>
            <td><?php echo $pror['id']; ?></td>
            <td><?php echo htmlspecialchars($pror['item_nome']); ?> (<?php echo $pror['patrimonio_novo']; ?>)</td>
            <td><?php echo htmlspecialchars($pror['solicitante_nome']); ?></td>
            <td><?php echo date('d/m/Y', strtotime($pror['data_devolucao_prevista'])); ?></td>
            <td><strong style="color: #007bff; font-size: 1.1em;"><?php echo date('d/m/Y', strtotime($pror['prorrogacao_solicitada'])); ?></strong></td>
            <td style="max-width: 300px; white-space: normal;"><strong style="color: #333;"><?php echo htmlspecialchars($ultima_solicitacao); ?></strong></td>
            <td>
                <a href="aprovar_prorrogacao.php?id=<?php echo $pror['id']; ?>&acao=aprovar" class="btn btn-sm btn-success" onclick="return confirm('Aprovar prorrogação?')">Aprovar</a>
                <a href="rejeitar_prorrogacao.php?id=<?php echo $pror['id']; ?>" class="btn btn-sm btn-danger">Rejeitar</a>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<?php if(!empty($emprestimos_aprovados)): ?>
<h3><i class="fas fa-check-circle"></i> Empréstimos Aprovados (<?php echo count($emprestimos_aprovados); ?>)</h3>
<table class="table table-striped table-hover mb-5">
    <thead>
        <tr>
            <th>ID</th>
            <th>Item</th>
            <th>Responsável</th>
            <th>Data Solicitação</th>
            <th>Devolução Prevista</th>
            <th>Status</th>
            <th>Ações</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach($emprestimos_aprovados as $emp): ?>
        <tr>
            <td><?php echo $emp['id']; ?></td>
            <td><?php echo htmlspecialchars($emp['item_nome']); ?> (<?php echo $emp['patrimonio_novo']; ?>)</td>
            <td><?php echo htmlspecialchars($emp['responsavel_nome']); ?></td>
            <td><?php echo date('d/m/Y H:i', strtotime($emp['data_solicitacao'])); ?></td>
            <td><?php echo $emp['data_devolucao_prevista'] ? date('d/m/Y', strtotime($emp['data_devolucao_prevista'])) : '-'; ?></td>
            <td><span class="badge badge-<?php echo $emp['status']=='Aprovado'?'info':'primary'; ?>"><?php echo $emp['status']; ?></span></td>
            <td>
                <a href="detalhes.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-info">Ver</a>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<h3><i class="fas fa-tasks"></i> Todas as Solicitações</h3>
<div class="controls-container">
    <a href="solicitar.php" class="btn btn-primary"><i class="fas fa-plus"></i> Nova Solicitação</a>
    
    <div class="filter-status">
        <label>Filtrar:</label>
        <select onchange="window.location.href='?filtro='+this.value">
            <option value="Todos" <?php echo $filtro=='Todos'?'selected':''; ?>>Todos</option>
            <option value="Pendente" <?php echo $filtro=='Pendente'?'selected':''; ?>>Pendente</option>
            <option value="Aprovado" <?php echo $filtro=='Aprovado'?'selected':''; ?>>Aprovado</option>
            <option value="Devolvido" <?php echo $filtro=='Devolvido'?'selected':''; ?>>Devolvido</option>
            <option value="Rejeitado" <?php echo $filtro=='Rejeitado'?'selected':''; ?>>Rejeitado</option>
        </select>
    </div>
</div>

<table class="table table-striped table-hover">
    <thead>
        <tr>
            <th>ID</th>
            <th>Item</th>
            <th>Responsável</th>
            <th>Solicitante</th>
            <th>Data Solicitação</th>
            <th>Devolução Prevista</th>
            <th>Status</th>
            <th>Ações</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach($emprestimos as $emp): ?>
        <tr>
            <td><?php echo $emp['id']; ?></td>
            <td><?php echo htmlspecialchars($emp['item_nome']); ?> (<?php echo $emp['patrimonio_novo']; ?>)</td>
            <td><?php echo htmlspecialchars($emp['responsavel_nome']); ?></td>
            <td><?php echo htmlspecialchars($emp['solicitante_nome']); ?></td>
            <td><?php echo date('d/m/Y H:i', strtotime($emp['data_solicitacao'])); ?></td>
            <td><?php echo $emp['data_devolucao_prevista'] ? date('d/m/Y', strtotime($emp['data_devolucao_prevista'])) : '-'; ?></td>
            <td><span class="badge badge-<?php 
                echo $emp['status']=='Pendente'?'warning':
                    ($emp['status']=='Aprovado'?'info':
                    ($emp['status']=='Aguardando Confirmacao'?'secondary':
                    ($emp['status']=='Devolvido'?'success':'danger'))); 
            ?>">
                <?php
                    $status_label = $emp['status'];
                    if (in_array($emp['status'], ['Cancelado','Rejeitado','Rejeitado (Ignorado)'], true)) {
                        $status_label = 'Rejeitado';
                    }
                    echo $status_label;
                ?>
            </span></td>
            <td>
                <a href="detalhes.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-info">Ver</a>
                <?php if($emp['status']=='Pendente' && $emp['solicitante_id'] != $_SESSION['id'] && $emp['responsavel_id'] == $_SESSION['id']): ?>
                    <a href="aprovar.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-success">Aprovar</a>
                    <a href="rejeitar.php?id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-danger">Rejeitar</a>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<h3 class="mt-5"><i class="fas fa-box-open"></i> Itens Disponíveis para Empréstimo (<?php echo count($itens_disponiveis); ?>)</h3>
<?php if(!empty($itens_disponiveis)): ?>
<div class="mb-2">
    <button type="button" class="btn btn-primary" onclick="solicitarSelecionados()"><i class="fas fa-handshake"></i> Solicitar Selecionados</button>
</div>
<?php endif; ?>
<table class="table table-striped table-hover">
    <thead>
        <tr>
            <th><input type="checkbox" id="select_all" onclick="toggleAll(this)"></th>
            <th>ID</th>
            <th>Nome</th>
            <th>Patrimônio</th>
            <th>Status Empréstimo</th>
            <th>Responsável</th>
            <th>Ação</th>
        </tr>
    </thead>
    <tbody>
        <?php if(empty($itens_disponiveis)): ?>
            <tr>
                <td colspan="7" class="text-center text-muted">Nenhum item disponível para empréstimo no momento.</td>
            </tr>
        <?php else: ?>
            <?php foreach($itens_disponiveis as $item): ?>
            <tr>
                <td><input type="checkbox" class="item-checkbox" value="<?php echo $item['id']; ?>" <?php echo $item['status_emprestimo']!='Disponível'?'disabled':''; ?>></td>
                <td><?php echo $item['id']; ?></td>
                <td><?php echo htmlspecialchars($item['nome']); ?></td>
                <td><?php echo htmlspecialchars($item['patrimonio_novo']); ?></td>
                <td><span class="badge badge-<?php echo $item['status_emprestimo']=='Disponível'?'success':($item['status_emprestimo']=='Solicitado'?'warning':'info'); ?>"><?php echo $item['status_emprestimo']; ?></span></td>
                <td><?php echo htmlspecialchars($item['responsavel_nome']); ?></td>
                <td>
                    <?php if($item['status_emprestimo']=='Disponível'): ?>
                        <a href="solicitar.php?item_id=<?php echo $item['id']; ?>" class="btn btn-sm btn-primary">Solicitar</a>
                    <?php else: ?>
                        <span class="text-muted">-</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<script>
function toggleAll(source) {
    document.querySelectorAll('.item-checkbox').forEach(cb => cb.checked = source.checked);
}

function solicitarSelecionados() {
    const selecionados = Array.from(document.querySelectorAll('.item-checkbox:checked')).map(cb => cb.value);
    if(selecionados.length === 0) {
        alert('Selecione pelo menos um item');
        return;
    }
    window.location.href = 'solicitar.php?item_ids=' + selecionados.join(',');
}
</script>

<?php require_once '../includes/footer.php'; ?>