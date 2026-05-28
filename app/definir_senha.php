<?php
require_once "config/db.php";
require_once 'includes/email_helper.php';

$senha = $confirmar_senha = "";
$senha_err = $confirmar_senha_err = "";
$token_err = "";
$sucesso = false;

// Verificar token
if (isset($_GET['token'])) {
    $token = $_GET['token'];
    
    // Verificar se o token é válido e não expirou
    $sql = "SELECT id, nome, email FROM usuarios WHERE token_recuperacao = ? AND token_expiracao > NOW() AND status = 'aguardando_verificacao'";
    
    if ($stmt = mysqli_prepare($link, $sql)) {
        mysqli_stmt_bind_param($stmt, "s", $token);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        
        if (mysqli_stmt_num_rows($stmt) == 1) {
            mysqli_stmt_bind_result($stmt, $id, $nome, $email);
            mysqli_stmt_fetch($stmt);
        } else {
            $token_err = "Este link de verificação é inválido ou expirou.";
        }
        mysqli_stmt_close($stmt);
    }
} else {
    $token_err = "Nenhum token fornecido.";
}

// Processar formulário
if ($_SERVER["REQUEST_METHOD"] == "POST" && empty($token_err)) {
    // Validar senha
    if (empty(trim($_POST["senha"]))) {
        $senha_err = "Por favor, insira uma senha.";     
    } elseif (strlen(trim($_POST["senha"])) < 6) {
        $senha_err = "A senha deve ter no mínimo 6 caracteres.";
    } else {
        $senha = trim($_POST["senha"]);
    }
    
    // Validar confirmação de senha
    if (empty(trim($_POST["confirmar_senha"]))) {
        $confirmar_senha_err = "Por favor, confirme a senha.";     
    } else {
        $confirmar_senha = trim($_POST["confirmar_senha"]);
        if (empty($senha_err) && ($senha != $confirmar_senha)) {
            $confirmar_senha_err = "As senhas não conferem.";
        }
    }
    
    // Se não houver erros, atualizar o usuário
    if (empty($senha_err) && empty($confirmar_senha_err)) {
        $sql = "UPDATE usuarios SET senha = ?, status = 'pendente', token_recuperacao = NULL, token_expiracao = NULL WHERE id = ?";
        
        if ($stmt = mysqli_prepare($link, $sql)) {
            $param_senha = password_hash($senha, PASSWORD_DEFAULT);
            mysqli_stmt_bind_param($stmt, "si", $param_senha, $id);
            
            if (mysqli_stmt_execute($stmt)) {
                $sucesso = true;
                
                // Notificar administradores
                // Buscar emails de administradores
                $sql_admins = "SELECT nome, email FROM usuarios WHERE permissao_id = (SELECT id FROM perfis WHERE nome = 'Administrador')";
                $result_admins = mysqli_query($link, $sql_admins);
                
                while ($admin = mysqli_fetch_assoc($result_admins)) {
                    EmailHelper::emailNovoUsuarioPendente($admin['email'], $admin['nome'], $nome, $email);
                }
                
            } else {
                echo "Oops! Algo deu errado. Por favor, tente novamente mais tarde.";
            }
            mysqli_stmt_close($stmt);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Definir Senha</title>
    <link rel="stylesheet" href="/css/style.css">
    <style>
        body {
            background-image: url('/uast.png');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            height: 100vh;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .wrapper {
            background-color: rgba(255, 255, 255, 0.9);
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            width: 350px;
            position: relative;
        }
        /* Loading Overlay */
        #loading-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            justify-content: center;
            align-items: center;
            flex-direction: column;
            color: white;
        }
        .spinner {
            border: 5px solid #f3f3f3;
            border-top: 5px solid #3498db;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            animation: spin 1s linear infinite;
            margin-bottom: 15px;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div id="loading-overlay">
        <div class="spinner"></div>
        <div>Definindo senha e notificando administrador...</div>
        <div style="font-size: 0.9em; margin-top: 5px;">Isso pode levar alguns segundos.</div>
    </div>

    <div class="wrapper">
        <?php if ($sucesso): ?>
            <div class="alert alert-success">
                <h2>Senha Definida!</h2>
                <p>Sua conta foi verificada e agora está <strong>pendente de aprovação</strong> pelo administrador.</p>
                <p>Você receberá um email assim que seu acesso for liberado.</p>
                <a href="login.php" class="btn btn-primary">Voltar para Login</a>
            </div>
        <?php elseif (!empty($token_err)): ?>
            <div class="alert alert-danger">
                <h2>Erro</h2>
                <p><?php echo $token_err; ?></p>
                <a href="registro.php" class="btn btn-primary">Voltar para Registro</a>
            </div>
        <?php else: ?>
            <h2>Definir Senha</h2>
            <p>Por favor, defina sua senha para concluir o cadastro.</p>
            <form id="senha-form" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?token=' . $token; ?>" method="post">
                <div class="form-group">
                    <label>Nova Senha</label>
                    <input type="password" name="senha" class="form-control <?php echo (!empty($senha_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $senha; ?>">
                    <span class="invalid-feedback"><?php echo $senha_err; ?></span>
                </div>
                <div class="form-group">
                    <label>Confirmar Senha</label>
                    <input type="password" name="confirmar_senha" class="form-control <?php echo (!empty($confirmar_senha_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $confirmar_senha; ?>">
                    <span class="invalid-feedback"><?php echo $confirmar_senha_err; ?></span>
                </div>
                <div class="form-group">
                    <input type="submit" class="btn btn-primary" value="Definir Senha">
                </div>
            </form>
        <?php endif; ?>
    </div>

    <script>
        const form = document.getElementById('senha-form');
        if (form) {
            form.addEventListener('submit', function(e) {
                // Show loading overlay
                document.getElementById('loading-overlay').style.display = 'flex';
                
                // Disable submit button to prevent double submission
                this.querySelector('input[type="submit"]').disabled = true;
                this.querySelector('input[type="submit"]').value = 'Processando...';
            });
        }
    </script>
</body>
</html>

