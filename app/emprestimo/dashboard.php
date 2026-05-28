<?php
require_once '../includes/header.php';
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

// Buscar estatísticas
$stats = [];

// Total de empréstimos
$stmt = $pdo->query("SELECT COUNT(*) as total FROM emprestimos");
$stats['total'] = $stmt->fetchColumn();

// Empréstimos pendentes
$stmt = $pdo->query("SELECT COUNT(*) as total FROM emprestimos WHERE status = 'Pendente'");
$stats['pendentes'] = $stmt->fetchColumn();

// Empréstimos em uso (Aprovado, Em Uso ou Aguardando Confirmacao e não devolvido)
$stmt = $pdo->query("SELECT COUNT(*) as total FROM emprestimos WHERE status IN ('Aprovado','Em Uso','Aguardando Confirmacao') AND data_devolucao_real IS NULL");
$stats['em_uso'] = $stmt->fetchColumn();

// Empréstimos atrasados (Aprovado/Em Uso/Aguardando Confirmacao, não devolvido e com data vencida)
$stmt = $pdo->query("SELECT COUNT(*) as total FROM emprestimos WHERE status IN ('Aprovado','Em Uso','Aguardando Confirmacao') AND data_devolucao_real IS NULL AND data_devolucao_prevista < CURDATE()");
$stats['atrasados'] = $stmt->fetchColumn();

// Itens disponíveis para empréstimo (sem solicitação pendente ou emprestado)
$stmt = $pdo->query("SELECT COUNT(*) as total FROM itens i 
                     WHERE i.disponivel_emprestimo = TRUE 
                     AND i.estado != 'Excluido'
                    AND NOT EXISTS(SELECT 1 FROM emprestimos e WHERE e.item_id = i.id AND e.status IN ('Pendente', 'Aprovado', 'Em Uso', 'Aguardando Confirmacao'))");
$stats['disponiveis'] = $stmt->fetchColumn();

// Empréstimos por status
$stmt = $pdo->query("SELECT status, COUNT(*) as total FROM emprestimos GROUP BY status");
$por_status = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Top 5 itens mais emprestados
$stmt = $pdo->query("SELECT i.nome, i.patrimonio_novo, COUNT(e.id) as total FROM emprestimos e JOIN itens i ON e.item_id = i.id GROUP BY e.item_id ORDER BY total DESC LIMIT 5");
$top_itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Top 5 usuários que mais solicitam
$stmt = $pdo->query("SELECT u.nome, COUNT(e.id) as total FROM emprestimos e JOIN usuarios u ON e.solicitante_id = u.id GROUP BY e.solicitante_id ORDER BY total DESC LIMIT 5");
$top_usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<h2><i class="fas fa-chart-line"></i> Dashboard de Empréstimos</h2>

<div class="emprestimo-menu mb-4">
    <a href="dashboard.php" class="btn btn-success active"><i class="fas fa-chart-line"></i> Dashboard</a>
    <a href="solicitar.php" class="btn btn-primary"><i class="fas fa-plus"></i> Nova Solicitação</a>
    <a href="minhas_solicitacoes.php" class="btn btn-secondary"><i class="fas fa-user"></i> Meus Itens</a>
    <a href="meus_emprestimos.php" class="btn btn-warning"><i class="fas fa-box"></i> Empréstimos Ativos</a>
    <?php if($_SESSION['permissao']=='Administrador' || $_SESSION['permissao']=='Dev'): ?>
        <a href="index.php" class="btn btn-secondary"><i class="fas fa-tasks"></i> Gerenciar Solicitações</a>
        <a href="relatorio_externos.php" class="btn btn-primary"><i class="fas fa-file-alt"></i> Relatórios</a>
        <a href="configuracoes_termos.php" class="btn btn-info"><i class="fas fa-cog"></i> Configurar Termos</a>
    <?php endif; ?>
</div>

<div class="dashboard-stats">
    <div class="stat-card">
        <div class="stat-icon bg-primary">
            <i class="fas fa-handshake"></i>
        </div>
        <div class="stat-content">
            <h3><?php echo $stats['total']; ?></h3>
            <p>Total de Empréstimos</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon bg-warning">
            <i class="fas fa-clock"></i>
        </div>
        <div class="stat-content">
            <h3><?php echo $stats['pendentes']; ?></h3>
            <p>Pendentes</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon bg-info">
            <i class="fas fa-box-open"></i>
        </div>
        <div class="stat-content">
            <h3><?php echo $stats['em_uso']; ?></h3>
            <p>Em Uso</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon bg-danger">
            <i class="fas fa-exclamation-triangle"></i>
        </div>
        <div class="stat-content">
            <h3><?php echo $stats['atrasados']; ?></h3>
            <p>Atrasados</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon bg-success">
            <i class="fas fa-check-circle"></i>
        </div>
        <div class="stat-content">
            <h3><?php echo $stats['disponiveis']; ?></h3>
            <p>Itens Disponíveis</p>
        </div>
    </div>
</div>

<div class="dashboard-content">
    <div class="dashboard-section">
        <h3><i class="fas fa-chart-pie"></i> Empréstimos por Status</h3>
        <div class="chart-container">
            <canvas id="statusChart"></canvas>
        </div>
    </div>
    
    <div class="dashboard-section">
        <h3><i class="fas fa-trophy"></i> Top 5 Itens Mais Emprestados</h3>
        <div class="chart-container">
            <canvas id="topItensChart"></canvas>
        </div>
    </div>
</div>

<div class="dashboard-content">
    <div class="dashboard-section">
        <h3><i class="fas fa-users"></i> Top 5 Usuários que Mais Solicitam</h3>
        <div class="chart-container">
            <canvas id="topUsuariosChart"></canvas>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Gráfico de pizza - Status
const statusCtx = document.getElementById('statusChart').getContext('2d');
new Chart(statusCtx, {
    type: 'pie',
    data: {
        labels: [<?php foreach($por_status as $s) { echo "'" . $s['status'] . "',"; } ?>],
        datasets: [{
            data: [<?php foreach($por_status as $s) { echo $s['total'] . ","; } ?>],
            backgroundColor: ['#ffc107', '#17a2b8', '#007bff', '#28a745', '#dc3545', '#6c757d']
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { position: 'bottom' }
        }
    }
});

// Gráfico de barras - Top Itens
const topItensCtx = document.getElementById('topItensChart').getContext('2d');
new Chart(topItensCtx, {
    type: 'bar',
    data: {
        labels: [<?php foreach($top_itens as $item) { echo "'" . htmlspecialchars($item['nome']) . "',"; } ?>],
        datasets: [{
            label: 'Número de Empréstimos',
            data: [<?php foreach($top_itens as $item) { echo $item['total'] . ","; } ?>],
            backgroundColor: '#007bff'
        }]
    },
    options: {
        responsive: true,
        scales: {
            y: { beginAtZero: true, ticks: { stepSize: 1 } }
        },
        plugins: {
            legend: { display: false }
        }
    }
});

// Gráfico de barras - Top Usuários
const topUsuariosCtx = document.getElementById('topUsuariosChart').getContext('2d');
new Chart(topUsuariosCtx, {
    type: 'bar',
    data: {
        labels: [<?php foreach($top_usuarios as $user) { echo "'" . htmlspecialchars($user['nome']) . "',"; } ?>],
        datasets: [{
            label: 'Número de Solicitações',
            data: [<?php foreach($top_usuarios as $user) { echo $user['total'] . ","; } ?>],
            backgroundColor: '#28a745'
        }]
    },
    options: {
        responsive: true,
        scales: {
            y: { beginAtZero: true, ticks: { stepSize: 1 } }
        },
        plugins: {
            legend: { display: false }
        }
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>
