<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    http_response_code(403);
    echo json_encode(['error' => 'Acesso negado.']);
    exit;
}

require_once '../config/db.php';

header('Content-Type: application/json');

if(isset($_GET['id'])){
    $id = (int)$_GET['id'];
    $stmt = $pdo->prepare("SELECT id, nome FROM usuarios WHERE id = ?");
    $stmt->execute([$id]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

$term = isset($_GET['term']) ? '%' . $_GET['term'] . '%' : '%';

try {
    $filtro_dev = '';
    if (isset($_SESSION['permissao']) && $_SESSION['permissao'] != 'Dev') {
        $filtro_dev = " AND p.nome != 'Dev'";
    }

    $sql = "SELECT u.id, u.nome 
            FROM usuarios u
            JOIN perfis p ON u.permissao_id = p.id
            WHERE u.nome LIKE ? AND u.status = 'aprovado'{$filtro_dev} 
            ORDER BY u.nome 
            LIMIT 10";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$term]);
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($usuarios);

} catch (PDOException $e) {
    echo json_encode(['error' => 'Erro ao buscar usuários: ' . $e->getMessage()]);
}
?>
