<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'config/db.php';

// Verifica se o usuário é administrador ou almoxarife
if(!isset($_SESSION["permissao"]) || !in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife'])){
    header("location: index.php");
    exit;
}

if(!isset($_GET['id']) || empty($_GET['id'])){
    header("location: locais.php?erro=exclusao_falhou");
    exit;
}

$id = (int)$_GET['id'];

// Buscar nome do local
$nome_local = 'Local';
$sql_nome = "SELECT nome FROM locais WHERE id = ?";
if($stmt_nome = mysqli_prepare($link, $sql_nome)){
    mysqli_stmt_bind_param($stmt_nome, "i", $id);
    mysqli_stmt_execute($stmt_nome);
    $result_nome = mysqli_stmt_get_result($stmt_nome);
    if($local_data = mysqli_fetch_assoc($result_nome)){
        $nome_local = $local_data['nome'];
    }
    mysqli_stmt_close($stmt_nome);
}

// Verificar se há itens neste local
$sql_check = "SELECT COUNT(*) as total FROM itens WHERE local_id = ? AND estado != 'Excluido'";
if($stmt_check = mysqli_prepare($link, $sql_check)){
    mysqli_stmt_bind_param($stmt_check, "i", $id);
    if(mysqli_stmt_execute($stmt_check)){
        $result_check = mysqli_stmt_get_result($stmt_check);
        $check_data = mysqli_fetch_assoc($result_check);
        $total_itens = $check_data['total'];
        mysqli_stmt_close($stmt_check);
        
        if($total_itens > 0){
            header("location: locais.php?erro=local_com_itens&id=" . $id . "&nome=" . urlencode($nome_local) . "&total=" . $total_itens);
            exit();
        }
    } else {
        mysqli_stmt_close($stmt_check);
        header("location: locais.php?erro=exclusao_falhou");
        exit();
    }
} else {
    header("location: locais.php?erro=exclusao_falhou");
    exit();
}

// Verificar se há movimentações vinculadas
$sql_check_mov = "SELECT COUNT(*) as total FROM movimentacoes WHERE local_origem_id = ? OR local_destino_id = ?";
if($stmt_check_mov = mysqli_prepare($link, $sql_check_mov)){
    mysqli_stmt_bind_param($stmt_check_mov, "ii", $id, $id);
    if(mysqli_stmt_execute($stmt_check_mov)){
        $result_check_mov = mysqli_stmt_get_result($stmt_check_mov);
        $check_mov = mysqli_fetch_assoc($result_check_mov);
        $total_mov = $check_mov['total'];
        mysqli_stmt_close($stmt_check_mov);
        
        if($total_mov > 0){
            // Se tem movimentações, redireciona para confirmação
            if(!isset($_GET['confirmar']) || $_GET['confirmar'] != 'sim'){
                header("location: locais.php?erro=local_com_movimentacoes&nome=" . urlencode($nome_local) . "&total=" . $total_mov . "&id=" . $id);
                exit();
            }
            // Se confirmou, exclui notificações das movimentações primeiro
            $sql_del_notif = "DELETE FROM notificacoes_movimentacao WHERE movimentacao_id IN (SELECT id FROM movimentacoes WHERE local_origem_id = ? OR local_destino_id = ?)";
            if($stmt_del_notif = mysqli_prepare($link, $sql_del_notif)){
                mysqli_stmt_bind_param($stmt_del_notif, "ii", $id, $id);
                mysqli_stmt_execute($stmt_del_notif);
                mysqli_stmt_close($stmt_del_notif);
            }
            
            // Depois exclui as movimentações
            $sql_del_mov = "DELETE FROM movimentacoes WHERE local_origem_id = ? OR local_destino_id = ?";
            if($stmt_del_mov = mysqli_prepare($link, $sql_del_mov)){
                mysqli_stmt_bind_param($stmt_del_mov, "ii", $id, $id);
                mysqli_stmt_execute($stmt_del_mov);
                mysqli_stmt_close($stmt_del_mov);
            }
        }
    } else {
        mysqli_stmt_close($stmt_check_mov);
    }
}

// Verificar se há requisições vinculadas
$sql_check_req = "SELECT COUNT(*) as total FROM almoxarifado_requisicoes WHERE local_id = ?";
if($stmt_check_req = mysqli_prepare($link, $sql_check_req)){
    mysqli_stmt_bind_param($stmt_check_req, "i", $id);
    if(mysqli_stmt_execute($stmt_check_req)){
        $result_check_req = mysqli_stmt_get_result($stmt_check_req);
        $check_req = mysqli_fetch_assoc($result_check_req);
        $total_req = $check_req['total'];
        mysqli_stmt_close($stmt_check_req);
        
        if($total_req > 0){
            header("location: locais.php?erro=local_com_dependencias&id=" . $id . "&nome=" . urlencode($nome_local) . "&msg=" . urlencode("Existem $total_req requisição(ões) do almoxarifado vinculadas a este local."));
            exit();
        }
    } else {
        mysqli_stmt_close($stmt_check_req);
    }
}
// Tentar excluir diretamente e capturar erro
try {
    $sql = "DELETE FROM locais WHERE id = ?";
    if($stmt = mysqli_prepare($link, $sql)){
        mysqli_stmt_bind_param($stmt, "i", $id);
        
        if(mysqli_stmt_execute($stmt)){
            mysqli_stmt_close($stmt);
            mysqli_close($link);
            header("location: locais.php?status=local_excluido&nome=" . urlencode($nome_local));
            exit();
        } else{
            $erro = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);
            mysqli_close($link);
            header("location: locais.php?erro=exclusao_falhou&msg=" . urlencode($erro));
            exit();
        }
    } else {
        $erro = mysqli_error($link);
        mysqli_close($link);
        header("location: locais.php?erro=exclusao_falhou&msg=" . urlencode($erro));
        exit();
    }
} catch (Exception $e) {
    mysqli_close($link);
    header("location: locais.php?erro=exclusao_falhou&msg=" . urlencode($e->getMessage()));
    exit();
}
?>