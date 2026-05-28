<?php
require_once 'includes/header.php';
require_once 'config/db.php';

// Verificar se o usuário está logado
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: login.php");
    exit;
}

// Obter estatísticas do sistema
try {
    // Contar itens totais
    $stmt_itens = $pdo->prepare("SELECT COUNT(*) as total FROM itens WHERE estado != 'Excluido'");
    $stmt_itens->execute();
    $total_itens = $stmt_itens->fetchColumn();
    
    // Contar locais
    $stmt_locais = $pdo->prepare("SELECT COUNT(*) as total FROM locais");
    $stmt_locais->execute();
    $total_locais = $stmt_locais->fetchColumn();
    
    // Contar usuários
    $user_count_query = "SELECT COUNT(u.id) as total FROM usuarios u";
    $user_count_filter = " WHERE u.nome != 'Lixeira'";

    // Adiciona filtro para não contar usuários 'Dev' para não-Devs
    if (isset($_SESSION['permissao']) && $_SESSION['permissao'] != 'Dev') {
        $user_count_query .= " JOIN perfis p ON u.permissao_id = p.id";
        $user_count_filter .= " AND p.nome != 'Dev'";
    }

    $stmt_usuarios = $pdo->prepare($user_count_query . $user_count_filter);
    $stmt_usuarios->execute();
    $total_usuarios = $stmt_usuarios->fetchColumn();
    
    // Contar movimentações
    $stmt_movimentacoes = $pdo->prepare("SELECT COUNT(*) as total FROM movimentacoes");
    $stmt_movimentacoes->execute();
    $total_movimentacoes = $stmt_movimentacoes->fetchColumn();
    
    // Contar notificações pendentes (itens com status Pendente)
    // Contar notificações pendentes (itens com status Pendente)
    $notif_count = 0;
    if ($_SESSION["permissao"] != 'Administrador') {
        // Para usuários não-administradores, contar itens pendentes atribuídos a eles
        // Sincronizado com notificacoes_usuario.php
        $stmt_notif = $pdo->prepare("SELECT COUNT(DISTINCT i.id) FROM itens i JOIN notificacoes_movimentacao nm ON i.id = nm.item_id WHERE i.responsavel_id = ? AND nm.usuario_notificado_id = ? AND i.status_confirmacao = 'Pendente' AND i.estado != 'Excluido'");
        $stmt_notif->execute([$_SESSION['id'], $_SESSION['id']]);
        $notif_count = $stmt_notif->fetchColumn();
    } else {
        // Para administradores, contar todos os itens com status Pendente no sistema
        // Sincronizado com notificacoes_admin.php (considera null/vazio como pendente e conta registros de notificação)
        $stmt_notif = $pdo->prepare("SELECT COUNT(*) FROM itens i JOIN notificacoes_movimentacao nm ON i.id = nm.item_id WHERE (i.status_confirmacao = 'Pendente' OR i.status_confirmacao IS NULL OR i.status_confirmacao = '') AND i.estado != 'Excluido'");
        $stmt_notif->execute();
        $notif_count = $stmt_notif->fetchColumn();
    }
    
    // Contar itens por estado
    $stmt_estados = $pdo->prepare("SELECT estado, COUNT(*) as total FROM itens WHERE estado != 'Excluido' GROUP BY estado");
    $stmt_estados->execute();
    $itens_por_estado = $stmt_estados->fetchAll(PDO::FETCH_ASSOC);
    
    // Contar itens por status de confirmação
    $stmt_status = $pdo->prepare("SELECT status_confirmacao, COUNT(*) as total FROM itens WHERE estado != 'Excluido' GROUP BY status_confirmacao");
    $stmt_status->execute();
    $itens_por_status = $stmt_status->fetchAll(PDO::FETCH_ASSOC);
    
    // Contar itens por local (top 5)
    $stmt_top_locais = $pdo->prepare("SELECT l.nome, COUNT(i.id) as total FROM locais l JOIN itens i ON l.id = i.local_id WHERE i.estado != 'Excluido' GROUP BY l.id, l.nome ORDER BY total DESC LIMIT 5");
    $stmt_top_locais->execute();
    $top_locais = $stmt_top_locais->fetchAll(PDO::FETCH_ASSOC);
    
    // Contar itens por usuário (top 5)
    $stmt_top_usuarios = $pdo->prepare("SELECT u.nome, COUNT(i.id) as total FROM usuarios u JOIN itens i ON u.id = i.responsavel_id WHERE i.estado != 'Excluido' GROUP BY u.id, u.nome ORDER BY total DESC LIMIT 5");
    $stmt_top_usuarios->execute();
    $top_usuarios = $stmt_top_usuarios->fetchAll(PDO::FETCH_ASSOC);

    
} catch (Exception $e) {
    echo "<div class='alert alert-danger'>Erro ao carregar estatísticas: " . $e->getMessage() . "</div>";
    exit;
}
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h2>Dashboard do Sistema de Inventário</h2>
    <a href="relatorios_avancados.php" class="btn btn-primary"><i class="fas fa-chart-line"></i> Relatórios Avançados</a>
</div>

<div class="dashboard-stats">
    <div class="stat-card">
        <div class="stat-icon bg-primary">
            <i class="fas fa-boxes"></i>
        </div>
        <div class="stat-content">
            <h3><?php echo $total_itens; ?></h3>
            <p>Itens Totais</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon bg-success">
            <i class="fas fa-map-marker-alt"></i>
        </div>
        <div class="stat-content">
            <h3><?php echo $total_locais; ?></h3>
            <p>Locais</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon bg-info">
            <i class="fas fa-users"></i>
        </div>
        <div class="stat-content">
            <h3><?php echo $total_usuarios; ?></h3>
            <p>Usuários</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon bg-warning">
            <i class="fas fa-exchange-alt"></i>
        </div>
        <div class="stat-content">
            <h3><?php echo $total_movimentacoes; ?></h3>
            <p>Movimentações</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon bg-danger">
            <i class="fas fa-bell"></i>
        </div>
        <div class="stat-content">
            <h3><?php echo $notif_count; ?></h3>
            <p>Notificações Pendentes</p>
        </div>
    </div>
</div>

<div class="dashboard-content">
    <div class="dashboard-section" style="position: relative;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
            <h3 id="pieChartTitle"><i class="fas fa-chart-pie"></i> Itens por Estado</h3>
            <div>
                <button onclick="prevPieChart()" class="btn btn-sm" style="margin-right: 5px;"><i class="fas fa-chevron-left"></i></button>
                <button onclick="nextPieChart()" class="btn btn-sm"><i class="fas fa-chevron-right"></i></button>
            </div>
        </div>
        <div class="chart-container">
            <canvas id="pieCarouselChart"></canvas>
        </div>
    </div>
    
    <div class="dashboard-section" style="position: relative;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
            <h3 id="chartTitle"><i class="fas fa-map-marked-alt"></i> Top 5 Locais com Mais Itens</h3>
            <div>
                <button onclick="prevChart()" class="btn btn-sm" style="margin-right: 5px;"><i class="fas fa-chevron-left"></i></button>
                <button onclick="nextChart()" class="btn btn-sm"><i class="fas fa-chevron-right"></i></button>
            </div>
        </div>
        <div class="chart-container">
            <canvas id="carouselChart"></canvas>
        </div>
    </div>
</div>

<div class="atalhos-container">
    <div class="atalho-item" onclick="window.location.href='itens.php'">
        <i class="fas fa-boxes fa-2x"></i>
        <h3>Itens</h3>
        <p>Gerenciar itens do inventário</p>
    </div>
    
    <?php if($_SESSION["permissao"] == 'Administrador'): ?>
    <div class="atalho-item" onclick="window.location.href='itens_excluidos.php'">
        <i class="fas fa-trash-alt fa-2x"></i>
        <h3>Lixeira</h3>
        <p>Itens excluídos</p>
    </div>
    <?php endif; ?>
    
    <div class="atalho-item" onclick="window.location.href='locais.php'">
        <i class="fas fa-map-marker-alt fa-2x"></i>
        <h3>Locais</h3>
        <p>Gerenciar locais de armazenamento</p>
    </div>
    
    <div class="atalho-item" onclick="window.location.href='movimentacoes.php'">
        <i class="fas fa-exchange-alt fa-2x"></i>
        <h3>Movimentações</h3>
        <p>Histórico de movimentações</p>
    </div>
    
    <?php if($_SESSION["permissao"] == 'Administrador'): ?>
    <div class="atalho-item" onclick="window.location.href='usuarios.php'">
        <i class="fas fa-users fa-2x"></i>
        <h3>Usuários</h3>
        <p>Gerenciar usuários do sistema</p>
    </div>
    <?php endif; ?>
    
    <div class="atalho-item" onclick="window.location.href='notificacoes_usuario.php'">
        <i class="fas fa-bell fa-2x"></i>
        <h3>Minhas Notificações</h3>
        <p>Ver notificações pendentes</p>
    </div>
    
    <?php if($_SESSION["permissao"] == 'Administrador'): ?>
    <div class="atalho-item" onclick="window.location.href='notificacoes_admin.php'">
        <i class="fas fa-tasks fa-2x"></i>
        <h3>Gerenciar Notificações</h3>
        <p>Administrar todas as notificações</p>
    </div>
    <?php endif; ?>
    
    <?php if($_SESSION["permissao"] == 'Administrador' || $_SESSION["permissao"] == 'Gestor'): ?>
    <div class="atalho-item" onclick="window.location.href='item_add.php'">
        <i class="fas fa-plus-circle fa-2x"></i>
        <h3>Adicionar Item</h3>
        <p>Cadastrar novo item</p>
    </div>
    <?php endif; ?>
    
    <?php if($_SESSION["permissao"] == 'Administrador'): ?>
    <div class="atalho-item" onclick="window.location.href='movimentacao_add.php'">
        <i class="fas fa-arrow-right fa-2x"></i>
        <h3>Movimentar Itens</h3>
        <p>Registrar nova movimentação</p>
    </div>
    <?php endif; ?>
    
    <div class="atalho-item" onclick="window.location.href='usuario_perfil.php'">
        <i class="fas fa-user fa-2x"></i>
        <h3>Meu Perfil</h3>
        <p>Editar perfil e senha</p>
    </div>
    
    <?php if($_SESSION["permissao"] == 'Administrador'): ?>
    <div class="atalho-item" onclick="window.location.href='configuracoes_pdf.php'">
        <i class="fas fa-file-pdf fa-2x"></i>
        <h3>Configurações PDF</h3>
        <p>Configurar relatórios</p>
    </div>
    <?php endif; ?>
    
    <div class="atalho-item" onclick="window.location.href='docs.php'">
        <i class="fas fa-question-circle fa-2x"></i>
        <h3>Ajuda</h3>
        <p>Manual do usuário</p>
    </div>


</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Dados dos gráficos de pizza
    const pieChartsData = [
        {
            title: '<i class="fas fa-chart-pie"></i> Itens por Estado',
            labels: [<?php foreach($itens_por_estado as $estado) { echo "'" . htmlspecialchars($estado['estado']) . "',"; } ?>],
            data: [<?php foreach($itens_por_estado as $estado) { echo $estado['total'] . ","; } ?>],
            backgroundColor: ['#007bff', '#28a745', '#ffc107', '#dc3545', '#17a2b8']
        },
        {
            title: '<i class="fas fa-check-circle"></i> Itens por Status de Confirmação',
            labels: [<?php foreach($itens_por_status as $status) { $label = empty($status['status_confirmacao']) ? 'Sem Status' : $status['status_confirmacao']; echo "'" . htmlspecialchars($label) . "',"; } ?>],
            data: [<?php foreach($itens_por_status as $status) { echo $status['total'] . ","; } ?>],
            backgroundColor: ['#28a745', '#ffc107', '#dc3545', '#6c757d']
        }
    ];
    
    let currentPieIndex = 0;
    const pieCtx = document.getElementById('pieCarouselChart').getContext('2d');
    let pieCarouselChart = new Chart(pieCtx, {
        type: 'pie',
        data: {
            labels: pieChartsData[0].labels,
            datasets: [{
                data: pieChartsData[0].data,
                backgroundColor: pieChartsData[0].backgroundColor,
                borderWidth: 1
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
                            const percentage = ((value / total) * 100).toFixed(2);
                            return `${context.label}: ${value} (${percentage}%)`;
                        }
                    }
                }
            }
        }
    });
    
    window.nextPieChart = function() {
        currentPieIndex = (currentPieIndex + 1) % pieChartsData.length;
        updatePieChart();
    };
    
    window.prevPieChart = function() {
        currentPieIndex = (currentPieIndex - 1 + pieChartsData.length) % pieChartsData.length;
        updatePieChart();
    };
    
    function updatePieChart() {
        const chartData = pieChartsData[currentPieIndex];
        document.getElementById('pieChartTitle').innerHTML = chartData.title;
        pieCarouselChart.data.labels = chartData.labels;
        pieCarouselChart.data.datasets[0].data = chartData.data;
        pieCarouselChart.data.datasets[0].backgroundColor = chartData.backgroundColor;
        pieCarouselChart.update();
    }
    
    setInterval(nextPieChart, 5000);
    
    // Dados dos gráficos
    const chartsData = [
        {
            title: '<i class="fas fa-map-marked-alt"></i> Top 5 Locais com Mais Itens',
            labels: [<?php foreach($top_locais as $local) { echo "'" . htmlspecialchars($local['nome']) . "',"; } ?>],
            data: [<?php foreach($top_locais as $local) { echo $local['total'] . ","; } ?>],
            backgroundColor: '#007bff',
            borderColor: '#0056b3'
        },
        {
            title: '<i class="fas fa-users"></i> Top 5 Usuários com Mais Itens',
            labels: [<?php foreach($top_usuarios as $usuario) { echo "'" . htmlspecialchars($usuario['nome']) . "',"; } ?>],
            data: [<?php foreach($top_usuarios as $usuario) { echo $usuario['total'] . ","; } ?>],
            backgroundColor: '#28a745',
            borderColor: '#1e7e34'
        }
    ];
    
    let currentChartIndex = 0;
    const carouselCtx = document.getElementById('carouselChart').getContext('2d');
    let carouselChart = new Chart(carouselCtx, {
        type: 'bar',
        data: {
            labels: chartsData[0].labels,
            datasets: [{
                label: 'Número de Itens',
                data: chartsData[0].data,
                backgroundColor: chartsData[0].backgroundColor,
                borderColor: chartsData[0].borderColor,
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { stepSize: 1 }
                }
            },
            plugins: {
                legend: { display: false }
            }
        }
    });
    
    window.nextChart = function() {
        currentChartIndex = (currentChartIndex + 1) % chartsData.length;
        updateChart();
    };
    
    window.prevChart = function() {
        currentChartIndex = (currentChartIndex - 1 + chartsData.length) % chartsData.length;
        updateChart();
    };
    
    function updateChart() {
        const chartData = chartsData[currentChartIndex];
        document.getElementById('chartTitle').innerHTML = chartData.title;
        carouselChart.data.labels = chartData.labels;
        carouselChart.data.datasets[0].data = chartData.data;
        carouselChart.data.datasets[0].backgroundColor = chartData.backgroundColor;
        carouselChart.data.datasets[0].borderColor = chartData.borderColor;
        carouselChart.update();
    }
    
    setInterval(nextChart, 7000);
});
</script>

<?php
require_once 'includes/footer.php';
?>