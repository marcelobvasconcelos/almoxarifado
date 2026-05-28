<?php
// Test script: cria um empréstimo, aprova, marca devolução e confirma recebimento.
// Uso (CLI): php test_flow.php [--commit]
// Sem --commit o script faz um dry-run (tudo em transação e rollback).

require_once __DIR__ . '/../config/db.php';

$commit = in_array('--commit', $argv);

echo "Iniciando teste de fluxo de empréstimo (commit=" . ($commit ? 'yes' : 'no') . ")\n";

// Helper: check column exists via SHOW COLUMNS (mais compatível que information_schema em alguns ambientes)
function columnExists($pdo, $table, $column) {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $stmt->execute([$column]);
    return (bool) $stmt->fetch();
}

try {
    // ensure PDO throws exceptions
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Start transaction (we will rollback for dry-run)
    $pdo->beginTransaction();

    // 1) Escolher um item disponível para empréstimo
    $stmt = $pdo->query("SELECT id, responsavel_id, disponivel_emprestimo FROM itens WHERE disponivel_emprestimo = 1 LIMIT 1");
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) {
        throw new RuntimeException("Nenhum item com disponivel_emprestimo = 1 encontrado. Escolha um item manualmente ou atualize disponibilidades.");
    }

    $item_id = (int) $item['id'];
    $original_responsavel = $item['responsavel_id'];


    // 2) Inserir solicitação de empréstimo (Pendente)
    $solicitante_id = 2; // ajuste se necessário
    $data_prevista = date('Y-m-d', strtotime('+7 days'));

    $insert = $pdo->prepare(
        'INSERT INTO emprestimos (item_id, solicitante_id, data_solicitacao, data_devolucao_prevista, status) VALUES (?, ?, NOW(), ?, ? )'
    );
    $insert->execute([$item_id, $solicitante_id, $data_prevista, 'Pendente']);
    $emprestimo_id = $pdo->lastInsertId();
    echo "Criado empréstimo de teste ID={$emprestimo_id} (solicitante_id={$solicitante_id}, devolução prevista={$data_prevista})\n";

    // 3) Aprovar o empréstimo (simular aprovador)
    $aprovador_id = 7; // admin/test
    $upd = $pdo->prepare('UPDATE emprestimos SET aprovador_id = ?, status = ?, data_aprovacao = NOW(), responsavel_temporario_id = ?, data_emprestimo = NOW() WHERE id = ?');
    $upd->execute([$aprovador_id, 'Aprovado', $solicitante_id, $emprestimo_id]);
    echo "Empréstimo {$emprestimo_id} aprovado por usuário {$aprovador_id}.\n";

    // marcar item indisponível para empréstimo
    $u2 = $pdo->prepare('UPDATE itens SET disponivel_emprestimo = 0 WHERE id = ?');
    $u2->execute([$item_id]);
    echo "Item {$item_id} marcado como indisponível para empréstimo.\n";

    // opcional: adicionar histórico se a coluna existir
    if (columnExists($pdo, 'itens', 'historico_emprestimos')) {
        $msg = sprintf("[%s] Empréstimo #%d APROVADO por usuário %d para solicitante %d.\n", date('Y-m-d H:i:s'), $emprestimo_id, $aprovador_id, $solicitante_id);
            $h = $pdo->prepare("UPDATE itens SET historico_emprestimos = CONCAT(IFNULL(historico_emprestimos, ''), ?) WHERE id = ?");
        $h->execute([$msg, $item_id]);
        echo "Histórico atualizado no item (aprovação).\n";
    } else {
        echo "Coluna historico_emprestimos NÃO existe — pulando histórico.\n";
    }

    // 4) Simular solicitante marcando como devolvido (fluxo: Aguardando Confirmacao)
    $obs_dev = 'Usuário marcou como devolvido via teste automatizado; aguarda confirmação do responsável.';
    $d1 = $pdo->prepare('UPDATE emprestimos SET status = ?, observacao_devolucao = ? WHERE id = ?');
    $d1->execute(['Aguardando Confirmacao', $obs_dev, $emprestimo_id]);
    echo "Empréstimo {$emprestimo_id} marcado como 'Aguardando Confirmacao' pelo solicitante.\n";

    if (columnExists($pdo, 'itens', 'historico_emprestimos')) {
        $msg = sprintf("[%s] Empréstimo #%d: solicitante informou devolução (aguardando confirmação).\n", date('Y-m-d H:i:s'), $emprestimo_id);
        $h = $pdo->prepare("UPDATE itens SET historico_emprestimos = CONCAT(IFNULL(historico_emprestimos, ''), ?) WHERE id = ?");
        $h->execute([$msg, $item_id]);
    }

    // 5) Simular confirmação pelo responsável original
    $confirma = $pdo->prepare('UPDATE emprestimos SET status = ?, data_devolucao_real = NOW() WHERE id = ?');
    $confirma->execute(['Devolvido', $emprestimo_id]);

    // devolver disponibilidade do item
    $u3 = $pdo->prepare('UPDATE itens SET disponivel_emprestimo = 1 WHERE id = ?');
    $u3->execute([$item_id]);

    if (columnExists($pdo, 'itens', 'historico_emprestimos')) {
        $msg = sprintf("[%s] Empréstimo #%d: devolução confirmada pelo responsável. Item disponível novamente.\n", date('Y-m-d H:i:s'), $emprestimo_id);
        $h = $pdo->prepare("UPDATE itens SET historico_emprestimos = CONCAT(IFNULL(historico_emprestimos, ''), ?) WHERE id = ?");
        $h->execute([$msg, $item_id]);
    }

    echo "Empréstimo {$emprestimo_id} confirmado como 'Devolvido' e item {$item_id} tornou-se disponível.\n";

    // mostrar estado final
    $final_emp = $pdo->prepare('SELECT * FROM emprestimos WHERE id = ?');
    $final_emp->execute([$emprestimo_id]);
    $fe = $final_emp->fetch(PDO::FETCH_ASSOC);
    echo "Estado final do emprestimo: status={$fe['status']}, data_devolucao_real={$fe['data_devolucao_real']}\n";

    $final_item = $pdo->prepare('SELECT id, disponivel_emprestimo FROM itens WHERE id = ?');
    $final_item->execute([$item_id]);
    $fi = $final_item->fetch(PDO::FETCH_ASSOC);
    echo "Estado final do item: id={$fi['id']}, disponivel_emprestimo={$fi['disponivel_emprestimo']}\n";

    if ($commit) {
        $pdo->commit();
        echo "Transações confirmadas (commit realizado).\n";
    } else {
        $pdo->rollBack();
        echo "Dry-run: rollback efetuado, nenhuma alteração persistida. Para aplicar mudanças rode: php test_flow.php --commit\n";
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "Erro durante o teste: " . $e->getMessage() . "\n";
    exit(1);
}

exit(0);
