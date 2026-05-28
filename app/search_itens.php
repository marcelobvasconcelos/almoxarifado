<?php
require_once '../config/db.php';

header('Content-Type: application/json');

$term = isset($_GET['term']) ? '%' . $_GET['term'] . '%' : '%';
$emprestimo = isset($_GET['emprestimo']) && $_GET['emprestimo'] == '1';

try {
    if($emprestimo){
        $user_id = $_SESSION['id'] ?? 0;
        $stmt = $pdo->prepare("SELECT i.id, i.nome, i.patrimonio_novo, u.nome as responsavel_nome 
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
                               ORDER BY i.nome LIMIT 20");
        $stmt->execute([$term, $term, $user_id]);
    } else {
        $stmt = $pdo->prepare("SELECT id, nome, patrimonio_novo FROM itens WHERE nome LIKE ? OR patrimonio_novo LIKE ? ORDER BY nome LIMIT 20");
        $stmt->execute([$term, $term]);
    }
    $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($itens);
} catch (PDOException $e) {
    echo json_encode(['error' => 'Erro ao buscar itens: ' . $e->getMessage()]);
}
