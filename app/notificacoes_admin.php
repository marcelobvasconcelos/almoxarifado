<?php
ob_start();
require_once 'includes/header.php';
require_once 'config/db.php';
require_once 'includes/email_helper.php';

if($_SESSION["permissao"] != 'Administrador'){
    echo "<div class='alert alert-danger'>Acesso negado.</div>";
    require_once 'includes/footer.php';
    exit;
}

// Handle Admin Actions for single notifications
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && !isset($_POST['is_ajax'])) {
    $pdo->beginTransaction();
    try {
        $action = $_POST['action'];
        $notificacao_id = filter_input(INPUT_POST, 'notificacao_id', FILTER_VALIDATE_INT);
        $item_id = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);

        if (!$notificacao_id || !$item_id) {
            throw new Exception("ID de notificação ou item inválido.");
        }

        if ($action === 'admin_reply') {
            $admin_reply = trim($_POST['admin_reply']);
            if (empty($admin_reply)) {
                throw new Exception("A resposta não pode estar vazia.");
            }
            // Update item status to 'Pendente' so the user can act again
            $pdo->prepare("UPDATE itens SET status_confirmacao = 'Pendente' WHERE id = ?")->execute([$item_id]);
            // Update notification, setting the reply and status
            $pdo->prepare("UPDATE notificacoes_movimentacao SET resposta_admin = ?, data_atualizacao = NOW(), status_confirmacao = 'Pendente' WHERE id = ?")->execute([$admin_reply, $notificacao_id]);
            // Add the reply to the conversation history
            $pdo->prepare("INSERT INTO notificacoes_respostas_historico (notificacao_movimentacao_id, remetente_id, tipo_remetente, conteudo_resposta, data_resposta) VALUES (?, ?, 'admin', ?, NOW())")->execute([$notificacao_id, $_SESSION['id'], $admin_reply]);
            
            // Enviar e-mail de notificação
            $stmt_user = $pdo->prepare("SELECT u.email, u.nome, i.nome as item_nome FROM usuarios u JOIN notificacoes_movimentacao nm ON u.id = nm.usuario_notificado_id JOIN itens i ON nm.item_id = i.id WHERE nm.id = ?");
            $stmt_user->execute([$notificacao_id]);
            $user_data = $stmt_user->fetch(PDO::FETCH_ASSOC);
            
            if ($user_data && !empty($user_data['email'])) {
                $envio = EmailHelper::emailRespostaDisputa($user_data['email'], $user_data['nome'], $admin_reply, $user_data['item_nome']);
                if (!$envio) {
                    file_put_contents(__DIR__ . '/debug_email.log', date('Y-m-d H:i:s') . " - [Admin Reply] Falha ao enviar email para: " . $user_data['email'] . "\n", FILE_APPEND);
                } else {
                    file_put_contents(__DIR__ . '/debug_email.log', date('Y-m-d H:i:s') . " - [Admin Reply] Email enviado com sucesso para: " . $user_data['email'] . "\n", FILE_APPEND);
                }
            } else {
                file_put_contents(__DIR__ . '/debug_email.log', date('Y-m-d H:i:s') . " - [Admin Reply] Dados de usuario ou email nao encontrados para notificacao ID: " . $notificacao_id . "\n", FILE_APPEND);
            }
            
            $pdo->commit();
            header("Location: notificacoes_admin.php?notif_id=" . $notificacao_id);
            exit;

        } elseif ($action === 'undo_transfer') {
            $sql_mov_id = "SELECT movimentacao_id FROM notificacoes_movimentacao WHERE id = ?";
            $stmt_mov_id = $pdo->prepare($sql_mov_id);
            $stmt_mov_id->execute([$notificacao_id]);
            $movimentacao_id = $stmt_mov_id->fetchColumn();

            if (!$movimentacao_id) {
                throw new Exception("Movimentação não encontrada.");
            }

            $sql_get_mov_details = "SELECT local_origem_id, usuario_anterior_id FROM movimentacoes WHERE id = ?";
            $stmt_get_mov_details = $pdo->prepare($sql_get_mov_details);
            $stmt_get_mov_details->execute([$movimentacao_id]);
            $mov_details = $stmt_get_mov_details->fetch(PDO::FETCH_ASSOC);

            if ($mov_details) {
                // Revert item's location and responsible user
                $pdo->prepare("UPDATE itens SET local_id = ?, responsavel_id = ?, status_confirmacao = 'Confirmado' WHERE id = ?")->execute([$mov_details['local_origem_id'], $mov_details['usuario_anterior_id'], $item_id]);
                // Mark this notification as resolved (e.g., 'Confirmado' or a new status like 'Desfeito')
                $pdo->prepare("UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado' WHERE id = ?")->execute([$notificacao_id]);
                
                $pdo->commit();
                header("Location: notificacoes_admin.php");
                exit;
            } else {
                throw new Exception("Detalhes da movimentação original não encontrados.");
            }
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        echo "<div class='alert alert-danger'>Erro: " . $e->getMessage() . "</div>";
    }
}

$administrador_logado_id = $_SESSION['id'];
$disputable_statuses = ['Nao Confirmado'];
$admin_actionable_statuses = ['Nao Confirmado']; // Admin só pode agir em itens não confirmados

// --- Endpoint AJAX para Lazy Loading ---
if(isset($_GET['ajax_load']) && $_GET['ajax_load'] == 'true') {
    header('Content-Type: application/json');
    ob_clean();
    
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 75;
    $load_all = isset($_GET['load_all']) && $_GET['load_all'] == 'true';
    $filtro_ajax = isset($_GET['filtro']) ? $_GET['filtro'] : 'Todos';
    
    $sql = "
        SELECT
            nm.id, nm.movimentacao_id, nm.status_confirmacao, nm.justificativa_usuario, nm.resposta_admin,
            nm.data_notificacao, nm.data_atualizacao,
            i.id as item_id, i.nome as item_nome, i.patrimonio_novo, i.patrimonio_secundario, i.estado, i.observacao, i.status_confirmacao as item_status_confirmacao,
            l.nome as local_nome,
            resp.nome as responsavel_nome,
            mov.usuario_id as admin_id,
            admin_user.nome as admin_nome,
            mov.data_movimentacao,
            u_dest.nome as usuario_destino_nome
        FROM notificacoes_movimentacao nm
        JOIN itens i ON nm.item_id = i.id
        JOIN movimentacoes mov ON nm.movimentacao_id = mov.id
        JOIN usuarios admin_user ON mov.usuario_id = admin_user.id
        LEFT JOIN locais l ON i.local_id = l.id
        LEFT JOIN usuarios resp ON i.responsavel_id = resp.id
        LEFT JOIN usuarios u_dest ON mov.usuario_destino_id = u_dest.id
    ";
    
    $where_conditions = [];
    if ($filtro_ajax === 'Pendente') {
        $where_conditions[] = "i.status_confirmacao = 'Pendente'";
    } elseif ($filtro_ajax === 'Confirmado') {
        $where_conditions[] = "i.status_confirmacao = 'Confirmado'";
    } elseif ($filtro_ajax === 'Não Confirmado') {
        $where_conditions[] = "i.status_confirmacao = 'Nao Confirmado'";
    }
    
    if (!empty($where_conditions)) {
        $sql .= " WHERE " . implode(' AND ', $where_conditions);
    }
    
    $sql .= " ORDER BY nm.data_atualizacao DESC, nm.id DESC";
    
    if (!$load_all) {
        $sql .= " LIMIT ? OFFSET ?";
    }
    
    $stmt = $pdo->prepare($sql);
    if (!$load_all) {
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
    }
    $stmt->execute();
    $notificacoes_movimentacao = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $notif_ids = array_column($notificacoes_movimentacao, 'id');
    $last_messages = [];
    if (!empty($notif_ids)) {
        $placeholders = implode(',', array_fill(0, count($notif_ids), '?'));
        $sql_last_messages = "
            SELECT h.*, u.nome as usuario_nome
            FROM notificacoes_respostas_historico h
            LEFT JOIN usuarios u ON h.remetente_id = u.id
            WHERE h.notificacao_movimentacao_id IN ($placeholders)
            AND h.data_resposta = (SELECT MAX(data_resposta) FROM notificacoes_respostas_historico WHERE notificacao_movimentacao_id = h.notificacao_movimentacao_id)
        ";
        $stmt_last_messages = $pdo->prepare($sql_last_messages);
        $stmt_last_messages->execute($notif_ids);
        while ($row = $stmt_last_messages->fetch(PDO::FETCH_ASSOC)) {
            $last_messages[$row['notificacao_movimentacao_id']] = $row;
        }
    }
    
    $html = '';
    foreach ($notificacoes_movimentacao as $nm) {
        $item_status = $nm['item_status_confirmacao'];
        if (empty($item_status)) {
            $status_fmt = 'Pendente';
        } elseif ($item_status === 'Nao Confirmado') {
            $status_fmt = 'Não Confirmado';
        } elseif ($item_status === 'Confirmado') {
            $status_fmt = 'Confirmado';
        } elseif ($item_status === 'Em Disputa') {
            $status_fmt = 'Em Disputa';
        } else {
            $status_fmt = ucfirst($item_status);
        }
        
        $pending_item_ids = [];
        if ($item_status === 'Nao Confirmado') {
            $pending_item_ids[] = $nm['item_id'];
        }
        
        $item_status_raw = $item_status;
        $tem_item_nao_confirmado = ($item_status_raw === 'Nao Confirmado');
        if (empty($item_status_raw)) {
            $notif_status = 'Pendente';
            $notif_card_class = 'notif-pendente';
        } elseif ($item_status_raw === 'Nao Confirmado') {
            $notif_status = 'Não Confirmado';
            $notif_card_class = 'notif-nao-pendente';
        } elseif ($item_status_raw === 'Confirmado') {
            $notif_status = 'Confirmado';
            $notif_card_class = 'notif-nao-pendente';
        } elseif ($item_status_raw === 'Em Disputa') {
            $notif_status = 'Em Disputa';
            $notif_card_class = 'notif-nao-pendente';
        } else {
            $notif_status = ucfirst($item_status_raw);
            $notif_card_class = 'notif-nao-pendente';
        }
        
        $badge_text = $status_fmt;
        $badge_style = '';
        if($badge_text == 'Pendente') {
            $badge_style = 'background: linear-gradient(90deg,#ffecb3,#ffc107); color:#7a5700; font-weight:bold; border:1px solid #ffc107;';
        } else if($badge_text == 'Confirmado') {
            $badge_style = 'background: linear-gradient(90deg,#b2f7c1,#28a745); color:#155724; font-weight:bold; border:1px solid #28a745;';
        } else if($badge_text == 'Não Confirmado') {
            $badge_style = 'background: linear-gradient(90deg,#ffb3b3,#dc3545); color:#721c24; font-weight:bold; border:1px solid #dc3545;';
        } else if($badge_text == 'Em Disputa') {
            $badge_style = 'background: linear-gradient(90deg,#ffe0e0,#ff5252); color:#a71d2a; font-weight:bold; border:1px solid #ff5252;';
        } else {
            $badge_style = 'background:#e2e3e5;color:#383d41;';
        }
        
        $last_msg = $last_messages[$nm['id']] ?? null;
        $last_msg_html = '';
        if ($last_msg) {
            $remetente = $last_msg['tipo_remetente'] === 'admin' ? 'Administrador' : (htmlspecialchars($last_msg['usuario_nome'] ?? 'Usuário'));
            $last_msg_html = '<br><span style="font-size:0.93em;color:#666;">';
            $last_msg_html .= '<strong>' . $remetente . ':</strong> ' . htmlspecialchars(mb_strimwidth($last_msg['conteudo_resposta'], 0, 60, '...'), ENT_QUOTES, 'UTF-8');
            $last_msg_html .= '</span>';
        }
        
        $checkbox_html = '';
        if ($tem_item_nao_confirmado) {
            $checkbox_html = '<input type="checkbox" class="notification-checkbox mr-3" value="' . $nm['id'] . '" data-item-ids=\'' . json_encode($pending_item_ids) . '\' style="width:18px; height:18px;">';
        }
        
        $icon_class = 'fa-envelope';
        if ($notif_status == 'Confirmado') $icon_class = 'fa-envelope-open';
        
        $html .= '<div class="notification-item card mb-1 ' . $notif_card_class . '" data-notif-id="' . $nm['id'] . '" data-item-statuses="' . htmlspecialchars($status_fmt) . '" style="padding: 0.5rem 0.7rem; border-radius: 8px;">';
        $html .= '<div class="card-header notification-summary d-flex align-items-center">';
        $html .= $checkbox_html;
        $html .= '<a href="notificacoes_admin.php?notif_id=' . $nm['id'] . '" class="flex-grow-1 text-decoration-none text-dark">';
        $html .= '<div><i class="fas ' . $icon_class . '"></i> ';
        $html .= '<strong>' . htmlspecialchars($nm['admin_nome']) . '</strong> movimentou o item ';
        $html .= '<strong>' . htmlspecialchars($nm['item_nome']) . ' (' . htmlspecialchars($nm['patrimonio_novo']) . ')</strong>';
        if (!empty($nm['usuario_destino_nome'])) {
            $html .= ' para <strong>' . htmlspecialchars($nm['usuario_destino_nome']) . '</strong>';
        }
        $html .= '<div class="item-status-list mt-1" style="font-size:0.97em;">';
        $html .= ' <span class="badge ml-2" style="font-size:1em;vertical-align:middle;' . $badge_style . '">' . htmlspecialchars($badge_text, ENT_QUOTES, 'UTF-8') . '</span>';
        $html .= $last_msg_html;
        $html .= '</div></div>';
        $html .= '<div><small class="text-muted ml-2" title="Última atualização: ' . date('d/m/Y H:i', strtotime($nm['data_atualizacao'])) . '">';
        $html .= '<i class="fas fa-history"></i> ' . date('d/m/Y H:i', strtotime($nm['data_atualizacao']));
        $html .= '</small></div>';
        $html .= '</a></div>';
        $html .= '<div class="card-body notification-details" style="display: none;"></div>';
        $html .= '</div>';
    }
    
    echo json_encode(['html' => $html, 'count' => count($notificacoes_movimentacao)]);
    exit;
}

// --- Processamento de Ações via AJAX ---
if(isset($_POST['is_ajax']) && $_POST['is_ajax'] == 'true' && isset($_POST['bulk_action'])) {
    header('Content-Type: application/json');
    ob_clean(); // Limpa qualquer saída anterior
    $response = ['success' => false, 'message' => ''];
    $pdo->beginTransaction();
    try {
        $action = $_POST['bulk_action'];
        $notif_ids = isset($_POST['notif_ids']) ? json_decode($_POST['notif_ids']) : [];
        if (empty($notif_ids)) throw new Exception("Nenhuma notificação selecionada.");

        $processed_count = 0;
        $skipped_count = 0;

        foreach($notif_ids as $notif_id) {
            $notif_id = filter_var($notif_id, FILTER_VALIDATE_INT);
            if (!$notif_id) continue;

            // Obter o item_id e movimentacao_id a partir do notif_id para as ações
            $stmt_info = $pdo->prepare("SELECT item_id, movimentacao_id FROM notificacoes_movimentacao WHERE id = ?");
            $stmt_info->execute([$notif_id]);
            $info = $stmt_info->fetch(PDO::FETCH_ASSOC);
            if (!$info) continue;
            
            $item_id = $info['item_id'];
            $movimentacao_id = $info['movimentacao_id'];

            if ($action === 'bulk_undo') {
                $sql_get_mov_details = "SELECT local_origem_id, usuario_anterior_id FROM movimentacoes WHERE id = ?";
                $stmt_get_mov_details = $pdo->prepare($sql_get_mov_details);
                $stmt_get_mov_details->execute([$movimentacao_id]);
                $mov_details = $stmt_get_mov_details->fetch(PDO::FETCH_ASSOC);
                if($mov_details) {
                    // Buscar dados do item
                    $stmt_item = $pdo->prepare("SELECT nome, patrimonio_novo FROM itens WHERE id = ?");
                    $stmt_item->execute([$item_id]);
                    $item_data = $stmt_item->fetch(PDO::FETCH_ASSOC);
                    
                    // Buscar nome do responsável anterior
                    if($mov_details['usuario_anterior_id']){
                        $stmt_user = $pdo->prepare("SELECT nome FROM usuarios WHERE id = ?");
                        $stmt_user->execute([$mov_details['usuario_anterior_id']]);
                        $usuario_anterior_nome = $stmt_user->fetchColumn();
                    }
                    
                    $pdo->prepare("UPDATE itens SET local_id = ?, responsavel_id = ?, status_confirmacao = 'Confirmado' WHERE id = ?")->execute([$mov_details['local_origem_id'], $mov_details['usuario_anterior_id'], $item_id]);
                    $pdo->prepare("UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado', data_atualizacao = NOW() WHERE id = ?")->execute([$notif_id]);
                    
                    // Armazenar detalhes do item desfeito
                    if(!isset($undone_items)) $undone_items = [];
                    $undone_items[] = [
                        'nome' => $item_data['nome'],
                        'patrimonio' => $item_data['patrimonio_novo'],
                        'responsavel' => $usuario_anterior_nome ?? 'Sem responsável'
                    ];
                    
                    $processed_count++;
                }
            } elseif ($action === 'bulk_reply') {
                $admin_reply = isset($_POST['admin_reply']) ? trim($_POST['admin_reply']) : '';
                if (empty($admin_reply)) throw new Exception("A resposta não pode estar vazia.");

                $pdo->prepare("UPDATE itens SET status_confirmacao = 'Pendente' WHERE id = ?")->execute([$item_id]);
                $pdo->prepare("UPDATE notificacoes_movimentacao SET resposta_admin = ?, data_atualizacao = NOW(), status_confirmacao = 'Pendente' WHERE id = ?")->execute([$admin_reply, $notif_id]);
                
                $pdo->prepare("INSERT INTO notificacoes_respostas_historico (notificacao_movimentacao_id, remetente_id, tipo_remetente, conteudo_resposta, data_resposta) VALUES (?, ?, 'admin', ?, NOW())")->execute([$notif_id, $administrador_logado_id, $admin_reply]);
                
                // Enviar e-mail de notificação
                $stmt_user = $pdo->prepare("SELECT u.email, u.nome, i.nome as item_nome FROM usuarios u JOIN notificacoes_movimentacao nm ON u.id = nm.usuario_notificado_id JOIN itens i ON nm.item_id = i.id WHERE nm.id = ?");
                $stmt_user->execute([$notif_id]);
                $user_data = $stmt_user->fetch(PDO::FETCH_ASSOC);
                
                if ($user_data && !empty($user_data['email'])) {
                    $envio = EmailHelper::emailRespostaDisputa($user_data['email'], $user_data['nome'], $admin_reply, $user_data['item_nome']);
                    if (!$envio) {
                        file_put_contents(__DIR__ . '/debug_email.log', date('Y-m-d H:i:s') . " - [Bulk Reply] Falha ao enviar email para: " . $user_data['email'] . "\n", FILE_APPEND);
                    } else {
                        file_put_contents(__DIR__ . '/debug_email.log', date('Y-m-d H:i:s') . " - [Bulk Reply] Email enviado com sucesso para: " . $user_data['email'] . "\n", FILE_APPEND);
                    }
                } else {
                    file_put_contents(__DIR__ . '/debug_email.log', date('Y-m-d H:i:s') . " - [Bulk Reply] Dados de usuario ou email nao encontrados para notificacao ID: " . $notif_id . "\n", FILE_APPEND);
                }
                
                $processed_count++;

            } elseif ($action === 'bulk_reassign') {
                $new_user_id = isset($_POST['new_user_id']) ? filter_var($_POST['new_user_id'], FILTER_VALIDATE_INT) : 0;
                if (!$new_user_id) throw new Exception("Novo responsável inválido.");

                // Buscar nome do novo usuário
                if(!isset($new_user_name)){
                    $stmt_user = $pdo->prepare("SELECT nome FROM usuarios WHERE id = ?");
                    $stmt_user->execute([$new_user_id]);
                    $new_user_name = $stmt_user->fetchColumn();
                }

                $stmt_check = $pdo->prepare("SELECT usuario_anterior_id FROM movimentacoes WHERE id = ?");
                $stmt_check->execute([$movimentacao_id]);
                $usuario_anterior_id = $stmt_check->fetchColumn();

                if ($usuario_anterior_id === NULL || $usuario_anterior_id == 0) {
                    // Buscar dados atuais do item
                    $stmt_item = $pdo->prepare("SELECT i.local_id, i.responsavel_id, i.nome, i.patrimonio_novo FROM itens i WHERE i.id = ?");
                    $stmt_item->execute([$item_id]);
                    $item_data = $stmt_item->fetch(PDO::FETCH_ASSOC);
                    
                    // Atualizar item
                    $pdo->prepare("UPDATE itens SET responsavel_id = ?, status_confirmacao = 'Pendente' WHERE id = ?")->execute([$new_user_id, $item_id]);
                    
                    // Criar nova movimentação
                    $stmt_mov = $pdo->prepare("INSERT INTO movimentacoes (item_id, local_origem_id, local_destino_id, usuario_id, usuario_anterior_id, data_movimentacao) VALUES (?, ?, ?, ?, ?, NOW())");
                    $stmt_mov->execute([$item_id, $item_data['local_id'], $item_data['local_id'], $administrador_logado_id, $item_data['responsavel_id']]);
                    $nova_movimentacao_id = $pdo->lastInsertId();
                    
                    // Marcar notificação antiga como confirmada
                    $pdo->prepare("UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado', data_atualizacao = NOW() WHERE id = ?")->execute([$notif_id]);
                    
                    // Criar nova notificação
                    $pdo->prepare("INSERT INTO notificacoes_movimentacao (item_id, movimentacao_id, usuario_notificado_id, status_confirmacao, data_atualizacao) VALUES (?, ?, ?, 'Pendente', NOW())")->execute([$item_id, $nova_movimentacao_id, $new_user_id]);
                    
                    // Armazenar detalhes do item processado
                    if(!isset($processed_items)) $processed_items = [];
                    $processed_items[] = $item_data['nome'] . ' (' . $item_data['patrimonio_novo'] . ')';
                    
                    $processed_count++;
                } else {
                    $skipped_count++;
                }
            }
        }
        if($processed_count > 0) {
            if($action === 'bulk_undo'){
                $response['message'] = "$processed_count movimentação(ões) desfeita(s) com sucesso!\n\n";
                if(isset($undone_items) && !empty($undone_items)){
                    $response['message'] .= "Itens revertidos:\n";
                    foreach($undone_items as $item){
                        $response['message'] .= "• " . $item['nome'] . ' (' . $item['patrimonio'] . ') - Devolvido para: ' . $item['responsavel'] . "\n";
                    }
                }
            } else {
                $response['message'] = "$processed_count item(ns) reatribuído(s) com sucesso para: " . ($new_user_name ?? 'novo responsável') . "\n\n";
                if(isset($processed_items) && !empty($processed_items)){
                    $response['message'] .= "Itens reatribuídos:\n";
                    foreach($processed_items as $item_info){
                        $response['message'] .= "• " . $item_info . "\n";
                    }
                }
            }
        }
        if($skipped_count > 0) {
            $response['message'] .= ($processed_count > 0 ? "\n\n" : "");
            $response['message'] .= "ATENÇÃO: $skipped_count item(ns) não foi(ram) reatribuído(s).\n\n";
            $response['message'] .= "Motivo: Estes itens já possuem um responsável anterior registrado.\n\n";
            $response['message'] .= "A reatribuição só é permitida para itens NOVOS (sem responsável anterior).\n\n";
            $response['message'] .= "Para itens já existentes, use a opção 'Desfazer Movimentação' ou faça uma nova movimentação através do sistema.";
            $response['warning'] = true;
        }
        $pdo->commit();
        $response['success'] = true;
    } catch (Exception $e) {
        $pdo->rollBack();
        $response['message'] = "Erro: " . $e->getMessage();
    }
    echo json_encode($response);
    exit;
}

$notificacao_unica_id = isset($_GET['notif_id']) ? (int)$_GET['notif_id'] : 0;

$filtro_status = isset($_GET['filtro']) ? $_GET['filtro'] : 'Todos';

$sql = "
    SELECT
        nm.id, nm.movimentacao_id, nm.status_confirmacao, nm.justificativa_usuario, nm.resposta_admin,
        nm.data_notificacao, nm.data_atualizacao,
        i.id as item_id, i.nome as item_nome, i.patrimonio_novo, i.patrimonio_secundario, i.estado, i.observacao, i.status_confirmacao as item_status_confirmacao,
        l.nome as local_nome,
        resp.nome as responsavel_nome,
        mov.usuario_id as admin_id,
        admin_user.nome as admin_nome,
        mov.data_movimentacao,
        u_dest.nome as usuario_destino_nome
    FROM notificacoes_movimentacao nm
    JOIN itens i ON nm.item_id = i.id
    JOIN movimentacoes mov ON nm.movimentacao_id = mov.id
    JOIN usuarios admin_user ON mov.usuario_id = admin_user.id
    LEFT JOIN locais l ON i.local_id = l.id
    LEFT JOIN usuarios resp ON i.responsavel_id = resp.id
    LEFT JOIN usuarios u_dest ON mov.usuario_destino_id = u_dest.id
";

if ($notificacao_unica_id > 0) {
    $sql .= " WHERE nm.id = ?";
    $sql .= " ORDER BY nm.data_atualizacao DESC, nm.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$notificacao_unica_id]);
} else {
    $where_conditions = [];
    
    if ($filtro_status === 'Pendente') {
        $where_conditions[] = "i.status_confirmacao = 'Pendente'";
    } elseif ($filtro_status === 'Confirmado') {
        $where_conditions[] = "i.status_confirmacao = 'Confirmado'";
    } elseif ($filtro_status === 'Não Confirmado') {
        $where_conditions[] = "i.status_confirmacao = 'Nao Confirmado'";
    }
    
    if (!empty($where_conditions)) {
        $sql .= " WHERE " . implode(' AND ', $where_conditions);
    }
    
    $sql .= " ORDER BY nm.data_atualizacao DESC, nm.id DESC LIMIT 75";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
}

$notificacoes_movimentacao = $stmt->fetchAll(PDO::FETCH_ASSOC);

$notif_ids = array_column($notificacoes_movimentacao, 'id');
$last_messages = [];
if (!empty($notif_ids)) {
    $placeholders = implode(',', array_fill(0, count($notif_ids), '?'));
    $sql_last_messages = "
        SELECT h.*, u.nome as usuario_nome
        FROM notificacoes_respostas_historico h
        LEFT JOIN usuarios u ON h.remetente_id = u.id
        WHERE h.notificacao_movimentacao_id IN ($placeholders)
        AND h.data_resposta = (SELECT MAX(data_resposta) FROM notificacoes_respostas_historico WHERE notificacao_movimentacao_id = h.notificacao_movimentacao_id)
    ";
    $stmt_last_messages = $pdo->prepare($sql_last_messages);
    $stmt_last_messages->execute($notif_ids);
    while ($row = $stmt_last_messages->fetch(PDO::FETCH_ASSOC)) {
        $last_messages[$row['notificacao_movimentacao_id']] = $row;
    }
}

$notificacoes_para_exibir = [];
foreach ($notificacoes_movimentacao as $nm) {
    $item_status = $nm['item_status_confirmacao'];
    if (empty($item_status)) {
        $status_fmt = 'Pendente';
    } elseif ($item_status === 'Nao Confirmado') {
        $status_fmt = 'Não Confirmado';
    } elseif ($item_status === 'Confirmado') {
        $status_fmt = 'Confirmado';

    } elseif ($item_status === 'Em Disputa') {
        $status_fmt = 'Em Disputa';
    } else {
        $status_fmt = ucfirst($item_status);
    }

    // Collect pending item IDs for bulk actions (only for Nao Confirmado)
    $pending_item_ids = [];
    if ($item_status === 'Nao Confirmado') {
        $pending_item_ids[] = $nm['item_id'];
    }

    $notificacoes_para_exibir[] = [
        'id' => $nm['id'],
        'tipo' => 'transferencia',
        'mensagem' => "Movimentação do item: " . htmlspecialchars($nm['item_nome']) . " (Patrimônio: " . htmlspecialchars($nm['patrimonio_novo']) . "). Status: " . htmlspecialchars($status_fmt),
        'status' => $status_fmt,
        'data_envio' => $nm['data_notificacao'],
        'data_atualizacao' => $nm['data_atualizacao'],
        'administrador_nome' => $nm['admin_nome'],
        'usuario_destino_nome' => $nm['usuario_destino_nome'] ?? '',
        'assunto_titulo' => 'Movimentação de Item',
        'assunto_resumo' => "Item: " . htmlspecialchars($nm['item_nome']) . " - Status: " . htmlspecialchars($status_fmt),
        'detalhes_itens' => [
            [
                'id' => $nm['item_id'],
                'status_confirmacao' => $item_status, // valor do item
                'justificativa_usuario' => $nm['justificativa_usuario'],
                'admin_reply' => $nm['resposta_admin'],
                'nome' => $nm['item_nome'],
                'patrimonio_novo' => $nm['patrimonio_novo'],
                'patrimonio_secundario' => $nm['patrimonio_secundario'],
                'estado' => $nm['estado'],
                'observacao' => $nm['observacao'],
                'local_nome' => $nm['local_nome'],
                'responsavel_nome' => $nm['responsavel_nome'],
                'data_admin_reply' => $nm['data_atualizacao'],
            ]
        ],
        'data_item_statuses' => $status_fmt,
        'pending_item_ids' => $pending_item_ids
    ];
}
$notificacoes = $notificacoes_para_exibir;

// Contar notificações por status (baseado nos itens que TÊM notificação)
$contadores = ['Pendente' => 0, 'Confirmado' => 0, 'Nao Confirmado' => 0];
$sql_count = "SELECT 
    SUM(CASE WHEN i.status_confirmacao = 'Pendente' OR i.status_confirmacao IS NULL OR i.status_confirmacao = '' THEN 1 ELSE 0 END) as Pendente,
    SUM(CASE WHEN i.status_confirmacao = 'Confirmado' THEN 1 ELSE 0 END) as Confirmado,
    SUM(CASE WHEN i.status_confirmacao = 'Nao Confirmado' THEN 1 ELSE 0 END) as Nao_Confirmado
    FROM notificacoes_movimentacao nm
    JOIN itens i ON nm.item_id = i.id
    WHERE i.estado != 'Excluido'";
$stmt_count = $pdo->prepare($sql_count);
$stmt_count->execute();
$count_row = $stmt_count->fetch(PDO::FETCH_ASSOC);
if ($count_row) {
    $contadores['Pendente'] = (int)$count_row['Pendente'];
    $contadores['Confirmado'] = (int)$count_row['Confirmado'];
    $contadores['Nao Confirmado'] = (int)$count_row['Nao_Confirmado'];
}
?>

<div class="container mt-5">
    <?php if ($notificacao_unica_id > 0): ?>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2>Detalhes da Notificação</h2>
            <a href="notificacoes_admin.php" class="btn btn-primary btn-sm">Voltar para Notificações</a>
        </div>
    <?php else: ?>
        <h2>Gerenciar Notificações</h2>
        <p>Aqui você pode visualizar e responder às notificações dos usuários.</p>
    <?php endif; ?>
    
    <?php if (!$notificacao_unica_id): ?>
    <div class="notification-filter-controls mb-4">
        <div class="filter-header mb-3">
            <h5 class="filter-title"><i class="fas fa-filter"></i> Filtrar Notificações</h5>
        </div>
        <div class="filter-buttons-container">
            <button type="button" class="filter-btn <?php echo $filtro_status === 'Todos' ? 'active' : ''; ?>" data-filter="Todos">
                <i class="fas fa-list"></i>
                <span class="filter-label">Todos</span>
                <span class="filter-count"><?php echo array_sum($contadores); ?></span>
            </button>
            <button type="button" class="filter-btn <?php echo $filtro_status === 'Pendente' ? 'active' : ''; ?>" data-filter="Pendente">
                <i class="fas fa-clock"></i>
                <span class="filter-label">Pendentes</span>
                <span class="filter-count"><?php echo $contadores['Pendente']; ?></span>
            </button>
            <button type="button" class="filter-btn <?php echo $filtro_status === 'Confirmado' ? 'active' : ''; ?>" data-filter="Confirmado">
                <i class="fas fa-check-circle"></i>
                <span class="filter-label">Confirmados</span>
                <span class="filter-count"><?php echo $contadores['Confirmado']; ?></span>
            </button>
            <button type="button" class="filter-btn <?php echo $filtro_status === 'Não Confirmado' ? 'active' : ''; ?>" data-filter="Não Confirmado">
                <i class="fas fa-times-circle"></i>
                <span class="filter-label">Não Confirmados</span>
                <span class="filter-count"><?php echo $contadores['Nao Confirmado']; ?></span>
            </button>
        </div>
    </div>

    <?php if ($filtro_status === 'Não Confirmado' && $contadores['Nao Confirmado'] > 0): ?>
    <div id="select-all-container" class="d-flex align-items-center mb-3">
        <input type="checkbox" id="select-all-items" class="mr-2">
        <label for="select-all-items" class="mr-3 mb-0">Selecionar Todas as Não Confirmadas</label>
        <div id="bulk-actions-container" style="display: none;">
            <button id="bulk-reply-btn" class="btn btn-info btn-sm mr-2">Responder em Massa</button>
            <button id="bulk-undo-btn" class="btn btn-warning btn-sm mr-2" style="display: none;">Desfazer Movimentação</button>
            <button id="bulk-reassign-btn" class="btn btn-secondary btn-sm" style="display: none;">Reatribuir</button>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <div id="feedback-message" class="alert" style="display:none;"></div>

    <div id="loading-indicator" style="display:none; text-align:center; padding:20px;">
        <i class="fas fa-spinner fa-spin fa-2x"></i>
        <p>Carregando notificações...</p>
    </div>

    <?php if (empty($notificacoes)): ?>
        <div class="alert alert-info">Nenhuma notificação encontrada.</div>
    <?php else: ?>
        <div class="notification-inbox">
        <?php foreach ($notificacoes as $notificacao): ?>
                <?php
                // Sempre sincroniza o status da notificação com o status do item principal
                $item_status_raw = $notificacao['detalhes_itens'][0]['status_confirmacao'] ?? '';
                $tem_item_nao_confirmado = ($item_status_raw === 'Nao Confirmado');
                if (empty($item_status_raw)) {
                    $notificacao['status'] = 'Pendente';
                    $notif_card_class = 'notif-pendente';
                } elseif ($item_status_raw === 'Nao Confirmado') {
                    $notificacao['status'] = 'Não Confirmado';
                    $notif_card_class = 'notif-nao-pendente';
                } elseif ($item_status_raw === 'Confirmado') {
                    $notificacao['status'] = 'Confirmado';
                    $notif_card_class = 'notif-nao-pendente';
                } elseif ($item_status_raw === 'Em Disputa') {
                    $notificacao['status'] = 'Em Disputa';
                    $notif_card_class = 'notif-nao-pendente';
                } else {
                    $notificacao['status'] = ucfirst($item_status_raw);
                    $notif_card_class = 'notif-nao-pendente';
                }
                ?>
                <div class="notification-item card mb-1 <?php echo $notif_card_class; ?>" data-notif-id="<?php echo $notificacao['id']; ?>" data-item-statuses="<?php echo $notificacao['data_item_statuses']; ?>" style="padding: 0.5rem 0.7rem; border-radius: 8px;">
                    <div class="card-header notification-summary d-flex align-items-center">
                        <?php if (!$notificacao_unica_id && $tem_item_nao_confirmado && $filtro_status === 'Não Confirmado'): ?>
                            <input type="checkbox" class="notification-checkbox mr-3" value="<?php echo $notificacao['id']; ?>" data-item-ids='<?php echo json_encode($notificacao['pending_item_ids']); ?>' style="width:18px; height:18px;">
                        <?php endif; ?>
                        <a href="notificacoes_admin.php?notif_id=<?php echo $notificacao['id']; ?>" class="flex-grow-1 text-decoration-none text-dark">
                            <div>
                                <i class="fas <?php
                                    if ($notificacao['status'] == 'Pendente' || $notificacao['status'] == 'Em Disputa') echo 'fa-envelope';
                                    else if ($notificacao['status'] == 'Confirmado') echo 'fa-envelope-open';
                                    else echo 'fa-envelope';
                                ?>"></i>
                                <strong><?php echo htmlspecialchars($notificacao['administrador_nome']); ?></strong> movimentou o item
                                <strong><?php echo htmlspecialchars($notificacao['detalhes_itens'][0]['nome']); ?> (<?php echo htmlspecialchars($notificacao['detalhes_itens'][0]['patrimonio_novo']); ?>)</strong>
                                <?php if (!empty($notificacao['usuario_destino_nome'])): ?>
                                    para <strong><?php echo htmlspecialchars($notificacao['usuario_destino_nome']); ?></strong>
                                <?php endif; ?>
                                <div class="item-status-list mt-1" style="font-size:0.97em;">
                                    <?php
                                    // Badge do status do item principal
                                    $item_status = $notificacao['detalhes_itens'][0]['status_confirmacao'] ?? '';
                                    if (empty($item_status) || $item_status === 'Pendente') {
                                        $badge_text = 'Pendente';
                                    } elseif ($item_status === 'Nao Confirmado') {
                                        $badge_text = 'Nao Confirmado';
                                    } elseif ($item_status === 'Confirmado') {
                                        $badge_text = 'Confirmado';

                                    } elseif ($item_status === 'Em Disputa') {
                                        $badge_text = 'Em Disputa';
                                    } else {
                                        $badge_text = ucfirst($item_status);
                                    }
                                    $badge_style = '';
                                    if($badge_text == 'Pendente') {
                                        $badge_style = 'background: linear-gradient(90deg,#ffecb3,#ffc107); color:#7a5700; font-weight:bold; border:1px solid #ffc107;';
                                    } else if($badge_text == 'Confirmado') {
                                        $badge_style = 'background: linear-gradient(90deg,#b2f7c1,#28a745); color:#155724; font-weight:bold; border:1px solid #28a745;';
                                    } else if($badge_text == 'Nao Confirmado') {
                                        $badge_style = 'background: linear-gradient(90deg,#ffb3b3,#dc3545); color:#721c24; font-weight:bold; border:1px solid #dc3545;';
                                    } else if($badge_text == 'Em Disputa') {
                                        $badge_style = 'background: linear-gradient(90deg,#ffe0e0,#ff5252); color:#a71d2a; font-weight:bold; border:1px solid #ff5252;';


                                    } else {
                                        $badge_style = 'background:#e2e3e5;color:#383d41;';
                                    }
                                    echo " <span class=\"badge ml-2\" style=\"font-size:1em;vertical-align:middle;{$badge_style}\">" . htmlspecialchars($badge_text, ENT_QUOTES, 'UTF-8') . "</span>";
                                    // Buscar a última mensagem do histórico
                                    $last_msg = $last_messages[$notificacao['id']] ?? null;
                                    if ($last_msg) {
                                        $remetente = $last_msg['tipo_remetente'] === 'admin' ? 'Administrador' : ($last_msg['usuario_nome'] ?? 'Usuário');
                                        echo '<br><span style="font-size:0.93em;color:#666;">';
                                        echo '<strong>' . htmlspecialchars($remetente) . ':</strong> ' . htmlspecialchars(mb_strimwidth($last_msg['conteudo_resposta'], 0, 60, '...'), ENT_QUOTES, 'UTF-8');
                                        echo '</span>';
                                    }
                                    ?>
                                </div>
                            </div>
                            <div>
                                <small class="text-muted ml-2" title="Última atualização: <?php echo date('d/m/Y H:i', strtotime($notificacao['data_atualizacao'])); ?>">
                                    <i class="fas fa-history"></i> <?php echo date('d/m/Y H:i', strtotime($notificacao['data_atualizacao'])); ?>
                                </small>
                            </div>
                        </a>
                    </div>
                    <div class="card-body notification-details" <?php echo ($notificacao_unica_id > 0) ? '' : 'style="display: none;"'; ?>>
                        <p><strong>Mensagem Geral:</strong> <?php echo nl2br(htmlspecialchars($notificacao['mensagem'])); ?></p>

                        <!-- Histórico de Conversa -->
                        <?php
                        // Buscar histórico de respostas para esta notificação
                        $sql_historico = "SELECT h.*, u.nome as usuario_nome FROM notificacoes_respostas_historico h LEFT JOIN usuarios u ON h.remetente_id = u.id WHERE h.notificacao_movimentacao_id = ? ORDER BY h.data_resposta ASC";
                        $stmt_historico = $pdo->prepare($sql_historico);
                        $stmt_historico->execute([$notificacao['id']]);
                        $historico_respostas = $stmt_historico->fetchAll(PDO::FETCH_ASSOC);
                        ?>
                        <div class="card mt-3 mb-3">
                            <div class="card-header"><strong>Histórico da Conversa</strong></div>
                            <div class="card-body" style="max-height:350px; overflow-y:auto; background:#f8f9fa;">

                                <div class="chat-container">
                                <?php if (empty($historico_respostas)): ?>
                                    <div class="text-muted">Nenhuma mensagem registrada ainda.</div>
                                <?php else: ?>
                                    <?php foreach ($historico_respostas as $msg): ?>
                                        <div class="chat-bubble chat-<?php echo $msg['tipo_remetente'] === 'admin' ? 'admin' : 'user'; ?>">
                                            <div class="chat-meta">
                                                <strong>
                                                    <?php
                                                    if ($msg['tipo_remetente'] === 'admin') {
                                                        echo 'Administrador';
                                                    } else {
                                                        echo htmlspecialchars($msg['usuario_nome'] ?? 'Usuário');
                                                    }
                                                    ?>
                                                </strong>
                                                &bull; <?php echo date('d/m/Y H:i', strtotime($msg['data_resposta'])); ?>
                                            </div>
                                            <div><?php echo nl2br(htmlspecialchars($msg['conteudo_resposta'], ENT_QUOTES, 'UTF-8')); ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <h6 class="mt-4">Detalhes dos Itens:</h6>
                        <?php if (!empty($notificacao['detalhes_itens'])): ?>
                            <?php foreach ($notificacao['detalhes_itens'] as $item): ?>
                                <?php
                                if (empty($item['status_confirmacao'])) {
                                    $status_item = 'Pendente';
                                } else {
                                    $normalized_item_status = strtolower(str_replace(['ã', 'á', 'â', 'é', 'ê', 'í', 'ó', 'ô', 'ú', 'ç'], ['a','a','a','e','e','i','o','o','u','c'], $item['status_confirmacao']));
                                    if (strpos($normalized_item_status, 'nao confirmado') !== false) {
                                        $status_item = 'Nao Confirmado';
                                    } else {
                                        $status_item = $item['status_confirmacao'];
                                    }
                                }
                                $item_class = $status_item == 'Pendente' ? 'item-pendente' : 'item-nao-pendente';
                                ?>
                                <div class="item-detail-card card mb-1 <?php echo $item_class; ?>" data-item-id="<?php echo $item['id']; ?>" style="border-radius:6px;">
                                    <div class="card-body d-flex align-items-center" style="padding: 0.5rem 0.7rem; min-height: 40px;">
                                        <div style="flex:1; min-width:0; font-size:0.97em;">
                                            <h7 class="card-title">Item: <?php echo htmlspecialchars($item['nome']); ?> (Patrimônio: <?php echo htmlspecialchars($item['patrimonio_novo']); ?>)</h7>
                                            <ul style="margin-bottom:0.2rem;">
                                                <li><strong>ID:</strong> <?php echo htmlspecialchars($item['id']); ?></li>
                                                <li><strong>Patrimônio Secundário:</strong> <?php echo htmlspecialchars($item['patrimonio_secundario']); ?></li>
                                                <li><strong>Local:</strong> <?php echo htmlspecialchars($item['local_nome']); ?></li>
                                                <li><strong>Responsável Atual:</strong> <?php echo htmlspecialchars($item['responsavel_nome']); ?></li>
                                                <li><strong>Estado:</strong> <?php echo htmlspecialchars($item['estado']); ?></li>
                                                <li><strong>Observação:</strong> <?php echo nl2br(htmlspecialchars($item['observacao'])); ?></li>
                                                <li><strong>Patrimônio:</strong> <?php echo htmlspecialchars($item['patrimonio_novo']); ?></li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p>Nenhum item associado a esta notificação.</p>
                        <?php endif; ?>

                        <?php
                        // Only show actions if this is a single notification view and the item has been rejected by the user.
                        $main_item_status = $notificacao['detalhes_itens'][0]['status_confirmacao'] ?? '';
                        if ($notificacao_unica_id > 0 && $main_item_status === 'Nao Confirmado'):
                        ?>
                            <div class="admin-actions border-top mt-4 pt-3">
                                <h5 class="mb-3">Resolver Disputa</h5>
                                <form class="admin-action-form" action="notificacoes_admin.php?notif_id=<?php echo $notificacao['id']; ?>" method="POST">
                                    <input type="hidden" name="notificacao_id" value="<?php echo $notificacao['id']; ?>">
                                    <input type="hidden" name="item_id" value="<?php echo $notificacao['detalhes_itens'][0]['id']; ?>">
                                    
                                    <div class="form-group">
                                        <label for="admin-reply-<?php echo $notificacao['id']; ?>"><strong>1. Enviar uma resposta e devolver ao usuário:</strong></label>
                                        <p class="text-muted small">Isso marcará o item como "Pendente" novamente para que o usuário possa confirmar.</p>
                                        <textarea name="admin_reply" id="admin-reply-<?php echo $notificacao['id']; ?>" class="form-control" rows="2" placeholder="Ex: A movimentação está correta por este motivo..."></textarea>
                                    </div>
                                    <button type="submit" name="action" value="admin_reply" class="btn btn-primary">Enviar Resposta</button>
                                    
                                    <hr>

                                    <div class="form-group mt-3">
                                        <label><strong>2. Desfazer a movimentação:</strong></label>
                                        <p class="text-muted small">Isso reverterá a transferência, devolvendo o item ao local e responsável anteriores.</p>
                                        <button type="submit" name="action" value="undo_transfer" class="btn btn-warning" onclick="return confirm('Tem certeza que deseja desfazer esta movimentação? O item retornará ao responsável anterior.');">Desfazer Movimentação</button>
                                    </div>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        <?php if (!$notificacao_unica_id): ?>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>


<style>
.modal.show { z-index: 10000 !important; }
.modal-backdrop.show { z-index: 9999 !important; }
.modal-content { background: white !important; }
</style>
<div class="modal fade" id="reassign-modal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Reatribuir Itens</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div><div class="modal-body"><input type="text" id="user-search-input" class="form-control" placeholder="Buscar usuário..."><div id="user-search-results" class="list-group mt-2"></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button type="button" id="confirm-reassign" class="btn btn-primary" disabled>Confirmar</button></div></div></div></div>
<div class="modal fade" id="bulk-reply-modal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Responder em Massa</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div><div class="modal-body"><textarea id="bulk-reply-textarea" class="form-control" rows="4" placeholder="Digite sua resposta aqui..."></textarea></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button type="button" id="confirm-bulk-reply" class="btn btn-primary">Enviar</button></div></div></div></div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const selectAll = document.getElementById('select-all-items');
    let checkboxes = document.querySelectorAll('.notification-checkbox:not([disabled])');
    const bulkActionsContainer = document.getElementById('bulk-actions-container');
    let selectedUserId = null;
    let isLoading = false;
    let allLoaded = false;
    let loadAllTriggered = false;

    function getNotifIds(){
        let ids = [];
        checkboxes.forEach(cb => { if (cb.checked) ids.push(cb.value); });
        return ids;
    }

    function updateCheckboxes() {
        checkboxes = document.querySelectorAll('.notification-checkbox:not([disabled])');
        checkboxes.forEach(cb => cb.addEventListener('change', toggleBulkActions));
    }

    function toggleBulkActions() {
        checkboxes = document.querySelectorAll('.notification-checkbox:not([disabled])');
        const checkedBoxes = Array.from(checkboxes).filter(cb => cb.checked);
        const anyChecked = checkedBoxes.length > 0;

        if (bulkActionsContainer) {
            bulkActionsContainer.style.display = anyChecked ? 'flex' : 'none';
        }

        if (anyChecked) {
            // Always show both Undo and Reassign buttons.
            // The backend will handle which items are applicable for each action.
            const undoBtn = document.getElementById('bulk-undo-btn');
            if (undoBtn) {
                undoBtn.style.display = 'inline-block';
            }
            const reassignBtn = document.getElementById('bulk-reassign-btn');
            if (reassignBtn) {
                reassignBtn.style.display = 'inline-block';
            }
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', () => {
            if (selectAll.checked && !loadAllTriggered) {
                loadAllTriggered = true;
                loadAllNotifications();
            } else {
                checkboxes = document.querySelectorAll('.notification-checkbox:not([disabled])');
                checkboxes.forEach(cb => cb.checked = selectAll.checked);
                toggleBulkActions();
            }
        });
    }
    checkboxes.forEach(cb => cb.addEventListener('change', toggleBulkActions));

    function loadAllNotifications() {
        if (isLoading || allLoaded) return;
        isLoading = true;
        document.getElementById('loading-indicator').style.display = 'block';

        fetch('notificacoes_admin.php?ajax_load=true&load_all=true&filtro=' + encodeURIComponent(currentFilter))
        .then(res => res.json())
        .then(data => {
            const inbox = document.querySelector('.notification-inbox');
            inbox.innerHTML = data.html;
            allLoaded = true;
            isLoading = false;
            document.getElementById('loading-indicator').style.display = 'none';
            updateCheckboxes();
            checkboxes = document.querySelectorAll('.notification-checkbox:not([disabled])');
            checkboxes.forEach(cb => cb.checked = true);
            toggleBulkActions();
        })
        .catch(err => {
            console.error('Erro ao carregar todas as notificações:', err);
            isLoading = false;
            document.getElementById('loading-indicator').style.display = 'none';
        });
    }

    function loadMoreNotifications() {
        if (isLoading || allLoaded || loadAllTriggered) return;
        isLoading = true;
        document.getElementById('loading-indicator').style.display = 'block';

        fetch(`notificacoes_admin.php?ajax_load=true&offset=${currentOffset}&limit=75&filtro=${encodeURIComponent(currentFilter)}`)
        .then(res => res.json())
        .then(data => {
            if (data.count > 0) {
                const inbox = document.querySelector('.notification-inbox');
                inbox.insertAdjacentHTML('beforeend', data.html);
                currentOffset += data.count;
                updateCheckboxes();
                if (data.count < 75) allLoaded = true;
            } else {
                allLoaded = true;
            }
            isLoading = false;
            document.getElementById('loading-indicator').style.display = 'none';
        })
        .catch(err => {
            console.error('Erro ao carregar mais notificações:', err);
            isLoading = false;
            document.getElementById('loading-indicator').style.display = 'none';
        });
    }

    window.addEventListener('scroll', () => {
        if (loadAllTriggered) return;
        const scrollPosition = window.innerHeight + window.scrollY;
        const threshold = document.documentElement.scrollHeight - 500;
        if (scrollPosition >= threshold && !isLoading && !allLoaded) {
            loadMoreNotifications();
        }
    });

    document.getElementById('bulk-undo-btn')?.addEventListener('click', () => {
        if(confirm('Tem certeza que deseja desfazer a movimentação dos itens selecionados?')){
            sendBulkAction('bulk_undo', getNotifIds());
        }
    });
    
    document.getElementById('bulk-reassign-btn')?.addEventListener('click', () => {
        $('#reassign-modal').modal('show');
    });
    
    document.getElementById('bulk-reply-btn')?.addEventListener('click', () => {
        $('#bulk-reply-modal').modal('show');
    });

    document.getElementById('confirm-bulk-reply')?.addEventListener('click', () => {
        const reply = document.getElementById('bulk-reply-textarea').value;
        if (!reply) { alert('A resposta não pode estar vazia.'); return; }
        sendBulkAction('bulk_reply', getNotifIds(), { admin_reply: reply });
        $('#bulk-reply-modal').modal('hide');
    });

    document.getElementById('confirm-reassign')?.addEventListener('click', () => {
        if (!selectedUserId) { alert('Selecione um usuário.'); return; }
        sendBulkAction('bulk_reassign', getNotifIds(), { new_user_id: selectedUserId });
        $('#reassign-modal').modal('hide');
    });

    const searchInput = document.getElementById('user-search-input');
    if (searchInput) {
        searchInput.addEventListener('input', (e) => {
            const term = e.target.value;
            const resultsContainer = document.getElementById('user-search-results');
            if (term.length < 3) { 
                if (resultsContainer) resultsContainer.innerHTML = ''; 
                return; 
            }

            fetch(`/api/buscar_usuarios.php?q=${term}`)
            .then(res => res.json())
            .then(users => {
                if (resultsContainer) resultsContainer.innerHTML = '';
                users.forEach(user => {
                    const userEl = document.createElement('a');
                    userEl.href = '#';
                    userEl.className = 'list-group-item list-group-item-action';
                    userEl.textContent = user.nome;
                    userEl.dataset.userId = user.id;
                    userEl.addEventListener('click', (e) => {
                        e.preventDefault();
                        selectedUserId = user.id;
                        const searchInput = document.getElementById('user-search-input');
                        if (searchInput) searchInput.value = user.nome;
                        
                        const confirmBtn = document.getElementById('confirm-reassign');
                        if (confirmBtn) confirmBtn.disabled = false;

                        if (resultsContainer) resultsContainer.innerHTML = '';
                    });
                    if (resultsContainer) resultsContainer.appendChild(userEl);
                });
            });
        });
    }
    
    async function checkUserAnterior(itemIds) {
        if (itemIds.length === 0) return false;
        try {
            const response = await fetch('/api/check_user_anterior.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ item_ids: itemIds })
            });
            const data = await response.json();
            return data.all_have_user_anterior;
        } catch (error) {
            console.error('Erro ao verificar usuário anterior:', error);
            return false;
        }
    }

    function sendBulkAction(action, notifIds, extraData = {}) {
        const formData = new FormData();
        formData.append('is_ajax', 'true');
        formData.append('bulk_action', action);
        formData.append('notif_ids', JSON.stringify(notifIds));
        Object.keys(extraData).forEach(key => formData.append(key, extraData[key]));

        fetch('notificacoes_admin.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.warning) {
                alert(data.message);
            }
            const feedback = document.getElementById('feedback-message');
            if (feedback) {
                feedback.textContent = data.message;
                feedback.className = data.success ? (data.warning ? 'alert alert-warning' : 'alert alert-success') : 'alert alert-danger';
                feedback.style.display = 'block';
            }
            if (data.success) setTimeout(() => window.location.reload(), 2500);
        });
    }

    // --- Lógica para o Filtro de Status ---
    const filterButtons = document.querySelectorAll('.filter-btn');
    const urlParams = new URLSearchParams(window.location.search);
    let currentFilter = urlParams.get('filtro') || 'Todos';
    let currentOffset = 75;

    filterButtons.forEach(button => {
        button.addEventListener('click', function() {
            const filter = this.dataset.filter;
            window.location.href = 'notificacoes_admin.php?filtro=' + encodeURIComponent(filter);
        });
    });
});
</script>

<?php require_once 'includes/footer.php'; ob_end_flush(); ?>

