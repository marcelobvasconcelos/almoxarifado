<?php
/**
 * Script da API para movimentar múltiplos itens do inventário.
 * Recebe uma lista de IDs de itens, um novo local e um novo responsável,
 * e realiza as seguintes ações em uma transação de banco de dados:
 * 1. Busca o local de origem do item.
 * 2. Atualiza o local, o responsável e o status de confirmação de cada item.
 * 3. Registra a movimentação na tabela `movimentacoes` para cada item.
 * 4. Cria uma notificação individual na tabela `notificacoes_movimentacao` para cada item movimentado.
 */

// Requer o arquivo de configuração do banco de dados (que já inicia a sessão)
require_once '../config/db.php';
require_once '../includes/email_helper.php';

// Define o cabeçalho da resposta como JSON
header('Content-Type: application/json');

// --- Validação de Permissão ---
// Verifica se o usuário está logado e se tem permissão de Administrador
if (!isset($_SESSION['id']) || $_SESSION['permissao'] != 'Administrador') {
    // Se não for, retorna um erro e encerra o script
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

// --- Obtenção dos Dados de Entrada ---
// Pega os dados JSON enviados no corpo da requisição
$data = json_decode(file_get_contents('php://input'), true);

// Extrai os dados para variáveis, com valores padrão para evitar erros
$item_ids = $data['item_ids'] ?? [];
$novo_local_id = $data['novo_local_id'] ?? null;
$novo_responsavel_id = $data['novo_responsavel_id'] ?? null;
$administrador_id = $_SESSION['id']; // ID do admin que está fazendo a operação

// --- Validação dos Dados ---
// Verifica se todos os dados necessários foram fornecidos
if (empty($item_ids) || empty($novo_local_id) || empty($novo_responsavel_id)) {
    // Se faltar algum dado, retorna um erro
    echo json_encode(['success' => false, 'message' => 'Dados insuficientes para realizar a movimentação.']);
    exit;
}

// --- Validação: Local ou responsável devem ser diferentes ---
$sql_check_first = "SELECT local_id, responsavel_id FROM itens WHERE id = ?";
$stmt_check_first = $pdo->prepare($sql_check_first);
$stmt_check_first->execute([$item_ids[0]]);
$first_item = $stmt_check_first->fetch(PDO::FETCH_ASSOC);

if ($first_item && $first_item['local_id'] == $novo_local_id && $first_item['responsavel_id'] == $novo_responsavel_id) {
    echo json_encode(['success' => false, 'message' => 'Não é possível movimentar: o local e o responsável são os mesmos. Altere pelo menos um deles.']);
    exit;
}

// --- Verificações de Segurança ---
// Verificar se os itens podem ser movimentados
foreach ($item_ids as $item_id) {
    // 1. Verificar se o item está com status "Confirmado"
    $sql_check_status = "SELECT status_confirmacao FROM itens WHERE id = ?";
    $stmt_check_status = $pdo->prepare($sql_check_status);
    $stmt_check_status->execute([$item_id]);
    $item_status = $stmt_check_status->fetch(PDO::FETCH_ASSOC);
    
    if (!$item_status) {
        echo json_encode(['success' => false, 'message' => "Item com ID {$item_id} não encontrado."]);
        exit;
    }
    
    // Permitir movimentação se o status for 'Confirmado' OU 'Nao Confirmado'
    // Bloquear apenas se for 'Pendente' ou outro status não permitido
    if (!in_array($item_status['status_confirmacao'], ['Confirmado', 'Nao Confirmado']) && !empty($item_status['status_confirmacao'])) {
        echo json_encode(['success' => false, 'message' => "O item com ID {$item_id} não pode ser movimentado. Status atual: '{$item_status['status_confirmacao']}' (Permitido: Confirmado ou Nao Confirmado)"]);
        exit;
    }
}

// --- Lógica da Transação ---
// Inicia uma transação para garantir que todas as operações sejam executadas com sucesso
$pdo->beginTransaction();

try {
    // Prepara a query para buscar o local de origem do item
    $sql_get_origin = "SELECT local_id, responsavel_id FROM itens WHERE id = ?"; // Adicionado responsavel_id
    $stmt_get_origin = $pdo->prepare($sql_get_origin);

    // Prepara a query para atualizar o local, responsável, status e disponibilidade de empréstimo
    $sql_update_item = "UPDATE itens SET local_id = ?, responsavel_id = ?, status_confirmacao = 'Pendente', disponivel_emprestimo = FALSE WHERE id = ?";
    $stmt_update_item = $pdo->prepare($sql_update_item);

    // Prepara a query para inserir um registro na tabela de movimentações
    $sql_insert_mov = "INSERT INTO movimentacoes (item_id, local_origem_id, local_destino_id, usuario_id, usuario_anterior_id, usuario_destino_id, data_movimentacao) VALUES (?, ?, ?, ?, ?, ?, NOW())";
    $stmt_insert_mov = $pdo->prepare($sql_insert_mov);

    // Prepara a query para inserir a notificação individual na tabela notificacoes_movimentacao
    $sql_insert_notif_mov = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, ?, 'Pendente')";
    $stmt_insert_notif_mov = $pdo->prepare($sql_insert_notif_mov);

    // Array para armazenar informações dos itens movimentados
    $itens_movimentados = [];

    // Buscar nome do novo local (destino)
    $stmt_local_dest = $pdo->prepare("SELECT nome FROM locais WHERE id = ?");
    $stmt_local_dest->execute([$novo_local_id]);
    $local_dest_data = $stmt_local_dest->fetch(PDO::FETCH_ASSOC);
    $novo_local_nome = $local_dest_data['nome'] ?? 'Desconhecido';

    // Itera sobre cada ID de item recebido
    foreach ($item_ids as $item_id) {
        // 1. BUSCAR LOCAL DE ORIGEM E RESPONSAVEL ANTERIOR
        $stmt_get_origin->execute([$item_id]);
        $origin_data = $stmt_get_origin->fetch(PDO::FETCH_ASSOC);
        $local_origem_id = $origin_data['local_id'];
        $usuario_anterior_id = $origin_data['responsavel_id'];

        // 2. ATUALIZAR O ITEM
        $stmt_update_item->execute([$novo_local_id, $novo_responsavel_id, $item_id]);

        // 3. REGISTRAR A MOVIMENTAÇÃO
        $stmt_insert_mov->execute([$item_id, $local_origem_id, $novo_local_id, $administrador_id, $usuario_anterior_id, $novo_responsavel_id]);
        $movimentacao_id = $pdo->lastInsertId();

        // 4. CRIAR A NOTIFICAÇÃO INDIVIDUAL NA TABELA NOTIFICACOES_MOVIMENTACAO
        $stmt_insert_notif_mov->execute([$movimentacao_id, $item_id, $novo_responsavel_id]);
        
        // Buscar nome, patrimônio e descrição do item para a notificação
        $sql_item_info = "SELECT nome, patrimonio_novo, observacao FROM itens WHERE id = ?";
        $stmt_item_info = $pdo->prepare($sql_item_info);
        $stmt_item_info->execute([$item_id]);
        $item_info = $stmt_item_info->fetch(PDO::FETCH_ASSOC);

        // Buscar nomes de origem e responsável anterior
        $stmt_origem_nome = $pdo->prepare("SELECT nome FROM locais WHERE id = ?");
        $stmt_origem_nome->execute([$local_origem_id]);
        $origem_nome_data = $stmt_origem_nome->fetch(PDO::FETCH_ASSOC);
        $local_origem_nome = $origem_nome_data['nome'] ?? 'N/A';

        $stmt_resp_ant = $pdo->prepare("SELECT nome FROM usuarios WHERE id = ?");
        $stmt_resp_ant->execute([$usuario_anterior_id]);
        $resp_ant_data = $stmt_resp_ant->fetch(PDO::FETCH_ASSOC);
        $usuario_anterior_nome = $resp_ant_data['nome'] ?? 'N/A';

        if ($item_info) {
            $itens_movimentados[] = array_merge($item_info, [
                'nome_responsavel_anterior' => $usuario_anterior_nome,
                'nome_local_anterior' => $local_origem_nome,
                'nome_local_atual' => $novo_local_nome
            ]);
        }
    }
    
    // 5. CRIAR NOTIFICAÇÃO GERAL NA TABELA NOTIFICACOES
    if (count($itens_movimentados) > 0) {
        $quantidade_itens = count($itens_movimentados);
        $mensagem_notificacao = "{$quantidade_itens} itens transferidos para você. Status: Pendente de confirmação.";
        
        $sql_notificacao = "INSERT INTO notificacoes (usuario_id, administrador_id, tipo, mensagem, status) VALUES (?, ?, ?, ?, 'Pendente')";
        $stmt_notificacao = $pdo->prepare($sql_notificacao);
        $stmt_notificacao->execute([$novo_responsavel_id, $administrador_id, 'transferencia', $mensagem_notificacao]);
        
        $notificacao_id = $pdo->lastInsertId();
        
        // Vincular todos os itens transferidos à notificação
        $sql_insert_detalhes = "INSERT INTO notificacoes_itens_detalhes (notificacao_id, item_id, status_item) VALUES (?, ?, 'Pendente')";
        $stmt_insert_detalhes = $pdo->prepare($sql_insert_detalhes);
        foreach ($item_ids as $item_id) {
            $stmt_insert_detalhes->execute([$notificacao_id, $item_id]);
        }
    }

    // --- Finalização da Transação ---
    // Se todas as operações foram bem-sucedidas, confirma a transação
    // Enviar e-mail de notificação
    $sql_email = "SELECT email, nome FROM usuarios WHERE id = ?";
    $stmt_email = $pdo->prepare($sql_email);
    $stmt_email->execute([$novo_responsavel_id]);
    $user_data = $stmt_email->fetch(PDO::FETCH_ASSOC);

    if ($user_data && !empty($user_data['email'])) {
        $tabela_html = "<table style='width: 100%; border-collapse: collapse; margin-top: 10px;'>";
        $tabela_html .= "<thead><tr style='background-color: #f2f2f2;'>
                            <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Item</th>
                            <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Patrimônio</th>
                            <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Resp. Anterior</th>
                            <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Local Anterior</th>
                            <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Local Atual</th>
                            <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Observação</th>
                         </tr></thead>";
        $tabela_html .= "<tbody>";
        foreach ($itens_movimentados as $item) {
            $tabela_html .= "<tr>";
            $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['nome']) . "</td>";
            $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['patrimonio_novo']) . "</td>";
            $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['nome_responsavel_anterior']) . "</td>";
            $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['nome_local_anterior']) . "</td>";
            $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['nome_local_atual']) . "</td>";
            $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['observacao']) . "</td>";
            $tabela_html .= "</tr>";
        }
        $tabela_html .= "</tbody></table>";

        EmailHelper::emailMovimentacaoDetalhada($user_data['email'], $user_data['nome'], $tabela_html);
    }

    $pdo->commit();
    // Retorna uma mensagem de sucesso
    echo json_encode(['success' => true, 'message' => 'Itens movimentados e notificações enviadas com sucesso!']);
} catch (Exception $e) {
    // --- Tratamento de Erro ---
    // Se qualquer operação falhar, desfaz a transação
    $pdo->rollBack();
    // Retorna uma mensagem de erro com os detalhes da exceção
    echo json_encode(['success' => false, 'message' => 'Erro ao processar a movimentação: ' . $e->getMessage()]);
}
?>