<?php
require_once '../config/db.php';
require_once '../includes/email_helper.php';

header('Content-Type: application/json');

session_start();

// Validar permissão de administrador
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || $_SESSION["permissao"] != 'Administrador') {
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $data = json_decode(file_get_contents("php://input"), true);
    $user_id = isset($data['user_id']) ? (int)$data['user_id'] : 0;

    if ($user_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID de usuário inválido.']);
        exit;
    }

    // Buscar dados do usuário
    $stmt = $pdo->prepare("SELECT nome, email, permissao_id FROM usuarios WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        echo json_encode(['success' => false, 'message' => 'Usuário não encontrado.']);
        exit;
    }

    // Verificar se é Dev (Admin não pode resetar senha de Dev, a menos que seja Dev também - mas aqui assumimos regra simples do usuario_edit.php)
    // A regra em usuario_edit.php é: "Apenas Admin (não-Dev) não pode editar Dev".
    // Vamos replicar a lógica de segurança se necessário, mas por enquanto vamos permitir se for Admin.
    // Melhor verificar o perfil do alvo.
    $stmt_perfil = $pdo->prepare("SELECT nome FROM perfis WHERE id = ?");
    $stmt_perfil->execute([$user['permissao_id']]);
    $perfil_alvo = $stmt_perfil->fetchColumn();

    if ($perfil_alvo == 'Dev' && $_SESSION['permissao'] == 'Administrador') {
         // Se o admin atual não for Dev (assumindo que 'Administrador' é o nome do perfil, e Dev é outro)
         // Na verdade, a sessão tem 'permissao' com o nome do perfil.
         // Se eu sou 'Administrador' e tento resetar 'Dev', devo ser bloqueado?
         // O código do usuario_edit.php diz: if($perfil_editado == 'Dev' && $_SESSION['permissao'] == 'Administrador') -> Bloqueia.
         // Então sim.
         echo json_encode(['success' => false, 'message' => 'Acesso negado. Apenas Dev pode alterar senha de outro Dev.']);
         exit;
    }

    // Gerar senha temporária
    $senha_temporaria = substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*'), 0, 10);
    $senha_hash = password_hash($senha_temporaria, PASSWORD_DEFAULT);

    // Atualizar senha no banco
    $pdo->beginTransaction();
    try {
        $stmt_update = $pdo->prepare("UPDATE usuarios SET senha = ? WHERE id = ?");
        $stmt_update->execute([$senha_hash, $user_id]);

        // Registrar log
        $stmt_log = $pdo->prepare("INSERT INTO usuarios_logs (usuario_id, acao, campo_alterado, valor_anterior, valor_novo, motivo, executado_por) VALUES (?, 'senha_reset_admin', 'senha', 'hash_antigo', 'novo_hash_temp', 'Reset manual pelo administrador', ?)");
        $stmt_log->execute([$user_id, $_SESSION['id']]);

        $pdo->commit();

        // Enviar email
        if (EmailHelper::emailSenhaTemporariaAdmin($user['email'], $user['nome'], $senha_temporaria)) {
            echo json_encode(['success' => true, 'message' => 'Senha temporária gerada e enviada por e-mail com sucesso!']);
        } else {
            echo json_encode(['success' => true, 'message' => 'Senha alterada, mas falha ao enviar e-mail. A nova senha é: ' . $senha_temporaria]);
        }

    } catch (Exception $e) {
        $pdo->rollback();
        echo json_encode(['success' => false, 'message' => 'Erro ao atualizar senha: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Método inválido.']);
}
?>
