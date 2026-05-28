<?php
/**
 * Função auxiliar para criar notificações de empréstimo
 */

function criarNotificacaoEmprestimo($pdo, $usuario_id, $tipo, $mensagem, $link = null) {
    // Usar tabela notificacoes existente (sem campo link)
    // Usar o ID do usuário logado como administrador_id
    $admin_id = isset($_SESSION['id']) ? $_SESSION['id'] : 1;
    
    $sql = "INSERT INTO notificacoes (usuario_id, administrador_id, tipo, mensagem, status, data_envio) 
            VALUES (?, ?, ?, ?, 'Pendente', NOW())";
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute([$usuario_id, $admin_id, $tipo, $mensagem]);

    if ($result) {
        require_once __DIR__ . '/../includes/email_helper.php';
        // Buscar email do usuário
        $sql_email = "SELECT email, nome FROM usuarios WHERE id = ?";
        $stmt_email = $pdo->prepare($sql_email);
        $stmt_email->execute([$usuario_id]);
        $user_data = $stmt_email->fetch(PDO::FETCH_ASSOC);
        
        if ($user_data && !empty($user_data['email'])) {
            EmailHelper::emailNotificacaoEmprestimo($user_data['email'], $user_data['nome'], $mensagem);
        }
    }

    return $result;
}
