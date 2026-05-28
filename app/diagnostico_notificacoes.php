<?php
require_once 'config/db.php';

echo "<h2>Diagnostico de Notificacoes</h2>";

// 1. Itens pendentes SEM notificacao
$sql1 = "SELECT COUNT(DISTINCT i.id) as total 
         FROM itens i 
         LEFT JOIN notificacoes_movimentacao nm ON i.id = nm.item_id 
         WHERE i.status_confirmacao = 'Pendente' 
         AND i.estado != 'Excluido' 
         AND nm.id IS NULL";
$stmt1 = $pdo->query($sql1);
$itens_sem_notif = $stmt1->fetchColumn();

echo "<p><strong>Itens Pendentes SEM notificacao:</strong> $itens_sem_notif</p>";

// Mostrar detalhes do item sem notificacao
if ($itens_sem_notif > 0) {
    $sql_detalhes = "SELECT i.id, i.nome, i.patrimonio_novo, i.responsavel_id, u.nome as responsavel_nome, i.data_cadastro 
                     FROM itens i 
                     LEFT JOIN notificacoes_movimentacao nm ON i.id = nm.item_id 
                     LEFT JOIN usuarios u ON i.responsavel_id = u.id 
                     WHERE i.status_confirmacao = 'Pendente' 
                     AND i.estado != 'Excluido' 
                     AND nm.id IS NULL";
    $stmt_detalhes = $pdo->query($sql_detalhes);
    $itens_detalhes = $stmt_detalhes->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<h3>Item(ns) Pendente(s) SEM Notificacao:</h3>";
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Nome</th><th>Patrimonio</th><th>Responsavel</th><th>Data Cadastro</th></tr>";
    foreach ($itens_detalhes as $item) {
        echo "<tr>";
        echo "<td>{$item['id']}</td>";
        echo "<td>{$item['nome']}</td>";
        echo "<td>{$item['patrimonio_novo']}</td>";
        echo "<td>{$item['responsavel_nome']} (ID: {$item['responsavel_id']})</td>";
        echo "<td>{$item['data_cadastro']}</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// 2. Itens pendentes COM notificacao
$sql2 = "SELECT COUNT(DISTINCT i.id) as total 
         FROM itens i 
         JOIN notificacoes_movimentacao nm ON i.id = nm.item_id 
         WHERE i.status_confirmacao = 'Pendente' 
         AND i.estado != 'Excluido'";
$stmt2 = $pdo->query($sql2);
$itens_com_notif = $stmt2->fetchColumn();

echo "<p><strong>Itens Pendentes COM notificacao:</strong> $itens_com_notif</p>";

// 3. Total de itens pendentes (dashboard)
$sql3 = "SELECT COUNT(*) as total 
         FROM itens 
         WHERE status_confirmacao = 'Pendente' 
         AND estado != 'Excluido'";
$stmt3 = $pdo->query($sql3);
$total_pendentes = $stmt3->fetchColumn();

echo "<p><strong>Total Itens Pendentes (Dashboard):</strong> $total_pendentes</p>";

// 4. Total de notificacoes pendentes (notificacoes_admin) - MESMA LOGICA DO FILTRO
$sql4 = "SELECT COUNT(DISTINCT i.id) as total 
         FROM itens i 
         JOIN notificacoes_movimentacao nm ON i.id = nm.item_id 
         WHERE (i.status_confirmacao = 'Pendente' OR i.status_confirmacao IS NULL OR i.status_confirmacao = '') 
         AND i.estado != 'Excluido'";
$stmt4 = $pdo->query($sql4);
$notif_pendentes = $stmt4->fetchColumn();

echo "<p><strong>Total Notificacoes Pendentes (Admin - com NULL/vazio):</strong> $notif_pendentes</p>";

// 5. Itens com multiplas notificacoes
$sql5 = "SELECT i.id, i.nome, i.patrimonio_novo, COUNT(nm.id) as qtd_notif 
         FROM itens i 
         JOIN notificacoes_movimentacao nm ON i.id = nm.item_id 
         WHERE i.status_confirmacao = 'Pendente' 
         AND i.estado != 'Excluido' 
         GROUP BY i.id 
         HAVING qtd_notif > 1 
         ORDER BY qtd_notif DESC 
         LIMIT 10";
$stmt5 = $pdo->query($sql5);
$itens_multiplos = $stmt5->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Itens com Multiplas Notificacoes (Top 10):</h3>";
if (empty($itens_multiplos)) {
    echo "<p>Nenhum item com multiplas notificacoes</p>";
} else {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Nome</th><th>Patrimonio</th><th>Qtd Notificacoes</th></tr>";
    foreach ($itens_multiplos as $item) {
        echo "<tr>";
        echo "<td>{$item['id']}</td>";
        echo "<td>{$item['nome']}</td>";
        echo "<td>{$item['patrimonio_novo']}</td>";
        echo "<td>{$item['qtd_notif']}</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// 6. Contagem por status na tabela notificacoes_movimentacao
$sql6 = "SELECT i.status_confirmacao, COUNT(DISTINCT i.id) as total 
         FROM itens i 
         JOIN notificacoes_movimentacao nm ON i.id = nm.item_id 
         WHERE i.estado != 'Excluido' 
         GROUP BY i.status_confirmacao";
$stmt6 = $pdo->query($sql6);
$status_counts = $stmt6->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Contagem por Status (com notificacao):</h3>";
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Status</th><th>Total</th></tr>";
foreach ($status_counts as $row) {
    $status = $row['status_confirmacao'] ?: 'NULL/Vazio';
    echo "<tr><td>$status</td><td>{$row['total']}</td></tr>";
}
echo "</table>";

// 7. Verificar qual item esta no dashboard mas nao nas notificacoes
$sql7 = "SELECT i.id, i.nome, i.patrimonio_novo, i.responsavel_id, u.nome as responsavel_nome,
               i.data_cadastro, i.criado_por, uc.nome as criador_nome,
               (SELECT COUNT(*) FROM notificacoes_movimentacao WHERE item_id = i.id) as tem_notif_mov,
               (SELECT COUNT(*) FROM notificacoes_itens_detalhes WHERE item_id = i.id) as tem_notif_det
         FROM itens i
         LEFT JOIN usuarios u ON i.responsavel_id = u.id
         LEFT JOIN usuarios uc ON i.criado_por = uc.id
         WHERE i.status_confirmacao = 'Pendente'
         AND i.estado != 'Excluido'
         AND NOT EXISTS (
             SELECT 1 FROM notificacoes_movimentacao nm WHERE nm.item_id = i.id
         )";
$stmt7 = $pdo->query($sql7);
$item_diferenca = $stmt7->fetch(PDO::FETCH_ASSOC);

echo "<hr>";
echo "<h3>Resumo:</h3>";
echo "<ul>";
echo "<li>Dashboard mostra: <strong>$total_pendentes</strong> itens pendentes</li>";
echo "<li>Notificacoes Admin mostra: <strong>$notif_pendentes</strong> itens com notificacao pendente</li>";
echo "<li>Diferenca: <strong>" . abs($total_pendentes - $notif_pendentes) . "</strong></li>";
echo "<li>Itens pendentes SEM notificacao: <strong>$itens_sem_notif</strong></li>";
echo "</ul>";

if ($item_diferenca) {
    echo "<hr>";
    echo "<h3 style='color:red;'>ITEM CAUSANDO A DIFERENCA:</h3>";
    echo "<table border='1' cellpadding='10' style='background:#fff3cd; border-collapse:collapse;'>";
    echo "<tr><th>Campo</th><th>Valor</th></tr>";
    echo "<tr><td><strong>ID</strong></td><td>{$item_diferenca['id']}</td></tr>";
    echo "<tr><td><strong>Nome</strong></td><td>{$item_diferenca['nome']}</td></tr>";
    echo "<tr><td><strong>Patrimonio</strong></td><td>{$item_diferenca['patrimonio_novo']}</td></tr>";
    echo "<tr><td><strong>Responsavel</strong></td><td>{$item_diferenca['responsavel_nome']} (ID: {$item_diferenca['responsavel_id']})</td></tr>";
    echo "<tr><td><strong>Criado Por</strong></td><td>{$item_diferenca['criador_nome']} (ID: {$item_diferenca['criado_por']})</td></tr>";
    echo "<tr><td><strong>Data Cadastro</strong></td><td>{$item_diferenca['data_cadastro']}</td></tr>";
    echo "<tr><td><strong>Tem notif_movimentacao?</strong></td><td>" . ($item_diferenca['tem_notif_mov'] > 0 ? 'SIM' : 'NAO') . "</td></tr>";
    echo "<tr><td><strong>Tem notif_detalhes?</strong></td><td>" . ($item_diferenca['tem_notif_det'] > 0 ? 'SIM' : 'NAO') . "</td></tr>";
    echo "</table>";
}

if ($itens_sem_notif > 0) {
    echo "<hr>";
    echo "<p style='color:red;'><strong>ACAO NECESSARIA:</strong> Execute o script para criar notificacoes para os $itens_sem_notif itens pendentes sem notificacao.</p>";
    echo "<form method='GET' action='corrigir_item_sem_notificacao.php' style='display:inline;'>";
    echo "<button type='submit' style='padding:10px 20px; background:#dc3545; color:white; border:none; cursor:pointer;'>Corrigir Agora</button>";
    echo "</form>";
}
?>
