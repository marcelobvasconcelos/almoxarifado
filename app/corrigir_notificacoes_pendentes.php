<?php
/**
 * Script para criar notificações para itens pendentes antigos
 * Execute UMA VEZ após o deploy dos novos arquivos
 */

require_once 'config/db.php';

// Apenas administradores podem executar
if(!isset($_SESSION["permissao"]) || $_SESSION["permissao"] != 'Administrador'){
    die("Acesso negado. Apenas administradores podem executar este script.");
}

echo "<h2>Correção de Notificações Pendentes</h2>";
echo "<hr>";

// Buscar itens pendentes SEM notificação na tabela notificacoes
$sql = "SELECT i.id, i.nome, i.patrimonio_novo, i.responsavel_id, i.local_id,
               u.nome as responsavel_nome,
               (SELECT usuario_id FROM movimentacoes WHERE item_id = i.id ORDER BY data_movimentacao DESC LIMIT 1) as ultimo_admin_id
        FROM itens i
        JOIN usuarios u ON i.responsavel_id = u.id
        WHERE i.status_confirmacao = 'Pendente'
        AND i.estado != 'Excluido'
        AND NOT EXISTS (
            SELECT 1 FROM notificacoes_itens_detalhes nid
            JOIN notificacoes n ON nid.notificacao_id = n.id
            WHERE nid.item_id = i.id AND n.status = 'Pendente'
        )
        ORDER BY i.id";

$stmt = $pdo->prepare($sql);
$stmt->execute();
$itens_sem_notificacao = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = count($itens_sem_notificacao);

if ($total == 0) {
    echo "<p style='color: green;'>✓ Nenhum item pendente sem notificação encontrado!</p>";
    echo "<p><a href='dashboard.php'>Voltar ao Dashboard</a></p>";
    exit;
}

echo "<p><strong>Encontrados {$total} itens pendentes sem notificação.</strong></p>";
echo "<p>Estes itens serão agrupados por responsável e uma notificação será criada para cada grupo.</p>";
echo "<hr>";

// Agrupar itens por responsável
$itens_por_responsavel = [];
foreach ($itens_sem_notificacao as $item) {
    $resp_id = $item['responsavel_id'];
    if (!isset($itens_por_responsavel[$resp_id])) {
        $itens_por_responsavel[$resp_id] = [
            'responsavel_nome' => $item['responsavel_nome'],
            'ultimo_admin_id' => $item['ultimo_admin_id'] ?? 1, // Default admin ID 1
            'itens' => []
        ];
    }
    $itens_por_responsavel[$resp_id]['itens'][] = $item;
}

echo "<h3>Resumo por Responsável:</h3>";
echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
echo "<tr><th>Responsável</th><th>Qtd Itens</th></tr>";
foreach ($itens_por_responsavel as $resp_id => $dados) {
    echo "<tr>";
    echo "<td>{$dados['responsavel_nome']} (ID: {$resp_id})</td>";
    echo "<td>" . count($dados['itens']) . "</td>";
    echo "</tr>";
}
echo "</table>";
echo "<hr>";

// Confirmar antes de executar
if (!isset($_POST['confirmar'])) {
    echo "<form method='post'>";
    echo "<p><strong>ATENÇÃO:</strong> Este script criará notificações para todos os itens listados acima.</p>";
    echo "<p>Deseja continuar?</p>";
    echo "<button type='submit' name='confirmar' value='sim' style='padding: 10px 20px; background: #28a745; color: white; border: none; cursor: pointer;'>Sim, Criar Notificações</button> ";
    echo "<a href='dashboard.php' style='padding: 10px 20px; background: #dc3545; color: white; text-decoration: none; display: inline-block;'>Cancelar</a>";
    echo "</form>";
    exit;
}

// Executar a correção
echo "<h3>Criando Notificações...</h3>";

$pdo->beginTransaction();
try {
    $total_notificacoes = 0;
    $total_itens_vinculados = 0;
    
    foreach ($itens_por_responsavel as $resp_id => $dados) {
        $quantidade_itens = count($dados['itens']);
        $admin_id = $dados['ultimo_admin_id'];
        
        // Criar mensagem
        if ($quantidade_itens == 1) {
            $item = $dados['itens'][0];
            $mensagem = "Item pendente de confirmacao: {$item['nome']} (Patrimonio: {$item['patrimonio_novo']}).";
        } else {
            $mensagem = "{$quantidade_itens} itens pendentes de confirmacao.";
        }
        
        // Inserir notificação
        $sql_notif = "INSERT INTO notificacoes (usuario_id, administrador_id, tipo, mensagem, status) 
                      VALUES (?, ?, 'transferencia', ?, 'Pendente')";
        $stmt_notif = $pdo->prepare($sql_notif);
        $stmt_notif->execute([$resp_id, $admin_id, $mensagem]);
        
        $notificacao_id = $pdo->lastInsertId();
        $total_notificacoes++;
        
        // Vincular itens à notificação
        $sql_detalhe = "INSERT INTO notificacoes_itens_detalhes (notificacao_id, item_id, status_item) 
                        VALUES (?, ?, 'Pendente')";
        $stmt_detalhe = $pdo->prepare($sql_detalhe);
        
        foreach ($dados['itens'] as $item) {
            $stmt_detalhe->execute([$notificacao_id, $item['id']]);
            $total_itens_vinculados++;
        }
        
        echo "<p>✓ Notificação criada para <strong>{$dados['responsavel_nome']}</strong> ({$quantidade_itens} itens)</p>";
    }
    
    $pdo->commit();
    
    echo "<hr>";
    echo "<h3 style='color: green;'>✓ Correção Concluída com Sucesso!</h3>";
    echo "<p><strong>Resumo:</strong></p>";
    echo "<ul>";
    echo "<li>{$total_notificacoes} notificações criadas</li>";
    echo "<li>{$total_itens_vinculados} itens vinculados</li>";
    echo "</ul>";
    
    echo "<hr>";
    echo "<p><strong>IMPORTANTE:</strong> Este script deve ser executado apenas UMA VEZ.</p>";
    echo "<p>Recomenda-se <strong>deletar este arquivo</strong> após a execução: <code>corrigir_notificacoes_pendentes.php</code></p>";
    echo "<hr>";
    echo "<p><a href='dashboard.php' style='padding: 10px 20px; background: #007bff; color: white; text-decoration: none; display: inline-block;'>Ir para o Dashboard</a></p>";
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo "<p style='color: red;'>❌ Erro ao criar notificações: " . $e->getMessage() . "</p>";
}
?>
