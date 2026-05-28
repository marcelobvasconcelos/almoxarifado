<?php
/**
 * API para carregar locais com lazy loading
 * Endpoint: api/carregar_locais.php
 */

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/db.php';

header('Content-Type: application/json');

// Verificar autenticação
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Não autenticado']);
    exit;
}

// Parâmetros
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filtro = isset($_GET['status']) ? trim($_GET['status']) : 'aprovado';
$ordem_campo = isset($_GET['ordem_campo']) ? trim($_GET['ordem_campo']) : 'nome';
$ordem_direcao = isset($_GET['ordem_direcao']) ? strtoupper(trim($_GET['ordem_direcao'])) : 'ASC';

// Limitar o máximo por requisição
if ($limit > 200) $limit = 200;
if ($limit < 5) $limit = 5;

// Validar direção
if ($ordem_direcao !== 'ASC' && $ordem_direcao !== 'DESC') {
    $ordem_direcao = 'ASC';
}

// Mapear campos permitidos para ordenação
$campos_permitidos = [
    'id' => 'l.id',
    'nome' => 'l.nome',
    'status' => 'l.status'
];
$campo_ordem = isset($campos_permitidos[$ordem_campo]) ? $campos_permitidos[$ordem_campo] : 'l.nome';

// Verificar nível de permissão
$permissao = $_SESSION['permissao'];
$is_privileged_user = in_array($permissao, ['Administrador', 'Almoxarife']);
$usuario_id = $_SESSION['id'];

$params = [];

if ($permissao == 'Visualizador') {
    // Visualizador vê apenas os locais aprovados onde possui itens associados
    $sql_base = "SELECT DISTINCT l.id, l.nome, l.status, NULL as solicitado_por, NULL as solicitado_por_nome,
                        (SELECT COUNT(*) FROM itens WHERE local_id = l.id AND estado != 'Excluido') as total_itens
                 FROM locais l
                 JOIN itens i ON l.id = i.local_id
                 WHERE i.responsavel_id = ? AND l.status = 'aprovado'";
    $params[] = $usuario_id;
    
    if (!empty($search_query)) {
        $sql_base .= " AND l.nome LIKE ?";
        $params[] = '%' . $search_query . '%';
    }
    
    // Contagem
    $sql_count = "SELECT COUNT(DISTINCT l.id) FROM locais l JOIN itens i ON l.id = i.local_id WHERE i.responsavel_id = ? AND l.status = 'aprovado'";
    $count_params = [$usuario_id];
    if (!empty($search_query)) {
        $sql_count .= " AND l.nome LIKE ?";
        $count_params[] = '%' . $search_query . '%';
    }
} else {
    // Administrador, Almoxarife e Gestor podem ver todos os locais
    $sql_select = "SELECT l.id, l.nome, l.status, l.solicitado_por, u.nome as solicitado_por_nome,
                          (SELECT COUNT(*) FROM itens i WHERE i.local_id = l.id AND i.estado != 'Excluido') as total_itens
                   FROM locais l
                   LEFT JOIN usuarios u ON l.solicitado_por = u.id";
    
    $where_parts = [];
    
    // Filtro de Status (por padrão 'aprovado', mas Administrador/Almoxarife podem filtrar)
    if ($status_filtro !== 'todos') {
        $where_parts[] = "l.status = ?";
        $params[] = $status_filtro;
    }
    
    // Filtro de Busca
    if (!empty($search_query)) {
        $where_parts[] = "l.nome LIKE ?";
        $params[] = '%' . $search_query . '%';
    }
    
    $where_clause = "";
    if (!empty($where_parts)) {
        $where_clause = " WHERE " . implode(" AND ", $where_parts);
    }
    
    // Agrupar para evitar duplicatas devido ao SELECT COUNT(*) de itens
    $sql_base = "SELECT l.id, l.nome, l.status, l.solicitado_por, u.nome as solicitado_por_nome,
                        (SELECT COUNT(*) FROM itens WHERE local_id = l.id AND estado != 'Excluido') as total_itens
                 FROM locais l
                 LEFT JOIN usuarios u ON l.solicitado_por = u.id" . $where_clause . " GROUP BY l.id";
                 
    $sql_count = "SELECT COUNT(*) FROM locais l" . $where_clause;
    $count_params = $params;
}

// Obter contagem total
try {
    $stmt_count = $pdo->prepare($sql_count);
    $stmt_count->execute($count_params);
    $total = (int)$stmt_count->fetchColumn();
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erro ao contar locais: ' . $e->getMessage()]);
    exit;
}

// Adicionar ordenação e limites
$sql_fetch = $sql_base . " ORDER BY " . $campo_ordem . " " . $ordem_direcao . " LIMIT " . $limit . " OFFSET " . $offset;

try {
    $stmt_fetch = $pdo->prepare($sql_fetch);
    $stmt_fetch->execute($params);
    $locais = $stmt_fetch->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'locais' => $locais,
        'total' => $total,
        'offset' => $offset,
        'limit' => $limit,
        'loaded' => count($locais),
        'has_more' => ($offset + $limit) < $total,
        'is_privileged' => $is_privileged_user
    ]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erro ao buscar locais: ' . $e->getMessage()]);
}
