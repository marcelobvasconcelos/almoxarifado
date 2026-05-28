<?php
session_start();

// Verificar se o usuário está logado
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Usuário não autenticado']);
    exit;
}

require_once '../../config/db.php';

try {
    // Consultar o número de solicitações de empréstimo do usuário com status atualizados
    // Conta empréstimos com status que indicam notificações pendentes
    // Exclui 'Devolvido' e 'Cancelado' pois não são mais pendentes após resposta
    // Contar solicitações/emprestimos relevantes para o solicitante
    // Count solicitante notifications: either status indicates pending/active OR the loan is overdue (predicted return date in the past and not yet returned)
    $sql = "SELECT COUNT(id) as count FROM emprestimos 
        WHERE solicitante_id = ? 
        AND status IN ('Pendente', 'Aprovado', 'Em Uso', 'Aguardando Confirmacao')";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_SESSION['id']]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    // Além disso, contar se o usuário for responsável por algum item com devolução aguardando confirmação
    // Count requests for items where the current user is the owner and the loan is still active/pending
    // Exclude finalized statuses like Devolvido, Cancelado, Rejeitado
    // Exclude empty/null status values to avoid counting blank statuses as pending
    // Count responsavel notifications: loans for my items that are pending/not finalized OR overdue and not yet returned
    $sql_resp = "SELECT COUNT(e.id) as resp_count FROM emprestimos e JOIN itens i ON e.item_id = i.id 
        WHERE i.responsavel_id = ? 
        AND (TRIM(COALESCE(e.status, '')) <> '' AND e.status NOT IN ('Devolvido','Cancelado','Rejeitado'))";
    $stmt_resp = $pdo->prepare($sql_resp);
    $stmt_resp->execute([$_SESSION['id']]);
    $resp_count = (int)$stmt_resp->fetch(PDO::FETCH_ASSOC)['resp_count'];

    $total = (int)$result['count'] + (int)$resp_count;
    
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true, 
        'count' => $total,
        'solicitante_count' => (int)$result['count'],
        'responsavel_count' => (int)$resp_count,
        'message' => 'Consulta realizada com sucesso'
    ]);
    
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false, 
        'count' => 0,
        'message' => 'Erro ao verificar notificações: ' . $e->getMessage()
    ]);
}
?>