<?php
session_start();
require_once 'config/db.php';
require_once 'includes/email_helper.php';

// Apenas administradores podem cancelar transferências
if(!isset($_SESSION["permissao"]) || $_SESSION["permissao"] != 'Administrador'){
    echo "<div class='alert alert-danger'>Acesso negado. Você não tem permissão para executar esta ação.</div>";
    exit;
}

if(isset($_GET['id']) && !empty(trim($_GET['id']))){
    $item_id = trim($_GET['id']);
    $admin_id = $_SESSION['id'];

    // Iniciar transação
    mysqli_begin_transaction($link);

    try {
        // 1. Verificar se o item está realmente pendente
        $sql_check = "SELECT status_confirmacao, responsavel_id, nome, patrimonio_novo, descricao_detalhada FROM itens WHERE id = ?";
        if($stmt_check = mysqli_prepare($link, $sql_check)){
            mysqli_stmt_bind_param($stmt_check, "i", $item_id);
            mysqli_stmt_execute($stmt_check);
            $result_check = mysqli_stmt_get_result($stmt_check);
            $item = mysqli_fetch_assoc($result_check);
            mysqli_stmt_close($stmt_check);

            if(!$item || $item['status_confirmacao'] != 'Pendente'){
                throw new Exception("O item não está em estado Pendente ou não existe.");
            }
        } else {
            throw new Exception("Erro ao verificar item.");
        }

        // 2. Atualizar status do item para 'Nao Confirmado'
        $sql_update_item = "UPDATE itens SET status_confirmacao = 'Nao Confirmado' WHERE id = ?";
        if($stmt_update = mysqli_prepare($link, $sql_update_item)){
            mysqli_stmt_bind_param($stmt_update, "i", $item_id);
            if(!mysqli_stmt_execute($stmt_update)){
                throw new Exception("Erro ao atualizar status do item.");
            }
            mysqli_stmt_close($stmt_update);
        }

        // 3. Encontrar e atualizar a notificação correspondente
        // Buscamos a notificação pendente mais recente para este item
        $sql_notif = "SELECT id, usuario_notificado_id, movimentacao_id FROM notificacoes_movimentacao WHERE item_id = ? AND status_confirmacao = 'Pendente' ORDER BY id DESC LIMIT 1";
        $notif_id = null;
        
        if($stmt_notif = mysqli_prepare($link, $sql_notif)){
            mysqli_stmt_bind_param($stmt_notif, "i", $item_id);
            mysqli_stmt_execute($stmt_notif);
            $result_notif = mysqli_stmt_get_result($stmt_notif);
            if($row_notif = mysqli_fetch_assoc($result_notif)){
                $notif_id = $row_notif['id'];
            }
            mysqli_stmt_close($stmt_notif);
        }

        if($notif_id){
            // Atualizar notificação
            $sql_update_notif = "UPDATE notificacoes_movimentacao SET status_confirmacao = 'Nao Confirmado', data_atualizacao = NOW() WHERE id = ?";
            if($stmt_up_notif = mysqli_prepare($link, $sql_update_notif)){
                mysqli_stmt_bind_param($stmt_up_notif, "i", $notif_id);
                mysqli_stmt_execute($stmt_up_notif);
                mysqli_stmt_close($stmt_up_notif);
            }

            // 4. Inserir histórico
            $justificativa = "Transferência cancelada pelo administrador.";
            $sql_hist = "INSERT INTO notificacoes_respostas_historico (notificacao_movimentacao_id, remetente_id, tipo_remetente, conteudo_resposta, data_resposta) VALUES (?, ?, 'admin', ?, NOW())";
            if($stmt_hist = mysqli_prepare($link, $sql_hist)){
                mysqli_stmt_bind_param($stmt_hist, "iis", $notif_id, $admin_id, $justificativa);
                mysqli_stmt_execute($stmt_hist);
                mysqli_stmt_close($stmt_hist);
            }

            // 5. Buscar detalhes da movimentação para o email
            $mov_details = ['nome_local_anterior' => 'N/A', 'nome_local_atual' => 'N/A', 'nome_responsavel_anterior' => 'N/A'];
            if(isset($row_notif['movimentacao_id']) && $row_notif['movimentacao_id']){
                $sql_mov = "SELECT lo.nome as nome_local_anterior, 
                                   ld.nome as nome_local_atual, 
                                   ua.nome as nome_responsavel_anterior
                            FROM movimentacoes m
                            LEFT JOIN locais lo ON m.local_origem_id = lo.id
                            LEFT JOIN locais ld ON m.local_destino_id = ld.id
                            LEFT JOIN usuarios ua ON m.usuario_anterior_id = ua.id
                            WHERE m.id = ?";
                if($stmt_mov = mysqli_prepare($link, $sql_mov)){
                    mysqli_stmt_bind_param($stmt_mov, "i", $row_notif['movimentacao_id']);
                    mysqli_stmt_execute($stmt_mov);
                    $result_mov = mysqli_stmt_get_result($stmt_mov);
                    if($d = mysqli_fetch_assoc($result_mov)){
                        $mov_details = $d;
                    }
                    mysqli_stmt_close($stmt_mov);
                }
            }

            // Enviar e-mail de notificação sobre o cancelamento
            if (isset($row_notif['usuario_notificado_id'])) {
                $usuario_notificado_id = $row_notif['usuario_notificado_id'];
                $sql_email = "SELECT email, nome FROM usuarios WHERE id = ?";
                $stmt_email = mysqli_prepare($link, $sql_email);
                mysqli_stmt_bind_param($stmt_email, "i", $usuario_notificado_id);
                mysqli_stmt_execute($stmt_email);
                $result_email = mysqli_stmt_get_result($stmt_email);
                $user_data = mysqli_fetch_assoc($result_email);
                mysqli_stmt_close($stmt_email);

                if ($user_data && !empty($user_data['email'])) {
                    $tabela_html = "<table style='width: 100%; border-collapse: collapse; margin-top: 10px;'>";
                    $tabela_html .= "<thead><tr style='background-color: #f2f2f2;'>
                                        <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Item</th>
                                        <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Patrimônio</th>
                                        <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Resp. Anterior</th>
                                        <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Local Anterior</th>
                                        <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Local Atual</th>
                                        <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Descrição</th>
                                     </tr></thead>";
                    $tabela_html .= "<tbody>";
                    $tabela_html .= "<tr>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['nome']) . "</td>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['patrimonio_novo']) . "</td>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($mov_details['nome_responsavel_anterior'] ?? 'N/A') . "</td>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($mov_details['nome_local_anterior'] ?? 'N/A') . "</td>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($mov_details['nome_local_atual'] ?? 'N/A') . "</td>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['descricao_detalhada']) . "</td>";
                    $tabela_html .= "</tr>";
                    $tabela_html .= "</tbody></table>";

                    $msg_intro = "<p>A transferência do seguinte item foi <strong>CANCELADA</strong> pelo administrador:</p>";
                    $msg_final = $msg_intro . $tabela_html;
                    
                    EmailHelper::emailMovimentacaoDetalhada($user_data['email'], $user_data['nome'], $msg_final);
                }
            }
        }

        // Commit da transação
        mysqli_commit($link);
        
        // Redirecionar de volta (tenta usar HTTP_REFERER, senão vai para locais.php)
        $redirect_url = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : 'locais.php';
        header("location: " . $redirect_url);
        exit();

    } catch (Exception $e) {
        mysqli_rollback($link);
        echo "<div class='alert alert-danger'>Erro: " . $e->getMessage() . "</div>";
    }

    mysqli_close($link);
} else {
    header("location: locais.php");
    exit();
}
?>
