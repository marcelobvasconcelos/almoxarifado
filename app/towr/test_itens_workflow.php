<?php
/**
 * Script de automação do fluxo de Itens
 *
 * Passos:
 * 1) Login como Dev (dev@sistema.com / dev123)
 * 2) Adicionar novo item
 * 3) Gerar relatório PDF (salvar em towr/output/itens.pdf)
 * 4) Exportar CSV (salvar em towr/output/itens.csv)
 * 5) Criar CSV de teste e importar (importar_novos_itens_csv.php)
 * 6) Pesquisar item cadastrado (3 primeiras letras)
 * 7) Editar todas as características do item
 * 8) Excluir o item (soft-delete)
 * 9) Restaurar o item (api/restaurar_item.php)
 * 10) Gerar Relatório final 1 (towr/output/relatorio_final_1.md)
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

$BASE_URL = 'http://127.0.0.1/inventario';
$ROOT = realpath(__DIR__ . '/..');
$OUT_DIR = __DIR__ . DIRECTORY_SEPARATOR . 'output';
$TMP_DIR = __DIR__ . DIRECTORY_SEPARATOR . 'tmp';
$COOKIE_JAR = $TMP_DIR . DIRECTORY_SEPARATOR . 'cookies.txt';

@mkdir($OUT_DIR, 0777, true);
@mkdir($TMP_DIR, 0777, true);

$log = [];

function log_step($title, $ok, $details = '') {
    global $log;
    $status = $ok ? 'OK' : 'FALHA';
    $log[] = [
        'title' => $title,
        'status' => $status,
        'details' => $details,
        'timestamp' => date('Y-m-d H:i:s')
    ];
}

function http_request($url, $method = 'GET', $data = null, $headers = [], $saveTo = null) {
    global $COOKIE_JAR;
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $COOKIE_JAR);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $COOKIE_JAR);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }
    }

    if ($saveTo) {
        $fh = fopen($saveTo, 'wb');
        curl_setopt($ch, CURLOPT_FILE, $fh);
    }

    $response = curl_exec($ch);
    $err = curl_error($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($saveTo && isset($fh)) {
        fclose($fh);
    }

    curl_close($ch);

    return [$status, $err, $response];
}

function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    require __DIR__ . '/../config/db.php'; // carrega $pdo
    return $pdo;
}

function login_dev() {
    global $BASE_URL;
    [$status, $err, $resp] = http_request($BASE_URL . '/login.php', 'GET');
    if ($err) return [false, 'Erro ao abrir login: ' . $err];

    $post = [
        'email' => 'dev@sistema.com',
        'senha' => 'dev123'
    ];
    [$status, $err, $resp] = http_request($BASE_URL . '/login.php', 'POST', $post);
    if ($err) return [false, 'Erro ao logar: ' . $err];
    // Se login bem-sucedido, deve redirecionar para index.php
    return [true, 'Login efetuado (HTTP ' . $status . ')'];
}

function get_any_local_id() {
    $pdo = db();
    $stmt = $pdo->query("SELECT id FROM locais WHERE status='aprovado' ORDER BY id ASC LIMIT 1");
    $id = $stmt->fetchColumn();
    if (!$id) {
        // fallback: qualquer local
        $stmt = $pdo->query("SELECT id FROM locais ORDER BY id ASC LIMIT 1");
        $id = $stmt->fetchColumn();
    }
    return (int)$id;
}

function get_dev_user_id() {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = ?");
    $stmt->execute(['dev@sistema.com']);
    return (int)$stmt->fetchColumn();
}

function add_item($nome, $pat, $pat_sec, $local_id, $responsavel_id, $estado = 'Em uso', $observacao = '') {
    global $BASE_URL;
    $post = [
        'nome' => $nome,
        'patrimonio_novo' => $pat,
        'patrimonio_secundario' => $pat_sec,
        'local_id' => $local_id,
        'responsavel_id' => $responsavel_id,
        'estado' => $estado,
        'observacao' => $observacao,
    ];
    [$status, $err, $resp] = http_request($BASE_URL . '/item_add.php', 'POST', $post);
    if ($err) return [false, 'Erro ao adicionar item: ' . $err];
    return [true, 'Item adicionado (HTTP ' . $status . ')'];
}

function get_item_id_by_patrimonio($pat) {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT id FROM itens WHERE patrimonio_novo = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$pat]);
    return (int)$stmt->fetchColumn();
}

function gerar_pdf_itens($outFile, $search_by = 'todos', $search_query = '', $cabecalho = 'Relatório de Itens (Automação)') {
    global $BASE_URL;
    $post = [
        'search_by' => $search_by,
        'search_query' => $search_query,
        'cabecalho_pdf' => $cabecalho
    ];
    // Baixar diretamente para arquivo
    [$status, $err, $resp] = http_request($BASE_URL . '/gerar_pdf_itens.php', 'POST', $post, [], $outFile);
    if ($err) return [false, 'Erro ao gerar PDF: ' . $err];
    return [true, 'PDF gerado em ' . $outFile . ' (HTTP ' . $status . ')'];
}

function exportar_itens_csv($outFile, $search_by = 'todos', $search_query = '') {
    global $BASE_URL;
    $post = [
        'search_by' => $search_by,
        'search_query' => $search_query
    ];
    [$status, $err, $resp] = http_request($BASE_URL . '/exportar_itens_csv.php', 'POST', $post);
    if ($err) return [false, 'Erro ao exportar CSV: ' . $err];
    file_put_contents($outFile, $resp);
    return [true, 'CSV salvo em ' . $outFile . ' (HTTP ' . $status . ')'];
}

function criar_csv_teste($csvPath) {
    $conteudo = '"PATRIMÔNIO NOVO","PATRIMÔNIO ANTIGO",DESCRIÇÃO' . "\r\n";
    $conteudo .= 'AUT-0001,LEG-0001,Mouse USB teste import' . "\r\n";
    $conteudo .= 'AUT-0002,LEG-0002,Teclado USB teste import' . "\r\n";
    file_put_contents($csvPath, $conteudo);
}

function importar_csv_teste($csvPath, $local_id, $responsavel_id) {
    global $BASE_URL;
    $post = [
        'local_id' => $local_id,
        'responsavel_id' => $responsavel_id,
        'csv_file' => new CURLFile($csvPath, 'text/csv', basename($csvPath))
    ];
    [$status, $err, $resp] = http_request($BASE_URL . '/importar_novos_itens_csv.php', 'POST', $post, [ 'Content-Type: multipart/form-data' ]);
    if ($err) return [false, 'Erro ao importar CSV: ' . $err];
    // Salvar resposta para auditoria
    file_put_contents(__DIR__ . '/output/importar_csv_response.html', $resp);
    $ok = (strpos($resp, 'Importação realizada com sucesso') !== false);
    return [$ok, 'Import CSV (HTTP ' . $status . ')'];
}

function pesquisar_itens($prefixo, $outFile) {
    global $BASE_URL;
    $qs = http_build_query([
        'search_by' => 'todos',
        'search_query' => $prefixo,
        'per_page' => 25
    ]);
    [$status, $err, $resp] = http_request($BASE_URL . '/itens.php?' . $qs, 'GET');
    if ($err) return [false, 'Erro na pesquisa: ' . $err];
    file_put_contents($outFile, $resp);
    return [true, 'Pesquisa salva em ' . $outFile];
}

function editar_item($id, $dados) {
    global $BASE_URL;
    $post = [
        'nome' => $dados['nome'],
        'patrimonio_novo' => $dados['patrimonio_novo'],
        'patrimonio_secundario' => $dados['patrimonio_secundario'],
        'local_id' => $dados['local_id'],
        'estado' => $dados['estado'],
        'observacao' => $dados['observacao']
    ];
    // Se desejar trocar responsável e for Admin, pode enviar responsavel_id também
    if (!empty($dados['responsavel_id'])) {
        $post['responsavel_id'] = $dados['responsavel_id'];
    }
    [$status, $err, $resp] = http_request($BASE_URL . '/item_edit.php?id=' . $id, 'POST', $post);
    if ($err) return [false, 'Erro ao editar item: ' . $err];
    return [true, 'Item editado (HTTP ' . $status . ')'];
}

function excluir_item($id) {
    global $BASE_URL;
    [$status, $err, $resp] = http_request($BASE_URL . '/item_delete.php?id=' . $id, 'GET');
    if ($err) return [false, 'Erro ao excluir item: ' . $err];
    return [true, 'Item excluído (soft-delete) (HTTP ' . $status . ')'];
}

function restaurar_item($id, $novo_local_id, $novo_responsavel_id) {
    global $BASE_URL;
    $payload = json_encode([
        'item_id' => (int)$id,
        'novo_local_id' => (int)$novo_local_id,
        'novo_responsavel_id' => (int)$novo_responsavel_id,
    ]);
    [$status, $err, $resp] = http_request(
        $BASE_URL . '/api/restaurar_item.php',
        'POST',
        $payload,
        [ 'Content-Type: application/json' ]
    );
    if ($err) return [false, 'Erro ao restaurar item: ' . $err];
    $data = json_decode($resp, true);
    $ok = $data && !empty($data['success']);
    return [$ok, 'Resposta: ' . $resp];
}

// Execução do fluxo
try {
    // 1) Login
    [$ok, $msg] = login_dev();
    log_step('Login Dev', $ok, $msg);
    if (!$ok) throw new Exception($msg);

    // Contexto IDs auxiliares
    $local_id = get_any_local_id();
    $dev_user_id = get_dev_user_id();

    if (!$local_id) throw new Exception('Nenhum local encontrado para teste.');
    if (!$dev_user_id) throw new Exception('Usuário Dev não encontrado.');

    // 2) Adicionar novo item
    $nome = 'Item Auto ' . date('His');
    $pat = 'AUTO-' . date('YmdHis');
    $pat_sec = 'LEG-' . substr($pat, 5);
    [$ok, $msg] = add_item($nome, $pat, $pat_sec, $local_id, $dev_user_id, 'Em uso', 'Item criado via automação');
    log_step('Adicionar novo item', $ok, $msg);
    if (!$ok) throw new Exception($msg);

    // Recuperar ID do item
    $item_id = get_item_id_by_patrimonio($pat);
    if (!$item_id) throw new Exception('Falha ao obter ID do item criado.');

    // 3) Gerar relatório PDF
    $pdfPath = $OUT_DIR . DIRECTORY_SEPARATOR . 'itens.pdf';
    [$ok, $msg] = gerar_pdf_itens($pdfPath, 'todos', '');
    log_step('Gerar relatório PDF', $ok, $msg);

    // 4) Exportar CSV
    $csvPath = $OUT_DIR . DIRECTORY_SEPARATOR . 'itens.csv';
    [$ok, $msg] = exportar_itens_csv($csvPath, 'todos', '');
    log_step('Exportar CSV', $ok, $msg);

    // 5) Criar CSV de teste e importar
    $csvTeste = $TMP_DIR . DIRECTORY_SEPARATOR . 'import_test.csv';
    criar_csv_teste($csvTeste);
    [$ok, $msg] = importar_csv_teste($csvTeste, $local_id, $dev_user_id);
    log_step('Importar CSV (teste)', $ok, $msg);

    // 6) Pesquisar item cadastrado com 3 primeiras letras
    $prefixo = substr($nome, 0, 3);
    $searchHtml = $OUT_DIR . DIRECTORY_SEPARATOR . 'pesquisa_' . $prefixo . '.html';
    [$ok, $msg] = pesquisar_itens($prefixo, $searchHtml);
    log_step('Pesquisar item (3 primeiras letras)', $ok, $msg);

    // 7) Editar todas as características
    $dadosEdit = [
        'nome' => $nome . ' EDIT',
        'patrimonio_novo' => $pat . '-E',
        'patrimonio_secundario' => $pat_sec . '-E',
        'local_id' => $local_id,
        'estado' => 'Ocioso',
        'observacao' => 'Atualizado via automação',
        'responsavel_id' => $dev_user_id
    ];
    [$ok, $msg] = editar_item($item_id, $dadosEdit);
    log_step('Editar item', $ok, $msg);

    // 8) Excluir o item (soft-delete)
    [$ok, $msg] = excluir_item($item_id);
    log_step('Excluir item (soft-delete)', $ok, $msg);

    // 9) Restaurar o item
    [$ok, $msg] = restaurar_item($item_id, $local_id, $dev_user_id);
    log_step('Restaurar item', $ok, $msg);

} catch (Exception $e) {
    log_step('Erro', false, $e->getMessage());
}

// 10) Relatório final 1
$report = "# Relatório Final 1 - Fluxo Itens (Automação)\n\n";
foreach ($log as $entry) {
    $report .= "- [" . $entry['timestamp'] . "] " . $entry['title'] . ": **" . $entry['status'] . "**";
    if (!empty($entry['details'])) {
        $report .= " — " . $entry['details'];
    }
    $report .= "\n";
}
$report .= "\nArquivos gerados:\n";
$report .= "- PDF: towr/output/itens.pdf\n";
$report .= "- CSV: towr/output/itens.csv\n";
$report .= "- Pesquisa HTML: arquivos pesquisa_*.html em towr/output\n";
$report .= "- Resposta Importar CSV: towr/output/importar_csv_response.html\n";

file_put_contents($OUT_DIR . DIRECTORY_SEPARATOR . 'relatorio_final_1.md', $report);

echo "Execução concluída. Verifique o diretório: " . $OUT_DIR . "\n";
