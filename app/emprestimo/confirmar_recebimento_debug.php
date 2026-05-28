<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$emprestimo_id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);

// Buscar empréstimo e item
// Verificar se as colunas existem antes de incluí-las na consulta
$col_check_resp = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'responsavel_temporario_id'")->fetchAll(PDO::FETCH_ASSOC);
$col_check_just = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'justificativa'")->fetchAll(PDO::FETCH_ASSOC);
$col_check_motivo = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'motivo_rejeicao'")->fetchAll(PDO::FETCH_ASSOC);
$col_check_auto = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'rejeitado_automaticamente'")->fetchAll(PDO::FETCH_ASSOC);

// Combinar as verificações para diferentes combinações de colunas
if(count($col_check_resp) > 0 && count($col_check_just) > 0 && count($col_check_motivo) > 0 && count($col_check_auto) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.motivo_rejeicao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_resp) > 0 && count($col_check_just) > 0 && count($col_check_motivo) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.motivo_rejeicao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_resp) > 0 && count($col_check_just) > 0 && count($col_check_auto) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_resp) > 0 && count($col_check_motivo) > 0 && count($col_check_auto) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.motivo_rejeicao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_just) > 0 && count($col_check_motivo) > 0 && count($col_check_auto) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.motivo_rejeicao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_resp) > 0 && count($col_check_just) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_resp) > 0 && count($col_check_motivo) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.data_resposta_prorrogacao, e.motivo_rejeicao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_resp) > 0 && count($col_check_auto) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_just) > 0 && count($col_check_motivo) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.motivo_rejeicao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_just) > 0 && count($col_check_auto) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_motivo) > 0 && count($col_check_auto) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.motivo_rejeicao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_resp) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.data_resposta_prorrogacao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_just) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_motivo) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.data_resposta_prorrogacao, e.motivo_rejeicao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else if(count($col_check_auto) > 0){
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
} else {
    $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.data_resposta_prorrogacao, e.local_uso_id, i.id as item_id, i.nome as item_nome, i.responsavel_id FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE e.id = ?";
}
$stmt = $pdo->prepare($sql);
$stmt->execute([$emprestimo_id]);
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emprestimo){
    header("location: index.php");
    exit;
}

// DEBUG: Exibir informações de permissão
error_log("DEBUG confirmar_recebimento - ID do usuário logado: " . $_SESSION['id'] . " | ID do responsável: " . $emprestimo['responsavel_id'] . " | Status: " . $emprestimo['status']);

// Apenas o responsável atual do item pode confirmar o recebimento
if($emprestimo['responsavel_id'] != $_SESSION['id']){
    // DEBUG: Exibir mensagem de redirecionamento
    error_log("DEBUG confirmar_recebimento - Permissão negada. Usuário não é responsável pelo item. Usuário: " . $_SESSION['id'] . ", Responsável: " . $emprestimo['responsavel_id']);
    // redirecionar para a página de detalhes local (mesmo diretório)
    header("location: detalhes.php?id=" . $emprestimo_id);
    exit;
}

error_log("DEBUG confirmar_recebimento - Usuário é o responsável, permitindo confirmação");

if($_SERVER['REQUEST_METHOD'] == 'POST'){
    try {
        // Usar transação para garantir consistência: atualizar empréstimo, histórico do item e disponibilidade
        $pdo->beginTransaction();

        // Atualizar empréstimo para Devolvido e set data_devolucao_real
        $sql_update = "UPDATE emprestimos SET status = 'Devolvido', data_devolucao_real = NOW() WHERE id = ?";
        $stmt_update = $pdo->prepare($sql_update);
        $stmt_update->execute([$emprestimo_id]);
        $affected = $stmt_update->rowCount();

        error_log("DEBUG confirmar_recebimento - UPDATE afetou $affected linhas");

        if($affected > 0){
            // Marcar item como disponível novamente e limpar responsavel_temporario_id (se existir)
            // Primeiro verificar se a coluna responsavel_temporario_id existe
            $col_check = $pdo->query("SHOW COLUMNS FROM itens LIKE 'responsavel_temporario_id'")->fetchAll(PDO::FETCH_ASSOC);
            if(count($col_check) > 0){
                $sql_item = "UPDATE itens SET disponivel_emprestimo = 1, responsavel_temporario_id = NULL WHERE id = ?";
            } else {
                $sql_item = "UPDATE itens SET disponivel_emprestimo = 1 WHERE id = ?";
            }
            $stmt_item = $pdo->prepare($sql_item);
            $stmt_item->execute([$emprestimo['item_id']]);

            // Registrar no histórico do item
            date_default_timezone_set('America/Sao_Paulo');
            $historico = "[DEVOLVIDO confirmado em " . date('d/m/Y H:i') . "] Recebido por: " . $_SESSION['nome'];
            // Verificar se a coluna historico_emprestimos existe antes de tentar atualizar
            $col_check = $pdo->query("SHOW COLUMNS FROM itens LIKE 'historico_emprestimos'")->fetchAll(PDO::FETCH_ASSOC);
            if(count($col_check) > 0){
                $sql_hist = "UPDATE itens SET historico_emprestimos = CONCAT(COALESCE(historico_emprestimos, ''), '\n', ?) WHERE id = ?";
                $stmt_hist = $pdo->prepare($sql_hist);
                $stmt_hist->execute([$historico, $emprestimo['item_id']]);
            }

            // Adicionar observação de confirmação
            $msg = "Responsável confirmou recebimento em " . date('d/m/Y H:i') . ".";
            $sql_obs = "UPDATE emprestimos SET observacao = CONCAT(COALESCE(observacao, ''), IF(observacao IS NULL OR observacao = '', '', '\n\n'), ?) WHERE id = ?";
            $stmt_obs = $pdo->prepare($sql_obs);
            $stmt_obs->execute([$msg, $emprestimo_id]);

            $pdo->commit();

            // If request is AJAX, return a small JSON response so the frontend can update UI without redirect
            $is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => true, 'msg' => 'confirmado', 'emprestimo_id' => $emprestimo_id]);
                exit;
            }

            header("location: detalhes.php?id=" . $emprestimo_id . "&msg=confirmado");
            exit;
        } else {
            $pdo->rollBack();
            // Nothing updated — respond with error for AJAX or fallback
            $is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'msg' => 'Nenhuma linha alterada']);
                exit;
            }
            // Non-AJAX fallback: redirect back with error
            header("location: detalhes.php?id=" . $emprestimo_id . "&msg=erro_confirmacao");
            exit;
        }

    } catch (Exception $ex) {
        if($pdo->inTransaction()) $pdo->rollBack();
        error_log("DEBUG confirmar_recebimento - Exceção: " . $ex->getMessage());
        // Return JSON error if AJAX, otherwise redirect with error
        $is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        if ($is_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'msg' => 'Exception: ' . $ex->getMessage()]);
            exit;
        }
        header("location: detalhes.php?id=" . $emprestimo_id . "&msg=erro_confirmacao");
        exit;
    }
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-check"></i> Confirmar Recebimento</h2>

<div class="card">
    <div class="card-header">Confirmar recebimento do item</div>
    <div class="card-body">
        <p><strong>Item:</strong> <?php echo htmlspecialchars($emprestimo['item_nome']); ?></p>
        <p><strong>Solicitante:</strong> <?php echo htmlspecialchars($emprestimo['solicitante_id']); ?></p>
        <p>Confirme que recebeu o item devolvido pelo solicitante.</p>

        <form method="post">
            <button type="submit" class="btn btn-success">Confirmar Recebimento</button>
            <a href="detalhes.php?id=<?php echo $emprestimo_id; ?>" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>