<?php
// Test script em massa: roda o fluxo de empréstimo para múltiplos itens disponíveis.
// Uso (CLI): php test_flow_bulk.php [--commit] [--limit=N]
// Padrão: dry-run (nenhuma alteração persistida). Use --commit para aplicar.

require_once __DIR__ . '/../config/db.php';

// CLI args: use $_SERVER['argv'] as fallback when $argv is not available
$cli_argv = isset($argv) ? $argv : (isset($_SERVER['argv']) ? $_SERVER['argv'] : []);
$commit = in_array('--commit', $cli_argv);
$limit = 5; // default
foreach ($cli_argv as $arg) {
    if (strpos($arg, '--limit=') === 0) {
        $limit = (int) substr($arg, strlen('--limit='));
    }
}

echo "Iniciando bulk test (limit={$limit}, commit=" . ($commit ? 'yes' : 'no') . ")\n";

function columnExists($pdo, $table, $column) {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $stmt->execute([$column]);
    return (bool) $stmt->fetch();
}

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT id FROM itens WHERE disponivel_emprestimo = 1 LIMIT ?');
    $stmt->execute([$limit]);
    $items = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($items)) {
        echo "Nenhum item disponível encontrado para teste.\n";
        $pdo->rollBack();
        exit(0);
    }

    foreach ($items as $item_id) {
        echo "\n--- Processando item {$item_id} ---\n";
        // Reusar código similar ao test_flow.php, inline para simplicidade
        $solicitante_id = 2;
        $data_prevista = date('Y-m-d', strtotime('+7 days'));

        $insert = $pdo->prepare('INSERT INTO emprestimos (item_id, solicitante_id, data_solicitacao, data_devolucao_prevista, status) VALUES (?, ?, NOW(), ?, ?)');
        $insert->execute([$item_id, $solicitante_id, $data_prevista, 'Pendente']);
        $emprestimo_id = $pdo->lastInsertId();
        echo "Criado empréstimo ID={$emprestimo_id}\n";

        $aprovador_id = 7;
        $upd = $pdo->prepare('UPDATE emprestimos SET aprovador_id = ?, status = ?, data_aprovacao = NOW(), responsavel_temporario_id = ?, data_emprestimo = NOW() WHERE id = ?');
        $upd->execute([$aprovador_id, 'Aprovado', $solicitante_id, $emprestimo_id]);
        echo "Aprovado empréstimo {$emprestimo_id}\n";

        $u2 = $pdo->prepare('UPDATE itens SET disponivel_emprestimo = 0 WHERE id = ?');
        $u2->execute([$item_id]);

        if (columnExists($pdo, 'itens', 'historico_emprestimos')) {
            $msg = sprintf("[%s] Empréstimo #%d APROVADO.\n", date('Y-m-d H:i:s'), $emprestimo_id);
            $h = $pdo->prepare("UPDATE itens SET historico_emprestimos = CONCAT(IFNULL(historico_emprestimos, ''), ?) WHERE id = ?");
            $h->execute([$msg, $item_id]);
        }

        $d1 = $pdo->prepare('UPDATE emprestimos SET status = ?, observacao_devolucao = ? WHERE id = ?');
        $d1->execute(['Aguardando Confirmacao', 'Teste bulk: devolução solicitada', $emprestimo_id]);

        if (columnExists($pdo, 'itens', 'historico_emprestimos')) {
            $msg = sprintf("[%s] Empréstimo #%d: solicitante informou devolução.\n", date('Y-m-d H:i:s'), $emprestimo_id);
            $h = $pdo->prepare("UPDATE itens SET historico_emprestimos = CONCAT(IFNULL(historico_emprestimos, ''), ?) WHERE id = ?");
            $h->execute([$msg, $item_id]);
        }

        $confirma = $pdo->prepare('UPDATE emprestimos SET status = ?, data_devolucao_real = NOW() WHERE id = ?');
        $confirma->execute(['Devolvido', $emprestimo_id]);

        $u3 = $pdo->prepare('UPDATE itens SET disponivel_emprestimo = 1 WHERE id = ?');
        $u3->execute([$item_id]);

        if (columnExists($pdo, 'itens', 'historico_emprestimos')) {
            $msg = sprintf("[%s] Empréstimo #%d: devolução confirmada.\n", date('Y-m-d H:i:s'), $emprestimo_id);
            $h = $pdo->prepare("UPDATE itens SET historico_emprestimos = CONCAT(IFNULL(historico_emprestimos, ''), ?) WHERE id = ?");
            $h->execute([$msg, $item_id]);
        }

        echo "Finalizado item {$item_id} (emprestimo {$emprestimo_id}).\n";
    }

    if ($commit) {
        $pdo->commit();
        echo "Commit realizado para todos os itens.\n";
    } else {
        $pdo->rollBack();
        echo "Dry-run: rollback efetuado. Para aplicar use --commit.\n";
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Erro: " . $e->getMessage() . "\n";
    exit(1);
}

exit(0);
