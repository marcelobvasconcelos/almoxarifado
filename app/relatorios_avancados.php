<?php
require_once 'includes/header.php';
require_once 'config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: login.php");
    exit;
}

try {
    // 1. Evolução de cadastros (últimos 6 meses)
    $stmt_evolucao = $pdo->prepare("SELECT DATE_FORMAT(data_cadastro, '%Y-%m') as mes, COUNT(*) as total FROM itens WHERE data_cadastro >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY mes ORDER BY mes");
    $stmt_evolucao->execute();
    $evolucao_cadastros = $stmt_evolucao->fetchAll(PDO::FETCH_ASSOC);
    
    // 2. Movimentações recentes (últimos 30 dias)
    $stmt_mov_recentes = $pdo->prepare("SELECT l.nome, COUNT(m.id) as total FROM locais l JOIN movimentacoes m ON l.id = m.local_destino_id WHERE m.data_movimentacao >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY l.id, l.nome ORDER BY total DESC LIMIT 5");
    $stmt_mov_recentes->execute();
    $mov_recentes = $stmt_mov_recentes->fetchAll(PDO::FETCH_ASSOC);
    
    // 3. Taxa de utilização
    $stmt_utilizacao = $pdo->prepare("SELECT estado, COUNT(*) as total FROM itens WHERE estado != 'Excluido' GROUP BY estado");
    $stmt_utilizacao->execute();
    $utilizacao = $stmt_utilizacao->fetchAll(PDO::FETCH_ASSOC);
    $total_itens = array_sum(array_column($utilizacao, 'total'));
    $em_uso = 0;
    foreach($utilizacao as $u) {
        if($u['estado'] == 'Em uso') $em_uso = $u['total'];
    }
    $taxa_utilizacao = $total_itens > 0 ? round(($em_uso / $total_itens) * 100, 1) : 0;
    
    // 4. Itens por local e estado (top 5 locais)
    $stmt_local_estado = $pdo->prepare("SELECT l.nome as local, i.estado, COUNT(*) as total FROM itens i JOIN locais l ON i.local_id = l.id WHERE i.estado != 'Excluido' GROUP BY l.id, l.nome, i.estado ORDER BY l.nome");
    $stmt_local_estado->execute();
    $local_estado_raw = $stmt_local_estado->fetchAll(PDO::FETCH_ASSOC);
    
    // Organizar dados para gráfico empilhado
    $locais_unicos = [];
    $estados_unicos = ['Em uso', 'Ocioso', 'Recuperável', 'Inservível'];
    $local_estado_data = [];
    
    foreach($local_estado_raw as $row) {
        if(!in_array($row['local'], $locais_unicos)) {
            $locais_unicos[] = $row['local'];
        }
        $local_estado_data[$row['local']][$row['estado']] = $row['total'];
    }
    $locais_unicos = array_slice($locais_unicos, 0, 5);
    
    // 5. Histórico de movimentações (últimos 6 meses)
    $stmt_hist_mov = $pdo->prepare("SELECT DATE_FORMAT(data_movimentacao, '%Y-%m') as mes, COUNT(*) as total FROM movimentacoes WHERE data_movimentacao >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY mes ORDER BY mes");
    $stmt_hist_mov->execute();
    $hist_movimentacoes = $stmt_hist_mov->fetchAll(PDO::FETCH_ASSOC);
    
    // 6. Taxa de confirmação (Donut)
    $stmt_confirmacao = $pdo->prepare("SELECT status_confirmacao, COUNT(*) as total FROM itens WHERE estado != 'Excluido' GROUP BY status_confirmacao");
    $stmt_confirmacao->execute();
    $taxa_confirmacao = $stmt_confirmacao->fetchAll(PDO::FETCH_ASSOC);
    
    // 7. Itens sem movimentação (Top 10)
    $stmt_sem_mov = $pdo->prepare("SELECT i.nome, i.patrimonio_novo, DATEDIFF(NOW(), COALESCE(MAX(m.data_movimentacao), i.data_cadastro)) as dias_parado FROM itens i LEFT JOIN movimentacoes m ON i.id = m.item_id WHERE i.estado != 'Excluido' GROUP BY i.id ORDER BY dias_parado DESC LIMIT 10");
    $stmt_sem_mov->execute();
    $itens_sem_mov = $stmt_sem_mov->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    echo "<div class='alert alert-danger'>Erro ao carregar dados: " . $e->getMessage() . "</div>";
    exit;
}
?>

<h2><i class="fas fa-chart-line"></i> Relatórios Avançados</h2>
<p>Análises detalhadas e indicadores de desempenho do sistema de inventário.</p>

<div class="dashboard-content" style="grid-template-columns: 1fr;">
    
    <!-- Taxa de Utilização (Gauge) -->
    <div class="dashboard-section">
        <h3><i class="fas fa-tachometer-alt"></i> Taxa de Utilização do Patrimônio</h3>
        <div class="chart-container" style="height: 250px;">
            <canvas id="gaugeChart"></canvas>
        </div>
        <p style="text-align: center; margin-top: 10px; color: #666;">
            <strong><?php echo $taxa_utilizacao; ?>%</strong> dos itens estão em uso ativo
        </p>
    </div>
    
    <!-- Evolução de Cadastros -->
    <div class="dashboard-section">
        <h3><i class="fas fa-chart-line"></i> Evolução de Cadastros (Últimos 6 Meses)</h3>
        <div class="chart-container">
            <canvas id="evolucaoChart"></canvas>
        </div>
    </div>
    
    <!-- Movimentações Recentes -->
    <div class="dashboard-section">
        <h3><i class="fas fa-exchange-alt"></i> Locais com Mais Movimentações (Últimos 30 Dias)</h3>
        <div class="chart-container">
            <canvas id="movRecentesChart"></canvas>
        </div>
    </div>
    
    <!-- Histórico de Movimentações -->
    <div class="dashboard-section">
        <h3><i class="fas fa-history"></i> Histórico de Movimentações (Últimos 6 Meses)</h3>
        <div class="chart-container">
            <canvas id="histMovChart"></canvas>
        </div>
    </div>
    
    <!-- Itens por Local e Estado -->
    <div class="dashboard-section">
        <h3><i class="fas fa-layer-group"></i> Distribuição de Estados por Local (Top 5)</h3>
        <div class="chart-container">
            <canvas id="localEstadoChart"></canvas>
        </div>
    </div>
    
    <!-- Taxa de Confirmação (Donut) -->
    <div class="dashboard-section">
        <h3><i class="fas fa-check-double"></i> Taxa de Confirmação de Itens</h3>
        <div class="chart-container">
            <canvas id="taxaConfirmacaoChart"></canvas>
        </div>
    </div>
    
    <!-- Itens Sem Movimentação -->
    <div class="dashboard-section">
        <h3><i class="fas fa-pause-circle"></i> Top 10 Itens Sem Movimentação</h3>
        <div class="chart-container">
            <canvas id="itensSemMovChart"></canvas>
        </div>
    </div>
    
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    
    // 1. Gauge - Taxa de Utilização
    const gaugeCtx = document.getElementById('gaugeChart').getContext('2d');
    const taxaUtilizacao = <?php echo $taxa_utilizacao; ?>;
    new Chart(gaugeCtx, {
        type: 'doughnut',
        data: {
            datasets: [{
                data: [taxaUtilizacao, 100 - taxaUtilizacao],
                backgroundColor: ['#28a745', '#e9ecef'],
                borderWidth: 0
            }]
        },
        options: {
            circumference: 180,
            rotation: 270,
            cutout: '75%',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { enabled: false }
            }
        }
    });
    
    // 2. Evolução de Cadastros
    const evolucaoCtx = document.getElementById('evolucaoChart').getContext('2d');
    new Chart(evolucaoCtx, {
        type: 'line',
        data: {
            labels: [<?php foreach($evolucao_cadastros as $e) { echo "'" . $e['mes'] . "',"; } ?>],
            datasets: [{
                label: 'Itens Cadastrados',
                data: [<?php foreach($evolucao_cadastros as $e) { echo $e['total'] . ","; } ?>],
                borderColor: '#007bff',
                backgroundColor: 'rgba(0, 123, 255, 0.1)',
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
    
    // 3. Movimentações Recentes
    const movRecentesCtx = document.getElementById('movRecentesChart').getContext('2d');
    new Chart(movRecentesCtx, {
        type: 'bar',
        data: {
            labels: [<?php foreach($mov_recentes as $m) { echo "'" . htmlspecialchars($m['nome']) . "',"; } ?>],
            datasets: [{
                label: 'Movimentações',
                data: [<?php foreach($mov_recentes as $m) { echo $m['total'] . ","; } ?>],
                backgroundColor: '#ffc107',
                borderColor: '#e0a800',
                borderWidth: 1
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            plugins: { legend: { display: false } },
            scales: { x: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
    
    // 4. Histórico de Movimentações
    const histMovCtx = document.getElementById('histMovChart').getContext('2d');
    new Chart(histMovCtx, {
        type: 'line',
        data: {
            labels: [<?php foreach($hist_movimentacoes as $h) { echo "'" . $h['mes'] . "',"; } ?>],
            datasets: [{
                label: 'Movimentações',
                data: [<?php foreach($hist_movimentacoes as $h) { echo $h['total'] . ","; } ?>],
                borderColor: '#17a2b8',
                backgroundColor: 'rgba(23, 162, 184, 0.1)',
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
    
    // 5. Itens por Local e Estado (Empilhado)
    const localEstadoCtx = document.getElementById('localEstadoChart').getContext('2d');
    new Chart(localEstadoCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($locais_unicos); ?>,
            datasets: [
                {
                    label: 'Em uso',
                    data: [<?php foreach($locais_unicos as $l) { echo isset($local_estado_data[$l]['Em uso']) ? $local_estado_data[$l]['Em uso'] : 0; echo ","; } ?>],
                    backgroundColor: '#28a745'
                },
                {
                    label: 'Ocioso',
                    data: [<?php foreach($locais_unicos as $l) { echo isset($local_estado_data[$l]['Ocioso']) ? $local_estado_data[$l]['Ocioso'] : 0; echo ","; } ?>],
                    backgroundColor: '#ffc107'
                },
                {
                    label: 'Recuperável',
                    data: [<?php foreach($locais_unicos as $l) { echo isset($local_estado_data[$l]['Recuperável']) ? $local_estado_data[$l]['Recuperável'] : 0; echo ","; } ?>],
                    backgroundColor: '#17a2b8'
                },
                {
                    label: 'Inservível',
                    data: [<?php foreach($locais_unicos as $l) { echo isset($local_estado_data[$l]['Inservível']) ? $local_estado_data[$l]['Inservível'] : 0; echo ","; } ?>],
                    backgroundColor: '#dc3545'
                }
            ]
        },
        options: {
            responsive: true,
            scales: {
                x: { stacked: true },
                y: { stacked: true, beginAtZero: true, ticks: { stepSize: 1 } }
            },
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
    
    // 6. Taxa de Confirmação (Donut)
    const taxaConfirmacaoCtx = document.getElementById('taxaConfirmacaoChart').getContext('2d');
    new Chart(taxaConfirmacaoCtx, {
        type: 'doughnut',
        data: {
            labels: [<?php foreach($taxa_confirmacao as $t) { $label = empty($t['status_confirmacao']) ? 'Sem Status' : $t['status_confirmacao']; echo "'" . htmlspecialchars($label) . "',"; } ?>],
            datasets: [{
                data: [<?php foreach($taxa_confirmacao as $t) { echo $t['total'] . ","; } ?>],
                backgroundColor: ['#28a745', '#ffc107', '#dc3545', '#6c757d'],
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { position: 'bottom' },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            const total = context.dataset.data.reduce((a, b) => a + b, 0);
                            const value = context.raw;
                            const percentage = ((value / total) * 100).toFixed(1);
                            return `${context.label}: ${value} (${percentage}%)`;
                        }
                    }
                }
            }
        }
    });
    
    // 7. Itens Sem Movimentação
    const itensSemMovCtx = document.getElementById('itensSemMovChart').getContext('2d');
    new Chart(itensSemMovCtx, {
        type: 'bar',
        data: {
            labels: [<?php foreach($itens_sem_mov as $i) { echo "'" . htmlspecialchars(substr($i['nome'], 0, 20)) . "...',"; } ?>],
            datasets: [{
                label: 'Dias sem movimentação',
                data: [<?php foreach($itens_sem_mov as $i) { echo $i['dias_parado'] . ","; } ?>],
                backgroundColor: '#dc3545',
                borderColor: '#c82333',
                borderWidth: 1
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            plugins: { 
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        title: function(context) {
                            const index = context[0].dataIndex;
                            return <?php echo json_encode(array_column($itens_sem_mov, 'nome')); ?>[index];
                        },
                        afterTitle: function(context) {
                            const index = context[0].dataIndex;
                            return 'Patrimônio: ' + <?php echo json_encode(array_column($itens_sem_mov, 'patrimonio_novo')); ?>[index];
                        }
                    }
                }
            },
            scales: { x: { beginAtZero: true, title: { display: true, text: 'Dias' } } }
        }
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>
