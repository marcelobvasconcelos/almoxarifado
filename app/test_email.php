<?php
require_once 'includes/header.php';
require_once 'includes/email_helper.php';

// Verificar permissão (opcional, mas recomendado)
if (!isset($_SESSION['id'])) {
    echo "<div class='alert alert-danger'>Você precisa estar logado para acessar esta página.</div>";
    require_once 'includes/footer.php';
    exit;
}

$mensagem = '';
$tipo_alerta = '';
$log_content = '';
$log_file = __DIR__ . '/smtp_debug.log';

// Processar envio de e-mail
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['enviar_teste'])) {
    $email_destino = $_POST['email_destino'];
    $nome_destino = $_SESSION['nome']; // Usa o nome do usuário logado
    
    $assunto = "Teste de Envio - Sistema de Inventário";
    $corpo = "
        <h2>E-mail de Teste</h2>
        <p>Este é um e-mail de teste enviado pelo Sistema de Inventário.</p>
        <p>Se você recebeu esta mensagem, a configuração de SMTP está funcionando corretamente.</p>
        <p>Data/Hora: " . date('d/m/Y H:i:s') . "</p>
    ";

    if (EmailHelper::enviarEmail($email_destino, $nome_destino, $assunto, $corpo)) {
        $mensagem = "E-mail enviado com sucesso para <strong>$email_destino</strong>!";
        $tipo_alerta = "success";
    } else {
        $mensagem = "Falha ao enviar e-mail. Verifique o log abaixo para mais detalhes.";
        $tipo_alerta = "danger";
    }
}

// Processar limpeza de log
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['limpar_log'])) {
    if (file_exists($log_file)) {
        file_put_contents($log_file, '');
        $mensagem = "Log limpo com sucesso.";
        $tipo_alerta = "info";
    }
}

// Ler conteúdo do log
if (file_exists($log_file)) {
    $log_content = file_get_contents($log_file);
} else {
    $log_content = "Nenhum log encontrado.";
}
?>

<div class="container mt-4">
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h3 class="mb-0"><i class="fas fa-envelope"></i> Teste de Envio de E-mail</h3>
        </div>
        <div class="card-body">
            
            <?php if (!empty($mensagem)): ?>
                <div class="alert alert-<?php echo $tipo_alerta; ?>">
                    <?php echo $mensagem; ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="email_destino">Enviar para:</label>
                    <input type="email" class="form-control" id="email_destino" name="email_destino" value="<?php echo isset($_POST['email_destino']) ? htmlspecialchars($_POST['email_destino']) : (isset($_SESSION['email']) ? $_SESSION['email'] : ''); ?>" required>
                    <small class="form-text text-muted">Por padrão, preenchido com seu e-mail de cadastro.</small>
                </div>
                <button type="submit" name="enviar_teste" class="btn btn-success">
                    <i class="fas fa-paper-plane"></i> Enviar E-mail de Teste
                </button>
            </form>

            <hr class="my-4">

            <div class="d-flex justify-content-between align-items-center mb-2">
                <h4>Log de Depuração SMTP</h4>
                <form method="POST" action="" style="display: inline;">
                    <button type="submit" name="limpar_log" class="btn btn-sm btn-outline-danger">
                        <i class="fas fa-trash"></i> Limpar Log
                    </button>
                </form>
            </div>
            
            <div class="bg-dark text-light p-3 rounded" style="max-height: 400px; overflow-y: auto; font-family: monospace; font-size: 0.9em;">
                <pre class="m-0 text-white"><?php echo htmlspecialchars($log_content); ?></pre>
            </div>
            
            <div class="mt-3">
                <h5>Configurações Atuais (config/email_config.php):</h5>
                <ul class="list-group">
                    <li class="list-group-item"><strong>Host:</strong> <?php echo defined('SMTP_HOST') ? SMTP_HOST : 'Não definido'; ?></li>
                    <li class="list-group-item"><strong>Porta:</strong> <?php echo defined('SMTP_PORT') ? SMTP_PORT : 'Não definido'; ?></li>
                    <li class="list-group-item"><strong>Usuário:</strong> <?php echo defined('SMTP_USERNAME') ? SMTP_USERNAME : 'Não definido'; ?></li>
                    <li class="list-group-item"><strong>Segurança:</strong> <?php echo defined('SMTP_SECURE') ? SMTP_SECURE : 'Não definido'; ?></li>
                </ul>
            </div>

        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
