<?php
require_once '../config/db.php';

header('Content-Type: application/json');

$term = isset($_GET['term']) ? '%' . $_GET['term'] . '%' : '%';
$emprestimo = isset($_GET['emprestimo']) && $_GET['emprestimo'] == '1';
$advanced_search = isset($_GET['advanced_search']) && $_GET['advanced_search'] == '1';
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
$sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'id';
$order = isset($_GET['order']) && strtoupper($_GET['order']) == 'ASC' ? 'ASC' : 'DESC';

// Mapeamento de colunas para ordenação segura
$allowed_sort_columns = [
    'id' => 'i.id',
    'nome' => 'i.nome',
    'patrimonio_novo' => 'i.patrimonio_novo',
    'local_nome' => 'l.nome',
    'responsavel_nome' => 'u.nome',
    'empenho' => 'i.empenho',
    'nota_fiscal_documento' => 'i.nota_fiscal_documento',
    'fornecedor' => 'i.fornecedor'
];

$sort_column = isset($allowed_sort_columns[$sort_by]) ? $allowed_sort_columns[$sort_by] : 'i.id';

// Se limit for -1, busca todos (definindo um limite muito alto)
if ($limit == -1) {
    $limit = 1000000;
}

try {
    if ($advanced_search) {
        // Lógica de Pesquisa Avançada
        $sql_base = "FROM itens i 
                     LEFT JOIN locais l ON i.local_id = l.id 
                     LEFT JOIN usuarios u ON i.responsavel_id = u.id
                     WHERE (i.id LIKE ? 
                        OR i.nome LIKE ? 
                        OR i.patrimonio_novo LIKE ? 
                        OR i.patrimonio_secundario LIKE ? 
                        OR l.nome LIKE ? 
                        OR u.nome LIKE ? 
                        OR i.empenho LIKE ? 
                        OR i.fornecedor LIKE ? 
                        OR i.cnpj_fornecedor LIKE ? 
                        OR i.nota_fiscal_documento LIKE ?)
                     AND i.estado != 'Excluido'";

        // Query Principal
        $sql = "SELECT i.*, l.nome as local_nome, u.nome as responsavel_nome " . $sql_base . " ORDER BY $sort_column $order LIMIT ? OFFSET ?";
        
        $stmt = $pdo->prepare($sql);
        // Bind dos 10 parâmetros de busca + limit + offset
        for($i=1; $i<=10; $i++) $stmt->bindValue($i, $term);
        $stmt->bindValue(11, $limit, PDO::PARAM_INT);
        $stmt->bindValue(12, $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Contagem Total (se solicitado)
        if (isset($_GET['return_count']) && $_GET['return_count'] == '1') {
            $sql_count = "SELECT COUNT(*) " . $sql_base;
            $stmt_count = $pdo->prepare($sql_count);
            for($i=1; $i<=10; $i++) $stmt_count->bindValue($i, $term);
            $stmt_count->execute();
            $total = $stmt_count->fetchColumn();
            echo json_encode(['items' => $itens, 'total' => $total]);
        } else {
            echo json_encode($itens);
        }
        exit;

    } elseif($emprestimo){
        $user_id = $_SESSION['id'] ?? 0;
        $sql = "SELECT i.id, i.nome, i.patrimonio_novo, u.nome as responsavel_nome 
                FROM itens i 
                JOIN usuarios u ON i.responsavel_id = u.id 
                WHERE (i.nome LIKE ? OR i.patrimonio_novo LIKE ?) 
                AND i.disponivel_emprestimo = TRUE 
                AND i.estado != 'Excluido' 
                AND i.responsavel_id != ? 
                AND NOT EXISTS (
                    SELECT 1 FROM emprestimos e 
                    WHERE e.item_id = i.id 
                    AND e.status IN ('Pendente', 'Aprovado', 'Em Uso', 'Aguardando Confirmacao')
                )
                ORDER BY i.nome LIMIT ? OFFSET ?";
        
        $stmt = $pdo->prepare($sql);
        // PDO bindParam precisa de variáveis para bind por referência em alguns drivers, mas execute com array funciona bem geralmente.
        // Porém, LIMIT e OFFSET em PDO às vezes precisam ser inteiros estritos e não strings.
        // Vamos usar bindValue para garantir tipos.
        $stmt->bindValue(1, $term);
        $stmt->bindValue(2, $term);
        $stmt->bindValue(3, $user_id);
        $stmt->bindValue(4, $limit, PDO::PARAM_INT);
        $stmt->bindValue(5, $offset, PDO::PARAM_INT);
        $stmt->execute();

    } else {
        $sql = "SELECT id, nome, patrimonio_novo FROM itens WHERE nome LIKE ? OR patrimonio_novo LIKE ? ORDER BY nome LIMIT ? OFFSET ?";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(1, $term);
        $stmt->bindValue(2, $term);
        $stmt->bindValue(3, $limit, PDO::PARAM_INT);
        $stmt->bindValue(4, $offset, PDO::PARAM_INT);
        $stmt->execute();
    }
    
    $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (isset($_GET['return_count']) && $_GET['return_count'] == '1') {
        // Contagem total para paginação
        if($emprestimo){
             $sql_count = "SELECT COUNT(*) 
                FROM itens i 
                WHERE (i.nome LIKE ? OR i.patrimonio_novo LIKE ?) 
                AND i.disponivel_emprestimo = TRUE 
                AND i.estado != 'Excluido' 
                AND i.responsavel_id != ? 
                AND NOT EXISTS (
                    SELECT 1 FROM emprestimos e 
                    WHERE e.item_id = i.id 
                    AND e.status IN ('Pendente', 'Aprovado', 'Em Uso', 'Aguardando Confirmacao')
                )";
            $stmt_count = $pdo->prepare($sql_count);
            $stmt_count->bindValue(1, $term);
            $stmt_count->bindValue(2, $term);
            $stmt_count->bindValue(3, $user_id);
            $stmt_count->execute();
        } else {
            $sql_count = "SELECT COUNT(*) FROM itens WHERE nome LIKE ? OR patrimonio_novo LIKE ?";
            $stmt_count = $pdo->prepare($sql_count);
            $stmt_count->bindValue(1, $term);
            $stmt_count->bindValue(2, $term);
            $stmt_count->execute();
        }
        $total = $stmt_count->fetchColumn();
        echo json_encode(['items' => $itens, 'total' => $total]);
    } else {
        echo json_encode($itens);
    }
} catch (PDOException $e) {
    echo json_encode(['error' => 'Erro ao buscar itens: ' . $e->getMessage()]);
}
