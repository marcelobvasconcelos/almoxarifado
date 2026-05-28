<?php
// Página de Ferramentas de Teste (somente DEV)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/header.php';

// Buscar dados de logins por dia
$logins_por_dia = [];
try {
    $sql_logins = "SELECT DATE(login_timestamp) as login_date, COUNT(DISTINCT user_id) as user_count 
                   FROM login_logs 
                   GROUP BY login_date 
                   ORDER BY login_date DESC";
    $stmt_logins = $pdo->query($sql_logins);
    $logins_por_dia = $stmt_logins->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo "<div class='alert alert-danger'>Erro ao buscar o histórico de logins: " . $e->getMessage() . "</div>";
}

// Buscar dados de usuários online
try {
    $online_users_data = get_online_users($pdo);
    $online_users_list = $online_users_data['names'];
    $usuarios_online_count = $online_users_data['count'];
} catch (Exception $e) {
    $online_users_list = [];
    $usuarios_online_count = 0;
}

/**
 * Extrai a descrição de um script PHP a partir dos comentários iniciais.
 * @param string $filepath Caminho absoluto para o arquivo.
 * @return string A descrição encontrada ou uma mensagem padrão.
 */
function get_script_description($filepath) {
    $description = '';
    if (!is_readable($filepath)) {
        return 'Arquivo não legível.';
    }

    $handle = @fopen($filepath, 'r');
    if ($handle) {
        $in_doc_comment = false;
        for ($i = 0; $i < 15; $i++) { // Limita a leitura às primeiras 15 linhas
            $line = fgets($handle);
            if ($line === false) break;

            $trimmed_line = trim($line);

            // Início de um DocBlock
            if (strpos($trimmed_line, '/**') !== false) {
                $in_doc_comment = true;
                $line_content = preg_replace('/^\/\*\*?/', '', $trimmed_line);
                if (!empty(trim($line_content, ' */'))) $description .= trim($line_content, ' */') . ' ';
                continue;
            }
            // Fim de um DocBlock
            if ($in_doc_comment && strpos($trimmed_line, '*/') !== false) break;
            // Linhas dentro de um DocBlock
            if ($in_doc_comment) {
                $clean_line = ltrim($trimmed_line, '* ');
                if (!empty($clean_line) && $clean_line[0] !== '@') $description .= $clean_line . ' ';
                continue;
            }
            // Comentários de linha única
            if (strpos($trimmed_line, '//') === 0) $description .= ltrim($trimmed_line, '/ ') . ' ';
            // Se encontrar código PHP que não seja a tag de abertura, para.
            if (!empty($trimmed_line) && strpos($trimmed_line, '<?php') === false) break;
        }
        @fclose($handle);
    }
    return trim($description) ?: 'Nenhuma descrição disponível.';
}

// Permitir acesso se for Dev direto, ou se foi promovido (is_dev)
$is_dev_user = isset($_SESSION['permissao']) && $_SESSION['permissao'] === 'Dev';
$is_temp_dev = isset($_SESSION['is_dev']) && $_SESSION['is_dev'] === true;

if (!$is_dev_user && !$is_temp_dev) {
    echo "<div class='alert alert-danger'>Acesso negado. Esta página é exclusiva para o perfil Dev.</div>";
    require_once 'includes/footer.php';
    exit;
}

$projectRoot = realpath(__DIR__);
$testsRoot = $projectRoot . DIRECTORY_SEPARATOR . 'tests';

// Coletar scripts de teste recursivamente do diretório /tests
$testScripts = [];
if (is_dir($testsRoot)) {
    $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testsRoot, FilesystemIterator::SKIP_DOTS));
    foreach ($rii as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $relPath = ltrim(str_replace($projectRoot, '', $file->getRealPath()), DIRECTORY_SEPARATOR . '/');
            $testScripts[] = $relPath;
        }
    }
}

// Adicionar scripts manuais que estão fora do diretório /tests
$manualScripts = [
    'towr/test_itens_workflow.php',
    'limpar_itens_sem_local.php',
    'sincronizar_status.php',
    'criar_notificacoes_faltantes.php',
    'verificar_duplicatas.php'
];


foreach ($manualScripts as $manualScript) {
    if (file_exists($projectRoot . DIRECTORY_SEPARATOR . $manualScript) && !in_array($manualScript, $testScripts)) {
        $testScripts[] = $manualScript;
    }
}
sort($testScripts, SORT_NATURAL | SORT_FLAG_CASE);

?>

<style>
.dev-tools-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}
.nav-tabs {
    margin-bottom: 0;
}
.nav-tabs .nav-link {
    color: #495057;
    font-weight: 500;
}
.nav-tabs .nav-link.active {
    color: #007bff;
    font-weight: 600;
}
.tab-content {
    background: #fff;
    border: 1px solid #dee2e6;
    border-top: none;
    padding: 20px;
    border-radius: 0 0 5px 5px;
}
.dev-tools-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 1rem;
}
.dev-card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 1rem;
}
.dev-card {
    border: 1px solid #e9ecef;
    border-left-width: 4px;
    border-radius: 8px;
    padding: 12px;
    background: #fff;
    transition: box-shadow .2s ease, transform .1s ease;
}
.dev-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    transform: translateY(-2px);
}
.dev-card-title {
    font-weight: 600;
    color: #343a40;
    font-size: 1.1rem;
}
.dev-card-path {
    font-family: "Courier New", monospace;
    color: #6c757d;
    font-size: 12px;
    margin: 6px 0;
    word-break: break-all;
}
.dev-card-desc {
    font-size: 14px;
    color: #495057;
    margin-top: 10px;
}
.dev-card-meta {
    display: flex;
    gap: 10px;
    font-size: 12px;
    color: #6c757d;
    margin-bottom: 8px;
}
.dev-card-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    align-items: center;
    margin-top: 12px;
}
.test-result {
    padding: 10px;
    margin-top: 10px;
    border-radius: 4px;
    display: none;
}
.test-result.success {
    background: #d4edda;
    border: 1px solid #c3e6cb;
    color: #155724;
    display: block;
}
.test-result.error {
    background: #f8d7da;
    border: 1px solid #f5c6cb;
    color: #721c24;
    display: block;
}
.test-result.running {
    background: #d1ecf1;
    border: 1px solid #bee5eb;
    color: #0c5460;
    display: block;
}
.test-btn {
    margin: 5px;
}
</style>

<div class="dev-tools-container">

    <h2 class="text-center my-4"><i class="fas fa-wrench"></i> Ferramentas Dev</h2>
    
    <!-- Navegação por Abas -->
    <ul class="nav nav-tabs" id="devTabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link active" id="logs-tab" data-toggle="tab" href="#logs" role="tab">
                <i class="fas fa-clipboard-list"></i> Logs de Auditoria
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" id="usuarios-tab" data-toggle="tab" href="#usuarios" role="tab">
                <i class="fas fa-users"></i> Usuários Online
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" id="sessoes-tab" data-toggle="tab" href="#sessoes" role="tab">
                <i class="fas fa-clock"></i> Histórico de Sessões
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" id="testes-tab" data-toggle="tab" href="#testes" role="tab">
                <i class="fas fa-vial"></i> Testes Automáticos
            </a>
        </li>
    </ul>

    <div class="tab-content" id="devTabsContent">
        
        <!-- ABA: Logs de Auditoria -->
        <div class="tab-pane fade show active" id="logs" role="tabpanel">
            <div class="card mt-3">
                <div class="card-header">
                    <i class="fas fa-clipboard-list"></i> Logs de Auditoria de Usuários
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label>Filtrar por Usuário:</label>
                            <select id="filter-usuario" class="form-control">
                                <option value="">Todos os usuários</option>
                                <?php
                                $sql_users = "SELECT id, nome FROM usuarios WHERE nome != 'Lixeira' ORDER BY nome";
                                $stmt_users = $pdo->query($sql_users);
                                while($u = $stmt_users->fetch(PDO::FETCH_ASSOC)){
                                    echo '<option value="'.$u['id'].'">'.htmlspecialchars($u['nome']).'</option>';
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label>Filtrar por Ação:</label>
                            <select id="filter-acao" class="form-control">
                                <option value="">Todas as ações</option>
                                <option value="aprovado">Aprovado</option>
                                <option value="rejeitado">Rejeitado</option>
                                <option value="editado">Editado</option>
                                <option value="pendente">Pendente</option>
                            </select>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover table-sm" id="logs-table">
                            <thead class="thead-dark">
                                <tr>
                                    <th>Data/Hora</th>
                                    <th>Usuário</th>
                                    <th>Ação</th>
                                    <th>Campo</th>
                                    <th>Anterior</th>
                                    <th>Novo</th>
                                    <th>Motivo</th>
                                    <th>Executado Por</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                try {
                                    $sql_logs = "SELECT l.*, 
                                                u1.nome as usuario_nome,
                                                u2.nome as executado_por_nome
                                                FROM usuarios_logs l
                                                JOIN usuarios u1 ON l.usuario_id = u1.id
                                                JOIN usuarios u2 ON l.executado_por = u2.id
                                                ORDER BY l.data_acao DESC
                                                LIMIT 100";
                                    $stmt_logs = $pdo->query($sql_logs);
                                    $logs = $stmt_logs->fetchAll(PDO::FETCH_ASSOC);
                                    
                                    if(empty($logs)){
                                        echo '<tr><td colspan="8" class="text-center">Nenhum log encontrado.</td></tr>';
                                    } else {
                                        foreach($logs as $log){
                                            $badge_colors = [
                                                'aprovado' => 'success',
                                                'rejeitado' => 'danger',
                                                'editado' => 'warning',
                                                'pendente' => 'secondary'
                                            ];
                                            $badge_color = $badge_colors[$log['acao']] ?? 'info';
                                            
                                            echo '<tr data-usuario="'.$log['usuario_id'].'" data-acao="'.$log['acao'].'">';
                                            echo '<td>'.date('d/m/Y H:i:s', strtotime($log['data_acao'])).'</td>';
                                            echo '<td>'.htmlspecialchars($log['usuario_nome']).'</td>';
                                            echo '<td><span class="badge badge-'.$badge_color.'">'.ucfirst($log['acao']).'</span></td>';
                                            echo '<td>'.htmlspecialchars($log['campo_alterado'] ?? '-').'</td>';
                                            echo '<td>'.htmlspecialchars($log['valor_anterior'] ?? '-').'</td>';
                                            echo '<td>'.htmlspecialchars($log['valor_novo'] ?? '-').'</td>';
                                            echo '<td>'.htmlspecialchars($log['motivo'] ?? '-').'</td>';
                                            echo '<td>'.htmlspecialchars($log['executado_por_nome']).'</td>';
                                            echo '</tr>';
                                        }
                                    }
                                } catch(Exception $e){
                                    echo '<tr><td colspan="8" class="text-center text-danger">Erro: '.htmlspecialchars($e->getMessage()).'</td></tr>';
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- ABA: Usuários Online -->
        <div class="tab-pane fade" id="usuarios" role="tabpanel">
            <div class="card mt-3">

                <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-users"></i> Usuários Online</span>
                <button id="refresh-online-users" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-sync-alt"></i> Atualizar
                </button>
            </div>
            <div class="card-body">
                <h4 class="text-center">Atualmente, há <strong id="online-users-count"><?php echo $usuarios_online_count; ?></strong> usuário(s) online.</h4>
                <p class="text-center text-muted">(Considerando atividade nos últimos <?php echo ONLINE_TIMEOUT_MINUTES; ?> minutos)</p>
                <hr>
                <h5>Usuários Conectados:</h5>
                <ul id="online-users-list" class="list-group">
                    <?php if (empty($online_users_list)): ?>
                        <li class="list-group-item text-muted">Nenhum usuário online no momento.</li>
                    <?php else: ?>
                        <?php foreach ($online_users_list as $userName): ?>
                            <li class="list-group-item"><?php echo htmlspecialchars($userName); ?></li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </div>
            </div>
        </div>
        
        <!-- ABA: Histórico de Sessões -->
        <div class="tab-pane fade" id="sessoes" role="tabpanel">
            
        <!-- Histórico de Entrada e Saída -->
        <div class="card mt-3 mb-4">
            <div class="card-header">
                <i class="fas fa-clock"></i> Histórico de Entrada e Saída (Hoje)
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover">
                        <thead class="thead-dark">
                            <tr>
                                <th>Usuário</th>
                                <th>Entrada</th>
                                <th>Saída</th>
                                <th>Duração</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            try {
                                $sql_historico = "SELECT u.nome, h.data_entrada, h.data_saida, h.duracao_sessao
                                                 FROM usuarios_historico_sessao h
                                                 JOIN usuarios u ON h.user_id = u.id
                                                 WHERE DATE(h.data_entrada) = CURDATE()
                                                 ORDER BY h.data_entrada DESC";
                                $stmt_historico = $pdo->query($sql_historico);
                                $historico = $stmt_historico->fetchAll(PDO::FETCH_ASSOC);
                                
                                if (empty($historico)) {
                                    echo '<tr><td colspan="5" class="text-center">Nenhum registro de hoje encontrado.</td></tr>';
                                } else {
                                    foreach ($historico as $registro) {
                                        $status = $registro['data_saida'] ? 'Offline' : 'Online';
                                        $status_class = $registro['data_saida'] ? 'text-danger' : 'text-success';
                                        $duracao = $registro['duracao_sessao'] ? $registro['duracao_sessao'] . ' min' : '-';
                                        
                                        echo '<tr>';
                                        echo '<td>' . htmlspecialchars($registro['nome']) . '</td>';
                                        echo '<td>' . date('H:i:s', strtotime($registro['data_entrada'])) . '</td>';
                                        echo '<td>' . ($registro['data_saida'] ? date('H:i:s', strtotime($registro['data_saida'])) : '-') . '</td>';
                                        echo '<td>' . $duracao . '</td>';
                                        echo '<td class="' . $status_class . '">' . $status . '</td>';
                                        echo '</tr>';
                                    }
                                }
                            } catch (Exception $e) {
                                echo '<tr><td colspan="5" class="text-center text-danger">Erro ao carregar histórico: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Histórico Completo de Sessões -->
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-table"></i> Histórico Completo de Sessões (Últimos 30 dias)
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover table-sm">
                        <thead class="thead-dark">
                            <tr>
                                <th>Usuário</th>
                                <th>Data</th>
                                <th>Entrada</th>
                                <th>Saída</th>
                                <th>Duração (min)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            try {
                                $sql_hist_completo = "SELECT u.nome, h.data_entrada, h.data_saida, h.duracao_sessao
                                                     FROM usuarios_historico_sessao h
                                                     JOIN usuarios u ON h.user_id = u.id
                                                     WHERE h.data_entrada >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                                                     ORDER BY h.data_entrada DESC
                                                     LIMIT 100";
                                $stmt_hist_completo = $pdo->query($sql_hist_completo);
                                $historico_completo = $stmt_hist_completo->fetchAll(PDO::FETCH_ASSOC);
                                
                                if (empty($historico_completo)) {
                                    echo '<tr><td colspan="5" class="text-center">Nenhum registro encontrado.</td></tr>';
                                } else {
                                    foreach ($historico_completo as $reg) {
                                        $duracao = $reg['duracao_sessao'] ? $reg['duracao_sessao'] . ' min' : '-';
                                        
                                        echo '<tr>';
                                        echo '<td>' . htmlspecialchars($reg['nome']) . '</td>';
                                        echo '<td>' . date('d/m/Y', strtotime($reg['data_entrada'])) . '</td>';
                                        echo '<td>' . date('H:i:s', strtotime($reg['data_entrada'])) . '</td>';
                                        echo '<td>' . ($reg['data_saida'] ? date('H:i:s', strtotime($reg['data_saida'])) : '-') . '</td>';
                                        echo '<td>' . $duracao . '</td>';
                                        echo '</tr>';
                                    }
                                }
                            } catch (Exception $e) {
                                echo '<tr><td colspan="5" class="text-center text-danger">Erro: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Histórico de Logins por Dia -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-history"></i> Histórico de Logins Diários
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover">
                        <thead class="thead-dark">
                            <tr>
                                <th scope="col">Data</th>
                                <th scope="col">Quantidade de Usuários Únicos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($logins_por_dia)): ?>
                                <tr>
                                    <td colspan="2" class="text-center">Nenhum registro de login encontrado.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($logins_por_dia as $log): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars(date("d/m/Y", strtotime($log['login_date']))); ?></td>
                                        <td><?php echo htmlspecialchars($log['user_count']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        </div>
        
        <!-- ABA: Testes Automáticos -->
        <div class="tab-pane fade" id="testes" role="tabpanel">
            <div class="mt-3">
                <h4><i class="fas fa-vial"></i> Testes Automáticos do Sistema</h4>
                <p class="text-muted">Execute testes para verificar a integridade do sistema</p>
                
                <div id="test-results"></div>
                
                <button id="run-all-tests" class="btn btn-primary btn-lg mb-4">
                    <i class="fas fa-play"></i> Executar Todos os Testes
                </button>
                
                <div class="accordion" id="testsAccordion">
                    <!-- Testes de Usuários -->
                    <div class="card">
                        <div class="card-header" id="headingUsuarios">
                            <h5 class="mb-0">
                                <button class="btn btn-link" type="button" data-toggle="collapse" data-target="#collapseUsuarios">
                                    <i class="fas fa-users"></i> Testes de Usuários
                                </button>
                            </h5>
                        </div>
                        <div id="collapseUsuarios" class="collapse" data-parent="#testsAccordion">
                            <div class="card-body">
                                <button class="btn btn-sm btn-info test-btn" data-test="cadastro-usuario">
                                    <i class="fas fa-user-plus"></i> Teste de Cadastro de Usuário
                                </button>
                                <div id="result-cadastro-usuario" class="test-result mt-2"></div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Testes de Dashboard -->
                    <div class="card">
                        <div class="card-header" id="headingDashboard">
                            <h5 class="mb-0">
                                <button class="btn btn-link" type="button" data-toggle="collapse" data-target="#collapseDashboard">
                                    <i class="fas fa-chart-line"></i> Testes de Dashboard
                                </button>
                            </h5>
                        </div>
                        <div id="collapseDashboard" class="collapse" data-parent="#testsAccordion">
                            <div class="card-body">
                                <button class="btn btn-sm btn-info test-btn" data-test="dashboard-notificacoes">
                                    <i class="fas fa-bell"></i> Verificação Dashboard vs Notificações
                                </button>
                                <div id="result-dashboard-notificacoes" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="dashboard-bd">
                                    <i class="fas fa-database"></i> Comparação Dashboard vs BD
                                </button>
                                <div id="result-dashboard-bd" class="test-result mt-2"></div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Testes de Locais -->
                    <div class="card">
                        <div class="card-header" id="headingLocais">
                            <h5 class="mb-0">
                                <button class="btn btn-link" type="button" data-toggle="collapse" data-target="#collapseLocais">
                                    <i class="fas fa-map-marker-alt"></i> Testes de Locais
                                </button>
                            </h5>
                        </div>
                        <div id="collapseLocais" class="collapse" data-parent="#testsAccordion">
                            <div class="card-body">
                                <button class="btn btn-sm btn-info test-btn" data-test="criacao-locais">
                                    <i class="fas fa-plus"></i> Teste de Criação de Locais
                                </button>
                                <div id="result-criacao-locais" class="test-result mt-2"></div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Testes de Banco de Dados -->
                    <div class="card">
                        <div class="card-header" id="headingBD">
                            <h5 class="mb-0">
                                <button class="btn btn-link" type="button" data-toggle="collapse" data-target="#collapseBD">
                                    <i class="fas fa-database"></i> Testes de Banco de Dados
                                </button>
                            </h5>
                        </div>
                        <div id="collapseBD" class="collapse" data-parent="#testsAccordion">
                            <div class="card-body">
                                <button class="btn btn-sm btn-info test-btn" data-test="verificacao-bd">
                                    <i class="fas fa-check"></i> Verificação de Integridade do BD
                                </button>
                                <div id="result-verificacao-bd" class="test-result mt-2"></div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Testes de Itens -->
                    <div class="card">
                        <div class="card-header" id="headingItens">
                            <h5 class="mb-0">
                                <button class="btn btn-link" type="button" data-toggle="collapse" data-target="#collapseItens">
                                    <i class="fas fa-box"></i> Testes de Itens
                                </button>
                            </h5>
                        </div>
                        <div id="collapseItens" class="collapse" data-parent="#testsAccordion">
                            <div class="card-body">
                                <button class="btn btn-sm btn-info test-btn" data-test="cadastro-itens">
                                    <i class="fas fa-plus"></i> Teste de Cadastro de Itens
                                </button>
                                <div id="result-cadastro-itens" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="exclusao-itens">
                                    <i class="fas fa-trash"></i> Teste de Exclusão de Itens
                                </button>
                                <div id="result-exclusao-itens" class="test-result mt-2"></div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Testes de Almoxarifado -->
                    <div class="card">
                        <div class="card-header" id="headingAlmoxarifado">
                            <h5 class="mb-0">
                                <button class="btn btn-link" type="button" data-toggle="collapse" data-target="#collapseAlmoxarifado">
                                    <i class="fas fa-warehouse"></i> Testes de Almoxarifado
                                </button>
                            </h5>
                        </div>
                        <div id="collapseAlmoxarifado" class="collapse" data-parent="#testsAccordion">
                            <div class="card-body">
                                <button class="btn btn-sm btn-info test-btn" data-test="cadastro-empenho">
                                    <i class="fas fa-file-invoice-dollar"></i> Cadastro de Empenho
                                </button>
                                <div id="result-cadastro-empenho" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="cadastro-nota-fiscal">
                                    <i class="fas fa-receipt"></i> Cadastro de Nota Fiscal
                                </button>
                                <div id="result-cadastro-nota-fiscal" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="cadastro-material">
                                    <i class="fas fa-boxes"></i> Cadastro de Material
                                </button>
                                <div id="result-cadastro-material" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="entrada-material">
                                    <i class="fas fa-arrow-down"></i> Entrada de Material
                                </button>
                                <div id="result-entrada-material" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="nova-requisicao">
                                    <i class="fas fa-clipboard-list"></i> Nova Requisição
                                </button>
                                <div id="result-nova-requisicao" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="aprovacao-requisicao">
                                    <i class="fas fa-check-circle"></i> Aprovação de Requisição
                                </button>
                                <div id="result-aprovacao-requisicao" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="rejeicao-requisicao">
                                    <i class="fas fa-times-circle"></i> Rejeição de Requisição
                                </button>
                                <div id="result-rejeicao-requisicao" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="aprovacao-parcial">
                                    <i class="fas fa-check-double"></i> Aprovação Parcial
                                </button>
                                <div id="result-aprovacao-parcial" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="exclusao-material">
                                    <i class="fas fa-trash"></i> Exclusão de Material
                                </button>
                                <div id="result-exclusao-material" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="exclusao-nota-fiscal">
                                    <i class="fas fa-trash"></i> Exclusão de Nota Fiscal
                                </button>
                                <div id="result-exclusao-nota-fiscal" class="test-result mt-2"></div>
                                
                                <button class="btn btn-sm btn-info test-btn" data-test="exclusao-empenho">
                                    <i class="fas fa-trash"></i> Exclusão de Empenho
                                </button>
                                <div id="result-exclusao-empenho" class="test-result mt-2"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
    </div> <!-- Fim tab-content -->
    
</div> <!-- Fim dev-tools-container -->

<script>
// Sistema de Testes Automáticos
(function(){
    const testButtons = document.querySelectorAll('.test-btn');
    const runAllBtn = document.getElementById('run-all-tests');
    
    async function runTest(testName) {
        const resultDiv = document.getElementById('result-' + testName);
        resultDiv.className = 'test-result running';
        resultDiv.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Executando teste...';
        
        try {
            const response = await fetch('/api/run_test.php?test=' + testName);
            const data = await response.json();
            
            if(data.success) {
                resultDiv.className = 'test-result success';
                resultDiv.innerHTML = '<i class="fas fa-check-circle"></i> ' + data.message;
            } else {
                resultDiv.className = 'test-result error';
                resultDiv.innerHTML = '<i class="fas fa-times-circle"></i> ' + data.message;
            }
        } catch(error) {
            resultDiv.className = 'test-result error';
            resultDiv.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Erro ao executar teste: ' + error.message;
        }
    }
    
    testButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            const testName = this.getAttribute('data-test');
            runTest(testName);
        });
    });
    
    if(runAllBtn) {
        runAllBtn.addEventListener('click', async function() {
            this.disabled = true;
            this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Executando todos os testes...';
            
            for(const btn of testButtons) {
                const testName = btn.getAttribute('data-test');
                await runTest(testName);
                await new Promise(resolve => setTimeout(resolve, 500));
            }
            
            this.disabled = false;
            this.innerHTML = '<i class="fas fa-play"></i> Executar Todos os Testes';
        });
    }
})();
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const refreshButton = document.getElementById('refresh-online-users');
    const userCountElement = document.getElementById('online-users-count');
    const userListElement = document.getElementById('online-users-list');
    const icon = refreshButton.querySelector('i');

    async function updateOnlineUsers() {
        if (!refreshButton || !userCountElement || !userListElement) return;

        // Animação do ícone
        icon.classList.add('fa-spin');
        refreshButton.disabled = true;

        try {
            const response = await fetch('/api/get_online_users.php');
            if (!response.ok) {
                throw new Error(`Erro na requisição: ${response.statusText}`);
            }
            const data = await response.json();

            // Atualiza a contagem
            userCountElement.textContent = data.user_count || 0;

            // Atualiza a lista de nomes
            userListElement.innerHTML = ''; // Limpa a lista atual
            if (data.user_names && data.user_names.length > 0) {
                data.user_names.forEach(name => {
                    const li = document.createElement('li');
                    li.className = 'list-group-item';
                    li.textContent = name;
                    userListElement.appendChild(li);
                });
            } else {
                const li = document.createElement('li');
                li.className = 'list-group-item text-muted';
                li.textContent = 'Nenhum usuário online no momento.';
                userListElement.appendChild(li);
            }

        } catch (error) {
            console.error('Falha ao atualizar usuários online:', error);
            userListElement.innerHTML = '<li class="list-group-item text-danger">Falha ao carregar a lista.</li>';
        } finally {
            // Remove a animação
            icon.classList.remove('fa-spin');
            refreshButton.disabled = false;
        }
    }

    // Adiciona o evento de clique ao botão
    if (refreshButton) {
        refreshButton.addEventListener('click', updateOnlineUsers);
    }
    
    // Filtros de logs
    const filterUsuario = document.getElementById('filter-usuario');
    const filterAcao = document.getElementById('filter-acao');
    const logsTable = document.getElementById('logs-table');
    
    function filterLogs() {
        if(!logsTable) return;
        
        const usuarioId = filterUsuario.value;
        const acao = filterAcao.value;
        const rows = logsTable.querySelectorAll('tbody tr');
        
        rows.forEach(row => {
            const rowUsuario = row.getAttribute('data-usuario');
            const rowAcao = row.getAttribute('data-acao');
            
            const matchUsuario = !usuarioId || rowUsuario === usuarioId;
            const matchAcao = !acao || rowAcao === acao;
            
            row.style.display = (matchUsuario && matchAcao) ? '' : 'none';
        });
    }
    
    if(filterUsuario) filterUsuario.addEventListener('change', filterLogs);
    if(filterAcao) filterAcao.addEventListener('change', filterLogs);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
