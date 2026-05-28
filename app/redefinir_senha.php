<?php
require_once "config/db.php";

$token = $_GET['token'] ?? '';
$nova_senha = $confirmar_senha = "";
$senha_err = $token_err = "";
$sucesso = false;

if(empty($token)) {
    $token_err = "Token invalido.";
} else {
    // Verificar token
    $sql = "SELECT id, nome, email FROM usuarios WHERE token_recuperacao = ? AND token_expiracao > NOW()";
    if($stmt = mysqli_prepare($link, $sql)) {
        mysqli_stmt_bind_param($stmt, "s", $token);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        
        if(mysqli_stmt_num_rows($stmt) != 1) {
            $token_err = "Token invalido ou expirado.";
        } else {
            mysqli_stmt_bind_result($stmt, $user_id, $user_nome, $user_email);
            mysqli_stmt_fetch($stmt);
        }
        mysqli_stmt_close($stmt);
    }
}

if($_SERVER["REQUEST_METHOD"] == "POST" && empty($token_err)) {
    if(empty(trim($_POST["nova_senha"]))) {
        $senha_err = "Por favor, insira a nova senha.";
    } elseif(strlen(trim($_POST["nova_senha"])) < 6) {
        $senha_err = "A senha deve ter pelo menos 6 caracteres.";
    } else {
        $nova_senha = trim($_POST["nova_senha"]);
    }
    
    if(empty(trim($_POST["confirmar_senha"]))) {
        $senha_err = "Por favor, confirme a senha.";
    } else {
        $confirmar_senha = trim($_POST["confirmar_senha"]);
        if($nova_senha != $confirmar_senha) {
            $senha_err = "As senhas nao coincidem.";
        }
    }
    
    if(empty($senha_err)) {
        $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
        $sql = "UPDATE usuarios SET senha = ?, token_recuperacao = NULL, token_expiracao = NULL, senha_temporaria = 0 WHERE id = ?";
        
        if($stmt = mysqli_prepare($link, $sql)) {
            mysqli_stmt_bind_param($stmt, "si", $senha_hash, $user_id);
            
            if(mysqli_stmt_execute($stmt)) {
                // Enviar email de confirmacao
                require_once 'includes/email_helper.php';
                EmailHelper::emailSenhaAlterada($user_email, $user_nome);
                
                $sucesso = true;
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
    <title>Redefinir Senha</title>
    <link rel="stylesheet" href="/css/style.css">
    <style>
        body {
            background-image: url('/uast.png');
            background-size: cover;
            background-position: center;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-wrapper {
            background-color: rgba(255, 255, 255, 0.9);
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            max-width: 400px;
        }
    </style>
</head>
<body>
    <div class="login-wrapper">
        <h2>Redefinir Senha</h2>
        
        <?php if(!empty($token_err)): ?>
            <div class="alert alert-danger"><?php echo $token_err; ?></div>
            <p><a href="esqueceu_senha.php">Solicitar novo link</a></p>
        <?php elseif($sucesso): ?>
            <div class="alert alert-success">Senha alterada com sucesso!</div>
            <p><a href="login.php">Fazer login</a></p>
        <?php else: ?>
            <form method="post">
                <div class="form-group">
                    <label>Nova Senha</label>
                    <input type="password" name="nova_senha" required>
                </div>
                <div class="form-group">
                    <label>Confirmar Senha</label>
                    <input type="password" name="confirmar_senha" required>
                    <span class="invalid-feedback"><?php echo $senha_err; ?></span>
                </div>
                <div class="form-group">
                    <input type="submit" class="btn btn-primary" value="Redefinir Senha">
                </div>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>

