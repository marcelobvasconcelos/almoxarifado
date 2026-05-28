<?php
// API: Carregar entradas de materiais com paginação (lazy loading)
// Retorna JSON com itens, total e has_more

require_once '../../config/db.php';

header('Content-Type: application/json');

try {
    if (!isset($_SESSION)) { session_start(); }
    if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
        echo json_encode(['success' => false, 'message' => 'Não autenticado']);
        exit;
    }

    // Parâmetros
    $offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 30;
    if ($limit < 1) $limit = 30;
    if ($limit > 100) $limit = 100;

    // Total de entradas
    $stmtCount = $pdo->query('SELECT COUNT(*) FROM almoxarifado_entradas');
    $total = (int)$stmtCount->fetchColumn();

    // Buscar entradas
    $sql = "SELECT 
                ae.id,
                ae.data_entrada,
                ae.data_cadastro,
                ae.nota_fiscal,
                ae.quantidade,
                ae.valor_unitario,
                am.nome AS material_nome,
                am.codigo AS material_codigo
            FROM almoxarifado_entradas ae
            JOIN almoxarifado_materiais am ON ae.material_id = am.id
            ORDER BY ae.data_cadastro DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $entradas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'entradas' => $entradas,
        'total' => $total,
        'offset' => $offset,
        'limit' => $limit,
        'loaded' => count($entradas),
        'has_more' => ($offset + count($entradas)) < $total,
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Erro ao carregar entradas: ' . $e->getMessage()]);
}
