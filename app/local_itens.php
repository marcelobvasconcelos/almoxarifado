<?php
// Inicia a sessão PHP e inclui o cabeçalho e a conexão com o banco de dados
require_once 'includes/header.php';
require_once 'config/db.php';

// Obtém o ID do local da URL
$local_id = $_GET['id'];

// Variável de pesquisa
$search_query = isset($_GET['search_query']) ? $_GET['search_query'] : '';
$filtro_status = isset($_GET['filtro_status']) ? $_GET['filtro_status'] : '';
$filtro_estado = isset($_GET['filtro_estado']) ? $_GET['filtro_estado'] : '';
$filtro_disponivel = isset($_GET['filtro_disponivel']) ? $_GET['filtro_disponivel'] : '';

// Verificar se usuário não administrador tem itens neste local
if($_SESSION['permissao'] != 'Administrador'){
    $sql_check = "SELECT COUNT(*) as total FROM itens WHERE local_id = ? AND responsavel_id = ? AND estado != 'Excluido'";
    $stmt_check = mysqli_prepare($link, $sql_check);
    mysqli_stmt_bind_param($stmt_check, "ii", $local_id, $_SESSION['id']);
    mysqli_stmt_execute($stmt_check);
    $result_check = mysqli_stmt_get_result($stmt_check);
    $check = mysqli_fetch_assoc($result_check);
    
    if($check['total'] == 0){
        echo "<div class='alert alert-danger'>Acesso negado. Você não possui itens neste local.</div>";
        require_once 'includes/footer.php';
        exit;
    }
}

// Busca o nome do local no banco de dados
$sql_local = "SELECT nome FROM locais WHERE id = ?";
if($stmt_local = mysqli_prepare($link, $sql_local)){
    mysqli_stmt_bind_param($stmt_local, "i", $local_id);
    mysqli_stmt_execute($stmt_local);
    $result_local = mysqli_stmt_get_result($stmt_local);
    $local = mysqli_fetch_assoc($result_local);
    $local_nome = $local['nome'];
} else {
    $local_nome = "Local Desconhecido"; // Define um nome padrão se o local não for encontrado
}

// SQL para buscar todos os itens associados a este local
// Inclui informações do item, local e responsável, e o status de confirmação
$sql_itens = "SELECT 
                i.id, i.nome, i.observacao AS descricao, i.patrimonio_novo AS numero_serie, i.data_cadastro AS data_compra, i.estado AS status, 
                l.nome as local_nome, u.nome as responsavel_nome, i.responsavel_id, i.status_confirmacao
              FROM itens i
              LEFT JOIN locais l ON i.local_id = l.id
              LEFT JOIN usuarios u ON i.responsavel_id = u.id
              WHERE i.local_id = ? AND i.estado != 'Excluido'";

// Adicionar condição de pesquisa se houver
$params = [$local_id];
$param_types = "i";
if (!empty($search_query)) {
    $search_term = '%' . $search_query . '%';
    $sql_itens .= " AND (i.nome LIKE ? OR i.patrimonio_novo LIKE ? OR i.observacao LIKE ? OR u.nome LIKE ?)";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
    $param_types .= "ssss";
}
if (!empty($filtro_status)) {
    $sql_itens .= " AND i.status_confirmacao = ?";
    $params[] = $filtro_status;
    $param_types .= "s";
}
if (!empty($filtro_estado)) {
    $sql_itens .= " AND i.estado = ?";
    $params[] = $filtro_estado;
    $param_types .= "s";
}
if ($filtro_disponivel !== '') {
    $sql_itens .= " AND i.disponivel_emprestimo = ?";
    $params[] = $filtro_disponivel;
    $param_types .= "i";
}

// Prepara e executa a consulta SQL para obter os itens
if($stmt_itens = mysqli_prepare($link, $sql_itens)){
    $refs = [];
    foreach($params as $key => $value)
        $refs[$key] = &$params[$key];
    call_user_func_array('mysqli_stmt_bind_param', array_merge([$stmt_itens, $param_types], $refs));
    if(mysqli_stmt_execute($stmt_itens)){
        $itens = mysqli_stmt_get_result($stmt_itens);
    } else {
        echo "Erro ao executar a consulta de itens: " . mysqli_error($link);
        $itens = false;
    }
} else {
    echo "Erro ao preparar a consulta de itens: " . mysqli_error($link);
    $itens = false;
}

// Buscar estatísticas por status de confirmação
$sql_stats = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN i.status_confirmacao = 'Pendente' THEN 1 ELSE 0 END) as pendentes,
    SUM(CASE WHEN i.status_confirmacao = 'Confirmado' THEN 1 ELSE 0 END) as confirmados,
    SUM(CASE WHEN i.status_confirmacao = 'Nao Confirmado' THEN 1 ELSE 0 END) as nao_confirmados
FROM itens i
WHERE i.local_id = ? AND i.estado != 'Excluido'";

$stmt_stats = mysqli_prepare($link, $sql_stats);
mysqli_stmt_bind_param($stmt_stats, "i", $local_id);
mysqli_stmt_execute($stmt_stats);
$result_stats = mysqli_stmt_get_result($stmt_stats);
$stats = mysqli_fetch_assoc($result_stats);

// Buscar estatísticas por estado do item
$sql_estados = "SELECT i.estado, COUNT(*) as total FROM itens i WHERE i.local_id = ? AND i.estado != 'Excluido' GROUP BY i.estado";
$stmt_estados = mysqli_prepare($link, $sql_estados);
mysqli_stmt_bind_param($stmt_estados, "i", $local_id);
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
FROM itens i WHERE i.local_id = ? AND i.estado != 'Excluido'";
$stmt_disponivel = mysqli_prepare($link, $sql_disponivel);
mysqli_stmt_bind_param($stmt_disponivel, "i", $local_id);
mysqli_stmt_execute($stmt_disponivel);
$result_disponivel = mysqli_stmt_get_result($stmt_disponivel);
$disponibilidade = mysqli_fetch_assoc($result_disponivel);
?>

<h2>Itens em <?php echo $local_nome; ?></h2>

<div style="display: flex; gap: 15px; margin: 15px 0; overflow-x: auto;">
    <div style="display: flex; gap: 8px; padding: 10px; border: 2px solid #dee2e6; border-radius: 6px; background: #fff; flex-shrink: 0;">
        <a href="local_itens.php?id=<?php echo $local_id; ?>" class="stat-card" style="background: #f8f9fa; color: #495057; padding: 10px; border-radius: 4px; border: 1px solid #dee2e6; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#6c757d'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#dee2e6'; this.style.boxShadow='none'">
            <div style="font-size: 11px; color: #6c757d;">Total</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['total']; ?></div>
        </a>
        <a href="local_itens.php?id=<?php echo $local_id; ?>&filtro_status=Pendente" class="stat-card" style="background: #fff3cd; color: #856404; padding: 10px; border-radius: 4px; border: 1px solid #ffeaa7; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#ffc107'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#ffeaa7'; this.style.boxShadow='none'">
            <div style="font-size: 11px; color: #856404;">Pendentes</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['pendentes']; ?></div>
        </a>
        <a href="local_itens.php?id=<?php echo $local_id; ?>&filtro_status=Confirmado" class="stat-card" style="background: #d4edda; color: #155724; padding: 10px; border-radius: 4px; border: 1px solid #c3e6cb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#28a745'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#c3e6cb'; this.style.boxShadow='none'">
            <div style="font-size: 11px; color: #155724;">Confirmados</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['confirmados']; ?></div>
        </a>
        <a href="local_itens.php?id=<?php echo $local_id; ?>&filtro_status=Nao Confirmado" class="stat-card" style="background: #f8d7da; color: #721c24; padding: 10px; border-radius: 4px; border: 1px solid #f5c6cb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#dc3545'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#f5c6cb'; this.style.boxShadow='none'">
            <div style="font-size: 11px; color: #721c24;">Não Conf.</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['nao_confirmados']; ?></div>
        </a>
    </div>

<?php if(!empty($filtro_status) || !empty($filtro_estado) || $filtro_disponivel !== ''): ?>
<div class="alert alert-info" style="margin: 15px 0;">
    <i class="fas fa-filter"></i> <strong>Filtros ativos:</strong> 
    <?php if(!empty($filtro_status)) echo 'Status: ' . htmlspecialchars($filtro_status) . ' '; ?>
    <?php if(!empty($filtro_estado)) echo 'Estado: ' . htmlspecialchars($filtro_estado) . ' '; ?>
    <?php if($filtro_disponivel !== '') echo 'Disponível: ' . ($filtro_disponivel == '1' ? 'Sim' : 'Não'); ?>
    <a href="local_itens.php?id=<?php echo $local_id; ?>" class="btn btn-sm btn-secondary ml-2">
        <i class="fas fa-times"></i> Remover filtros
    </a>
</div>
<?php endif; ?>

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
        <a href="local_itens.php?id=<?php echo $local_id; ?>&filtro_estado=<?php echo urlencode($estado); ?>" class="stat-card" style="background: <?php echo $cor['bg']; ?>; color: <?php echo $cor['text']; ?>; padding: 10px; border-radius: 4px; border: 1px solid <?php echo $cor['border']; ?>; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 90px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
            <div style="font-size: 11px;"><?php echo htmlspecialchars($estado); ?></div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $total; ?></div>
        </a>
        <?php endforeach; ?>
    </div>

    <div style="display: flex; gap: 8px; padding: 10px; border: 2px solid #dee2e6; border-radius: 6px; background: #fff; flex-shrink: 0;">
        <a href="local_itens.php?id=<?php echo $local_id; ?>&filtro_disponivel=1" class="stat-card" style="background: #d1f2eb; color: #0c5460; padding: 10px; border-radius: 4px; border: 1px solid #bee5eb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
            <div style="font-size: 11px;">Disp. Emp.</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $disponibilidade['disponiveis']; ?></div>
        </a>
        <a href="local_itens.php?id=<?php echo $local_id; ?>&filtro_disponivel=0" class="stat-card" style="background: #f8d7da; color: #721c24; padding: 10px; border-radius: 4px; border: 1px solid #f5c6cb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
            <div style="font-size: 11px;">Indisp. Emp.</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $disponibilidade['indisponiveis']; ?></div>
        </a>
    </div>
</div>
<div class="controls-container">
    <div class="main-actions">
        <a href="locais.php" class="btn-custom">Voltar para Locais</a>
        <a href="almoxarifado/requisicoes_local.php?local_id=<?php echo $local_id; ?>" class="btn-custom" style="background-color: #17a2b8;"><i class="fas fa-clipboard-list"></i> Requisições do Almoxarifado</a>
    </div>
    
    <div class="search-form">
        <form action="" method="GET">
            <input type="hidden" name="id" value="<?php echo $local_id; ?>">
            <div class="search-input">
                <input type="text" name="search_query" placeholder="Pesquisar itens..." value="<?php echo isset($_GET['search_query']) ? htmlspecialchars($_GET['search_query']) : ''; ?>">
            </div>
        </form>
    </div>
</div>

<?php if(!empty($search_query)): ?>
<div class="alert alert-info" style="margin: 15px 0;">
    <i class="fas fa-search"></i> <strong>Resultado da busca:</strong> 
    <?php echo mysqli_num_rows($itens); ?> <?php echo mysqli_num_rows($itens) == 1 ? 'item encontrado' : 'itens encontrados'; ?> 
    para "<?php echo htmlspecialchars($search_query); ?>"
    <a href="local_itens.php?id=<?php echo $local_id; ?>" class="btn btn-sm btn-secondary ml-2">
        <i class="fas fa-times"></i> Limpar busca
    </a>
</div>
<?php endif; ?>

<?php if($itens && mysqli_num_rows($itens) > 0): // Verifica se há itens para exibir ?>
    <table class="table-striped table-hover">
        <thead>
            <tr>
                <th data-column="id">ID <span class="sort-arrow"></span></th>
                <th data-column="nome">Nome <span class="sort-arrow"></span></th>
                <th data-column="descricao">Descrição <span class="sort-arrow"></span></th>
                <th data-column="Patrimônio">Patrimônio <span class="sort-arrow"></span></th>
                <th data-column="data_compra">Data de Compra <span class="sort-arrow"></span></th>
                <th data-column="status">Status <span class="sort-arrow"></span></th>
                <th data-column="responsavel_nome">Responsável <span class="sort-arrow"></span></th>
                <th>Status Confirmação</th> <!-- Nova coluna para o status de confirmação -->
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php while($row = mysqli_fetch_assoc($itens)): // Itera sobre cada item ?>
                <tr>
                    <td><?php echo $row['id']; ?></td>
                    <td><a href="item_details.php?id=<?php echo $row['id']; ?>"><?php echo $row['nome']; ?></a></td>
                    <td><?php echo $row['descricao']; ?></td>
                    <td><?php echo $row['numero_serie']; ?></td>
                    <td><?php echo $row['data_compra']; ?></td>
                    <td><?php echo $row['status']; ?></td>
                    <td><?php echo $row['responsavel_nome']; ?></td>
                    <td>
                        <?php
                            // Lógica para exibir o badge de status de confirmação
                            $status_confirmacao = $row['status_confirmacao'];
                            $badge_class = '';
                            if ($status_confirmacao == 'Pendente') {
                                $badge_class = 'badge-warning'; // Amarelo para pendente
                            } elseif ($status_confirmacao == 'Confirmado') {
                                $badge_class = 'badge-success'; // Verde para confirmado
                            } elseif ($status_confirmacao == 'Nao Confirmado') {
                                $badge_class = 'badge-danger'; // Vermelho para não confirmado
                            }
                        ?>
                        <span class="badge <?php echo $badge_class; ?>"><?php echo htmlspecialchars($status_confirmacao); ?></span>
                    </td>
                    <td>
                        <?php 
                        // Lógica para exibir botões de ação (Editar/Excluir) com base na permissão
                        if($_SESSION['permissao'] == 'Administrador' || ($_SESSION['permissao'] == 'Gestor' && $row['responsavel_id'] == $_SESSION['id'])): 
                        ?>
                            <a href="item_edit.php?id=<?php echo $row['id']; ?>" title="Editar" class="action-icon edit-icon"><i class="fas fa-edit"></i></a>
                            <?php if($_SESSION['permissao'] == 'Administrador'): // Apenas Administradores podem excluir ?>
                                <?php if($row['status_confirmacao'] == 'Pendente'): ?>
                                    <a href="item_cancel_transfer.php?id=<?php echo $row['id']; ?>" title="Desfazer Transferência" class="action-icon" style="color: #dc3545;" onclick="return confirm('Tem certeza que deseja desfazer esta transferência pendente? O status será definido como Não Confirmado.');"><i class="fas fa-undo"></i></a>
                                <?php endif; ?>
                                <a href="item_delete.php?id=<?php echo $row['id']; ?>" title="Excluir" class="action-icon delete-icon" onclick="return confirm('Tem certeza que deseja excluir este item?');"><i class="fas fa-trash"></i></a>
                            <?php else: // Gestores não podem excluir, ícone desativado ?>
                                <i class="fas fa-trash disabled-icon" title="Permissão negada para excluir"></i>
                            <?php endif; ?>
                        <?php elseif($_SESSION['permissao'] == 'Visualizador'): // Visualizadores não podem editar nem excluir ?>
                            <i class="fas fa-edit disabled-icon" title="Permissão negada para editar"></i>
                            <i class="fas fa-trash disabled-icon" title="Permissão negada para excluir"></i>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
<?php else: // Se não houver itens, exibe uma mensagem ?>
    <p>Nenhum item encontrado neste local.</p>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Busca automática sem precisar pressionar Enter
    const searchInput = document.querySelector('input[name="search_query"]');
    if (searchInput) {
        let timeout = null;
        
        searchInput.addEventListener('input', function() {
            clearTimeout(timeout);
            const searchTerm = this.value;
            
            // Aguarda 300ms após o usuário parar de digitar antes de enviar a requisição
            timeout = setTimeout(function() {
                if (searchTerm.length >= 3) {
                    // Submete o formulário automaticamente
                    searchInput.form.submit();
                } else if (searchTerm.length === 0) {
                    // Se o campo estiver vazio, submete o formulário para limpar a pesquisa
                    searchInput.form.submit();
                }
            }, 300);
        });
    }
    
    // JavaScript para funcionalidade de ordenação de tabela
    const getCellValue = (tr, idx) => tr.children[idx].innerText || tr.children[idx].textContent;

    const comparer = (idx, asc) => (a, b) => ((v1, v2) =>
        v1 !== '' && v2 !== '' && !isNaN(v1) && !isNaN(v2) ? v1 - v2 : v1.toString().localeCompare(v2)
    )(getCellValue(asc ? a : b, idx), getCellValue(asc ? b : a, idx));

    document.querySelectorAll('th[data-column]').forEach(th => {
        th.addEventListener('click', (() => {
            const table = th.closest('table');
            const tbody = table.querySelector('tbody');
            const column = Array.from(th.parentNode.children).indexOf(th);
            const currentIsAsc = th.classList.contains('asc');

            // Remove classes de ordenação de todos os cabeçalhos
            document.querySelectorAll('th[data-column]').forEach(header => {
                header.classList.remove('asc', 'desc');
                header.querySelector('.sort-arrow').innerText = '';
            });

            // Adiciona classe de ordenação ao cabeçalho clicado
            if (currentIsAsc) {
                th.classList.add('desc');
                th.querySelector('.sort-arrow').innerText = ' ↓'; // Seta para baixo
            } else {
                th.classList.add('asc');
                th.querySelector('.sort-arrow').innerText = ' ↑'; // Seta para cima
            }

            // Ordena as linhas da tabela e as anexa de volta ao tbody
            Array.from(tbody.querySelectorAll('tr'))
                .sort(comparer(column, !currentIsAsc))
                .forEach(tr => tbody.appendChild(tr));
        }));
    });
});
</script>

<?php
mysqli_close($link);
require_once 'includes/footer.php';
?>