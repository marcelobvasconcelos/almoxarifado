<?php
/**
 * Função para verificar e corrigir a integridade da sessão do usuário
 * 
 * Esta função compara os dados armazenados na sessão com os dados reais no banco de dados
 * e atualiza a sessão se houver discrepâncias, prevenindo problemas de sincronização.
 */

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

function verificarIntegridadeSessao($pdo) {
    // Verifica se o usuário está logado
    if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
        return false;
    }

    $usuario_logado_id = $_SESSION['id'];
    $nome_usuario_logado = $_SESSION['nome'];
    $permissao_usuario_logado = $_SESSION['permissao'];

    try {
        // Buscar os dados reais do usuário no banco de dados
        $sql = "SELECT u.id, u.nome, u.permissao_id, p.nome as permissao_nome FROM usuarios u JOIN perfis p ON u.permissao_id = p.id WHERE u.id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':id', $usuario_logado_id, PDO::PARAM_INT);
        $stmt->execute();
        
        if ($stmt->rowCount() == 1) {
            $dados_usuario_real = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Verificar inconsistências
            $atualizacoes = [];
            
            if ($nome_usuario_logado !== $dados_usuario_real['nome']) {
                $atualizacoes[] = "Nome na sessão não corresponde ao nome no banco de dados";
                $_SESSION['nome'] = $dados_usuario_real['nome'];
            }
            
            if ($usuario_logado_id != $dados_usuario_real['id']) {
                $atualizacoes[] = "ID na sessão não corresponde ao ID no banco de dados";
                $_SESSION['id'] = $dados_usuario_real['id'];
            }
            
            if ($permissao_usuario_logado !== $dados_usuario_real['permissao_nome']) {
                $atualizacoes[] = "Permissão na sessão não corresponde à permissão no banco de dados";
            }
            // Harmonizar permissão efetiva: perfil Dev tem privilégios de Administrador
            if (
                (isset($_SESSION['permissao_original']) && $_SESSION['permissao_original'] === 'Dev') ||
                (!empty($_SESSION['is_dev'])) ||
                ($dados_usuario_real['permissao_nome'] === 'Dev')
            ) {
                $_SESSION['permissao_original'] = 'Dev';
                $_SESSION['is_dev'] = true;
                $_SESSION['permissao'] = 'Administrador';
            } else {
                $_SESSION['permissao'] = $dados_usuario_real['permissao_nome'];
            }
            
            // Registrar log de inconsistência se houver atualizações
            if (!empty($atualizacoes)) {
                error_log("Correção de sessão realizada para o usuário ID: " . $usuario_logado_id . 
                         " - Atualizações realizadas: " . implode(', ', $atualizacoes));
            }
            
            return true;
        }
    } catch (PDOException $e) {
        error_log("Erro ao verificar integridade da sessão: " . $e->getMessage());
        return false;
    }
    
    return false;
}

// Verificar a integridade da sessão
verificarIntegridadeSessao($pdo);
?>