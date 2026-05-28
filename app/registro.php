<?php
require_once "config/db.php";
$nome = $email = $siape = "";
$nome_err = $email_err = $siape_err = "";
$registro_sucesso = "";

if($_SERVER["REQUEST_METHOD"] == "POST"){

    // Valida nome
    if(empty(trim($_POST["nome"]))){
        $nome_err = "Por favor, insira seu nome.";
    } else {
        $nome = trim($_POST["nome"]);
    }

    // Valida email
    if(empty(trim($_POST["email"]))){
        $email_err = "Por favor, insira um email.";
    } else {
        // Verifica se o email já existe
        $sql = "SELECT id FROM usuarios WHERE email = ?";
        if($stmt = mysqli_prepare($link, $sql)){
            mysqli_stmt_bind_param($stmt, "s", $param_email);
            $param_email = trim($_POST["email"]);
            if(mysqli_stmt_execute($stmt)){
                mysqli_stmt_store_result($stmt);
                if(mysqli_stmt_num_rows($stmt) == 1){
                    $email_err = "Este email já está em uso.";
                } else {
                    $email = trim($_POST["email"]);
                }
            } else {
                echo "Oops! Algo deu errado. Por favor, tente novamente mais tarde.";
            }
            mysqli_stmt_close($stmt);
        }
    }

    // Valida siape
    if(empty(trim($_POST["siape"]))){
        $siape_err = "Por favor, insira o SIAPE.";
    } else {
        $siape = trim($_POST["siape"]);
    }

    // Se não houver erros, insere no banco de dados
    if(empty($nome_err) && empty($email_err) && empty($siape_err)){
        // Obter o ID do perfil 'Visualizador'
        $permissao_id = null;
        $sql_perfil = "SELECT id FROM perfis WHERE nome = 'Visualizador'";
        if($result_perfil = mysqli_query($link, $sql_perfil)){
            $row_perfil = mysqli_fetch_assoc($result_perfil);
            if($row_perfil) {
                $permissao_id = $row_perfil['id'];
            } else {
                // Fallback caso o perfil 'Visualizador' não exista
                $permissao_id = 3; // Assumindo que 3 é o ID do Visualizador
            }
        }

        // Gerar token de verificação
        $token = bin2hex(random_bytes(32));
        $expiracao = date('Y-m-d H:i:s', strtotime('+24 hours'));

        // Gerar uma senha temporária aleatória para satisfazer a restrição NOT NULL do banco
        // O usuário irá definir sua senha real depois via email
        $senha_dummy = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

        // Inserir usuário com status 'aguardando_verificacao' e senha temporária
        $sql = "INSERT INTO usuarios (nome, email, siape, senha, permissao_id, status, token_recuperacao, token_expiracao) VALUES (?, ?, ?, ?, ?, 'aguardando_verificacao', ?, ?)";
        
        if($stmt = mysqli_prepare($link, $sql)){
            mysqli_stmt_bind_param($stmt, "ssssiss", $param_nome, $param_email, $param_siape, $param_senha, $permissao_id, $token, $expiracao);
            
            $param_nome = $nome;
            $param_email = $email;
            $param_siape = $siape;
            $param_senha = $senha_dummy;
            
            if(mysqli_stmt_execute($stmt)){
                $registro_sucesso = "Cadastro iniciado! Verifique seu email para definir sua senha e concluir o registro.";
                
                // Enviar email de definição de senha
                require_once 'includes/email_helper.php';
                EmailHelper::emailDefinirSenha($param_email, $param_nome, $token);

                // Limpa os campos após o sucesso
                $_POST = array();
                $nome = $email = $siape = "";
            } else {
                echo "Oops! Algo deu errado. Por favor, tente novamente mais tarde.";
            }
            mysqli_stmt_close($stmt);
        }
    }
    mysqli_close($link);
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Registrar</title>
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
        .registro-wrapper {
            background-color: rgba(255, 255, 255, 0.9);
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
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
        <div>Processando cadastro e enviando email...</div>
        <div style="font-size: 0.9em; margin-top: 5px;">Isso pode levar alguns segundos.</div>
    </div>

    <div class="registro-wrapper">
        <h2>Registrar Nova Conta</h2>
        <p>Preencha o formulário para criar uma conta. Sua conta precisará ser aprovada por um administrador.</p>

        <?php 
        if(!empty($registro_sucesso)){
            echo '<div class="alert alert-success">' . $registro_sucesso . '</div>';
        }
        ?>

        <form id="registro-form" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
            <div class="form-group">
                <label>Nome Completo</label>
                <input type="text" name="nome" class="<?php echo (!empty($nome_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $nome; ?>" required>
                <span class="invalid-feedback"><?php echo $nome_err; ?></span>
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" class="<?php echo (!empty($email_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $email; ?>" required>
                <span class="invalid-feedback"><?php echo $email_err; ?></span>
            </div>    

            <div class="form-group">
                <label>SIAPE</label>
                <input type="text" name="siape" class="<?php echo (!empty($siape_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $siape; ?>" required>
                <span class="invalid-feedback"><?php echo $siape_err; ?></span>
            </div>    

            <div class="form-group">
                <input type="submit" class="btn btn-primary" value="Registrar">
            </div>
            <p>Já tem uma conta? <a href="login.php">Faça o login aqui</a>.</p>
        </form>
    </div>

    <script>
        document.getElementById('registro-form').addEventListener('submit', function(e) {
            // Show loading overlay
            document.getElementById('loading-overlay').style.display = 'flex';
            
            // Disable submit button to prevent double submission
            this.querySelector('input[type="submit"]').disabled = true;
            this.querySelector('input[type="submit"]').value = 'Processando...';
        });
    </script>
</body>
</html>

