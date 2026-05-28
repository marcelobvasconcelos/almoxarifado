<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    echo json_encode(['success' => false, 'message' => 'Não autorizado']);
    exit;
}

try {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    if(json_last_error() !== JSON_ERROR_NONE){
        throw new Exception('Erro ao decodificar JSON: ' . json_last_error_msg());
    }
    
    $item_ids = $data['item_ids'] ?? [];
    $disponivel = $data['disponivel'] ?? true;

    if(empty($item_ids)){
        echo json_encode(['success' => false, 'message' => 'Nenhum item selecionado']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($item_ids), '?'));
    
    // Verificar se algum item tem status_confirmacao Pendente
    $sql_check = "SELECT COUNT(*) FROM itens WHERE id IN ($placeholders) AND status_confirmacao = 'Pendente'";
    $stmt_check = $pdo->prepare($sql_check);
    $stmt_check->execute($item_ids);
    if($stmt_check->fetchColumn() > 0){
        echo json_encode(['success' => false, 'message' => 'Não é possível disponibilizar itens com status Pendente']);
        exit;
    }

    // Admin pode disponibilizar qualquer item, outros apenas seus itens
    $where = $_SESSION['permissao'] == 'Administrador' ? '' : ' AND responsavel_id = ' . $_SESSION['id'];

    $sql = "UPDATE itens SET disponivel_emprestimo = ? WHERE id IN ($placeholders) AND status_confirmacao != 'Pendente' $where";

    $stmt = $pdo->prepare($sql);
    $params = array_merge([$disponivel ? 1 : 0], $item_ids);
    $stmt->execute($params);

    $count = $stmt->rowCount();
    $action = $disponivel ? 'disponibilizados' : 'indisponibilizados';

    echo json_encode(['success' => true, 'message' => "$count item(ns) $action para empréstimo", 'count' => $count]);
} catch(Exception $e) {
    error_log('Erro em disponibilizar_emprestimo.php: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erro: ' . $e->getMessage()]);
}
