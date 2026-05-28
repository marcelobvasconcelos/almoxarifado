<?php
// includes/functions.php

if (!defined('ONLINE_TIMEOUT_MINUTES')) {
    define('ONLINE_TIMEOUT_MINUTES', 5);
}

/**
 * Verifica se um usuário está online com base no seu último timestamp de atividade.
 *
 * @param string|null $last_activity_timestamp O timestamp da última atividade do usuário.
 * @return bool Retorna true se o usuário for considerado online, false caso contrário.
 */
function is_online($last_activity_timestamp) {
    if ($last_activity_timestamp === null) {
        return false;
    }
    $timeout = ONLINE_TIMEOUT_MINUTES * 60;
    $last_activity_time = strtotime($last_activity_timestamp);
    $current_time = time();

    return ($current_time - $last_activity_time) <= $timeout;
}

/**
 * Busca a lista de usuários considerados online.
 *
 * @param PDO $pdo A instância da conexão PDO com o banco de dados.
 * @return array Um array contendo a contagem ('count') e os nomes ('names') dos usuários online.
 */
function get_online_users($pdo) {
    $online_users = [];
    try {
        $timeout_minutes = ONLINE_TIMEOUT_MINUTES;
        $sql = "SELECT nome, last_activity_timestamp
                FROM usuarios 
                WHERE last_activity_timestamp IS NOT NULL
                AND last_activity_timestamp > DATE_SUB(NOW(), INTERVAL :timeout MINUTE)
                ORDER BY nome ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':timeout', $timeout_minutes, PDO::PARAM_INT);
        $stmt->execute();
        $list = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($list as $user) {
            $online_users[] = $user['nome'];
        }
    } catch (Exception $e) {
        return ['count' => 0, 'names' => [], 'error' => $e->getMessage()];
    }

    return [
        'count' => count($online_users),
        'names' => $online_users
    ];
}
