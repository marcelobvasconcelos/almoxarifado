<?php
require_once 'includes/header.php';

// Define qual plano de teste está sendo visualizado
$plano = $_GET['plano'] ?? 'geral'; // 'geral' ou 'almoxarifado'

if ($plano === 'almoxarifado') {
    $results_file = 'docs/resultados_testes_almoxarifado.csv';
    $page_title = "Resultados dos Testes - Módulo Almoxarifado";
} else {
    $results_file = 'docs/resultados_testes.csv';
    $page_title = "Resultados dos Testes - Plano Geral";
}

// Função para carregar os resultados do arquivo CSV
function load_test_results($file_path) {
    if (!file_exists($file_path)) {
        return [];
    }
    $results = [];
    if (($handle = fopen($file_path, "r")) !== FALSE) {
        $header = fgetcsv($handle); // Captura o cabeçalho
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (count($data) == count($header)) {
                 $results[] = array_combine($header, $data);
            }
        }
        fclose($handle);
    }
    return $results;
}

$test_results = load_test_results($results_file);

$stats = [
    'total' => count($test_results),
    'passou' => 0,
    'falhou' => 0,
    'nao_testado' => 0
];

foreach ($test_results as $result) {
    if (isset($result['Resultado'])) {
        if ($result['Resultado'] === 'Passou') {
            $stats['passou']++;
        } elseif ($result['Resultado'] === 'Falhou') {
            $stats['falhou']++;
        } else {
            $stats['nao_testado']++;
        }
    }
}

?>

<div class="container mt-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2><?php echo $page_title; ?></h2>
        <a href="<?php echo htmlspecialchars($results_file); ?>" class="btn btn-secondary" download>Baixar CSV Original</a>
    </div>

    <!-- Menu de Navegação entre Planos -->
    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link <?php echo ($plano === 'geral') ? 'active' : ''; ?>" href="?plano=geral">Plano Geral</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo ($plano === 'almoxarifado') ? 'active' : ''; ?>" href="?plano=almoxarifado">Almoxarifado</a>
        </li>
    </ul>

    <?php if (empty($test_results)): ?>
        <div class="alert alert-info">
            Nenhum resultado de teste encontrado para este plano. Execute os testes primeiro na página <a href="realizar_testes.php?plano=<?php echo $plano; ?>">Execução de Testes</a>.
        </div>
    <?php else: ?>
        <!-- Estatísticas Rápidas -->
        <div class="row mb-4">
            <div class="col-md-3"><div class="card text-white bg-primary"><div class="card-body"><h4>Total: <?php echo $stats['total']; ?></h4></div></div></div>
            <div class="col-md-3"><div class="card text-white bg-success"><div class="card-body"><h4>Passou: <?php echo $stats['passou']; ?></h4></div></div></div>
            <div class="col-md-3"><div class="card text-white bg-danger"><div class="card-body"><h4>Falhou: <?php echo $stats['falhou']; ?></h4></div></div></div>
            <div class="col-md-3"><div class="card text-white bg-secondary"><div class="card-body"><h4>Não Testado: <?php echo $stats['nao_testado']; ?></h4></div></div></div>
        </div>

        <!-- Tabela de Resultados -->
        <div class="table-responsive">
            <table class="table table-bordered table-hover">
                <thead class="thead-light">
                    <tr>
                        <th>ID do Teste</th>
                        <th>Resultado</th>
                        <th>Observações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($test_results as $result): ?>
                        <?php
                            $row_class = '';
                            $badge_class = 'badge-secondary';
                            $resultado_texto = 'Não Testado';

                            if (isset($result['Resultado'])) {
                                $resultado_texto = htmlspecialchars($result['Resultado']);
                                if ($result['Resultado'] === 'Passou') {
                                    $row_class = 'table-success';
                                    $badge_class = 'badge-success';
                                } elseif ($result['Resultado'] === 'Falhou') {
                                    $row_class = 'table-danger';
                                    $badge_class = 'badge-danger';
                                }
                            }
                        ?>
                        <tr class="<?php echo $row_class; ?>">
                            <td><strong><?php echo htmlspecialchars($result['ID do Teste'] ?? ''); ?></strong></td>
                            <td><span class="badge <?php echo $badge_class; ?>" style="font-size: 1em;"><?php echo $resultado_texto; ?></span></td>
                            <td><?php echo nl2br(htmlspecialchars($result['Observações'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>
