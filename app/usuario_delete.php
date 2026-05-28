<?php
session_start();
require_once 'config/db.php';

// Validação da sessão e permissão
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || $_SESSION["permissao"] != 'Administrador'){
    header("location: usuarios.php");
    exit;
}

// Validação do ID do usuário
if(!isset($_GET['id']) || empty(trim($_GET['id'])) || !ctype_digit($_GET['id'])){
    header("location: usuarios.php");
    exit;
}

$id = $_GET['id'];

// Impede que o administrador se auto-exclua
if($id == $_SESSION['id']){
    header("location: usuarios.php?erro=auto_exclusao");
    exit;
}

// Buscar nome atual do usuário para renomear
$sql_nome = "SELECT nome FROM usuarios WHERE id = ?";
$usuario_atual = [];
if($stmt_nome = mysqli_prepare($link, $sql_nome)){
    mysqli_stmt_bind_param($stmt_nome, "i", $id);
    mysqli_stmt_execute($stmt_nome);
    $result_nome = mysqli_stmt_get_result($stmt_nome);
    $usuario_atual = mysqli_fetch_assoc($result_nome);
    mysqli_stmt_close($stmt_nome);
}

if(!$usuario_atual){
    header("location: usuarios.php");
    exit;
}

// Verifica se o usuário possui itens sob sua responsabilidade
$sql_check_itens = "SELECT COUNT(*) as total FROM itens WHERE responsavel_id = ? AND estado != 'Excluido'";
if($stmt_check = mysqli_prepare($link, $sql_check_itens)){
    mysqli_stmt_bind_param($stmt_check, "i", $id);
    mysqli_stmt_execute($stmt_check);
    $result_check = mysqli_stmt_get_result($stmt_check);
    $itens_count = mysqli_fetch_assoc($result_check);
    mysqli_stmt_close($stmt_check);

    if($itens_count['total'] > 0){
        header("location: usuarios.php?erro=possui_itens");
        exit;
    }
}

// Soft Delete: Marca como excluído mas PRESERVA O NOME original
// $novo_nome = "Usuário Excluído - " . $usuario_atual['nome']; // REMOVIDO: Nome original mantido
$novo_email = "excluido_" . $id . "_" . time() . "@excluido.com"; // Email único para liberar o original se necessário
$senha_invalida = password_hash(uniqid(), PASSWORD_DEFAULT); // Invalida o login

$sql = "UPDATE usuarios SET status = 'excluido', email = ?, senha = ? WHERE id = ?";

if($stmt = mysqli_prepare($link, $sql)){
    mysqli_stmt_bind_param($stmt, "ssi", $novo_email, $senha_invalida, $id);
    
    if(mysqli_stmt_execute($stmt)){
        // Registrar log da exclusão
        $log_sql = "INSERT INTO usuarios_logs (usuario_id, acao, campo_alterado, valor_novo, executado_por) VALUES (?, 'exclusao', 'status', 'excluido', ?)";
        if($stmt_log = mysqli_prepare($link, $log_sql)){
            mysqli_stmt_bind_param($stmt_log, "ii", $id, $_SESSION['id']);
            mysqli_stmt_execute($stmt_log);
            mysqli_stmt_close($stmt_log);
        }

        header("location: usuarios.php?status=usuario_excluido");
        exit;
    } else{
        header("location: usuarios.php?erro=exclusao_falhou");
        exit;
    }
    mysqli_stmt_close($stmt);
} else {
    header("location: usuarios.php?erro=preparacao_falhou");
    exit;
}

mysqli_close($link);
?>