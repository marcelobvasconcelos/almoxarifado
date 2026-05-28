<?php
session_start();
require_once '../config/db.php';
require_once '../includes/email_helper.php';

// Verificar permissões - apenas administradores podem restaurar itens
if (!isset($_SESSION["permissao"]) || $_SESSION["permissao"] != 'Administrador') {
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

// Ler os dados JSON do corpo da requisição
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Validar dados
if (!isset($data['item_ids']) || !is_array($data['item_ids']) || empty($data['item_ids']) || 
    !isset($data['novo_local_id']) || !isset($data['novo_responsavel_id'])) {
    echo json_encode(['success' => false, 'message' => 'Dados incompletos.']);
    exit;
}

$item_ids = array_map('intval', $data['item_ids']);
$novo_local_id = (int)$data['novo_local_id'];
$novo_responsavel_id = (int)$data['novo_responsavel_id'];

try {
    // Obter o ID do usuário "Lixeira"
    $stmt_lixeira = $pdo->prepare("SELECT id FROM usuarios WHERE nome = 'Lixeira'");
    $stmt_lixeira->execute();
    $lixeira = $stmt_lixeira->fetch(PDO::FETCH_ASSOC);
    
    if (!$lixeira) {
        echo json_encode(['success' => false, 'message' => 'Usuário "Lixeira" não encontrado.']);
        exit;
    }
    
    $lixeira_id = $lixeira['id'];
    
    // Verificar se o novo local existe
    $stmt_local = $pdo->prepare("SELECT id FROM locais WHERE id = ?");
    $stmt_local->execute([$novo_local_id]);
    
    if (!$stmt_local->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Local inválido.']);
        exit;
    }
    
    // Verificar se o novo responsável existe
    $stmt_usuario = $pdo->prepare("SELECT id FROM usuarios WHERE id = ?");
    $stmt_usuario->execute([$novo_responsavel_id]);
    
    if (!$stmt_usuario->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Responsável inválido.']);
        exit;
    }
    
    // Iniciar transação
    $pdo->beginTransaction();
    
    $itens_restaurados = 0;
    $erros = [];
    
    $itens_para_email = [];
    foreach ($item_ids as $item_id) {
        try {
            // Verificar se o item está realmente na lixeira e excluído
            $stmt_check = $pdo->prepare("SELECT local_id FROM itens WHERE id = ? AND responsavel_id = ? AND estado = 'Excluido'");
            $stmt_check->execute([$item_id, $lixeira_id]);
            $item_lixeira = $stmt_check->fetch(PDO::FETCH_ASSOC);
            
            if (!$item_lixeira) {
                $erros[] = "Item {$item_id} não encontrado na lixeira.";
                continue;
            }
            
            $local_lixeira_id = $item_lixeira['local_id'];
            
            // Definir status: Pendente se responsável diferente do admin, Confirmado se for o mesmo
            $status_confirmacao = ($novo_responsavel_id == $_SESSION['id']) ? 'Confirmado' : 'Pendente';
            
            // Restaurar o item (mudar estado, status, atribuir novo responsável e local, e desabilitar empréstimo)
            $stmt_update = $pdo->prepare("UPDATE itens SET estado = 'Em uso', responsavel_id = ?, local_id = ?, status_confirmacao = ?, disponivel_emprestimo = FALSE WHERE id = ?");
            $stmt_update->execute([$novo_responsavel_id, $novo_local_id, $status_confirmacao, $item_id]);
            
            // Registrar a movimentação (da lixeira para o novo local)
            $stmt_mov = $pdo->prepare("INSERT INTO movimentacoes (item_id, local_origem_id, local_destino_id, usuario_id, usuario_anterior_id, status_confirmacao) 
                                       VALUES (?, ?, ?, ?, ?, ?)");
            $stmt_mov->execute([$item_id, $local_lixeira_id, $novo_local_id, $_SESSION['id'], $lixeira_id, $status_confirmacao]);
            
            // Obter o ID da movimentação recém-inserida
            $movimentacao_id = $pdo->lastInsertId();
            
            // Criar notificação para o novo responsável (apenas se for diferente do admin)
            if($novo_responsavel_id != $_SESSION['id']){
                $stmt_notif = $pdo->prepare("INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) 
                                             VALUES (?, ?, ?, ?)");
                $stmt_notif->execute([$movimentacao_id, $item_id, $novo_responsavel_id, $status_confirmacao]);

                // Coletar informações do item para o e-mail (agora fora do loop)
                $stmt_info = $pdo->prepare("SELECT nome, patrimonio_novo, observacao FROM itens WHERE id = ?");
                $stmt_info->execute([$item_id]);
                if ($info = $stmt_info->fetch(PDO::FETCH_ASSOC)) {
                    $itens_para_email[] = $info;
                }
            }
            
            $itens_restaurados++;
        } catch (Exception $e) {
            $erros[] = "Erro ao restaurar item {$item_id}: " . $e->getMessage();
        }
    }

    // Enviar e-mail único com tabela de itens (se houver itens para notificar)
    if (!empty($itens_para_email)) {
        $stmt_email = $pdo->prepare("SELECT email, nome FROM usuarios WHERE id = ?");
        $stmt_email->execute([$novo_responsavel_id]);
        $user_data = $stmt_email->fetch(PDO::FETCH_ASSOC);

        if ($user_data && !empty($user_data['email'])) {
            $tabela_html = "<table style='width: 100%; border-collapse: collapse; margin-top: 10px;'>";
            $tabela_html .= "<thead><tr style='background-color: #f2f2f2;'><th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Item</th><th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Patrimônio</th><th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Observação</th></tr></thead>";
            $tabela_html .= "<tbody>";
            foreach ($itens_para_email as $item) {
                $tabela_html .= "<tr>";
                $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['nome']) . "</td>";
                $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['patrimonio_novo']) . "</td>";
                $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['observacao']) . "</td>";
                $tabela_html .= "</tr>";
            }
            $tabela_html .= "</tbody></table>";

            $msg_intro = "<p>Os seguintes itens foram restaurados da lixeira para sua responsabilidade:</p>";
            EmailHelper::emailMovimentacaoDetalhada($user_data['email'], $user_data['nome'], $msg_intro . $tabela_html);
        }
    }
    
    // Confirmar transação
    $pdo->commit();
    
    $mensagem = "Restauração em massa concluída! {$itens_restaurados} item(s) restaurado(s) com sucesso.";
    if (!empty($erros)) {
        $mensagem .= " Erros: " . implode(', ', $erros);
    }
    
    echo json_encode([
        'success' => $itens_restaurados > 0,
        'message' => $mensagem,
        'itens_restaurados' => $itens_restaurados,
        'erros' => $erros
    ]);
    
} catch (Exception $e) {
    // Reverter transação em caso de erro
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => 'Erro ao restaurar itens: ' . $e->getMessage()]);
}
?>