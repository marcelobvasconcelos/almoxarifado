<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

if(!isset($_SESSION['id']) || !in_array($_SESSION['permissao'], ['Almoxarife', 'Administrador', 'Dev'])){
    echo json_encode(['success' => false, 'count' => 0]);
    exit;
}

require_once '../config/db.php';

try {
    $sql = "SELECT COUNT(*) as count FROM usuarios WHERE status = 'pendente' AND nome != 'Lixeira'";
    $stmt = $pdo->query($sql);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'count' => (int)$result['count']
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'count' => 0]);
}
?>
