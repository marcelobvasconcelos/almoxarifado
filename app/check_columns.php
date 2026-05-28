<?php
require_once 'config/db.php';

$result = $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'token_%'");
$columns = $result->fetchAll(PDO::FETCH_COLUMN);

if (empty($columns)) {
    echo "Columns missing";
} else {
    echo "Columns found: " . implode(", ", $columns);
}
?>
