<?php
session_start();

// Limpar timestamp de atividade e registrar saída antes de fazer logout
if (isset($_SESSION['id'])) {
    require_once 'config/db.php';
    try {
        // Limpar timestamp de atividade
        $stmt = $pdo->prepare("UPDATE usuarios SET last_activity_timestamp = NULL WHERE id = ?");
        $stmt->execute([$_SESSION['id']]);
        
        // Registrar saída na sessão mais recente
        $stmt_saida = $pdo->prepare("
            UPDATE usuarios_historico_sessao 
            SET data_saida = NOW(), 
                duracao_sessao = TIMESTAMPDIFF(MINUTE, data_entrada, NOW()) 
            WHERE user_id = ? AND data_saida IS NULL 
            ORDER BY data_entrada DESC LIMIT 1
        ");
        $stmt_saida->execute([$_SESSION['id']]);
    } catch (Exception $e) {
        // Ignora erros de banco para não impedir o logout
    }
}
 
// Limpa todas as variáveis de sessão
$_SESSION = array();
 
// Destrói a sessão
session_destroy();

// Remove o cookie de sessão, se existir
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

header("location: login.php");
exit;
?>