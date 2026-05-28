<?php
// debug_notificacoes.php
// Script para diagnosticar problemas com notificações e badges

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

echo "<h1>Diagnóstico de Notificações</h1>";

// 1. Verificar Sessão
echo "<h2>1. Sessão</h2>";
if (isset($_SESSION['id'])) {
    echo "<p style='color: green;'>Usuário Logado: " . $_SESSION['nome'] . " (ID: " . $_SESSION['id'] . ")</p>";
    echo "<p>Permissão: " . $_SESSION['permissao'] . "</p>";
} else {
    echo "<p style='color: red;'>Nenhum usuário logado. Faça login primeiro.</p>";
    exit;
}

// 2. Verificar Conexão com Banco de Dados
echo "<h2>2. Banco de Dados</h2>";
try {
    require_once 'config/db.php';
    echo "<p style='color: green;'>Conexão PDO estabelecida.</p>";
    echo "<p>DB_NAME: " . DB_NAME . "</p>";
} catch (Exception $e) {
    echo "<p style='color: red;'>Erro na conexão: " . $e->getMessage() . "</p>";
    exit;
}

// 3. Verificar Tabelas (Case Sensitivity)
echo "<h2>3. Verificação de Tabelas</h2>";
$tables_to_check = ['itens', 'almoxarifado_requisicoes', 'rascunhos_itens', 'emprestimos', 'notificacoes_movimentacao'];
$existing_tables = [];

try {
    $stmt = $pdo->query("SHOW TABLES");
    $all_tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "<p>Tabelas encontradas no banco:</p><ul>";
    foreach ($all_tables as $table) {
        echo "<li>$table</li>";
        $existing_tables[] = strtolower($table);
    }
    echo "</ul>";

    foreach ($tables_to_check as $check) {
        if (in_array(strtolower($check), $existing_tables)) {
            echo "<p style='color: green;'>Tabela '$check' encontrada (case-insensitive match).</p>";
        } else {
            echo "<p style='color: red;'>Tabela '$check' NÃO encontrada.</p>";
        }
    }

} catch (Exception $e) {
    echo "<p style='color: red;'>Erro ao listar tabelas: " . $e->getMessage() . "</p>";
}

// 4. Testar Queries de Notificação (Header)
echo "<h2>4. Teste das Queries do Header</h2>";

try {
    // Query 1: Itens Pendentes
    $sql_count = "SELECT COUNT(id) FROM itens WHERE responsavel_id = ? AND status_confirmacao = 'Pendente'";
    echo "<p><strong>Query Itens Pendentes:</strong> $sql_count</p>";
    $stmt_count = $pdo->prepare($sql_count);
    $stmt_count->execute([$_SESSION['id']]);
    $notif_count = $stmt_count->fetchColumn();
    echo "<p style='color: blue;'>Resultado: $notif_count</p>";

    // Query 2: Requisições Almoxarifado
    $sql_req_count = "SELECT COUNT(id) FROM almoxarifado_requisicoes WHERE usuario_id = ? AND status IN ('discussao', 'aprovada')";
    echo "<p><strong>Query Requisições:</strong> $sql_req_count</p>";
    $stmt_req_count = $pdo->prepare($sql_req_count);
    $stmt_req_count->execute([$_SESSION['id']]);
    $req_count = $stmt_req_count->fetchColumn();
    echo "<p style='color: blue;'>Resultado: $req_count</p>";

    // Query 3: Rascunhos (Admin/Dev)
    if ($_SESSION["permissao"] == 'Administrador' || $_SESSION["permissao"] == 'Dev') {
        $sql_draft_count = "SELECT COUNT(id) FROM rascunhos_itens";
        echo "<p><strong>Query Rascunhos:</strong> $sql_draft_count</p>";
        $stmt_draft_count = $pdo->prepare($sql_draft_count);
        $stmt_draft_count->execute();
        $draft_count = $stmt_draft_count->fetchColumn();
        echo "<p style='color: blue;'>Resultado: $draft_count</p>";
    } else {
        echo "<p>Query Rascunhos pulada (não é Admin/Dev).</p>";
    }

    // Query 4: Empréstimos Solicitante
    $sql_solicitante = "SELECT COUNT(id) as count FROM emprestimos WHERE solicitante_id = ? AND status IN ('Pendente', 'Aprovado', 'Em Uso', 'Aguardando Confirmacao')";
    echo "<p><strong>Query Empréstimos (Solicitante):</strong> $sql_solicitante</p>";
    $stmt_solic = $pdo->prepare($sql_solicitante);
    $stmt_solic->execute([$_SESSION['id']]);
    $emprestimo_solicitante_count = (int)$stmt_solic->fetchColumn();
    echo "<p style='color: blue;'>Resultado: $emprestimo_solicitante_count</p>";

    // Query 5: Empréstimos Responsável
    $sql_resp = "SELECT COUNT(e.id) as resp_count FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE i.responsavel_id = ? AND TRIM(COALESCE(e.status, '')) <> '' AND e.status NOT IN ('Devolvido','Cancelado','Rejeitado','Rejeitado (Ignorado)')";
    echo "<p><strong>Query Empréstimos (Responsável):</strong> $sql_resp</p>";
    $stmt_resp = $pdo->prepare($sql_resp);
    $stmt_resp->execute([$_SESSION['id']]);
    $emprestimo_responsavel_count = (int)$stmt_resp->fetchColumn();
    echo "<p style='color: blue;'>Resultado: $emprestimo_responsavel_count</p>";

} catch (Exception $e) {
    echo "<p style='color: red; font-weight: bold;'>ERRO FATAL NA EXECUÇÃO DAS QUERIES: " . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}

// 5. Verificar Caminhos JS
echo "<h2>5. Caminhos JS</h2>";
$is_almoxarifado = (strpos($_SERVER['REQUEST_URI'], '/almoxarifado/') !== false);
$is_emprestimo = (strpos($_SERVER['REQUEST_URI'], '/emprestimo/') !== false);
$js_path = '';

if ($is_almoxarifado) {
    $request_uri = $_SERVER['REQUEST_URI'];
    $almoxarifado_pos = strpos($request_uri, '/almoxarifado/');
    if ($almoxarifado_pos !== false) {
        $path_after_almoxarifado = substr($request_uri, $almoxarifado_pos + strlen('/almoxarifado/'));
        $level_count = substr_count($path_after_almoxarifado, '/');
        if ($level_count > 0) {
            $js_path = str_repeat('../', $level_count) . '../';
        } else {
            $js_path = '../';
        }
    } else {
        $js_path = '../';
    }
} elseif ($is_emprestimo) {
    $js_path = '../';
}

echo "<p>REQUEST_URI: " . $_SERVER['REQUEST_URI'] . "</p>";
echo "<p>is_almoxarifado: " . ($is_almoxarifado ? 'Sim' : 'Não') . "</p>";
echo "<p>is_emprestimo: " . ($is_emprestimo ? 'Sim' : 'Não') . "</p>";
echo "<p>js_path calculado: '$js_path'</p>";
echo "<p>URL Fetch Almoxarifado: " . $js_path . "almoxarifado/api/check_notificacoes.php</p>";
echo "<p>URL Fetch Empréstimo: " . $js_path . "emprestimo/api/check_notificacoes.php</p>";

?>
