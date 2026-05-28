<?php
/**
 * Funções Auxiliares para o Módulo de Empréstimo
 * Centraliza lógica comum e melhora manutenibilidade
 */

/**
 * Verifica se um item está disponível para empréstimo
 */
function itemDisponivelParaEmprestimo($pdo, $item_id) {
    $sql = "SELECT COUNT(*) FROM emprestimos 
            WHERE item_id = ? 
            AND status IN ('Aprovado', 'Em Uso', 'Pendente') 
            AND data_devolucao_real IS NULL";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$item_id]);
    return $stmt->fetchColumn() == 0;
}

/**
 * Verifica se usuário já tem solicitação ativa para o item
 */
function usuarioTemSolicitacaoAtiva($pdo, $item_id, $usuario_id) {
    $sql = "SELECT COUNT(*) FROM emprestimos 
            WHERE item_id = ? 
            AND solicitante_id = ? 
            AND status IN ('Pendente', 'Aprovado', 'Em Uso', 'Aguardando Confirmacao')";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$item_id, $usuario_id]);
    return $stmt->fetchColumn() > 0;
}

/**
 * Registra ação no histórico do item
 */
function registrarHistoricoItem($pdo, $item_id, $mensagem) {
    $col_check = $pdo->query("SHOW COLUMNS FROM itens LIKE 'historico_emprestimos'")->fetchAll(PDO::FETCH_ASSOC);
    if(count($col_check) > 0){
        $sql = "UPDATE itens 
                SET historico_emprestimos = CONCAT(
                    COALESCE(historico_emprestimos, ''), 
                    IF(historico_emprestimos IS NULL OR historico_emprestimos = '', '', '\n\n'), 
                    ?
                ) 
                WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$mensagem, $item_id]);
    }
    return false;
}

/**
 * Calcula dias restantes até devolução
 */
function diasRestantesParaDevolucao($data_devolucao) {
    if(empty($data_devolucao)) return null;
    $due = strtotime($data_devolucao);
    if($due === false) return null;
    return floor(($due - strtotime(date('Y-m-d')))/86400);
}

/**
 * Verifica se empréstimo está atrasado
 */
function emprestimoAtrasado($data_devolucao, $status) {
    $status_finais = ['Devolvido', 'Cancelado', 'Rejeitado'];
    if(in_array($status, $status_finais)) return false;
    
    $dias = diasRestantesParaDevolucao($data_devolucao);
    return $dias !== null && $dias < 0;
}

/**
 * Formata histórico de prorrogação para exibição
 */
function formatarHistoricoProrrogacao($historico) {
    if(empty($historico)) return [];
    
    $eventos = preg_split('/\n(?=\[)/', $historico);
    $resultado = [];
    
    foreach($eventos as $evento){
        $evento = trim($evento);
        if(empty($evento)) continue;
        
        $tipo = 'info';
        if(strpos($evento, '[SOLICITADO') !== false) $tipo = 'warning';
        elseif(strpos($evento, '[APROVADO') !== false) $tipo = 'success';
        elseif(strpos($evento, '[REJEITADO') !== false) $tipo = 'danger';
        
        $resultado[] = [
            'texto' => $evento,
            'tipo' => $tipo
        ];
    }
    
    return $resultado;
}

/**
 * Valida período de empréstimo
 */
function validarPeriodoEmprestimo($data_devolucao, &$erro) {
    $data_hoje = strtotime(date('Y-m-d'));
    $data_dev = strtotime($data_devolucao);
    
    if($data_dev < $data_hoje){
        $erro = "A data de devolução não pode ser anterior à data atual.";
        return false;
    }
    
    if($data_dev > strtotime('+1 year', $data_hoje)){
        $erro = "O período máximo de empréstimo é de 1 ano.";
        return false;
    }
    
    return true;
}

/**
 * Valida prorrogação
 */
function validarProrrogacao($nova_data, $data_atual_devolucao, &$erro) {
    $data_nova = strtotime($nova_data);
    $data_atual = strtotime($data_atual_devolucao);
    $data_hoje = strtotime(date('Y-m-d'));
    
    if($data_nova < $data_hoje){
        $erro = "A nova data não pode ser anterior à data atual.";
        return false;
    }
    
    if($data_nova <= $data_atual){
        $erro = "A nova data deve ser posterior à data atual de devolução.";
        return false;
    }
    
    if($data_nova > strtotime('+6 months', $data_hoje)){
        $erro = "A prorrogação não pode exceder 6 meses a partir de hoje.";
        return false;
    }
    
    return true;
}

/**
 * Obtém badge HTML para status
 */
function getBadgeStatus($status) {
    $badges = [
        'Pendente' => 'warning',
        'Aprovado' => 'info',
        'Em Uso' => 'primary',
        'Devolvido' => 'success',
        'Cancelado' => 'secondary',
        'Rejeitado' => 'danger',
        'Aguardando Confirmacao' => 'info'
    ];
    
    $classe = $badges[$status] ?? 'secondary';
    return '<span class="badge badge-' . $classe . '">' . htmlspecialchars($status) . '</span>';
}

/**
 * Conta empréstimos ativos do usuário
 */
function contarEmprestimosAtivos($pdo, $usuario_id) {
    $sql = "SELECT COUNT(*) FROM emprestimos 
            WHERE solicitante_id = ? 
            AND status IN ('Aprovado', 'Em Uso')";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$usuario_id]);
    return $stmt->fetchColumn();
}

/**
 * Verifica se usuário pode solicitar mais empréstimos
 */
function usuarioPodeSolicitarEmprestimo($pdo, $usuario_id, $limite = 5) {
    return contarEmprestimosAtivos($pdo, $usuario_id) < $limite;
}
