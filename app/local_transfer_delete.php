<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'config/db.php';

// Verifica se o usuário tem permissão
if(!isset($_SESSION["permissao"]) || !in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife'])){
    header("location: index.php");
    exit;
}

if($_SERVER['REQUEST_METHOD'] == 'POST'){
    $id_antigo = isset($_POST['id_local_antigo']) ? (int)$_POST['id_local_antigo'] : 0;
    $id_novo = isset($_POST['id_local_novo']) ? (int)$_POST['id_local_novo'] : 0;
    $nome_antigo = isset($_POST['nome_local_antigo']) ? $_POST['nome_local_antigo'] : 'Local';

    if($id_antigo <= 0 || $id_novo <= 0 || $id_antigo == $id_novo){
        header("location: locais.php?erro=exclusao_falhou&msg=" . urlencode("Parâmetros inválidos para a transferência."));
        exit;
    }

    try {
        // Iniciar transação p/ evitar inconsistências
        mysqli_begin_transaction($link);

        // 1. Atualizar requisições do almoxarifado
        $sql1 = "UPDATE almoxarifado_requisicoes SET local_id = ? WHERE local_id = ?";
        $stmt1 = mysqli_prepare($link, $sql1);
        mysqli_stmt_bind_param($stmt1, "ii", $id_novo, $id_antigo);
        mysqli_stmt_execute($stmt1);
        mysqli_stmt_close($stmt1);

        // 2. Atualizar itens
        $sql2 = "UPDATE itens SET local_id = ? WHERE local_id = ?";
        $stmt2 = mysqli_prepare($link, $sql2);
        mysqli_stmt_bind_param($stmt2, "ii", $id_novo, $id_antigo);
        mysqli_stmt_execute($stmt2);
        mysqli_stmt_close($stmt2);

        // 3. Atualizar movimentações (origem)
        $sql3 = "UPDATE movimentacoes SET local_origem_id = ? WHERE local_origem_id = ?";
        $stmt3 = mysqli_prepare($link, $sql3);
        mysqli_stmt_bind_param($stmt3, "ii", $id_novo, $id_antigo);
        mysqli_stmt_execute($stmt3);
        mysqli_stmt_close($stmt3);

        // 4. Atualizar movimentações (destino)
        $sql4 = "UPDATE movimentacoes SET local_destino_id = ? WHERE local_destino_id = ?";
        $stmt4 = mysqli_prepare($link, $sql4);
        mysqli_stmt_bind_param($stmt4, "ii", $id_novo, $id_antigo);
        mysqli_stmt_execute($stmt4);
        mysqli_stmt_close($stmt4);

        // 5. Atualizar almoxarifado_materiais
        $sql5 = "UPDATE almoxarifado_materiais SET local_id = ? WHERE local_id = ?";
        $stmt5 = mysqli_prepare($link, $sql5);
        mysqli_stmt_bind_param($stmt5, "ii", $id_novo, $id_antigo);
        mysqli_stmt_execute($stmt5);
        mysqli_stmt_close($stmt5);

        // 6. Atualizar rascunhos_itens
        $sql6 = "UPDATE rascunhos_itens SET local_id = ? WHERE local_id = ?";
        $stmt6 = mysqli_prepare($link, $sql6);
        mysqli_stmt_bind_param($stmt6, "ii", $id_novo, $id_antigo);
        mysqli_stmt_execute($stmt6);
        mysqli_stmt_close($stmt6);

        // 7. Atualizar emprestimos (local_uso)
        $sql7 = "UPDATE emprestimos SET local_uso_id = ? WHERE local_uso_id = ?";
        $stmt7 = mysqli_prepare($link, $sql7);
        mysqli_stmt_bind_param($stmt7, "ii", $id_novo, $id_antigo);
        mysqli_stmt_execute($stmt7);
        mysqli_stmt_close($stmt7);

        // 8. Opcionalmente: se as requisições possuírem outros campos, ou outras tabelas
        // que referenciem o local_id. Com a verificação de Schema que fizemos, essas são todas elas.
        
        // Excluir Notificações de movimentação que referenciam o local antigo não precisa, 
        // já que agora as movimentações pertencem ao local NOVO. A referência é pelo movimentacao_id.

        // Por fim, Tentar excluir o local que agora está vazio de dependências
        $sql_del = "DELETE FROM locais WHERE id = ?";
        $stmt_del = mysqli_prepare($link, $sql_del);
        mysqli_stmt_bind_param($stmt_del, "i", $id_antigo);
        $exec_del = mysqli_stmt_execute($stmt_del);
        
        if(!$exec_del){
            throw new Exception(mysqli_stmt_error($stmt_del));
        }
        mysqli_stmt_close($stmt_del);

        // Commitar
        mysqli_commit($link);
        mysqli_close($link);
        
        header("location: locais.php?status=local_excluido&nome=" . urlencode($nome_antigo));
        exit();

    } catch (Exception $e) {
        mysqli_rollback($link);
        mysqli_close($link);
        header("location: locais.php?erro=exclusao_falhou&msg=" . urlencode("Erro ao transferir dependências: " . $e->getMessage()));
        exit();
    }
} else {
    header("location: locais.php");
    exit;
}
?>
