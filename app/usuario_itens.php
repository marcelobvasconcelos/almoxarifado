<?php
require_once 'includes/header.php';
require_once 'config/db.php';

// Validação da sessão e permissão
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: login.php");
    exit;
}

// Validação do ID do usuário
if(!isset($_GET['id']) || empty(trim($_GET['id'])) || !ctype_digit($_GET['id'])){
    echo "<main><h2>ID de usuário inválido.</h2></main>";
    require_once 'includes/footer.php';
    exit;
}

$usuario_id = $_GET['id'];

// Buscar nome do usuário
$user_sql = "SELECT nome FROM usuarios WHERE id = ?";
$user_nome = "Usuário não encontrado";
if($stmt_user = mysqli_prepare($link, $user_sql)){
    mysqli_stmt_bind_param($stmt_user, "i", $usuario_id);
    mysqli_stmt_execute($stmt_user);
    $result_user = mysqli_stmt_get_result($stmt_user);
    if($user_row = mysqli_fetch_assoc($result_user)){
        $user_nome = $user_row['nome'];
    }
    mysqli_stmt_close($stmt_user);
}

// Buscar estatísticas por status de confirmação
$sql_stats = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN i.status_confirmacao = 'Pendente' THEN 1 ELSE 0 END) as pendentes,
    SUM(CASE WHEN i.status_confirmacao = 'Confirmado' THEN 1 ELSE 0 END) as confirmados,
    SUM(CASE WHEN i.status_confirmacao = 'Nao Confirmado' THEN 1 ELSE 0 END) as nao_confirmados
FROM itens i WHERE i.responsavel_id = ? AND i.estado != 'Excluido'";
$stmt_stats = mysqli_prepare($link, $sql_stats);
mysqli_stmt_bind_param($stmt_stats, "i", $usuario_id);
mysqli_stmt_execute($stmt_stats);
$result_stats = mysqli_stmt_get_result($stmt_stats);
$stats = mysqli_fetch_assoc($result_stats);

// Buscar estatísticas por estado do item
$sql_estados = "SELECT i.estado, COUNT(*) as total FROM itens i WHERE i.responsavel_id = ? AND i.estado != 'Excluido' GROUP BY i.estado";
$stmt_estados = mysqli_prepare($link, $sql_estados);
mysqli_stmt_bind_param($stmt_estados, "i", $usuario_id);
mysqli_stmt_execute($stmt_estados);
$result_estados = mysqli_stmt_get_result($stmt_estados);
$estados = [];
while($row = mysqli_fetch_assoc($result_estados)) {
    $estados[$row['estado']] = $row['total'];
}

// Buscar estatísticas de disponibilidade para empréstimo
$sql_disponivel = "SELECT 
    SUM(CASE WHEN i.disponivel_emprestimo = 1 THEN 1 ELSE 0 END) as disponiveis,
    SUM(CASE WHEN i.disponivel_emprestimo = 0 THEN 1 ELSE 0 END) as indisponiveis
FROM itens i WHERE i.responsavel_id = ? AND i.estado != 'Excluido'";
$stmt_disponivel = mysqli_prepare($link, $sql_disponivel);
mysqli_stmt_bind_param($stmt_disponivel, "i", $usuario_id);
mysqli_stmt_execute($stmt_disponivel);
$result_disponivel = mysqli_stmt_get_result($stmt_disponivel);
$disponibilidade = mysqli_fetch_assoc($result_disponivel);

// Buscar itens do usuário, incluindo o ID do local e status_confirmacao
$sql = "SELECT i.id, i.nome, i.patrimonio_novo, l.id as local_id, l.nome as local_nome, i.estado, i.status_confirmacao 
        FROM itens i 
        JOIN locais l ON i.local_id = l.id 
        WHERE i.responsavel_id = ? AND i.estado != 'Excluido'
        ORDER BY i.nome ASC";

$itens = [];
if($stmt = mysqli_prepare($link, $sql)){
    mysqli_stmt_bind_param($stmt, "i", $usuario_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while($row = mysqli_fetch_assoc($result)){
        $itens[] = $row;
    }
    mysqli_stmt_close($stmt);
}

mysqli_close($link);
?>

<main>
    <div style="display: flex; justify-content: space-between; align-items: center;">
        <h2>Itens Sob Responsabilidade de <?php echo htmlspecialchars($user_nome); ?></h2>
        <div>
            <a href="almoxarifado/requisicoes_usuario.php?usuario_id=<?php echo $usuario_id; ?>" class="btn-custom" style="background-color: #17a2b8;"><i class="fas fa-clipboard-list"></i> Requisições do Almoxarifado</a>
            <?php if(isset($_SESSION['permissao']) && ($_SESSION['permissao'] == 'Gestor' || $_SESSION['permissao'] == 'Administrador')): ?>
                <a href="movimentacao_add.php" class="btn-custom">Adicionar Movimentação</a>
            <?php endif; ?>
        </div>
    </div>

    <div style="display: flex; gap: 15px; margin: 15px 0; overflow-x: auto;">
        <div style="display: flex; gap: 8px; padding: 10px; border: 2px solid #dee2e6; border-radius: 6px; background: #fff; flex-shrink: 0;">
            <a href="usuario_itens.php?id=<?php echo $usuario_id; ?>" class="stat-card" style="background: #f8f9fa; color: #495057; padding: 10px; border-radius: 4px; border: 1px solid #dee2e6; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#6c757d'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#dee2e6'; this.style.boxShadow='none'">
                <div style="font-size: 11px; color: #6c757d;">Total</div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['total']; ?></div>
            </a>
            <a href="usuario_itens.php?id=<?php echo $usuario_id; ?>" class="stat-card" style="background: #fff3cd; color: #856404; padding: 10px; border-radius: 4px; border: 1px solid #ffeaa7; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#ffc107'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#ffeaa7'; this.style.boxShadow='none'">
                <div style="font-size: 11px; color: #856404;">Pendentes</div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['pendentes']; ?></div>
            </a>
            <a href="usuario_itens.php?id=<?php echo $usuario_id; ?>" class="stat-card" style="background: #d4edda; color: #155724; padding: 10px; border-radius: 4px; border: 1px solid #c3e6cb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#28a745'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#c3e6cb'; this.style.boxShadow='none'">
                <div style="font-size: 11px; color: #155724;">Confirmados</div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['confirmados']; ?></div>
            </a>
            <a href="usuario_itens.php?id=<?php echo $usuario_id; ?>" class="stat-card" style="background: #f8d7da; color: #721c24; padding: 10px; border-radius: 4px; border: 1px solid #f5c6cb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#dc3545'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#f5c6cb'; this.style.boxShadow='none'">
                <div style="font-size: 11px; color: #721c24;">Não Conf.</div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['nao_confirmados']; ?></div>
            </a>
        </div>
        <div style="display: flex; gap: 8px; padding: 10px; border: 2px solid #dee2e6; border-radius: 6px; background: #fff; flex-shrink: 0;">
            <?php 
            $cores = [
                'Em Uso' => ['bg' => '#d1f2eb', 'text' => '#0c5460', 'border' => '#bee5eb'],
                'Ocioso' => ['bg' => '#fff3cd', 'text' => '#856404', 'border' => '#ffeaa7'],
                'Inservível' => ['bg' => '#e2e3e5', 'text' => '#383d41', 'border' => '#d6d8db'],
                'Manutenção' => ['bg' => '#ffeaa7', 'text' => '#856404', 'border' => '#ffd93d'],
                'Emprestado' => ['bg' => '#e7d4f5', 'text' => '#6f42c1', 'border' => '#d4b5f0'],
                'Reservado' => ['bg' => '#cfe2ff', 'text' => '#084298', 'border' => '#b6d4fe']
            ];
            foreach($estados as $estado => $total): 
                $cor = isset($cores[$estado]) ? $cores[$estado] : ['bg' => '#f8f9fa', 'text' => '#495057', 'border' => '#dee2e6'];
            ?>
            <a href="usuario_itens.php?id=<?php echo $usuario_id; ?>" class="stat-card" style="background: <?php echo $cor['bg']; ?>; color: <?php echo $cor['text']; ?>; padding: 10px; border-radius: 4px; border: 1px solid <?php echo $cor['border']; ?>; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 90px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
                <div style="font-size: 11px;"><?php echo htmlspecialchars($estado); ?></div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo $total; ?></div>
            </a>
            <?php endforeach; ?>
        </div>
        <div style="display: flex; gap: 8px; padding: 10px; border: 2px solid #dee2e6; border-radius: 6px; background: #fff; flex-shrink: 0;">
            <a href="usuario_itens.php?id=<?php echo $usuario_id; ?>" class="stat-card" style="background: #d1f2eb; color: #0c5460; padding: 10px; border-radius: 4px; border: 1px solid #bee5eb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
                <div style="font-size: 11px;">Disp. Emp.</div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo $disponibilidade['disponiveis']; ?></div>
            </a>
            <a href="usuario_itens.php?id=<?php echo $usuario_id; ?>" class="stat-card" style="background: #f8d7da; color: #721c24; padding: 10px; border-radius: 4px; border: 1px solid #f5c6cb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
                <div style="font-size: 11px;">Indisp. Emp.</div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo $disponibilidade['indisponiveis']; ?></div>
            </a>
        </div>
    </div>

    <?php if(!empty($itens)): ?>
    <table class="table-striped table-hover">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nome do Item</th>
                <th>Patrimônio</th>
                <th>Local</th>
                <th>Estado</th>
                <th>Status Confirmação</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($itens as $item): ?>
            <tr>
                <td><?php echo $item['id']; ?></td>
                <td><a href="item_details.php?id=<?php echo $item['id']; ?>"><?php echo htmlspecialchars($item['nome']); ?></a></td>
                <td><?php echo htmlspecialchars($item['patrimonio_novo']); ?></td>
                <td><a href="local_itens.php?id=<?php echo $item['local_id']; ?>"><?php echo htmlspecialchars($item['local_nome']); ?></a></td>
                <td><?php echo htmlspecialchars($item['estado']); ?></td>
                <td>
                    <?php
                        $status_confirmacao = $item['status_confirmacao'];
                        $badge_class = '';
                        if ($status_confirmacao == 'Pendente') {
                            $badge_class = 'badge-warning';
                        } elseif ($status_confirmacao == 'Confirmado') {
                            $badge_class = 'badge-success';
                        } elseif ($status_confirmacao == 'Nao Confirmado') {
                            $badge_class = 'badge-danger';
                        }
                    ?>
                    <span class="badge <?php echo $badge_class; ?>"><?php echo htmlspecialchars($status_confirmacao); ?></span>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p>Este usuário não possui nenhum item sob sua responsabilidade no momento.</p>
    <?php endif; ?>

    <br>
    <a href="usuarios.php" class="btn-custom">Voltar para Usuários</a>
</main>

<?php
require_once 'includes/footer.php';
?>