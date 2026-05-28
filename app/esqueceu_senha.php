<?php
// esqueceu_senha.php - Página para solicitar recuperação de senha

require_once "config/db.php";
require_once "includes/email_helper.php";

$nome_completo = $email = "";
$nome_completo_err = $email_err = $mensagem = "";
$tipo_mensagem = "";
$solicitacao_enviada = false;

// Processamento do formulário
if($_SERVER["REQUEST_METHOD"] == "POST" && !isset($_POST['solicitacao_enviada'])){
    // Validação do email (agora usamos apenas email)
    if(empty(trim($_POST["email"]))){
        $email_err = "Por favor, insira seu email.";
    } else{
        $email = trim($_POST["email"]);
    }

    // Verificar se não há erros antes de processar
    if(empty($email_err)){
        // Verificar se existe um usuário com esse email
        $sql = "SELECT id, nome, email, status FROM usuarios WHERE email = ?";

        if($stmt = mysqli_prepare($link, $sql)){
            mysqli_stmt_bind_param($stmt, "s", $param_email);

            $param_email = $email;

            if(mysqli_stmt_execute($stmt)){
                mysqli_stmt_store_result($stmt);

                if(mysqli_stmt_num_rows($stmt) == 1){
                    mysqli_stmt_bind_result($stmt, $id, $nome, $email_usuario, $status);
                    if(mysqli_stmt_fetch($stmt)){
                        if($status === 'aprovado'){
                            // Gerar token único
                            $token = bin2hex(random_bytes(50));
                            // Definir expiração para 1 hora a partir de agora
                            $expiracao = date('Y-m-d H:i:s', strtotime('+1 hour'));

                            // Atualizar o usuário com o token e a expiração
                            $sql_update = "UPDATE usuarios SET token_recuperacao = ?, token_expiracao = ? WHERE id = ?";
                            
                            if($stmt_update = mysqli_prepare($link, $sql_update)){
                                mysqli_stmt_bind_param($stmt_update, "ssi", $token, $expiracao, $id);
                                
                                if(mysqli_stmt_execute($stmt_update)){
                                    // Enviar e-mail com o link de recuperação
                                    if(EmailHelper::emailRecuperarSenha($email, $nome, $token)){
                                        $mensagem = "Um link para redefinir sua senha foi enviado para o seu e-mail. Verifique sua caixa de entrada (e spam). O link expira em 1 hora.";
                                        $tipo_mensagem = "success";
                                        $solicitacao_enviada = true;
                                    } else {
                                        $mensagem = "Erro ao enviar o e-mail. Por favor, tente novamente mais tarde.";
                                        $tipo_mensagem = "danger";
                                    }
                                } else{
                                    $mensagem = "Oops! Algo deu errado ao processar sua solicitação. Por favor, tente novamente mais tarde.";
                                    $tipo_mensagem = "danger";
                                }
                                mysqli_stmt_close($stmt_update);
                            }
                        } elseif($status === 'pendente'){
                            $mensagem = "Sua conta ainda está pendente de aprovação. Aguarde a aprovação do administrador.";
                            $tipo_mensagem = "warning";
                        } else {
                            $mensagem = "Sua conta está inativa ou foi rejeitada. Entre em contato com o suporte.";
                            $tipo_mensagem = "danger";
                        }
                    }
                } else{
                    $mensagem = "Não foi encontrado nenhum usuário com esse email.";
                    $tipo_mensagem = "danger";
                }
            } else{
                $mensagem = "Oops! Algo deu errado. Por favor, tente novamente mais tarde.";
                $tipo_mensagem = "danger";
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
    <title>Recuperar Senha</title>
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
        .login-wrapper {
            background-color: rgba(255, 255, 255, 0.9);
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }
    </style>
</head>
<body>
    <div class="login-wrapper">
        <h2>Recuperar Senha</h2>
        
        <?php 
        if(!empty($mensagem)){
            $classe_alerta = !empty($tipo_mensagem) ? 'alert-' . $tipo_mensagem : 'alert-info';
            echo '<div class="alert ' . $classe_alerta . '">' . $mensagem . '</div>';
        }
        ?>
        
        <?php if(!$solicitacao_enviada): ?>
            <p>Por favor, preencha os campos abaixo para solicitar a recuperação de sua senha.</p>
            
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
                <div class="form-group">
                    <label>Nome Completo</label>
                    <input type="text" name="nome_completo" class="<?php echo (!empty($nome_completo_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $nome_completo; ?>">
                    <span class="invalid-feedback"><?php echo $nome_completo_err; ?></span>
                </div>    
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" class="<?php echo (!empty($email_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $email; ?>">
                    <span class="invalid-feedback"><?php echo $email_err; ?></span>
                </div>
                <div class="form-group">
                    <input type="submit" class="btn btn-primary" value="Enviar Solicitação">
                </div>
                <p><a href="login.php">Voltar para o login</a></p>
            </form>
        <?php else: ?>
            <p><a href="login.php">Voltar para o login</a></p>
        <?php endif; ?>
    </div>
</body>
</html>
