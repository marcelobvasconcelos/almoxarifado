<?php
require_once 'includes/header.php';

// Apenas administradores podem acessar esta página
if (!isset($_SESSION["permissao"]) || $_SESSION["permissao"] != 'Administrador') {
    echo "<div class='alert alert-danger'>Acesso negado. Apenas administradores podem executar testes.</div>";
    require_once 'includes/footer.php';
    exit;
}

$markdown_file = 'docs/PLANO_DE_TESTES_ALMOXARIFADO.md';
$results_file = 'docs/resultados_testes_almoxarifado.csv';

// Função para analisar o arquivo Markdown e extrair os casos de teste
function parse_test_plan($file_path) {
    if (!file_exists($file_path)) {
        return [];
    }
    $lines = file($file_path, FILE_IGNORE_NEW_LINES);
    $test_plan = [];
    $current_section = '';
    $is_in_table = false;

    foreach ($lines as $line) {
        // Detecta um novo título de seção
        if (preg_match('/^## (.*)/u', $line, $matches)) {
            $current_section = trim($matches[1]);
            $test_plan[$current_section] = [];
            $is_in_table = false;
        }
        // Ignora a linha de cabeçalho da tabela e a linha de separação
        elseif (preg_match('/^\| ID do Teste/', $line)) {
            $is_in_table = true;
        }
        elseif (preg_match('/^\| :---/', $line)) {
            continue;
        }
        // Processa uma linha de teste da tabela
        elseif ($is_in_table && strpos($line, '|') === 0) {
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) >= 7) {
                $test_id = preg_replace('/[*]/', '', $parts[1]);
                if (empty($test_id)) continue;

                $test_plan[$current_section][] = [
                    'id' => $test_id,
                    'feature' => $parts[2],
                    'scenario' => $parts[3],
                    'steps' => $parts[4],
                    'expected' => $parts[5],
                ];
            }
        } else {
            // Se a linha não for parte da tabela, desativa o modo de tabela
            if (trim($line) === '---') {
                $is_in_table = false;
            }
        }
    }
    return $test_plan;
}

// Função para carregar os resultados existentes
function load_test_results($file_path) {
    if (!file_exists($file_path)) {
        return [];
    }
    $results = [];
    if (($handle = fopen($file_path, "r")) !== FALSE) {
        fgetcsv($handle); // Ignora o cabeçalho
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (count($data) >= 3) {
                $results[$data[0]] = [
                    'result' => $data[1],
                    'notes' => $data[2]
                ];
            }
        }
        fclose($handle);
    }
    return $results;
}

// Lógica para salvar os resultados do teste
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_results'])) {
    $results_to_save = [];
    $existing_results = load_test_results($results_file);

    $submitted_results = $_POST['resultado'] ?? [];
    $submitted_notes = $_POST['observacoes'] ?? [];

    // Combina resultados existentes com os novos
    foreach ($submitted_results as $test_id => $result) {
        $notes = $submitted_notes[$test_id] ?? '';
        $existing_results[$test_id] = ['result' => $result, 'notes' => $notes];
    }

    // Salva tudo de volta no arquivo CSV
    if (($handle = fopen($results_file, 'w')) !== FALSE) {
        fputcsv($handle, ['ID do Teste', 'Resultado', 'Observações']);
        foreach ($existing_results as $id => $data) {
            fputcsv($handle, [$id, $data['result'], $data['notes']]);
        }
        fclose($handle);
        echo "<div class='alert alert-success'>Resultados dos testes salvos com sucesso!</div>";
    } else {
        echo "<div class='alert alert-danger'>Erro ao abrir o arquivo para salvar os resultados.</div>";
    }
}

$test_plan = parse_test_plan($markdown_file);
$test_results = load_test_results($results_file);

?>

<div class="container mt-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1>Execução dos Testes - Módulo Almoxarifado</h1>
        <a href="docs/resultados_testes_almoxarifado.csv" class="btn btn-secondary" download>Baixar Resultados (CSV)</a>
    </div>
    <p>Siga os passos de cada caso de teste, marque o resultado e adicione observações quando necessário.</p>

    <?php if (empty($test_plan)): ?>
        <div class="alert alert-warning">
            Plano de testes não encontrado ou vazio. Verifique se o arquivo <strong><?php echo $markdown_file; ?></strong> existe e está formatado corretamente.
        </div>
    <?php else: ?>
        <form action="realizar_testes_almoxarifado.php" method="POST">
            <?php foreach ($test_plan as $section => $tests): ?>
                <?php if (empty($tests)) continue; ?>
                <h2 class="mt-5 mb-3"><?php echo htmlspecialchars($section); ?></h2>
                <?php foreach ($tests as $test): ?>
                    <?php
                        $test_id = htmlspecialchars($test['id']);
                        $current_result = $test_results[$test_id]['result'] ?? '';
                        $current_notes = $test_results[$test_id]['notes'] ?? '';
                        
                        $card_border_class = '';
                        if ($current_result === 'Passou') {
                            $card_border_class = 'border-success';
                        } elseif ($current_result === 'Falhou') {
                            $card_border_class = 'border-danger';
                        }
                    ?>
                    <div class="card mb-3 <?php echo $card_border_class; ?>" id="test-<?php echo $test_id; ?>">
                        <div class="card-header">
                            <strong>ID: <?php echo $test_id; ?></strong> | Funcionalidade: <?php echo htmlspecialchars($test['feature']); ?>
                        </div>
                        <div class="card-body">
                            <p><strong>Cenário:</strong> <?php echo htmlspecialchars($test['scenario']); ?></p>
                            <p><strong>Passos para Execução:</strong><br><?php echo nl2br(htmlspecialchars($test['steps'])); ?></p>
                            <p><strong>Resultado Esperado:</strong><br><?php echo nl2br(htmlspecialchars($test['expected'])); ?></p>
                            <hr>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><strong>Resultado Obtido:</strong></label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="resultado[<?php echo $test_id; ?>]" id="pass-<?php echo $test_id; ?>" value="Passou" <?php echo ($current_result === 'Passou') ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="pass-<?php echo $test_id; ?>">Passou</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="resultado[<?php echo $test_id; ?>]" id="fail-<?php echo $test_id; ?>" value="Falhou" <?php echo ($current_result === 'Falhou') ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="fail-<?php echo $test_id; ?>">Falhou</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="resultado[<?php echo $test_id; ?>]" id="not-tested-<?php echo $test_id; ?>" value="Não Testado" <?php echo (empty($current_result) || $current_result === 'Não Testado') ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="not-tested-<?php echo $test_id; ?>">Não Testado</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <div class="form-group">
                                        <label for="notes-<?php echo $test_id; ?>"><strong>Observações:</strong></label>
                                        <textarea class="form-control" name="observacoes[<?php echo $test_id; ?>]" id="notes-<?php echo $test_id; ?>" rows="3"><?php echo htmlspecialchars($current_notes); ?></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <button type="submit" name="save_results" class="btn btn-primary btn-lg btn-block mt-4 mb-5">Salvar Resultados</button>
        </form>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>
