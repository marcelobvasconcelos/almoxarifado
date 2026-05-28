<?php
require_once '../config/db.php';

// Script para rejeitar automaticamente solicitações pendentes após a data de devolução
$sql = "UPDATE emprestimos 
        SET status = 'Cancelado', 
            motivo_rejeicao = 'Solicitação não respondida pelo responsável no prazo',
            rejeitado_automaticamente = TRUE
        WHERE status = 'Pendente' 
        AND DATE(data_devolucao_prevista) < CURDATE()";

$stmt = $pdo->prepare($sql);
$stmt->execute();

echo "Solicitações negligenciadas rejeitadas: " . $stmt->rowCount();
