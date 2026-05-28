<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error_notificacoes.log');

// Inicia a sessão PHP e inclui a conexão com o banco de dados
try {
    require_once 'config/db.php';
} catch (Exception $e) {
    die('ERRO DB: ' . $e->getMessage());
}
if (session_status() == PHP_SESSION_NONE) {
    session_start(); // Inicia a sessão apenas se não houver uma ativa
} // Garante que a sessão está iniciada

// Redireciona para a página de login se o usuário não estiver logado
if (!isset($_SESSION["id"])) {
    header("location: login.php");
    exit;
}

$usuario_logado_id = $_SESSION['id']; // ID do usuário atualmente logado
error_log('DEBUG: Usuario logado ID = ' . $usuario_logado_id);

// --- Processamento de Ações do Formulário via AJAX ---

if (isset($_POST['is_ajax']) && $_POST['is_ajax'] == 'true') {
    // Ações em massa
    if (isset($_POST['bulk_action'])) {
        header('Content-Type: application/json');
        $response = ['success' => false, 'message' => ''];
        $pdo->beginTransaction();
        try {
            $action = $_POST['bulk_action'];
            $item_ids = isset($_POST['item_ids']) ? json_decode($_POST['item_ids']) : [];
            if (empty($item_ids)) throw new Exception("Nenhum item selecionado.");

            $processed_count = 0;
            foreach($item_ids as $item_id) {
                $item_id = filter_var($item_id, FILTER_VALIDATE_INT);
                if (!$item_id) continue;

                if ($action === 'bulk_confirm') {
                    $pdo->prepare("UPDATE itens SET status_confirmacao = 'Confirmado' WHERE id = ? AND responsavel_id = ?")->execute([$item_id, $usuario_logado_id]);
                    $pdo->prepare("UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado', data_atualizacao = NOW() WHERE item_id = ? AND usuario_notificado_id = ?")->execute([$item_id, $usuario_logado_id]);
                    $processed_count++;
                } elseif ($action === 'bulk_reject') {
                    $justificativa = isset($_POST['justificativa']) ? trim($_POST['justificativa']) : '';
                    if (empty($justificativa)) throw new Exception("Justificativa obrigatória.");
                    
                    $sql_notif_id = "SELECT id FROM notificacoes_movimentacao WHERE item_id = ? AND usuario_notificado_id = ? ORDER BY id DESC LIMIT 1";
                    $stmt_notif_id = $pdo->prepare($sql_notif_id);
                    $stmt_notif_id->execute([$item_id, $usuario_logado_id]);
                    $notif_id = $stmt_notif_id->fetchColumn();
                    
                    if ($notif_id) {
                        $pdo->prepare("INSERT INTO notificacoes_respostas_historico (notificacao_movimentacao_id, remetente_id, tipo_remetente, conteudo_resposta, data_resposta) VALUES (?, ?, 'usuario', ?, NOW())")->execute([$notif_id, $usuario_logado_id, $justificativa]);
                    }
                    $pdo->prepare("UPDATE itens SET status_confirmacao = 'Nao Confirmado' WHERE id = ? AND responsavel_id = ?")->execute([$item_id, $usuario_logado_id]);
                    $pdo->prepare("UPDATE notificacoes_movimentacao SET status_confirmacao = 'Nao Confirmado', data_atualizacao = NOW() WHERE item_id = ? AND usuario_notificado_id = ?")->execute([$item_id, $usuario_logado_id]);
                    $processed_count++;
                }
            }
            $response['message'] = "$processed_count itens processados com sucesso.";
            $pdo->commit();
            $response['success'] = true;
        } catch (Exception $e) {
            $pdo->rollBack();
            $response['message'] = "Erro: " . $e->getMessage();
        }
        echo json_encode($response);
        exit;
    }

    // Ações individuais
    ob_start();
    header('Content-Type: application/json');
    header('Cache-Control: no-cache, must-revalidate');
    $response = [
        'success' => false, 
        'message' => '', 
        'new_item_status' => '', 
        'new_notif_status' => '',
        'justificativa' => '',
    // 'data_justificativa' removido pois não existe na tabela
    ];

    // Validação robusta dos dados recebidos
    if (isset($_POST['notificacao_id'], $_POST['item_id'], $_POST['action'])) {
        $notificacao_id = filter_var($_POST['notificacao_id'], FILTER_VALIDATE_INT);
        $item_id = filter_var($_POST['item_id'], FILTER_VALIDATE_INT);
        $action = $_POST['action'];
        $justificativa = isset($_POST['justificativa']) ? trim($_POST['justificativa']) : '';

        if (!$notificacao_id || !$item_id) {
            $response['message'] = 'ID de notificação ou item inválido.';
            echo json_encode($response);
            exit;
        }

        $pdo->beginTransaction();
        try {
            // Verifica se a notificação pertence ao usuário logado e ao item correto e obtém movimentacao_id
            $sql_check = "SELECT id, movimentacao_id FROM notificacoes_movimentacao WHERE id = ? AND item_id = ? AND usuario_notificado_id = ?";
            $stmt_check = $pdo->prepare($sql_check);
            $stmt_check->execute([$notificacao_id, $item_id, $usuario_logado_id]);
            $row_check = $stmt_check->fetch(PDO::FETCH_ASSOC);
            if (!$row_check) {
                throw new Exception("Notificação inválida, não pertence a você ou o item não corresponde.");
            }
            $movimentacao_id = $row_check['movimentacao_id'];
            $data_atualizacao = date('Y-m-d H:i:s');

            // Atualiza o status do item conforme ação
            if ($action === 'confirmar_item') {
                $sql_update_item = "UPDATE itens SET status_confirmacao = 'Confirmado' WHERE id = ?";
                $pdo->prepare($sql_update_item)->execute([$item_id]);
                $pdo->prepare("UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado', data_atualizacao = NOW() WHERE id = ?")->execute([$notificacao_id]);
                $new_item_status = 'Confirmado';
            } elseif ($action === 'nao_confirmar_item') {
                if (empty($justificativa)) throw new Exception('Justificativa obrigatória para não confirmar.');
                $sql_insert_history = "INSERT INTO notificacoes_respostas_historico (notificacao_movimentacao_id, remetente_id, tipo_remetente, conteudo_resposta, data_resposta) VALUES (?, ?, 'usuario', ?, NOW())";
                $pdo->prepare($sql_insert_history)->execute([$notificacao_id, $usuario_logado_id, $justificativa]);
                // Atualiza o status do item na tabela principal
                $sql_update_item = "UPDATE itens SET status_confirmacao = 'Nao Confirmado' WHERE id = ?";
                $pdo->prepare($sql_update_item)->execute([$item_id]);
                $pdo->prepare("UPDATE notificacoes_movimentacao SET status_confirmacao = 'Nao Confirmado', data_atualizacao = NOW() WHERE id = ?")->execute([$notificacao_id]);
                $new_item_status = 'Nao Confirmado';
            } else {
                throw new Exception('Ação inválida.');
            }

            // Atualiza status geral da notificação (movimentação)
            $new_notif_status = 'Pendente';
            if($movimentacao_id) {
                $stmt_statuses = $pdo->prepare("SELECT status_confirmacao FROM notificacoes_movimentacao WHERE movimentacao_id = ?");
                $stmt_statuses->execute([$movimentacao_id]);
                $statuses = $stmt_statuses->fetchAll(PDO::FETCH_COLUMN);
                $unique_statuses = array_unique($statuses);
                if (in_array('Em Disputa', $unique_statuses)) {
                    $new_notif_status = 'Em Disputa';
                } elseif (
                    in_array('Nao Confirmado', $unique_statuses) ||
                    in_array('nao_confirmado', $unique_statuses) ||
                    in_array('Não Confirmado', $unique_statuses)
                ) {
                    $new_notif_status = 'Não Confirmado';
                } elseif (in_array('Pendente', $unique_statuses)) {
                    $new_notif_status = 'Pendente';
                } elseif (count($unique_statuses) == 1 && $unique_statuses[0] == 'Confirmado') {
                    $new_notif_status = 'Confirmado';
                } else {
                    $new_notif_status = 'Confirmado';
                }
            }

            $pdo->commit();
            $response['success'] = true;
            $response['new_item_status'] = $new_item_status;
            $response['new_notif_status'] = $new_notif_status;

        } catch (Exception $e) {
            $pdo->rollBack();
            $response['message'] = "Erro: " . $e->getMessage();
            error_log("Erro na ação de notificação: " . $e->getMessage());
        }
    } else {
        $response['message'] = 'Dados incompletos na requisição.';
    }
    // Limpa qualquer saída inesperada antes do JSON
    $buffer = ob_get_clean();
    if (strlen($buffer) > 0) {
        $response['message'] .= ' [Aviso de saída inesperada: ' . strip_tags($buffer) . ']';
    }
    echo json_encode($response);
    exit;
}

// --- Lógica para buscar notificações para exibição da página (apenas se não for AJAX) ---

// Endpoint AJAX para lazy loading
if (isset($_GET['ajax_load']) && $_GET['ajax_load'] == 'true') {
    header('Content-Type: application/json');
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 75;
    $load_all = isset($_GET['load_all']) && $_GET['load_all'] == 'true';
    $filtro = isset($_GET['filtro']) ? $_GET['filtro'] : 'Todos';
    
    $sql = "
        SELECT
            i.id as item_id, i.nome as item_nome, i.patrimonio_novo, i.patrimonio_secundario, i.estado, i.observacao, i.status_confirmacao as item_status_confirmacao,
            l.nome as local_nome,
            resp.nome as responsavel_nome,
            MAX(nm.id) as id, MAX(nm.movimentacao_id) as movimentacao_id, MAX(nm.status_confirmacao) as status_confirmacao, MAX(nm.justificativa_usuario) as justificativa_usuario, MAX(nm.resposta_admin) as resposta_admin,
            MAX(nm.data_notificacao) as data_notificacao, MAX(nm.data_atualizacao) as data_atualizacao,
            MAX(mov.usuario_id) as admin_id,
            MAX(admin_user.nome) as admin_nome,
            MAX(mov.data_movimentacao) as data_movimentacao
        FROM itens i
        JOIN notificacoes_movimentacao nm ON i.id = nm.item_id
        JOIN movimentacoes mov ON nm.movimentacao_id = mov.id
        JOIN usuarios admin_user ON mov.usuario_id = admin_user.id
        LEFT JOIN locais l ON i.local_id = l.id
        LEFT JOIN usuarios resp ON i.responsavel_id = resp.id
        WHERE i.responsavel_id = ? AND nm.usuario_notificado_id = ? AND i.estado != 'Excluido'
    ";
    
    if ($filtro !== 'Todos') {
        if ($filtro === 'Não Confirmado') {
            $sql .= " AND i.status_confirmacao = 'Nao Confirmado'";
        } else {
            $sql .= " AND i.status_confirmacao = ?";
        }
    }
    
    $sql .= " GROUP BY i.id ORDER BY MAX(nm.data_atualizacao) DESC, i.id DESC";
    
    if (!$load_all) {
        $sql .= " LIMIT ? OFFSET ?";
    }
    
    $stmt = $pdo->prepare($sql);
    if ($filtro !== 'Todos' && $filtro !== 'Não Confirmado') {
        if (!$load_all) {
            $stmt->execute([$usuario_logado_id, $usuario_logado_id, $filtro, $limit, $offset]);
        } else {
            $stmt->execute([$usuario_logado_id, $usuario_logado_id, $filtro]);
        }
    } else {
        if (!$load_all) {
            $stmt->execute([$usuario_logado_id, $usuario_logado_id, $limit, $offset]);
        } else {
            $stmt->execute([$usuario_logado_id, $usuario_logado_id]);
        }
    }
    
    $notificacoes_movimentacao = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    ob_start();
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
        
        $tem_item_pendente = (empty($item_status) || $item_status === 'Pendente');
        $notif_card_class = $tem_item_pendente ? 'notif-pendente' : 'notif-nao-pendente';
        
        echo '<div class="notification-item card mb-1 ' . $notif_card_class . '" data-notif-id="' . $nm['id'] . '" data-item-statuses="' . htmlspecialchars($item_status) . '" style="padding: 0.5rem 0.7rem; border-radius: 8px;">';
        echo '<div class="card-header notification-summary d-flex align-items-center">';
        if ($tem_item_pendente) {
            echo '<input type="checkbox" class="notification-checkbox mr-3" value="' . $nm['id'] . '" data-item-ids=\'[' . $nm['item_id'] . ']\' style="width:18px; height:18px;">';
        }
        echo '<a href="notificacoes_usuario.php?notif_id=' . $nm['id'] . '" class="flex-grow-1 text-decoration-none text-dark">';
        echo '<div><i class="fas fa-envelope"></i> <strong>' . htmlspecialchars($nm['admin_nome']) . '</strong> <strong class="ml-2">lhe enviou o seguinte item:</strong>';
        echo '<div class="item-status-list mt-1" style="font-size:0.97em;"><strong>' . htmlspecialchars($nm['item_nome']) . '</strong> | Patrimônio: ' . htmlspecialchars($nm['patrimonio_novo']);
        
        $badge_style = '';
        if($status_fmt == 'Pendente') {
            $badge_style = 'background: linear-gradient(90deg,#ffecb3,#ffc107); color:#7a5700; font-weight:bold; border:1px solid #ffc107;';
        } else if($status_fmt == 'Confirmado') {
            $badge_style = 'background: linear-gradient(90deg,#b2f7c1,#28a745); color:#155724; font-weight:bold; border:1px solid #28a745;';
        } else if($status_fmt == 'Não Confirmado') {
            $badge_style = 'background: linear-gradient(90deg,#ffb3b3,#dc3545); color:#721c24; font-weight:bold; border:1px solid #dc3545;';
        }
        echo ' <span class="badge ml-2" style="font-size:1em;vertical-align:middle;' . $badge_style . '">' . htmlspecialchars($status_fmt) . '</span></div></div>';
        echo '<div><small class="text-muted ml-2"><i class="fas fa-history"></i> ' . date('d/m/Y H:i', strtotime($nm['data_atualizacao'])) . '</small></div>';
        echo '</a></div></div>';
    }
    $html = ob_get_clean();
    
    echo json_encode(['success' => true, 'html' => $html, 'count' => count($notificacoes_movimentacao)]);
    exit;
}

$notificacoes_movimentacao = [];
$notificacao_unica_id = isset($_GET['notif_id']) ? (int)$_GET['notif_id'] : 0;
$filtro = isset($_GET['filtro']) ? $_GET['filtro'] : 'Todos';

$sql = "
    SELECT
        i.id as item_id, i.nome as item_nome, i.patrimonio_novo, i.patrimonio_secundario, i.estado, i.observacao, i.status_confirmacao as item_status_confirmacao,
        l.nome as local_nome,
        resp.nome as responsavel_nome,
        MAX(nm.id) as id, MAX(nm.movimentacao_id) as movimentacao_id, MAX(nm.status_confirmacao) as status_confirmacao, MAX(nm.justificativa_usuario) as justificativa_usuario, MAX(nm.resposta_admin) as resposta_admin,
        MAX(nm.data_notificacao) as data_notificacao, MAX(nm.data_atualizacao) as data_atualizacao,
        MAX(mov.usuario_id) as admin_id,
        MAX(admin_user.nome) as admin_nome,
        MAX(mov.data_movimentacao) as data_movimentacao
    FROM itens i
    JOIN notificacoes_movimentacao nm ON i.id = nm.item_id
    JOIN movimentacoes mov ON nm.movimentacao_id = mov.id
    JOIN usuarios admin_user ON mov.usuario_id = admin_user.id
    LEFT JOIN locais l ON i.local_id = l.id
    LEFT JOIN usuarios resp ON i.responsavel_id = resp.id
    WHERE i.responsavel_id = ? AND nm.usuario_notificado_id = ? AND i.estado != 'Excluido'
";

if ($notificacao_unica_id > 0) {
    $sql .= " AND nm.id = ?";
    $sql .= " GROUP BY i.id ORDER BY MAX(nm.data_atualizacao) DESC, i.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$usuario_logado_id, $usuario_logado_id, $notificacao_unica_id]);
} else {
    if ($filtro !== 'Todos') {
        if ($filtro === 'Não Confirmado') {
            $sql .= " AND i.status_confirmacao = 'Nao Confirmado'";
        } else {
            $sql .= " AND i.status_confirmacao = ?";
        }
    }
    $sql .= " GROUP BY i.id ORDER BY MAX(nm.data_atualizacao) DESC, i.id DESC LIMIT 75";
    $stmt = $pdo->prepare($sql);
    if ($filtro !== 'Todos' && $filtro !== 'Não Confirmado') {
        $stmt->execute([$usuario_logado_id, $usuario_logado_id, $filtro]);
    } else {
        $stmt->execute([$usuario_logado_id, $usuario_logado_id]);
    }
}

$notificacoes_movimentacao = $stmt->fetchAll(PDO::FETCH_ASSOC);
error_log('DEBUG: Query principal executada. Total = ' . count($notificacoes_movimentacao));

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

$all_movimentacao_ids = array_unique(array_column($notificacoes_movimentacao, 'movimentacao_id'));
$all_items_statuses_by_movimentacao = [];
if (!empty($all_movimentacao_ids)) {
    $placeholders = implode(',', array_fill(0, count($all_movimentacao_ids), '?'));
    $sql_all_items_statuses = "SELECT nm.movimentacao_id, i.status_confirmacao FROM itens i JOIN notificacoes_movimentacao nm ON i.id = nm.item_id WHERE nm.movimentacao_id IN ($placeholders) AND nm.usuario_notificado_id = ?";
    $stmt_all_items_statuses = $pdo->prepare($sql_all_items_statuses);
    $stmt_all_items_statuses->execute(array_merge($all_movimentacao_ids, [$usuario_logado_id]));
    while ($row = $stmt_all_items_statuses->fetch(PDO::FETCH_ASSOC)) {
        $all_items_statuses_by_movimentacao[$row['movimentacao_id']][] = $row['status_confirmacao'];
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
    // Collect all unique statuses for this notification
    $all_items_statuses = isset($all_items_statuses_by_movimentacao[$nm['movimentacao_id']]) ? $all_items_statuses_by_movimentacao[$nm['movimentacao_id']] : [];
    $unique_statuses = array_unique($all_items_statuses);
    $status_string = implode(',', $unique_statuses);

    $notificacoes_para_exibir[] = [
        'id' => $nm['id'],
        'tipo' => 'transferencia',
        'mensagem' => "Movimentação de item: " . htmlspecialchars($nm['item_nome']) . " (Patrimônio: " . htmlspecialchars($nm['patrimonio_novo']) . "). Status: " . htmlspecialchars($status_fmt),
        'status' => $status_fmt,
        'data_envio' => $nm['data_notificacao'],
        'data_atualizacao' => $nm['data_atualizacao'],
        'administrador_nome' => $nm['admin_nome'],
        'assunto_titulo' => 'lhe enviou o seguinte item:' ,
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
        'data_item_statuses' => $status_string
    ];
}
$notificacoes = $notificacoes_para_exibir;
error_log('DEBUG: Notificacoes preparadas para exibir = ' . count($notificacoes));

// Contar itens únicos por status (cada item tem apenas um status)
$contadores = ['Pendente' => 0, 'Confirmado' => 0, 'Nao Confirmado' => 0];
$sql_count = "SELECT i.status_confirmacao, COUNT(DISTINCT i.id) as total 
              FROM itens i
              JOIN notificacoes_movimentacao nm ON i.id = nm.item_id 
              WHERE nm.usuario_notificado_id = ? AND i.responsavel_id = ? AND i.estado != 'Excluido' 
              GROUP BY i.status_confirmacao";
$stmt_count = $pdo->prepare($sql_count);
$stmt_count->execute([$usuario_logado_id, $usuario_logado_id]);
$counts = $stmt_count->fetchAll(PDO::FETCH_ASSOC);
foreach ($counts as $count) {
    if ($count['status_confirmacao'] === 'Nao Confirmado') $contadores['Nao Confirmado'] = $count['total'];
    elseif ($count['status_confirmacao'] === 'Confirmado') $contadores['Confirmado'] = $count['total'];
    elseif ($count['status_confirmacao'] === 'Pendente') $contadores['Pendente'] = $count['total'];
}

error_log('DEBUG: Antes de carregar header');
try {
    require_once 'includes/header.php';
    error_log('DEBUG: Header carregado OK');
} catch (Exception $e) {
    die('ERRO HEADER: ' . $e->getMessage());
}
?>

<div class="container mt-5">
    <?php if ($notificacao_unica_id > 0): ?>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2>Detalhes da Notificação</h2>
            <a href="notificacoes_usuario.php" class="btn btn-primary btn-sm">Voltar para Notificações</a>
        </div>
    <?php else: ?>
        <h2>Minhas Notificações de Inventário</h2>
        <p>Aqui você pode visualizar e confirmar as movimentações de itens atribuídos a você.</p>
    <?php endif; ?>

    <div id="feedback-message" class="alert" style="display:none;"></div>

    <?php if (!$notificacao_unica_id): ?>
    <div class="notification-filter-controls mb-4">
        <div class="filter-header mb-3">
            <h5 class="filter-title"><i class="fas fa-filter"></i> Filtrar Notificações</h5>
        </div>
        <div class="filter-buttons-container">
            <button class="filter-btn active" data-filter="Todos">
                <i class="fas fa-list"></i>
                <span class="filter-label">Todos</span>
                <span class="filter-count"><?php echo array_sum($contadores); ?></span>
            </button>
            <button class="filter-btn" data-filter="Pendente">
                <i class="fas fa-clock"></i>
                <span class="filter-label">Pendentes</span>
                <span class="filter-count"><?php echo $contadores['Pendente']; ?></span>
            </button>
            <button class="filter-btn" data-filter="Confirmado">
                <i class="fas fa-check-circle"></i>
                <span class="filter-label">Confirmados</span>
                <span class="filter-count"><?php echo $contadores['Confirmado']; ?></span>
            </button>
            <button class="filter-btn" data-filter="Nao Confirmado">
                <i class="fas fa-times-circle"></i>
                <span class="filter-label">Não Confirmados</span>
                <span class="filter-count"><?php echo $contadores['Nao Confirmado']; ?></span>
            </button>
        </div>
    </div>
    <?php endif; ?>

    <?php if (empty($notificacoes)): ?>
        <div class="alert alert-info">Você não possui notificações no momento.</div>
    <?php else: ?>

    <?php if (!$notificacao_unica_id && $filtro === 'Pendente'): ?>
    <div class="d-flex align-items-center mb-3" id="select-all-container">
        <input type="checkbox" id="select-all-items" class="mr-2">
        <label for="select-all-items" class="mr-3 mb-0">Selecionar Todas</label>
        <div id="bulk-actions-container" style="display: none;">
            <button id="bulk-confirm-btn" class="btn btn-success btn-sm mr-2">Confirmar Selecionadas</button>
            <button id="bulk-reject-btn" class="btn btn-danger btn-sm">Não Confirmar Selecionadas</button>
        </div>
    </div>
    <?php endif; ?>
        <div class="notification-inbox" id="notification-inbox">
        <?php foreach ($notificacoes as $notificacao): ?>
                <?php
                // Sempre sincroniza o status da notificação com o status do item principal
                $item_status_raw = isset($notificacao['detalhes_itens'][0]['status_confirmacao']) ? $notificacao['detalhes_itens'][0]['status_confirmacao'] : '';
                $tem_item_pendente = (empty($item_status_raw) || $item_status_raw === 'Pendente');
                // Collect pending item IDs for bulk actions
                $pending_item_ids = [];
                foreach ($notificacao['detalhes_itens'] as $item) {
                    if (empty($item['status_confirmacao']) || $item['status_confirmacao'] === 'Pendente') {
                        $pending_item_ids[] = $item['id'];
                    }
                }
                $tem_item_pendente = !empty($pending_item_ids);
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
                        <?php if (!$notificacao_unica_id && $tem_item_pendente): ?>
                            <input type="checkbox" class="notification-checkbox mr-3" value="<?php echo $notificacao['id']; ?>" data-item-ids='<?php echo json_encode($pending_item_ids); ?>' style="width:18px; height:18px;">
                        <?php endif; ?>
                        <a href="notificacoes_usuario.php?notif_id=<?php echo $notificacao['id']; ?>" class="flex-grow-1 text-decoration-none text-dark">
                            <div>
                                <i class="fas <?php 
                                    if ($notificacao['status'] == 'Pendente' || $notificacao['status'] == 'Em Disputa') echo 'fa-envelope';
                                    else if ($notificacao['status'] == 'Confirmado') echo 'fa-envelope-open';
                                    else echo 'fa-envelope';
                                ?>"></i>
                                <strong><?php echo htmlspecialchars($notificacao['administrador_nome']); ?></strong>
                                <strong class="ml-2"><?php echo $notificacao['assunto_titulo']; ?>:</strong>
                                <span class="assunto-resumo"></span>
                                <div class="item-status-list mt-1" style="font-size:0.97em;">
                                    <strong><?php echo htmlspecialchars($notificacao['detalhes_itens'][0]['nome']); ?></strong> |
                                    Patrimônio: <?php echo htmlspecialchars($notificacao['detalhes_itens'][0]['patrimonio_novo']); ?>
                                    <?php
                                    // Badge do status do item principal
                                    $item_status = isset($notificacao['detalhes_itens'][0]['status_confirmacao']) ? $notificacao['detalhes_itens'][0]['status_confirmacao'] : '';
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
                                    $last_msg = isset($last_messages[$notificacao['id']]) ? $last_messages[$notificacao['id']] : null;
                                    if ($last_msg) {
                                        $remetente = $last_msg['tipo_remetente'] === 'admin' ? 'Administrador' : (isset($last_msg['usuario_nome']) ? $last_msg['usuario_nome'] : 'Usuário');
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
                                <style>
                                .chat-bubble { max-width: 70%; padding: 10px 15px; border-radius: 15px; margin-bottom: 8px; position: relative; }
                                .chat-admin { background: #e3f0fa; color: #124a80; align-self: flex-end; margin-left:auto; }
                                .chat-user { background: #e9ecef; color: #333; align-self: flex-start; margin-right:auto; }
                                .chat-meta { font-size: 0.85em; color: #888; margin-bottom: 2px; }
                                .chat-container { display: flex; flex-direction: column; }
                                </style>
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
                                        <?php if (!$notificacao_unica_id && (empty($item['status_confirmacao']) || $item['status_confirmacao'] == 'Pendente')): ?>
                                            <input type="checkbox" class="item-checkbox mr-3" name="itens_confirmar[]" value="<?php echo $item['id']; ?>" data-notif-id="<?php echo $notificacao['id']; ?>" style="width:18px; height:18px; margin-right:12px;">
                                        <?php endif; ?>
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
                                            <?php if (empty($item['status_confirmacao']) || $item['status_confirmacao'] == 'Pendente'): ?>
                                                <div class="mt-2 item-actions-container" id="item_actions_<?php echo $notificacao['id']; ?>_<?php echo $item['id']; ?>">
                                                    <form class="item-action-form d-inline" data-notif-id="<?php echo $notificacao['id']; ?>" data-item-id="<?php echo $item['id']; ?>">
                                                        <input type="hidden" name="action" value="confirmar_item">
                                                        <button type="submit" class="btn btn-success btn-sm">Confirmar</button>
                                                </form>

                                                    <button type="button" class="btn btn-danger btn-sm ml-2" onclick="showItemJustificativaForm(<?php echo $notificacao['id']; ?>, <?php echo $item['id']; ?>)">Não Confirmar</button>
                                                    <div id="item_justificativa_form_<?php echo $notificacao['id']; ?>_<?php echo $item['id']; ?>" style="display:none; margin-top: 10px;">
                                                        <form class="item-action-form" data-notif-id="<?php echo $notificacao['id']; ?>" data-item-id="<?php echo $item['id']; ?>">
                                                            <input type="hidden" name="action" value="nao_confirmar_item">
                                                            <div class="form-group">
                                                                <label for="item_justificativa_<?php echo $notificacao['id']; ?>_<?php echo $item['id']; ?>">Justificativa para este item:</label>
                                                                <textarea name="justificativa" id="item_justificativa_<?php echo $notificacao['id']; ?>_<?php echo $item['id']; ?>" class="form-control" rows="2" required></textarea>
                                                            </div>
                                                            <button type="submit" class="btn btn-primary btn-sm">Enviar Justificativa</button>
                                                            <button type="button" class="btn btn-secondary btn-sm" onclick="hideItemJustificativaForm(<?php echo $notificacao['id']; ?>, <?php echo $item['id']; ?>)">Cancelar</button>
                                                        </form>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p>Nenhum item associado a esta notificação.</p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div id="loading-indicator" class="text-center py-3" style="display:none;">
            <i class="fas fa-spinner fa-spin"></i> Carregando mais notificações...
        </div>
    <?php endif; ?>

<style>
.modal.show { z-index: 10000 !important; }
.modal-backdrop.show { z-index: 9999 !important; }
.modal-content { background: white !important; }
</style>
<div class="modal fade" id="bulk-reject-modal" tabindex="-1" role="dialog"><div class="modal-dialog" role="document"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Não Confirmar Itens Selecionados</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div><div class="modal-body"><textarea id="bulk-reject-textarea" class="form-control" rows="4" placeholder="Digite a justificativa para todos os itens selecionados..."></textarea></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button type="button" id="confirm-bulk-reject" class="btn btn-danger">Não Confirmar</button></div></div></div></div>
</div>

<script>
// Funções para exibir/esconder o formulário de justificativa para itens individuais
function showItemJustificativaForm(notifId, itemId) {
    const form = document.getElementById(`item_justificativa_form_${notifId}_${itemId}`);
    if (form) form.style.display = 'block';
}

function hideItemJustificativaForm(notifId, itemId) {
    const form = document.getElementById(`item_justificativa_form_${notifId}_${itemId}`);
    if (form) form.style.display = 'none';
}

// Lógica para submissão de formulários via AJAX
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.item-action-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            e.preventDefault();

            const formData = new FormData(this);
            formData.append('is_ajax', 'true');
            formData.append('notificacao_id', this.dataset.notifId);
            formData.append('item_id', this.dataset.itemId);

            const itemId = this.dataset.itemId;
            const notifId = this.dataset.notifId;

            fetch('notificacoes_usuario.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                const feedbackMessage = document.getElementById('feedback-message');
                feedbackMessage.style.display = 'block';
                let msg = data.message && data.message.trim() !== '' ? data.message : (data.success ? 'Ação realizada com sucesso!' : 'Ocorreu um erro ao processar sua solicitação.');
                feedbackMessage.textContent = msg;
                feedbackMessage.className = `alert ${data.success ? 'alert-success' : 'alert-danger'}`;

                if (data.success) {
                    // Atualiza o status do item na UI
                    const itemCard = document.querySelector(`.item-detail-card[data-item-id="${itemId}"]`);
                    if (itemCard) {
                        const statusBadge = itemCard.querySelector('.item-status-badge');
                        if (statusBadge) {
                            statusBadge.textContent = data.new_item_status;
                            updateBadgeClass(statusBadge, data.new_item_status);
                        }
                        // Esconde os botões de ação após confirmação
                        const actionContainer = document.getElementById(`item_actions_${notifId}_${itemId}`);
                        if (actionContainer) {
                            actionContainer.style.display = 'none';
                        }
                        hideItemJustificativaForm(notifId, itemId);

                        // Adiciona/atualiza o bloco de justificativa do usuário
                        let justificativaBlock = itemCard.querySelector('.item-justificativa-block');
                        if (!justificativaBlock) {
                            justificativaBlock = document.createElement('li');
                            justificativaBlock.className = 'item-justificativa-block';
                            // Insere no <ul> de detalhes do item
                            const ul = itemCard.querySelector('ul');
                            if (ul) ul.appendChild(justificativaBlock);
                        }
                        justificativaBlock.innerHTML = `<strong>Sua Justificativa:</strong> ${data.justificativa ? data.justificativa.replace(/\n/g, '<br>') : ''}<br><small>Respondido agora</small>`;
                    }

                    // Atualiza o status geral da notificação na UI
                    const notifItem = document.querySelector(`.notification-item[data-notif-id="${notifId}"]`);
                    if (notifItem) {
                        const notifStatusBadge = notifItem.querySelector('.item-status-badges .badge');
                        const notifIcon = notifItem.querySelector('.fas');

                        if (notifStatusBadge) {
                            notifStatusBadge.textContent = data.new_notif_status;
                            updateBadgeClass(notifStatusBadge, data.new_notif_status);
                        }
                        if (notifIcon) {
                            updateNotifIcon(notifIcon, data.new_notif_status);
                        }
                    }
                }
            })
            .catch(error => {
                console.error('Erro na requisição Fetch:', error);
                const feedbackMessage = document.getElementById('feedback-message');
                feedbackMessage.style.display = 'block';
                feedbackMessage.className = 'alert alert-danger';
                feedbackMessage.textContent = 'Ocorreu um erro ao processar sua solicitação.';
            });
        });
    });

    // Função auxiliar para atualizar a classe do badge
    function updateBadgeClass(badge, status) {
        badge.className = 'badge item-status-badge ';
        if (status === 'Pendente') badge.classList.add('badge-warning');
        else if (status === 'Confirmado') badge.classList.add('badge-success');
        else if (status === 'Nao Confirmado' || status === 'Em Disputa') badge.classList.add('badge-danger');

        else badge.classList.add('badge-secondary');
    }

    // Função auxiliar para atualizar o ícone da notificação
    function updateNotifIcon(icon, status) {
        icon.className = 'fas';
        if (status === 'Pendente' || status === 'Em Disputa') icon.classList.add('fa-envelope');
        else if (status === 'Confirmado') icon.classList.add('fa-envelope-open');
        else icon.classList.add('fa-envelope');
    }

    // --- Lazy Loading ---
    const urlParams = new URLSearchParams(window.location.search);
    let currentFilter = urlParams.get('filtro') || 'Todos';
    let currentOffset = 75;
    let isLoading = false;
    let allLoaded = false;
    let loadAllTriggered = false;
    
    function loadAllNotifications() {
        if (isLoading || allLoaded) return;
        isLoading = true;
        document.getElementById('loading-indicator').style.display = 'block';

        fetch('notificacoes_usuario.php?ajax_load=true&load_all=true&filtro=' + encodeURIComponent(currentFilter))
        .then(res => res.json())
        .then(data => {
            const inbox = document.querySelector('.notification-inbox');
            inbox.innerHTML = data.html;
            allLoaded = true;
            isLoading = false;
            document.getElementById('loading-indicator').style.display = 'none';
            notificationCheckboxes = document.querySelectorAll('.notification-checkbox');
            notificationCheckboxes.forEach(cb => {
                cb.checked = true;
                cb.addEventListener('change', toggleBulkActions);
            });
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
        
        fetch(`notificacoes_usuario.php?ajax_load=true&offset=${currentOffset}&limit=75&filtro=${encodeURIComponent(currentFilter)}`)
        .then(res => res.json())
        .then(data => {
            if (data.count > 0) {
                const inbox = document.querySelector('.notification-inbox');
                inbox.insertAdjacentHTML('beforeend', data.html);
                currentOffset += data.count;
                notificationCheckboxes = document.querySelectorAll('.notification-checkbox');
                notificationCheckboxes.forEach(cb => cb.addEventListener('change', toggleBulkActions));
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
    
    // --- Lógica para Seleção em Massa ---
    const selectAll = document.getElementById('select-all-items');
    let notificationCheckboxes = document.querySelectorAll('.notification-checkbox');
    const bulkActionsContainer = document.getElementById('bulk-actions-container');

    function toggleBulkActions() {
        if (!bulkActionsContainer) return;
        const checkedBoxes = Array.from(notificationCheckboxes).filter(cb => cb.checked);
        bulkActionsContainer.style.display = checkedBoxes.length > 0 ? 'flex' : 'none';
    }

    if (selectAll) {
        selectAll.addEventListener('change', () => {
            if (selectAll.checked && !loadAllTriggered) {
                loadAllTriggered = true;
                loadAllNotifications();
            } else {
                notificationCheckboxes = document.querySelectorAll('.notification-checkbox');
                notificationCheckboxes.forEach(cb => cb.checked = selectAll.checked);
                toggleBulkActions();
            }
        });
    }
    notificationCheckboxes.forEach(cb => cb.addEventListener('change', toggleBulkActions));

    const bulkConfirmBtn = document.getElementById('bulk-confirm-btn');
    if (bulkConfirmBtn) bulkConfirmBtn.addEventListener('click', () => {
        if(confirm('Confirmar todos os itens das notificações selecionadas?')){
            const itemIds = Array.from(notificationCheckboxes).filter(cb => cb.checked).flatMap(cb => JSON.parse(cb.dataset.itemIds));
            sendBulkAction('bulk_confirm', itemIds);
        }
    });

    const bulkRejectBtn = document.getElementById('bulk-reject-btn');
    if (bulkRejectBtn) bulkRejectBtn.addEventListener('click', () => {
        $('#bulk-reject-modal').modal('show');
    });

    const confirmBulkReject = document.getElementById('confirm-bulk-reject');
    if (confirmBulkReject) confirmBulkReject.addEventListener('click', () => {
        const justificativa = document.getElementById('bulk-reject-textarea').value;
        if (!justificativa) { alert('A justificativa é obrigatória.'); return; }
        const itemIds = Array.from(notificationCheckboxes).filter(cb => cb.checked).flatMap(cb => JSON.parse(cb.dataset.itemIds));
        sendBulkAction('bulk_reject', itemIds, { justificativa });
        $('#bulk-reject-modal').modal('hide');
    });


    function sendBulkAction(action, itemIds, extraData = {}) {
        const formData = new FormData();
        formData.append('is_ajax', 'true');
        formData.append('bulk_action', action);
        formData.append('item_ids', JSON.stringify(itemIds));
        Object.keys(extraData).forEach(key => formData.append(key, extraData[key]));

        fetch('notificacoes_usuario.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            const feedback = document.getElementById('feedback-message');
            feedback.textContent = data.message;
            feedback.className = data.success ? 'alert alert-success' : 'alert alert-danger';
            feedback.style.display = 'block';
            if (data.success) setTimeout(() => window.location.reload(), 2000);
        });
    }

    // --- Lógica para o Filtro de Status ---
    const filterButtons = document.querySelectorAll('.filter-btn');

    filterButtons.forEach(button => {
        button.addEventListener('click', function() {
            const filter = this.dataset.filter;
            window.location.href = 'notificacoes_usuario.php?filtro=' + encodeURIComponent(filter);
        });
    });
    
    // Marcar botão ativo baseado no filtro atual
    filterButtons.forEach(button => {
        if (button.dataset.filter === currentFilter) {
            button.classList.add('active');
        } else {
            button.classList.remove('active');
        }
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>