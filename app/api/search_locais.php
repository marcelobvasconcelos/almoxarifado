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
    $stmt = $pdo->prepare("SELECT id, nome FROM locais WHERE id = ?");
    $stmt->execute([$id]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

$term = isset($_GET['term']) ? '%' . $_GET['term'] . '%' : '%';

try {
    $stmt = $pdo->prepare("SELECT id, nome FROM locais WHERE nome LIKE ? ORDER BY nome");
    $stmt->execute([$term]);
    $locais = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($locais);
} catch (PDOException $e) {
    echo json_encode(['error' => 'Erro ao buscar locais: ' . $e->getMessage()]);
}
