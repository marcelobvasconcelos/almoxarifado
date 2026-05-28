<?php
/**
 * API para carregar materiais com lazy loading
 * Endpoint: api/carregar_materiais.php
 */

session_start();
require_once '../../config/db.php';
require_once '../config.php';

header('Content-Type: application/json');

// Verificar autenticação
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Não autenticado']);
    exit;
}

// Parâmetros
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$categoria_filtro = isset($_GET['categoria']) ? trim($_GET['categoria']) : '';
$status_filtro = isset($_GET['status']) ? trim($_GET['status']) : '';
$ordem_campo = isset($_GET['ordem_campo']) ? trim($_GET['ordem_campo']) : 'nome';
$ordem_direcao = isset($_GET['ordem_direcao']) ? strtoupper(trim($_GET['ordem_direcao'])) : 'ASC';

// Limitar o máximo por requisição
if ($limit > 200) $limit = 200;
if ($limit < 10) $limit = 10;

// Verificar permissões
$is_privileged_user = in_array($_SESSION['permissao'], ['Administrador', 'Almoxarife']);
$can_request = in_array($_SESSION['permissao'], ['Administrador', 'Almoxarife', 'Gestor', 'Visualizador']);
$is_admin = $_SESSION['permissao'] == 'Administrador';

// Construir SQL
$select_columns = "SELECT m.id, m.codigo, m.nome, m.categoria as categoria_nome, m.quantidade_maxima_requisicao, m.unidade_medida, m.nota_fiscal";

if ($is_privileged_user) {
    $select_columns .= ", m.estoque_atual, 
                      COALESCE((
                          SELECT e.valor_unitario 
                          FROM almoxarifado_entradas e 
                          WHERE e.material_id = m.id AND e.valor_unitario > 0 
                          ORDER BY e.data_cadastro DESC 
                          LIMIT 1
                      ), 0) as valor_unitario,
                      m.estoque_minimo,
                      CASE
                          WHEN m.estoque_atual <= 0 THEN 'sem_estoque'
                          WHEN m.estoque_atual < m.estoque_minimo THEN 'estoque_baixo'
                          ELSE 'estoque_normal'
                      END as situacao_estoque";
}

$sql_base = $select_columns . " FROM almoxarifado_materiais m WHERE m.estoque_atual > 0";

$conditions = [];
$params = [];

if (!empty($search_query)) {
    $conditions[] = "(m.nome LIKE ? OR m.codigo LIKE ? OR m.categoria LIKE ?)";
    $search_term = '%' . $search_query . '%';
    $params = array_merge($params, [$search_term, $search_term, $search_term]);
}

if (!empty($categoria_filtro)) {
    // Se for formato "numero - descricao", busca tanto pelo nome completo quanto pela descrição
    if (preg_match('/^(.+?) - (.+)$/', $categoria_filtro, $matches)) {
        $categoria_full = $categoria_filtro;
        $categoria_desc = $matches[2];
        $conditions[] = "(m.categoria = ? OR m.categoria = ?)";
        $params = array_merge($params, [$categoria_full, $categoria_desc]);
    } else {
        // Caso contrário, busca exatamente como está
        $conditions[] = "m.categoria = ?";
        $params[] = $categoria_filtro;
    }
}

if ($is_privileged_user && !empty($status_filtro)) {
    switch($status_filtro) {
        case 'sem_estoque': $conditions[] = "m.estoque_atual <= 0"; break;
        case 'estoque_baixo': $conditions[] = "m.estoque_atual > 0 AND m.estoque_atual < m.estoque_minimo"; break;
        case 'estoque_normal': $conditions[] = "m.estoque_atual >= m.estoque_minimo"; break;
    }
}

$where_clause = "";
if (!empty($conditions)) {
    $where_clause = " AND " . implode(" AND ", $conditions);
}

// Validar e mapear campo de ordenação
$campos_permitidos = [
    'nome' => 'm.nome',
    'codigo' => 'm.codigo',
    'categoria' => 'm.categoria',
    'unidade' => 'm.unidade_medida',
    'estoque_minimo' => 'm.estoque_minimo',
    'estoque_atual' => 'm.estoque_atual',
    'valor_unitario' => 'valor_unitario',
    'valor_total' => 'valor_total_estoque',
    'qtd_maxima' => 'm.quantidade_maxima_requisicao'
];

$campo_ordem = isset($campos_permitidos[$ordem_campo]) ? $campos_permitidos[$ordem_campo] : 'm.nome';

// Validar direção
if ($ordem_direcao !== 'ASC' && $ordem_direcao !== 'DESC') {
    $ordem_direcao = 'ASC';
}

// Buscar total (sem limit)
$sql_count = "SELECT COUNT(m.id) FROM almoxarifado_materiais m WHERE m.estoque_atual > 0" . $where_clause;
$stmt_count = $pdo->prepare($sql_count);
$stmt_count->execute($params);
$total = $stmt_count->fetchColumn();

// Buscar materiais com limit e offset
$sql = $sql_base . $where_clause . " ORDER BY " . $campo_ordem . " " . $ordem_direcao . " LIMIT " . $limit . " OFFSET " . $offset;

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $materiais = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Adicionar flag de admin para cada material
    foreach ($materiais as &$material) {
        $material['is_admin'] = $is_admin;
    }
    
    echo json_encode([
        'success' => true,
        'materiais' => $materiais,
        'total' => $total,
        'offset' => $offset,
        'limit' => $limit,
        'loaded' => count($materiais),
        'has_more' => ($offset + $limit) < $total,
        'is_privileged' => $is_privileged_user,
        'can_request' => $can_request,
        'is_admin' => $is_admin
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao carregar materiais: ' . $e->getMessage()
    ]);
}
?>
