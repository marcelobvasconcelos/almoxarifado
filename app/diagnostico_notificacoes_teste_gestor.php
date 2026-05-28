<?php
// diagnostico_notificacoes_teste_gestor.php
// Script de diagnóstico para investigar notificações e empréstimos para um usuário específico
// Uso: abrir no browser em ambiente local (XAMPP) ou rodar via CLI

require_once __DIR__ . '/config/db.php';
session_start();

// Segurança: permitir acesso apenas a administradores/devs
$allowed_roles = ['Administrador', 'Dev'];
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || !isset($_SESSION['permissao']) || !in_array($_SESSION['permissao'], $allowed_roles)) {
    // Se estiver rodando via CLI, permita---mas exija parâmetro id
    if (PHP_SAPI === 'cli') {
        // ok, continue
    } else {
        http_response_code(403);
        echo "Acesso negado. Somente Administradores/Dev podem executar este diagnóstico.";
        exit;
    }
}

// Parâmetro de usuário (padrão 7)
$user_id = 7;
if (PHP_SAPI === 'cli') {
    global $argv;
    if (isset($argv[1]) && is_numeric($argv[1])) {
        $user_id = (int)$argv[1];
    }
} else {
    if (isset($_GET['user_id']) && is_numeric($_GET['user_id'])) {
        $user_id = (int)$_GET['user_id'];
    }
}

function esc($s){ return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

$results = [];
try {
    // 1) notificacoes_movimentacao pendentes para o usuário
    $sql1 = "SELECT nm.*, i.nome as item_nome, i.responsavel_id as item_responsavel
             FROM notificacoes_movimentacao nm
             LEFT JOIN itens i ON nm.item_id = i.id
             WHERE nm.usuario_notificado_id = ? AND nm.status_confirmacao = 'Pendente'
             ORDER BY nm.data_notificacao DESC";
    $stmt1 = $pdo->prepare($sql1);
    $stmt1->execute([$user_id]);
    $results['notificacoes_pendentes'] = $stmt1->fetchAll(PDO::FETCH_ASSOC);

    // 2) contagem por status
    $sql2 = "SELECT status_confirmacao, COUNT(*) as total
             FROM notificacoes_movimentacao
             WHERE usuario_notificado_id = ?
             GROUP BY status_confirmacao";
    $stmt2 = $pdo->prepare($sql2);
    $stmt2->execute([$user_id]);
    $results['contagem_status'] = $stmt2->fetchAll(PDO::FETCH_ASSOC);

    // 3) emprestimos como solicitante (seguindo a mesma lógica do endpoint)
    $sql3 = "SELECT * FROM emprestimos
             WHERE solicitante_id = ?
             AND (status IN ('Pendente','Aprovado','Em Uso','Aguardando Confirmacao')
                  OR ((data_devolucao_real IS NULL OR data_devolucao_real = '0000-00-00') AND data_devolucao_prevista < CURDATE()))
             ORDER BY data_solicitacao DESC";
    $stmt3 = $pdo->prepare($sql3);
    $stmt3->execute([$user_id]);
    $results['emprestimos_solicitante'] = $stmt3->fetchAll(PDO::FETCH_ASSOC);

    // 4) emprestimos onde o usuário é responsavel pelo item
    $sql4 = "SELECT e.*, i.nome as item_nome, i.responsavel_id
             FROM emprestimos e JOIN itens i ON e.item_id = i.id
             WHERE i.responsavel_id = ?
             AND ((TRIM(COALESCE(e.status, '')) <> '' AND e.status NOT IN ('Devolvido','Cancelado','Rejeitado','Rejeitado (Ignorado)'))
                  OR ((e.data_devolucao_real IS NULL OR e.data_devolucao_real = '0000-00-00') AND e.data_devolucao_prevista < CURDATE()))
             ORDER BY e.data_solicitacao DESC";
    $stmt4 = $pdo->prepare($sql4);
    $stmt4->execute([$user_id]);
    $results['emprestimos_responsavel'] = $stmt4->fetchAll(PDO::FETCH_ASSOC);

    // 5) cruzamento: notificacoes pendentes que não têm empréstimo ativo correspondente (potenciais órfãs)
    $sql5 = "SELECT nm.* FROM notificacoes_movimentacao nm
             WHERE nm.usuario_notificado_id = ? AND nm.status_confirmacao = 'Pendente'
             AND NOT EXISTS (
                SELECT 1 FROM emprestimos e WHERE e.item_id = nm.item_id AND e.status NOT IN ('Devolvido','Cancelado','Rejeitado','Rejeitado (Ignorado)')
             )";
    $stmt5 = $pdo->prepare($sql5);
    $stmt5->execute([$user_id]);
    $results['notificacoes_orfas'] = $stmt5->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    if (PHP_SAPI === 'cli') {
        echo "Erro ao executar diagnóstico: " . $e->getMessage() . "\n";
        exit(1);
    } else {
        echo "Erro ao executar diagnóstico: " . esc($e->getMessage());
        exit;
    }
}

// Saída legível: compatível com CLI e browser
if (PHP_SAPI === 'cli') {
    echo "Diagnóstico de notificações para usuário id={$user_id}\n";
    echo "=============================================\n\n";

    echo "1) Notificações pendentes (notificacoes_movimentacao)\n";
    echo "---------------------------------------------\n";
    if (count($results['notificacoes_pendentes']) === 0) {
        echo "Nenhuma notificação pendente encontrada.\n\n";
    } else {
        foreach ($results['notificacoes_pendentes'] as $r) {
            printf("id=%s item_id=%s item_nome=%s mov_id=%s status=%s data_notif=%s\n", $r['id'], $r['item_id'], $r['item_nome'] ?? 'NULL', $r['movimentacao_id'] ?? 'NULL', $r['status_confirmacao'], $r['data_notificacao']);
        }
        echo "\n";
    }

    echo "2) Contagem por status\n";
    echo "---------------------\n";
    foreach ($results['contagem_status'] as $c) {
        printf("%s: %s\n", $c['status_confirmacao'], $c['total']);
    }
    echo "\n";

    echo "3) Empréstimos (como solicitante) considerados pendentes/atrasados\n";
    echo "---------------------------------------------------------------\n";
    if (count($results['emprestimos_solicitante']) === 0) {
        echo "Nenhum empréstimo encontrado para solicitante.\n\n";
    } else {
        foreach ($results['emprestimos_solicitante'] as $e) {
            printf("id=%s item_id=%s status=%s data_prevista=%s data_real=%s\n", $e['id'], $e['item_id'], $e['status'], $e['data_devolucao_prevista'], $e['data_devolucao_real'] ?? 'NULL');
        }
        echo "\n";
    }

    echo "4) Empréstimos (como responsável pelos itens)\n";
    echo "----------------------------------------------\n";
    if (count($results['emprestimos_responsavel']) === 0) {
        echo "Nenhum empréstimo ativo/pendente para itens sob responsabilidade do usuário.\n\n";
    } else {
        foreach ($results['emprestimos_responsavel'] as $e) {
            printf("id=%s item_id=%s item_nome=%s status=%s data_prevista=%s data_real=%s\n", $e['id'], $e['item_id'], $e['item_nome'] ?? 'NULL', $e['status'], $e['data_devolucao_prevista'], $e['data_devolucao_real'] ?? 'NULL');
        }
        echo "\n";
    }

    echo "5) Notificações pendentes 'órfãs' (sem empréstimo ativo correspondente)\n";
    echo "--------------------------------------------------------------------\n";
    if (count($results['notificacoes_orfas']) === 0) {
        echo "Nenhuma notificação órfã encontrada.\n";
    } else {
        foreach ($results['notificacoes_orfas'] as $r) {
            printf("id=%s item_id=%s mov_id=%s data_notif=%s\n", $r['id'], $r['item_id'], $r['movimentacao_id'] ?? 'NULL', $r['data_notificacao']);
        }
    }

    exit(0);

} else {
    // Saída HTML amigável
    echo "<html><head><meta charset=\"utf-8\"><title>Diagnóstico de Notificações - user_id=".esc($user_id)."</title>
          <style>body{font-family:Arial,Helvetica,sans-serif;font-size:14px} table{border-collapse:collapse;width:100%;margin-bottom:1rem} th,td{border:1px solid #ddd;padding:6px} th{background:#f7f7f7;text-align:left}</style></head><body>";
    echo "<h2>Diagnóstico de notificações para usuário id=".esc($user_id)."</h2>";

    echo "<h3>1) Notificações pendentes</h3>";
    if (count($results['notificacoes_pendentes']) === 0) {
        echo "<p>Nenhuma notificação pendente encontrada.</p>";
    } else {
        echo "<table><tr><th>id</th><th>item_id</th><th>item_nome</th><th>movimentacao_id</th><th>status</th><th>data_notificacao</th></tr>";
        foreach ($results['notificacoes_pendentes'] as $r) {
            echo "<tr><td>".esc($r['id'])."</td><td>".esc($r['item_id'])."</td><td>".esc($r['item_nome'] ?? 'NULL')."</td><td>".esc($r['movimentacao_id'] ?? 'NULL')."</td><td>".esc($r['status_confirmacao'])."</td><td>".esc($r['data_notificacao'])."</td></tr>";
        }
        echo "</table>";
    }

    echo "<h3>2) Contagem por status</h3>";
    echo "<table><tr><th>status_confirmacao</th><th>total</th></tr>";
    foreach ($results['contagem_status'] as $c) {
        echo "<tr><td>".esc($c['status_confirmacao'])."</td><td>".esc($c['total'])."</td></tr>";
    }
    echo "</table>";

    echo "<h3>3) Empréstimos (como solicitante)</h3>";
    if (count($results['emprestimos_solicitante']) === 0) {
        echo "<p>Nenhum empréstimo encontrado para solicitante.</p>";
    } else {
        echo "<table><tr><th>id</th><th>item_id</th><th>status</th><th>data_devolucao_prevista</th><th>data_devolucao_real</th></tr>";
        foreach ($results['emprestimos_solicitante'] as $e) {
            echo "<tr><td>".esc($e['id'])."</td><td>".esc($e['item_id'])."</td><td>".esc($e['status'])."</td><td>".esc($e['data_devolucao_prevista'])."</td><td>".esc($e['data_devolucao_real'] ?? 'NULL')."</td></tr>";
        }
        echo "</table>";
    }

    echo "<h3>4) Empréstimos (como responsável pelos itens)</h3>";
    if (count($results['emprestimos_responsavel']) === 0) {
        echo "<p>Nenhum empréstimo ativo/pendente para itens sob responsabilidade do usuário.</p>";
    } else {
        echo "<table><tr><th>id</th><th>item_id</th><th>item_nome</th><th>status</th><th>data_devolucao_prevista</th><th>data_devolucao_real</th></tr>";
        foreach ($results['emprestimos_responsavel'] as $e) {
            echo "<tr><td>".esc($e['id'])."</td><td>".esc($e['item_id'])."</td><td>".esc($e['item_nome'] ?? 'NULL')."</td><td>".esc($e['status'])."</td><td>".esc($e['data_devolucao_prevista'])."</td><td>".esc($e['data_devolucao_real'] ?? 'NULL')."</td></tr>";
        }
        echo "</table>";
    }

    echo "<h3>5) Notificações &quot;orfas&quot;</h3>";
    if (count($results['notificacoes_orfas']) === 0) {
        echo "<p>Nenhuma notificação órfã encontrada.</p>";
    } else {
        echo "<table><tr><th>id</th><th>item_id</th><th>movimentacao_id</th><th>data_notificacao</th></tr>";
        foreach ($results['notificacoes_orfas'] as $r) {
            echo "<tr><td>".esc($r['id'])."</td><td>".esc($r['item_id'])."</td><td>".esc($r['movimentacao_id'] ?? 'NULL')."</td><td>".esc($r['data_notificacao'])."</td></tr>";
        }
        echo "</table>";
    }

    echo "</body></html>";
}

?>