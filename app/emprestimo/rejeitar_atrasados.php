<?php
// rejeitar_atrasados.php
// Marca como 'Rejeitado (Ignorado)' empréstimos pendentes cuja data prevista já passou.
// Uso (CLI): php rejeitar_atrasados.php [--apply] [--user=<id>]
// Uso (web): acessar via browser (apenas Admin/Dev) com ?apply=1 e opcionalmente &user=<id>

require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$is_cli = (PHP_SAPI === 'cli');
$apply = false;
$user_param = null;
if ($is_cli) {
    global $argv;
    foreach ($argv as $arg) {
        if ($arg === '--apply') $apply = true;
        if (strpos($arg, '--user=') === 0) {
            $u = substr($arg, 7);
            if (is_numeric($u)) $user_param = (int)$u;
        }
        if (is_numeric($arg) && (int)$arg > 0) $user_param = (int)$arg;
    }
} else {
    $allowed = ['Administrador','Dev'];
    if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || !isset($_SESSION['permissao']) || !in_array($_SESSION['permissao'], $allowed)) {
        http_response_code(403);
        echo "Acesso negado. Somente Administradores/Dev podem executar este script via web.";
        exit;
    }
    if (isset($_GET['apply']) && in_array($_GET['apply'], ['1','true','yes'])) $apply = true;
    if (isset($_GET['user']) && is_numeric($_GET['user'])) $user_param = (int)$_GET['user'];
}

function esc($s){ return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

$logDir = __DIR__ . '/../logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}
$logFile = $logDir . '/rejeitar_atrasados.log';

try {
    // Selecionar empréstimos 'Pendente' cuja data prevista já passou
    // Verificar se a coluna responsavel_temporario_id existe antes de incluí-la na consulta
    $col_check = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'responsavel_temporario_id'")->fetchAll(PDO::FETCH_ASSOC);
    if(count($col_check) > 0){
        $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.motivo_rejeicao, e.local_uso_id FROM emprestimos e
                WHERE e.status = 'Pendente'
                AND e.data_devolucao_prevista IS NOT NULL
                AND e.data_devolucao_prevista < CURDATE()";
    $params = [];
    if ($user_param) {
        $sql .= " AND e.solicitante_id = ?";
        $params[] = $user_param;
    }
    $sql .= " ORDER BY e.data_devolucao_prevista ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($is_cli) {
        echo "Encontrados " . count($rows) . " empréstimos pendentes com data prevista vencida.\n";
    } else {
        echo "<h3>Encontrados " . count($rows) . " empréstimos pendentes com data prevista vencida</h3>";
    }

    if (count($rows) === 0) {
        if ($is_cli) echo "Nada a fazer.\n";
        exit(0);
    }

    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $item_id = (int)$r['item_id'];
        $solicitante = (int)$r['solicitante_id'];
        $prevista = $r['data_devolucao_prevista'];

        $msg = "Solicitação ignorada pelo responsável — rejeitado automaticamente em " . date('Y-m-d H:i');

        if ($is_cli) {
            printf("id=%d item_id=%d solicitante=%d prevista=%s\n", $id, $item_id, $solicitante, $prevista);
        } else {
            echo "<div>id=".esc($id)." item_id=".esc($item_id)." solicitante=".esc($solicitante)." prevista=".esc($prevista)."</div>";
        }

        if ($apply) {
            $pdo->beginTransaction();
            try {
                // Detectar coluna de observacao
                $obs_col = null;
                $col1 = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'observacoes'")->fetchAll(PDO::FETCH_ASSOC);
                if (count($col1) > 0) {
                    $obs_col = 'observacoes';
                } else {
                    $col2 = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'observacao'")->fetchAll(PDO::FETCH_ASSOC);
                    if (count($col2) > 0) {
                        $obs_col = 'observacao';
                    }
                }

                // Atualizar emprestimo: status -> Rejeitado (Ignorado)
                $sql_up = "UPDATE emprestimos SET status = 'Rejeitado (Ignorado)'";
                $params_up = [];
                if ($obs_col) {
                    $sql_up .= ", " . $obs_col . " = CONCAT(COALESCE(" . $obs_col . ", ''), ?)";
                    $params_up[] = "\n[AUTO] " . $msg;
                }
                // Se existir coluna rejeitado_automaticamente, setar ela
                $col_check = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'rejeitado_automaticamente'")->fetchAll(PDO::FETCH_ASSOC);
                if (count($col_check) > 0) {
                    $sql_up .= ", rejeitado_automaticamente = TRUE";
                }
                $sql_up .= " WHERE id = ?";
                $params_up[] = $id;
                $stmt_up = $pdo->prepare($sql_up);
                $stmt_up->execute($params_up);

                // Atualizar notificacoes_movimentacao pendentes relacionadas ao item
                $date_col = null;
                $c1 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_confirmacao'")->fetchAll(PDO::FETCH_ASSOC);
                if (count($c1) > 0) $date_col = 'data_confirmacao';
                else {
                    $c2 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_atualizacao'")->fetchAll(PDO::FETCH_ASSOC);
                    if (count($c2) > 0) $date_col = 'data_atualizacao';
                    else {
                        $c3 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_notificacao'")->fetchAll(PDO::FETCH_ASSOC);
                        if (count($c3) > 0) $date_col = 'data_notificacao';
                    }
                }
                if ($date_col) {
                    $sql_nm = "UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado', " . $date_col . " = NOW() WHERE item_id = ? AND status_confirmacao = 'Pendente'";
                } else {
                    $sql_nm = "UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado' WHERE item_id = ? AND status_confirmacao = 'Pendente'";
                }
                $stmt_nm = $pdo->prepare($sql_nm);
                $stmt_nm->execute([$item_id]);

                // Inserir notificação resumida para o solicitante (opcional, mantém histórico)
                $mov_id = isset($r['movimentacao_id']) && $r['movimentacao_id'] !== null ? $r['movimentacao_id'] : null;
                if ($mov_id !== null) {
                    if ($date_col) {
                        $sql_ins = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao, " . $date_col . ") VALUES (?, ?, ?, 'Confirmado', NOW())";
                    } else {
                        $sql_ins = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, ?, 'Confirmado')";
                    }
                    $stmt_ins = $pdo->prepare($sql_ins);
                    $stmt_ins->execute([$mov_id, $item_id, $solicitante]);
                } else {
                    if ($date_col) {
                        $sql_ins = "INSERT INTO notificacoes_movimentacao (item_id, usuario_notificado_id, status_confirmacao, " . $date_col . ") VALUES (?, ?, 'Confirmado', NOW())";
                        $stmt_ins = $pdo->prepare($sql_ins);
                        $stmt_ins->execute([$item_id, $solicitante]);
                    } else {
                        $sql_ins = "INSERT INTO notificacoes_movimentacao (item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, 'Confirmado')";
                        $stmt_ins = $pdo->prepare($sql_ins);
                        $stmt_ins->execute([$item_id, $solicitante]);
                    }
                }

                $pdo->commit();

                $logLine = date('Y-m-d H:i:s') . " | Applied atrasados id={$id} item_id={$item_id} solicitante={$solicitante}\n";
                @file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);

                if ($is_cli) echo "  -> Aplicado: status='Rejeitado (Ignorado)' e notificações atualizadas.\n";
                else echo "<div style=\"color:green\">  -> Aplicado: status='Rejeitado (Ignorado)' e notificações atualizadas.</div>";
            } catch (Exception $ex) {
                $pdo->rollBack();
                $errLine = date('Y-m-d H:i:s') . " | ERRO id={$id}: " . $ex->getMessage() . "\n";
                @file_put_contents($logFile, $errLine, FILE_APPEND | LOCK_EX);
                if ($is_cli) {
                    echo "  -> ERRO ao aplicar para id={$id}: " . $ex->getMessage() . "\n";
                } else {
                    echo "<div style=\"color:red\">  -> ERRO ao aplicar para id=".esc($id).": ".esc($ex->getMessage())."</div>";
                }
            }
        } else {
            if ($is_cli) echo "  -> Dry-run (sem aplicar). Passe --apply para alterar.\n";
            else echo "<div>  -> Dry-run (sem aplicar). Use ?apply=1 para alterar.</div>";
        }
    }

    if (!$apply) {
        if ($is_cli) echo "\nExecução em modo dry-run. Nenhuma alteração foi salva.\n";
        else echo "<p>Execução em modo dry-run. Nenhuma alteração foi salva.</p>";
    }
} catch (Exception $e) {
    $err = date('Y-m-d H:i:s') . " | ERRO geral: " . $e->getMessage() . "\n";
    @file_put_contents($logFile, $err, FILE_APPEND | LOCK_EX);
    if ($is_cli) {
        echo "Erro: " . $e->getMessage() . "\n";
        exit(1);
    } else {
        echo "Erro: " . esc($e->getMessage());
        exit;
    }
}


?>
<?php
// rejeitar_atrasados.php
// Marca como 'Rejeitado (Ignorado)' empréstimos pendentes cuja data prevista já passou.
// Uso (CLI): php rejeitar_atrasados.php [--apply] [--user=<id>]
// Uso (web): acessar via browser (apenas Admin/Dev) com ?apply=1 e opcionalmente &user=<id>

require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$is_cli = (PHP_SAPI === 'cli');
$apply = false;
$user_param = null;
if ($is_cli) {
    global $argv;
    foreach ($argv as $arg) {
        if ($arg === '--apply') $apply = true;
        if (strpos($arg, '--user=') === 0) {
            $u = substr($arg, 7);
            if (is_numeric($u)) $user_param = (int)$u;
        }
        if (is_numeric($arg) && (int)$arg > 0) $user_param = (int)$arg;
    }
} else {
    $allowed = ['Administrador','Dev'];
    if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || !isset($_SESSION['permissao']) || !in_array($_SESSION['permissao'], $allowed)) {
        http_response_code(403);
        echo "Acesso negado. Somente Administradores/Dev podem executar este script via web.";
        exit;
    }
    if (isset($_GET['apply']) && in_array($_GET['apply'], ['1','true','yes'])) $apply = true;
    if (isset($_GET['user']) && is_numeric($_GET['user'])) $user_param = (int)$_GET['user'];
}

function esc($s){ return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

$logDir = __DIR__ . '/../logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}
$logFile = $logDir . '/rejeitar_atrasados.log';

try {
    // Selecionar empréstimos 'Pendente' cuja data prevista já passou
    // Verificar se a coluna responsavel_temporario_id existe antes de incluí-la na consulta
    $col_check = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'responsavel_temporario_id'")->fetchAll(PDO::FETCH_ASSOC);
    if(count($col_check) > 0){
        $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.motivo_rejeicao, e.local_uso_id FROM emprestimos e
                WHERE e.status = 'Pendente'
                AND e.data_devolucao_prevista IS NOT NULL
                AND e.data_devolucao_prevista < CURDATE()";
    $params = [];
    if ($user_param) {
        $sql .= " AND e.solicitante_id = ?";
        $params[] = $user_param;
    }
    $sql .= " ORDER BY e.data_devolucao_prevista ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($is_cli) {
        echo "Encontrados " . count($rows) . " empréstimos pendentes com data prevista vencida.\n";
    } else {
        echo "<h3>Encontrados " . count($rows) . " empréstimos pendentes com data prevista vencida</h3>";
    }

    if (count($rows) === 0) {
        if ($is_cli) echo "Nada a fazer.\n";
        exit(0);
    }

    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $item_id = (int)$r['item_id'];
        $solicitante = (int)$r['solicitante_id'];
        $prevista = $r['data_devolucao_prevista'];

        $msg = "Solicitação ignorada pelo responsável — rejeitado automaticamente em " . date('Y-m-d H:i');

        if ($is_cli) {
            printf("id=%d item_id=%d solicitante=%d prevista=%s\n", $id, $item_id, $solicitante, $prevista);
        } else {
            echo "<div>id=".esc($id)." item_id=".esc($item_id)." solicitante=".esc($solicitante)." prevista=".esc($prevista)."</div>";
        }

        if ($apply) {
            $pdo->beginTransaction();
            try {
                // Detectar coluna de observacao
                $obs_col = null;
                $col1 = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'observacoes'")->fetchAll(PDO::FETCH_ASSOC);
                if (count($col1) > 0) {
                    $obs_col = 'observacoes';
                } else {
                    $col2 = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'observacao'")->fetchAll(PDO::FETCH_ASSOC);
                    if (count($col2) > 0) {
                        $obs_col = 'observacao';
                    }
                }

                // Atualizar emprestimo: status -> Rejeitado (Ignorado)
                $sql_up = "UPDATE emprestimos SET status = 'Rejeitado (Ignorado)'";
                $params_up = [];
                if ($obs_col) {
                    $sql_up .= ", " . $obs_col . " = CONCAT(COALESCE(" . $obs_col . ", ''), ?)";
                    $params_up[] = "\n[AUTO] " . $msg;
                }
                // Se existir coluna rejeitado_automaticamente, setar ela
                $col_check = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'rejeitado_automaticamente'")->fetchAll(PDO::FETCH_ASSOC);
                if (count($col_check) > 0) {
                    $sql_up .= ", rejeitado_automaticamente = TRUE";
                }
                $sql_up .= " WHERE id = ?";
                $params_up[] = $id;
                $stmt_up = $pdo->prepare($sql_up);
                $stmt_up->execute($params_up);

                // Atualizar notificacoes_movimentacao pendentes relacionadas ao item
                $date_col = null;
                $c1 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_confirmacao'")->fetchAll(PDO::FETCH_ASSOC);
                if (count($c1) > 0) $date_col = 'data_confirmacao';
                else {
                    $c2 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_atualizacao'")->fetchAll(PDO::FETCH_ASSOC);
                    if (count($c2) > 0) $date_col = 'data_atualizacao';
                    else {
                        $c3 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_notificacao'")->fetchAll(PDO::FETCH_ASSOC);
                        if (count($c3) > 0) $date_col = 'data_notificacao';
                    }
                }
                if ($date_col) {
                    $sql_nm = "UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado', " . $date_col . " = NOW() WHERE item_id = ? AND status_confirmacao = 'Pendente'";
                } else {
                    $sql_nm = "UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado' WHERE item_id = ? AND status_confirmacao = 'Pendente'";
                }
                $stmt_nm = $pdo->prepare($sql_nm);
                $stmt_nm->execute([$item_id]);

                // Inserir notificação resumida para o solicitante (opcional, mantém histórico)
                $mov_id = isset($r['movimentacao_id']) && $r['movimentacao_id'] !== null ? $r['movimentacao_id'] : null;
                if ($mov_id !== null) {
                    if ($date_col) {
                        $sql_ins = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao, " . $date_col . ") VALUES (?, ?, ?, 'Confirmado', NOW())";
                    } else {
                        $sql_ins = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, ?, 'Confirmado')";
                    }
                    $stmt_ins = $pdo->prepare($sql_ins);
                    $stmt_ins->execute([$mov_id, $item_id, $solicitante]);
                } else {
                    if ($date_col) {
                        $sql_ins = "INSERT INTO notificacoes_movimentacao (item_id, usuario_notificado_id, status_confirmacao, " . $date_col . ") VALUES (?, ?, 'Confirmado', NOW())";
                        $stmt_ins = $pdo->prepare($sql_ins);
                        $stmt_ins->execute([$item_id, $solicitante]);
                    } else {
                        $sql_ins = "INSERT INTO notificacoes_movimentacao (item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, 'Confirmado')";
                        $stmt_ins = $pdo->prepare($sql_ins);
                        <?php
                        // rejeitar_atrasados.php
                        // Marca como 'Rejeitado (Ignorado)' empréstimos pendentes cuja data prevista já passou.
                        // Uso (CLI): php rejeitar_atrasados.php [--apply] [--user=<id>]
                        // Uso (web): acessar via browser (apenas Admin/Dev) com ?apply=1 e opcionalmente &user=<id>

                        require_once __DIR__ . '/../config/db.php';

                        if (session_status() === PHP_SESSION_NONE) {
                            @session_start();
                        }

                        $is_cli = (PHP_SAPI === 'cli');
                        $apply = false;
                        $user_param = null;
                        if ($is_cli) {
                            global $argv;
                            foreach ($argv as $arg) {
                                if ($arg === '--apply') $apply = true;
                                if (strpos($arg, '--user=') === 0) {
                                    $u = substr($arg, 7);
                                    if (is_numeric($u)) $user_param = (int)$u;
                                }
                                if (is_numeric($arg) && (int)$arg > 0) $user_param = (int)$arg;
                            }
                        } else {
                            $allowed = ['Administrador','Dev'];
                            if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || !isset($_SESSION['permissao']) || !in_array($_SESSION['permissao'], $allowed)) {
                                http_response_code(403);
                                echo "Acesso negado. Somente Administradores/Dev podem executar este script via web.";
                                exit;
                            }
                            if (isset($_GET['apply']) && in_array($_GET['apply'], ['1','true','yes'])) $apply = true;
                            if (isset($_GET['user']) && is_numeric($_GET['user'])) $user_param = (int)$_GET['user'];
                        }

                        function esc($s){ return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

                        $logDir = __DIR__ . '/../logs';
                        if (!is_dir($logDir)) {
                            @mkdir($logDir, 0755, true);
                        }
                        $logFile = $logDir . '/rejeitar_atrasados.log';

                        try {
                            // Verificar se a coluna responsavel_temporario_id existe antes de incluí-la na consulta
                            $col_check = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'responsavel_temporario_id'")->fetchAll(PDO::FETCH_ASSOC);
                            if(count($col_check) > 0){
                                $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.motivo_rejeicao, e.local_uso_id FROM emprestimos e
                                        WHERE e.status = 'Pendente'
                                        AND e.data_devolucao_prevista IS NOT NULL
                                        AND e.data_devolucao_prevista < CURDATE()";
                            $params = [];
                            if ($user_param) {
                                $sql .= " AND e.solicitante_id = ?";
                                $params[] = $user_param;
                            }
                            $sql .= " ORDER BY e.data_devolucao_prevista ASC";

                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($params);
                            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                            if ($is_cli) {
                                echo "Encontrados " . count($rows) . " empréstimos pendentes com data prevista vencida.\n";
                            } else {
                                echo "<h3>Encontrados " . count($rows) . " empréstimos pendentes com data prevista vencida</h3>";
                            }

                            if (count($rows) === 0) {
                                if ($is_cli) echo "Nada a fazer.\n";
                                exit(0);
                            }

                            foreach ($rows as $r) {
                                $id = (int)$r['id'];
                                $item_id = (int)$r['item_id'];
                                $solicitante = (int)$r['solicitante_id'];
                                $prevista = $r['data_devolucao_prevista'];

                                $msg = "Solicitação ignorada pelo responsável — rejeitado automaticamente em " . date('Y-m-d H:i');

                                if ($is_cli) {
                                    printf("id=%d item_id=%d solicitante=%d prevista=%s\n", $id, $item_id, $solicitante, $prevista);
                                } else {
                                    echo "<div>id=".esc($id)." item_id=".esc($item_id)." solicitante=".esc($solicitante)." prevista=".esc($prevista)."</div>";
                                }

                                if ($apply) {
                                    $pdo->beginTransaction();
                                    try {
                                        $obs_col = null;
                                        $col1 = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'observacoes'")->fetchAll(PDO::FETCH_ASSOC);
                                        if (count($col1) > 0) {
                                            $obs_col = 'observacoes';
                                        } else {
                                            $col2 = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'observacao'")->fetchAll(PDO::FETCH_ASSOC);
                                            if (count($col2) > 0) {
                                                $obs_col = 'observacao';
                                            }
                                        }

                                        $sql_up = "UPDATE emprestimos SET status = 'Rejeitado (Ignorado)'";
                                        $params_up = [];
                                        if ($obs_col) {
                                            $sql_up .= ", " . $obs_col . " = CONCAT(COALESCE(" . $obs_col . ", ''), ?)";
                                            $params_up[] = "\n[AUTO] " . $msg;
                                        }
                                        $col_check = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'rejeitado_automaticamente'")->fetchAll(PDO::FETCH_ASSOC);
                                        if (count($col_check) > 0) {
                                            $sql_up .= ", rejeitado_automaticamente = TRUE";
                                        }
                                        $sql_up .= " WHERE id = ?";
                                        $params_up[] = $id;
                                        $stmt_up = $pdo->prepare($sql_up);
                                        $stmt_up->execute($params_up);

                                        $date_col = null;
                                        $c1 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_confirmacao'")->fetchAll(PDO::FETCH_ASSOC);
                                        if (count($c1) > 0) $date_col = 'data_confirmacao';
                                        else {
                                            $c2 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_atualizacao'")->fetchAll(PDO::FETCH_ASSOC);
                                            if (count($c2) > 0) $date_col = 'data_atualizacao';
                                            else {
                                                $c3 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_notificacao'")->fetchAll(PDO::FETCH_ASSOC);
                                                if (count($c3) > 0) $date_col = 'data_notificacao';
                                            }
                                        }

                                        if ($date_col) {
                                            $sql_nm = "UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado', " . $date_col . " = NOW() WHERE item_id = ? AND status_confirmacao = 'Pendente'";
                                        } else {
                                            $sql_nm = "UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado' WHERE item_id = ? AND status_confirmacao = 'Pendente'";
                                        }
                                        $stmt_nm = $pdo->prepare($sql_nm);
                                        $stmt_nm->execute([$item_id]);

                                        $mov_id = isset($r['movimentacao_id']) && $r['movimentacao_id'] !== null ? $r['movimentacao_id'] : null;
                                        if ($mov_id !== null) {
                                            if ($date_col) {
                                                $sql_ins = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao, " . $date_col . ") VALUES (?, ?, ?, 'Confirmado', NOW())";
                                            } else {
                                                $sql_ins = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, ?, 'Confirmado')";
                                            }
                                            $stmt_ins = $pdo->prepare($sql_ins);
                                            $stmt_ins->execute([$mov_id, $item_id, $solicitante]);
                                        } else {
                                            if ($date_col) {
                                                $sql_ins = "INSERT INTO notificacoes_movimentacao (item_id, usuario_notificado_id, status_confirmacao, " . $date_col . ") VALUES (?, ?, 'Confirmado', NOW())";
                                                $stmt_ins = $pdo->prepare($sql_ins);
                                                $stmt_ins->execute([$item_id, $solicitante]);
                                            } else {
                                                $sql_ins = "INSERT INTO notificacoes_movimentacao (item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, 'Confirmado')";
                                                $stmt_ins = $pdo->prepare($sql_ins);
                                                <?php
                                                // rejeitar_atrasados.php
                                                // Marca como 'Rejeitado (Ignorado)' empréstimos pendentes cuja data prevista já passou.
                                                // Uso (CLI): php rejeitar_atrasados.php [--apply] [--user=<id>]
                                                // Uso (web): acessar via browser (apenas Admin/Dev) com ?apply=1 e opcionalmente &user=<id>

                                                require_once __DIR__ . '/../config/db.php';

                                                if (session_status() === PHP_SESSION_NONE) {
                                                    @session_start();
                                                }

                                                $is_cli = (PHP_SAPI === 'cli');
                                                $apply = false;
                                                $user_param = null;
                                                if ($is_cli) {
                                                    global $argv;
                                                    foreach ($argv as $arg) {
                                                        if ($arg === '--apply') $apply = true;
                                                        if (strpos($arg, '--user=') === 0) {
                                                            $u = substr($arg, 7);
                                                            if (is_numeric($u)) $user_param = (int)$u;
                                                        }
                                                        if (is_numeric($arg) && (int)$arg > 0) $user_param = (int)$arg;
                                                    }
                                                } else {
                                                    $allowed = ['Administrador','Dev'];
                                                    if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || !isset($_SESSION['permissao']) || !in_array($_SESSION['permissao'], $allowed)) {
                                                        http_response_code(403);
                                                        echo "Acesso negado. Somente Administradores/Dev podem executar este script via web.";
                                                        exit;
                                                    }
                                                    if (isset($_GET['apply']) && in_array($_GET['apply'], ['1','true','yes'])) $apply = true;
                                                    if (isset($_GET['user']) && is_numeric($_GET['user'])) $user_param = (int)$_GET['user'];
                                                }

                                                function esc($s){ return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

                                                $logDir = __DIR__ . '/../logs';
                                                if (!is_dir($logDir)) {
                                                    @mkdir($logDir, 0755, true);
                                                }
                                                $logFile = $logDir . '/rejeitar_atrasados.log';

                                                try {
                                                    // Verificar se a coluna responsavel_temporario_id existe antes de incluí-la na consulta
                                                    $col_check = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'responsavel_temporario_id'")->fetchAll(PDO::FETCH_ASSOC);
                                                    if(count($col_check) > 0){
                                                        $sql = "SELECT e.id, e.item_id, e.solicitante_id, e.status, e.data_solicitacao, e.data_devolucao_prevista, e.data_devolucao_real, e.aprovador_id, e.responsavel_temporario_id, e.observacao, e.prorrogacao_solicitada, e.justificativa_prorrogacao, e.data_aprovacao, e.local_uso_id, e.justificativa, e.data_resposta_prorrogacao, e.rejeitado_automaticamente, e.motivo_rejeicao, e.local_uso_id FROM emprestimos e
                                                                WHERE e.status = 'Pendente'
                                                                AND e.data_devolucao_prevista IS NOT NULL
                                                                AND e.data_devolucao_prevista < CURDATE()";
                                                    $params = [];
                                                    if ($user_param) {
                                                        $sql .= " AND e.solicitante_id = ?";
                                                        $params[] = $user_param;
                                                    }
                                                    $sql .= " ORDER BY e.data_devolucao_prevista ASC";

                                                    $stmt = $pdo->prepare($sql);
                                                    $stmt->execute($params);
                                                    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                                                    if ($is_cli) {
                                                        echo "Encontrados " . count($rows) . " empréstimos pendentes com data prevista vencida.\n";
                                                    } else {
                                                        echo "<h3>Encontrados " . count($rows) . " empréstimos pendentes com data prevista vencida</h3>";
                                                    }

                                                    if (count($rows) === 0) {
                                                        if ($is_cli) echo "Nada a fazer.\n";
                                                        exit(0);
                                                    }

                                                    foreach ($rows as $r) {
                                                        $id = (int)$r['id'];
                                                        $item_id = (int)$r['item_id'];
                                                        $solicitante = (int)$r['solicitante_id'];
                                                        $prevista = $r['data_devolucao_prevista'];

                                                        $msg = "Solicitação ignorada pelo responsável — rejeitado automaticamente em " . date('Y-m-d H:i');

                                                        if ($is_cli) {
                                                            printf("id=%d item_id=%d solicitante=%d prevista=%s\n", $id, $item_id, $solicitante, $prevista);
                                                        } else {
                                                            echo "<div>id=".esc($id)." item_id=".esc($item_id)." solicitante=".esc($solicitante)." prevista=".esc($prevista)."</div>";
                                                        }

                                                        if ($apply) {
                                                            $pdo->beginTransaction();
                                                            try {
                                                                $obs_col = null;
                                                                $col1 = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'observacoes'")->fetchAll(PDO::FETCH_ASSOC);
                                                                if (count($col1) > 0) {
                                                                    $obs_col = 'observacoes';
                                                                } else {
                                                                    $col2 = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'observacao'")->fetchAll(PDO::FETCH_ASSOC);
                                                                    if (count($col2) > 0) {
                                                                        $obs_col = 'observacao';
                                                                    }
                                                                }

                                                                $sql_up = "UPDATE emprestimos SET status = 'Rejeitado (Ignorado)'";
                                                                $params_up = [];
                                                                if ($obs_col) {
                                                                    $sql_up .= ", " . $obs_col . " = CONCAT(COALESCE(" . $obs_col . ", ''), ?)";
                                                                    $params_up[] = "\n[AUTO] " . $msg;
                                                                }
                                                                $col_check = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'rejeitado_automaticamente'")->fetchAll(PDO::FETCH_ASSOC);
                                                                if (count($col_check) > 0) {
                                                                    $sql_up .= ", rejeitado_automaticamente = TRUE";
                                                                }
                                                                $sql_up .= " WHERE id = ?";
                                                                $params_up[] = $id;
                                                                $stmt_up = $pdo->prepare($sql_up);
                                                                $stmt_up->execute($params_up);

                                                                $date_col = null;
                                                                $c1 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_confirmacao'")->fetchAll(PDO::FETCH_ASSOC);
                                                                if (count($c1) > 0) $date_col = 'data_confirmacao';
                                                                else {
                                                                    $c2 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_atualizacao'")->fetchAll(PDO::FETCH_ASSOC);
                                                                    if (count($c2) > 0) $date_col = 'data_atualizacao';
                                                                    else {
                                                                        $c3 = $pdo->query("SHOW COLUMNS FROM notificacoes_movimentacao LIKE 'data_notificacao'")->fetchAll(PDO::FETCH_ASSOC);
                                                                        if (count($c3) > 0) $date_col = 'data_notificacao';
                                                                    }
                                                                }

                                                                if ($date_col) {
                                                                    $sql_nm = "UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado', " . $date_col . " = NOW() WHERE item_id = ? AND status_confirmacao = 'Pendente'";
                                                                } else {
                                                                    $sql_nm = "UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado' WHERE item_id = ? AND status_confirmacao = 'Pendente'";
                                                                }
                                                                $stmt_nm = $pdo->prepare($sql_nm);
                                                                $stmt_nm->execute([$item_id]);

                                                                $mov_id = isset($r['movimentacao_id']) && $r['movimentacao_id'] !== null ? $r['movimentacao_id'] : null;
                                                                if ($mov_id !== null) {
                                                                    if ($date_col) {
                                                                        $sql_ins = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao, " . $date_col . ") VALUES (?, ?, ?, 'Confirmado', NOW())";
                                                                    } else {
                                                                        $sql_ins = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, ?, 'Confirmado')";
                                                                    }
                                                                    $stmt_ins = $pdo->prepare($sql_ins);
                                                                    $stmt_ins->execute([$mov_id, $item_id, $solicitante]);
                                                                } else {
                                                                    if ($date_col) {
                                                                        $sql_ins = "INSERT INTO notificacoes_movimentacao (item_id, usuario_notificado_id, status_confirmacao, " . $date_col . ") VALUES (?, ?, 'Confirmado', NOW())";
                                                                        $stmt_ins = $pdo->prepare($sql_ins);
                                                                        $stmt_ins->execute([$item_id, $solicitante]);
                                                                    } else {
                                                                        $sql_ins = "INSERT INTO notificacoes_movimentacao (item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, 'Confirmado')";
                                                                        $stmt_ins = $pdo->prepare($sql_ins);
                                                                        $stmt_ins->execute([$item_id, $solicitante]);
                                                                    }
                                                                }

                                                                $pdo->commit();

                                                                $logLine = date('Y-m-d H:i:s') . " | Applied atrasados id={$id} item_id={$item_id} solicitante={$solicitante}\n";
                                                                @file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);

                                                                if ($is_cli) echo "  -> Aplicado: status='Rejeitado (Ignorado)' e notificações atualizadas.\n";
                                                                else echo "<div style=\"color:green\">  -> Aplicado: status='Rejeitado (Ignorado)' e notificações atualizadas.</div>";
                                                            } catch (Exception $ex) {
                                                                $pdo->rollBack();
                                                                $errLine = date('Y-m-d H:i:s') . " | ERRO id={$id}: " . $ex->getMessage() . "\n";
                                                                @file_put_contents($logFile, $errLine, FILE_APPEND | LOCK_EX);
                                                                if ($is_cli) {
                                                                    echo "  -> ERRO ao aplicar para id={$id}: " . $ex->getMessage() . "\n";
                                                                } else {
                                                                    echo "<div style=\"color:red\">  -> ERRO ao aplicar para id=".esc($id).": ".esc($ex->getMessage())."</div>";
                                                                }
                                                            }
                                                        } else {
                                                            if ($is_cli) echo "  -> Dry-run (sem aplicar). Passe --apply para alterar.\n";
                                                            else echo "<div>  -> Dry-run (sem aplicar). Use ?apply=1 para alterar.</div>";
                                                        }
                                                    }

                                                    if (!$apply) {
                                                        if ($is_cli) echo "\nExecução em modo dry-run. Nenhuma alteração foi salva.\n";
                                                        else echo "<p>Execução em modo dry-run. Nenhuma alteração foi salva.</p>";
                                                    }
                                                } catch (Exception $e) {
                                                    $err = date('Y-m-d H:i:s') . " | ERRO geral: " . $e->getMessage() . "\n";
                                                    @file_put_contents($logFile, $err, FILE_APPEND | LOCK_EX);
                                                    if ($is_cli) {
                                                        echo "Erro: " . $e->getMessage() . "\n";
                                                        exit(1);
                                                    } else {
                                                        echo "Erro: " . esc($e->getMessage());
                                                        exit;
                                                    }
                                                }


                                                ?>
