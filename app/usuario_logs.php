<?php
require_once 'config/db.php';

// Apenas Dev pode acessar
if(!isset($_SESSION["loggedin"]) || $_SESSION["permissao"] != 'Dev'){
    header("location: dashboard.php");
    exit;
}

if(!isset($_GET['id']) || !ctype_digit($_GET['id'])){
    header("location: usuarios.php");
    exit;
}

$usuario_id = $_GET['id'];

// Buscar informações do usuário
$sql_user = "SELECT nome, email FROM usuarios WHERE id = ?";
$stmt_user = mysqli_prepare($link, $sql_user);
mysqli_stmt_bind_param($stmt_user, "i", $usuario_id);
mysqli_stmt_execute($stmt_user);
$result_user = mysqli_stmt_get_result($stmt_user);
$usuario = mysqli_fetch_assoc($result_user);
mysqli_stmt_close($stmt_user);

if(!$usuario){
    header("location: usuarios.php");
    exit;
}

// Buscar logs do usuário
$sql_logs = "SELECT l.*, IF(u.status = 'excluido', CONCAT(u.nome, ' (Excluído)'), u.nome) as executado_por_nome 
             FROM usuarios_logs l 
             JOIN usuarios u ON l.executado_por = u.id 
             WHERE l.usuario_id = ? 
             ORDER BY l.data_acao DESC";
$stmt_logs = mysqli_prepare($link, $sql_logs);
mysqli_stmt_bind_param($stmt_logs, "i", $usuario_id);
mysqli_stmt_execute($stmt_logs);
$result_logs = mysqli_stmt_get_result($stmt_logs);

require_once 'includes/header.php';
?>

<h2>Logs de Auditoria - <?php echo htmlspecialchars($usuario['nome']); ?></h2>
<p><strong>Email:</strong> <?php echo htmlspecialchars($usuario['email']); ?></p>

<a href="usuarios.php" class="btn btn-default" style="margin-bottom: 20px;">← Voltar para Usuários</a>

<?php if(mysqli_num_rows($result_logs) > 0): ?>
<table class="table">
    <thead>
        <tr>
            <th>Data/Hora</th>
            <th>Ação</th>
            <th>Campo</th>
            <th>Valor Anterior</th>
            <th>Valor Novo</th>
            <th>Motivo</th>
            <th>Executado Por</th>
        </tr>
    </thead>
    <tbody>
        <?php while($log = mysqli_fetch_assoc($result_logs)): ?>
        <tr>
            <td><?php echo date('d/m/Y H:i:s', strtotime($log['data_acao'])); ?></td>
            <td>
                <?php 
                $badges = [
                    'aprovado' => '<span class="badge" style="background: #28a745;">Aprovado</span>',
                    'rejeitado' => '<span class="badge" style="background: #dc3545;">Rejeitado</span>',
                    'editado' => '<span class="badge" style="background: #ffc107;">Editado</span>',
                    'pendente' => '<span class="badge" style="background: #6c757d;">Pendente</span>'
                ];
                echo isset($badges[$log['acao']]) ? $badges[$log['acao']] : $log['acao'];
                ?>
            </td>
            <td><?php echo htmlspecialchars($log['campo_alterado'] ?? '-'); ?></td>
            <td><?php echo htmlspecialchars($log['valor_anterior'] ?? '-'); ?></td>
            <td><?php echo htmlspecialchars($log['valor_novo'] ?? '-'); ?></td>
            <td><?php echo htmlspecialchars($log['motivo'] ?? '-'); ?></td>
            <td><?php echo htmlspecialchars($log['executado_por_nome']); ?></td>
        </tr>
        <?php endwhile; ?>
    </tbody>
</table>
<?php else: ?>
<div class="alert alert-info">Nenhum log encontrado para este usuário.</div>
<?php endif; ?>

<?php
mysqli_stmt_close($stmt_logs);
mysqli_close($link);
require_once 'includes/footer.php';
?>
