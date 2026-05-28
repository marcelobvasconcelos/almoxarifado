<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

if($_SESSION['permissao'] != 'Administrador' && $_SESSION['permissao'] != 'Dev'){
    die("Acesso negado. Apenas administradores podem acessar esta página.");
}

$mensagem = '';

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $tipo_termo = $_POST['tipo_termo'];
    $texto = $_POST['texto'];
    
    $sql = "UPDATE configuracoes_termos_responsabilidade SET texto = ?, atualizado_por = ?, data_atualizacao = NOW() WHERE tipo_termo = ?";
    $stmt = $pdo->prepare($sql);
    
    if($stmt->execute([$texto, $_SESSION['id'], $tipo_termo])){
        $mensagem = "Termo de responsabilidade atualizado com sucesso!";
    } else {
        $mensagem = "Erro ao atualizar termo.";
    }
}

$stmt_termos = $pdo->query("SELECT * FROM configuracoes_termos_responsabilidade ORDER BY tipo_termo");
$termos = $stmt_termos->fetchAll(PDO::FETCH_ASSOC);

require_once '../includes/header.php';
?>

<h2><i class="fas fa-cog"></i> Configurações de Termos de Responsabilidade</h2>

<div class="emprestimo-menu mb-4">
    <a href="dashboard.php" class="btn btn-success"><i class="fas fa-chart-line"></i> Dashboard</a>
    <a href="index.php" class="btn btn-secondary"><i class="fas fa-tasks"></i> Gerenciar Solicitações</a>
    <a href="configuracoes_termos.php" class="btn btn-primary active"><i class="fas fa-cog"></i> Configurar Termos</a>
</div>

<?php if($mensagem): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($mensagem); ?></div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header bg-info text-white">
        <strong>Instruções</strong>
    </div>
    <div class="card-body">
        <p>Aqui você pode editar os termos de responsabilidade que serão exibidos aos usuários ao solicitar empréstimos.</p>
        <ul>
            <li><strong>Termo Interno:</strong> Exibido quando o usuário seleciona "Uso Interno"</li>
            <li><strong>Termo Externo:</strong> Exibido quando o usuário seleciona "Uso Externo"</li>
        </ul>
        <p class="mb-0"><small>As alterações são aplicadas imediatamente em todas as novas solicitações.</small></p>
    </div>
</div>

<?php foreach($termos as $termo): ?>
<div class="card mb-4">
    <div class="card-header bg-warning">
        <strong>Termo de Responsabilidade - <?php echo $termo['tipo_termo'] == 'interno' ? 'Uso Interno' : 'Uso Externo'; ?></strong>
    </div>
    <div class="card-body">
        <form method="post">
            <input type="hidden" name="tipo_termo" value="<?php echo $termo['tipo_termo']; ?>">
            
            <div class="mb-3">
                <label class="form-label"><strong>Texto do Termo</strong></label>
                <textarea name="texto" class="form-control" rows="15" required><?php echo htmlspecialchars($termo['texto']); ?></textarea>
                <small class="form-text text-muted">Use \n para quebras de linha</small>
            </div>
            
            <div class="mb-3">
                <small class="text-muted">
                    Última atualização: <?php echo date('d/m/Y H:i', strtotime($termo['data_atualizacao'])); ?>
                </small>
            </div>
            
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i> Salvar Alterações
            </button>
        </form>
    </div>
</div>
<?php endforeach; ?>

<?php require_once '../includes/footer.php'; ?>
