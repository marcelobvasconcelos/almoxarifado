<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

if($_SESSION['permissao'] != 'Administrador' && $_SESSION['permissao'] != 'Dev'){
    die("Acesso negado. Apenas administradores podem acessar relatórios.");
}

$filtro_status = isset($_GET['status']) ? $_GET['status'] : 'Todos';
$filtro_periodo = isset($_GET['periodo']) ? $_GET['periodo'] : '30';
$filtro_tipo = isset($_GET['tipo']) ? $_GET['tipo'] : 'Todos';

$where = [];
$params = [];

if($filtro_tipo == 'externo'){
    $where[] = "e.uso_externo = 1";
} elseif($filtro_tipo == 'interno'){
    $where[] = "e.uso_externo = 0";
}

if($filtro_status != 'Todos'){
    $where[] = "e.status = :status";
    $params[':status'] = $filtro_status;
}

if($filtro_periodo != 'Todos'){
    $where[] = "e.data_solicitacao >= DATE_SUB(NOW(), INTERVAL :dias DAY)";
    $params[':dias'] = intval($filtro_periodo);
}

if(empty($where)){
    $where[] = "1=1";
}

$sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo,
        s.nome as solicitante_nome, l.nome as local_uso_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        JOIN usuarios s ON e.solicitante_id = s.id
        LEFT JOIN locais l ON e.local_uso_id = l.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY e.data_solicitacao DESC";

$stmt = $pdo->prepare($sql);
foreach($params as $key => $value){
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$emprestimos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Estatísticas
$total = count($emprestimos);
$ativos = count(array_filter($emprestimos, fn($e) => in_array($e['status'], ['Aprovado', 'Em Uso'])));
$devolvidos = count(array_filter($emprestimos, fn($e) => $e['status'] == 'Devolvido'));
$pendentes = count(array_filter($emprestimos, fn($e) => $e['status'] == 'Pendente'));

require_once '../includes/header.php';
?>

<h2><i class="fas fa-file-alt"></i> Relatório de Empréstimos</h2>

<div class="emprestimo-menu mb-4">
    <a href="dashboard.php" class="btn btn-success"><i class="fas fa-chart-line"></i> Dashboard</a>
    <a href="index.php" class="btn btn-secondary"><i class="fas fa-tasks"></i> Gerenciar Solicitações</a>
    <a href="relatorio_externos.php" class="btn btn-primary active"><i class="fas fa-file-alt"></i> Relatórios</a>
    <a href="configuracoes_termos.php" class="btn btn-info"><i class="fas fa-cog"></i> Configurar Termos</a>
</div>

<div class="card mb-4">
    <div class="card-header bg-info text-white">
        <strong>Estatísticas de Empréstimos</strong>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-3">
                <div class="text-center">
                    <h3 class="text-primary"><?php echo $total; ?></h3>
                    <p>Total</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="text-center">
                    <h3 class="text-warning"><?php echo $pendentes; ?></h3>
                    <p>Pendentes</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="text-center">
                    <h3 class="text-info"><?php echo $ativos; ?></h3>
                    <p>Ativos</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="text-center">
                    <h3 class="text-success"><?php echo $devolvidos; ?></h3>
                    <p>Devolvidos</p>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header">
        <strong>Filtros</strong>
    </div>
    <div class="card-body">
        <form method="get" class="row g-3">
            <div class="col-md-3">
                <label>Tipo de Uso</label>
                <select name="tipo" class="form-control">
                    <option value="Todos" <?php echo $filtro_tipo=='Todos'?'selected':''; ?>>Todos</option>
                    <option value="externo" <?php echo $filtro_tipo=='externo'?'selected':''; ?>>Uso Externo</option>
                    <option value="interno" <?php echo $filtro_tipo=='interno'?'selected':''; ?>>Uso Interno</option>
                </select>
            </div>
            <div class="col-md-3">
                <label>Status</label>
                <select name="status" class="form-control">
                    <option value="Todos" <?php echo $filtro_status=='Todos'?'selected':''; ?>>Todos</option>
                    <option value="Pendente" <?php echo $filtro_status=='Pendente'?'selected':''; ?>>Pendente</option>
                    <option value="Aprovado" <?php echo $filtro_status=='Aprovado'?'selected':''; ?>>Aprovado</option>
                    <option value="Em Uso" <?php echo $filtro_status=='Em Uso'?'selected':''; ?>>Em Uso</option>
                    <option value="Devolvido" <?php echo $filtro_status=='Devolvido'?'selected':''; ?>>Devolvido</option>
                    <option value="Cancelado" <?php echo $filtro_status=='Cancelado'?'selected':''; ?>>Cancelado</option>
                </select>
            </div>
            <div class="col-md-3">
                <label>Período</label>
                <select name="periodo" class="form-control">
                    <option value="7" <?php echo $filtro_periodo=='7'?'selected':''; ?>>Últimos 7 dias</option>
                    <option value="30" <?php echo $filtro_periodo=='30'?'selected':''; ?>>Últimos 30 dias</option>
                    <option value="90" <?php echo $filtro_periodo=='90'?'selected':''; ?>>Últimos 90 dias</option>
                    <option value="365" <?php echo $filtro_periodo=='365'?'selected':''; ?>>Último ano</option>
                    <option value="Todos" <?php echo $filtro_periodo=='Todos'?'selected':''; ?>>Todos</option>
                </select>
            </div>
            <div class="col-md-3">
                <label>&nbsp;</label>
                <button type="submit" class="btn btn-primary form-control">Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <strong>Empréstimos (<?php echo $total; ?>)</strong>
        <button onclick="window.print()" class="btn btn-sm btn-secondary float-right"><i class="fas fa-print"></i> Imprimir</button>
    </div>
    <div class="card-body">
        <table class="table table-striped table-hover">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Data</th>
                    <th>Item</th>
                    <th>Solicitante</th>
                    <th>Tipo</th>
                    <th>Local Externo</th>
                    <th>Finalidade</th>
                    <th>Setor</th>
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if(empty($emprestimos)): ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted">Nenhum empréstimo encontrado.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach($emprestimos as $emp): ?>
                    <tr>
                        <td><?php echo $emp['id']; ?></td>
                        <td><?php echo date('d/m/Y', strtotime($emp['data_solicitacao'])); ?></td>
                        <td><?php echo htmlspecialchars($emp['item_nome']); ?><br><small><?php echo $emp['patrimonio_novo']; ?></small></td>
                        <td><?php echo htmlspecialchars($emp['solicitante_nome']); ?></td>
                        <td>
                            <?php if($emp['uso_externo']): ?>
                                <span class="badge badge-danger">Externo</span>
                            <?php else: ?>
                                <span class="badge badge-success">Interno</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $emp['uso_externo'] ? htmlspecialchars($emp['local_uso_externo']) : '-'; ?></td>
                        <td style="max-width: 200px;"><?php echo $emp['uso_externo'] ? htmlspecialchars(substr($emp['finalidade_uso_externo'], 0, 100)) : '-'; ?><?php echo ($emp['uso_externo'] && strlen($emp['finalidade_uso_externo']) > 100) ? '...' : ''; ?></td>
                        <td><?php echo htmlspecialchars($emp['local_uso_nome'] ?? '-'); ?></td>
                        <td><span class="badge badge-<?php 
                            echo $emp['status']=='Pendente'?'warning':
                                ($emp['status']=='Aprovado'?'info':
                                ($emp['status']=='Em Uso'?'primary':
                                ($emp['status']=='Devolvido'?'success':'danger'))); 
                        ?>"><?php echo $emp['status']; ?></span></td>
                        <td>
                            <a href="detalhes.php?emp_id=<?php echo $emp['id']; ?>" class="btn btn-sm btn-info">Ver</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<style>
@media print {
    .emprestimo-menu, .btn, .card-header button { display: none; }
}
</style>

<?php require_once '../includes/footer.php'; ?>
