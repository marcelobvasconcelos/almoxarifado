<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("location: ../login.php");
    exit;
}

require_once '../config/db.php';

$usuario_id = isset($_GET['usuario_id']) ? (int)$_GET['usuario_id'] : 0;

if (!$usuario_id) {
    header("location: admin_notificacoes.php");
    exit;
}

require_once '../includes/header.php';

if (!in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife'])) {
    echo '<div class="container"><div class="alert alert-danger">Acesso negado.</div></div>';
    require_once '../includes/footer.php';
    exit;
}

$stmt_user = $pdo->prepare("SELECT nome FROM usuarios WHERE id = ?");
$stmt_user->execute([$usuario_id]);
$usuario = $stmt_user->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    header("location: admin_notificacoes.php");
    exit;
}

$sql_check_column = "SHOW COLUMNS FROM almoxarifado_requisicoes_itens";
$stmt_check = $pdo->prepare($sql_check_column);
$stmt_check->execute();
$columns = $stmt_check->fetchAll(PDO::FETCH_ASSOC);

$column_name = 'produto_id';
foreach ($columns as $col) {
    if ($col['Field'] == 'material_id') {
        $column_name = 'material_id';
        break;
    } elseif ($col['Field'] == 'produto_id') {
        $column_name = 'produto_id';
        break;
    }
}

$sql = "
    SELECT 
        ar.id as requisicao_id,
        ar.data_requisicao,
        ar.status_notificacao,
        ar.justificativa,
        l.nome as local_nome
    FROM almoxarifado_requisicoes ar
    LEFT JOIN locais l ON ar.local_id = l.id
    WHERE ar.usuario_id = ?
    ORDER BY ar.data_requisicao DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$usuario_id]);
$requisicoes = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $sql_itens = "SELECT ari.quantidade_fornecida, m.nome as material_nome
                  FROM almoxarifado_requisicoes_itens ari
                  JOIN almoxarifado_materiais m ON ari.$column_name = m.id
                  WHERE ari.requisicao_id = ?";
    $stmt_itens = $pdo->prepare($sql_itens);
    $stmt_itens->execute([$row['requisicao_id']]);
    $itens = $stmt_itens->fetchAll(PDO::FETCH_ASSOC);
    $row['itens'] = $itens;
    $requisicoes[] = $row;
}
?>

<div class="container">
    <div class="almoxarifado-header">
        <h2>Requisições do Usuário: <?php echo htmlspecialchars($usuario['nome']); ?></h2>
        <?php
        $is_privileged_user = true;
        require_once 'menu_almoxarifado.php';
        ?>
    </div>
    
    <a href="admin_notificacoes.php" class="btn btn-secondary mb-3">Voltar</a>
    
    <?php if (empty($requisicoes)): ?>
        <div class="alert alert-info">
            Este usuário não possui requisições.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>Requisição</th>
                        <th>Data</th>
                        <th>Local</th>
                        <th>Status</th>
                        <th>Itens</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requisicoes as $req): ?>
                        <tr>
                            <td><strong>#<?php echo $req['requisicao_id']; ?></strong></td>
                            <td><?php echo date('d/m/Y H:i', strtotime($req['data_requisicao'])); ?></td>
                            <td><?php echo htmlspecialchars($req['local_nome']); ?></td>
                            <td>
                                <span class="badge badge-<?php 
                                    switch($req['status_notificacao']) {
                                        case 'pendente': echo 'warning'; break;
                                        case 'em_discussao': echo 'info'; break;
                                        case 'aprovada': echo 'success'; break;
                                        case 'rejeitada': echo 'danger'; break;
                                        case 'agendada': echo 'primary'; break;
                                        case 'concluida': echo 'secondary'; break;
                                        default: echo 'secondary';
                                    }
                                ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $req['status_notificacao'])); ?>
                                </span>
                            </td>
                            <td>
                                <ul class="mb-0">
                                    <?php foreach($req['itens'] as $item): ?>
                                        <li><?php echo $item['quantidade_fornecida']; ?> x <?php echo htmlspecialchars($item['material_nome']); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php
require_once '../includes/footer.php';
?>
