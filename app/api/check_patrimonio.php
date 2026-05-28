<?php
require_once '../config/db.php';

header('Content-Type: application/json');

if (!isset($_GET['patrimonio'])) {
    echo json_encode(['exists' => false]);
    exit;
}

$patrimonio = trim($_GET['patrimonio']);

if (empty($patrimonio)) {
    echo json_encode(['exists' => false]);
    exit;
}

$sql = "SELECT id, nome FROM itens WHERE patrimonio_novo = ? AND deleted_at IS NULL LIMIT 1";
$stmt = mysqli_prepare($link, $sql);
mysqli_stmt_bind_param($stmt, "s", $patrimonio);
mysqli_stmt_execute($stmt);
mysqli_stmt_bind_result($stmt, $id, $nome);

if (mysqli_stmt_fetch($stmt)) {
    echo json_encode(['exists' => true, 'id' => $id, 'nome' => $nome]);
} else {
    echo json_encode(['exists' => false]);
}

mysqli_stmt_close($stmt);
mysqli_close($link);
