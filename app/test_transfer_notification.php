<?php
/**
 * Script de teste para verificar a contagem de notificações pendentes
 * após transferência de itens
 */

require_once 'config/db.php';

echo "<h2>Teste de Contagem de Notificações Pendentes</h2>";
echo "<hr>";

// Simular usuário administrador
$_SESSION['id'] = 1;
$_SESSION['permissao'] = 'Administrador';

echo "<h3>1. Verificando Itens Pendentes no Sistema</h3>";

// Contar itens pendentes (lógica do dashboard para admin)
$stmt_admin = $pdo->prepare("SELECT COUNT(*) as total FROM itens WHERE status_confirmacao = 'Pendente' AND estado != 'Excluido'");
$stmt_admin->execute();
$count_admin = $stmt_admin->fetchColumn();

echo "<p><strong>Total de itens pendentes (Admin):</strong> {$count_admin}</p>";

// Listar itens pendentes
$stmt_list = $pdo->prepare("SELECT i.id, i.nome, i.patrimonio_novo, i.responsavel_id, u.nome as responsavel_nome, i.status_confirmacao 
                            FROM itens i 
                            JOIN usuarios u ON i.responsavel_id = u.id 
                            WHERE i.status_confirmacao = 'Pendente' AND i.estado != 'Excluido'");
$stmt_list->execute();
$itens_pendentes = $stmt_list->fetchAll(PDO::FETCH_ASSOC);

if (count($itens_pendentes) > 0) {
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr><th>ID</th><th>Nome</th><th>Patrimônio</th><th>Responsável</th><th>Status</th></tr>";
    foreach ($itens_pendentes as $item) {
        echo "<tr>";
        echo "<td>{$item['id']}</td>";
        echo "<td>{$item['nome']}</td>";
        echo "<td>{$item['patrimonio_novo']}</td>";
        echo "<td>{$item['responsavel_nome']} (ID: {$item['responsavel_id']})</td>";
        echo "<td><strong>{$item['status_confirmacao']}</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Nenhum item pendente encontrado.</p>";
}

echo "<hr>";
echo "<h3>2. Verificando Notificações por Usuário</h3>";

// Buscar todos os usuários que têm itens pendentes
$stmt_users = $pdo->prepare("SELECT DISTINCT u.id, u.nome, COUNT(i.id) as total_pendentes
                             FROM usuarios u
                             JOIN itens i ON u.id = i.responsavel_id
                             WHERE i.status_confirmacao = 'Pendente' AND i.estado != 'Excluido'
                             GROUP BY u.id, u.nome");
$stmt_users->execute();
$usuarios_com_pendentes = $stmt_users->fetchAll(PDO::FETCH_ASSOC);

if (count($usuarios_com_pendentes) > 0) {
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr><th>Usuário ID</th><th>Nome</th><th>Itens Pendentes</th></tr>";
    foreach ($usuarios_com_pendentes as $user) {
        echo "<tr>";
        echo "<td>{$user['id']}</td>";
        echo "<td>{$user['nome']}</td>";
        echo "<td><strong>{$user['total_pendentes']}</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Nenhum usuário com itens pendentes.</p>";
}

echo "<hr>";
echo "<h3>3. Verificando Notificações na Tabela notificacoes_movimentacao</h3>";

$stmt_notif_mov = $pdo->prepare("SELECT nm.id, nm.item_id, nm.usuario_notificado_id, nm.status_confirmacao, 
                                  i.nome as item_nome, i.patrimonio_novo, u.nome as usuario_nome
                                  FROM notificacoes_movimentacao nm
                                  JOIN itens i ON nm.item_id = i.id
                                  JOIN usuarios u ON nm.usuario_notificado_id = u.id
                                  WHERE nm.status_confirmacao = 'Pendente'
                                  ORDER BY nm.id DESC
                                  LIMIT 10");
$stmt_notif_mov->execute();
$notif_movimentacoes = $stmt_notif_mov->fetchAll(PDO::FETCH_ASSOC);

if (count($notif_movimentacoes) > 0) {
    echo "<p><strong>Total de notificações de movimentação pendentes:</strong> " . count($notif_movimentacoes) . "</p>";
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr><th>ID</th><th>Item</th><th>Patrimônio</th><th>Usuário Notificado</th><th>Status</th></tr>";
    foreach ($notif_movimentacoes as $notif) {
        echo "<tr>";
        echo "<td>{$notif['id']}</td>";
        echo "<td>{$notif['item_nome']}</td>";
        echo "<td>{$notif['patrimonio_novo']}</td>";
        echo "<td>{$notif['usuario_nome']} (ID: {$notif['usuario_notificado_id']})</td>";
        echo "<td><strong>{$notif['status_confirmacao']}</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Nenhuma notificação de movimentação pendente.</p>";
}

echo "<hr>";
echo "<h3>4. Verificando Notificações na Tabela notificacoes</h3>";

$stmt_notif = $pdo->prepare("SELECT n.id, n.usuario_id, n.tipo, n.mensagem, n.status, u.nome as usuario_nome
                             FROM notificacoes n
                             JOIN usuarios u ON n.usuario_id = u.id
                             WHERE n.status = 'Pendente'
                             ORDER BY n.id DESC
                             LIMIT 10");
$stmt_notif->execute();
$notificacoes = $stmt_notif->fetchAll(PDO::FETCH_ASSOC);

if (count($notificacoes) > 0) {
    echo "<p><strong>Total de notificações gerais pendentes:</strong> " . count($notificacoes) . "</p>";
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Usuário</th><th>Tipo</th><th>Mensagem</th><th>Status</th></tr>";
    foreach ($notificacoes as $notif) {
        echo "<tr>";
        echo "<td>{$notif['id']}</td>";
        echo "<td>{$notif['usuario_nome']} (ID: {$notif['usuario_id']})</td>";
        echo "<td>{$notif['tipo']}</td>";
        echo "<td>{$notif['mensagem']}</td>";
        echo "<td><strong>{$notif['status']}</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Nenhuma notificação geral pendente.</p>";
}

echo "<hr>";
echo "<h3>5. Resumo da Sincronização</h3>";

// Verificar se todos os itens pendentes têm notificação
$stmt_check = $pdo->prepare("SELECT i.id, i.nome, i.patrimonio_novo, i.responsavel_id,
                             (SELECT COUNT(*) FROM notificacoes_movimentacao nm WHERE nm.item_id = i.id AND nm.status_confirmacao = 'Pendente') as tem_notif_mov,
                             (SELECT COUNT(*) FROM notificacoes_itens_detalhes nid 
                              JOIN notificacoes n ON nid.notificacao_id = n.id 
                              WHERE nid.item_id = i.id AND n.status = 'Pendente') as tem_notif_geral
                             FROM itens i
                             WHERE i.status_confirmacao = 'Pendente' AND i.estado != 'Excluido'");
$stmt_check->execute();
$check_results = $stmt_check->fetchAll(PDO::FETCH_ASSOC);

$sincronizado = true;
$itens_sem_notif = [];

foreach ($check_results as $item) {
    if ($item['tem_notif_mov'] == 0 || $item['tem_notif_geral'] == 0) {
        $sincronizado = false;
        $itens_sem_notif[] = $item;
    }
}

if ($sincronizado) {
    echo "<p style='color: green; font-weight: bold;'>✓ TODOS OS ITENS PENDENTES ESTÃO SINCRONIZADOS COM NOTIFICAÇÕES!</p>";
} else {
    echo "<p style='color: red; font-weight: bold;'>❌ ATENÇÃO: Alguns itens pendentes não têm notificações:</p>";
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr><th>ID</th><th>Nome</th><th>Patrimônio</th><th>Tem Notif. Mov?</th><th>Tem Notif. Geral?</th></tr>";
    foreach ($itens_sem_notif as $item) {
        echo "<tr>";
        echo "<td>{$item['id']}</td>";
        echo "<td>{$item['nome']}</td>";
        echo "<td>{$item['patrimonio_novo']}</td>";
        echo "<td>" . ($item['tem_notif_mov'] > 0 ? '✓' : '❌') . "</td>";
        echo "<td>" . ($item['tem_notif_geral'] > 0 ? '✓' : '❌') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

echo "<hr>";
echo "<p><a href='dashboard.php'>Ir para o Dashboard</a></p>";
?>
