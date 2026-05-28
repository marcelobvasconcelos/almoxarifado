<?php
require_once 'config/db.php';

try {
    $pdo->exec("ALTER TABLE usuarios ADD COLUMN token_recuperacao VARCHAR(255) DEFAULT NULL");
    echo "Column token_recuperacao added.\n";
} catch (PDOException $e) {
    echo "Error adding token_recuperacao: " . $e->getMessage() . "\n";
}

try {
    $pdo->exec("ALTER TABLE usuarios ADD COLUMN token_expiracao DATETIME DEFAULT NULL");
    echo "Column token_expiracao added.\n";
} catch (PDOException $e) {
    echo "Error adding token_expiracao: " . $e->getMessage() . "\n";
}
?>
