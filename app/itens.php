<?php
require_once 'includes/header.php';
require_once 'config/db.php';

// --- BUSCAR DADOS PARA OS MENUS SUSPENSOS ---
$todos_locais = [];
$todos_usuarios = [];
if ($_SESSION['permissao'] == 'Administrador') {
    // Buscar todos os locais
    $stmt_locais = $pdo->query("SELECT id, nome FROM locais ORDER BY nome");
    $todos_locais = $stmt_locais->fetchAll(PDO::FETCH_ASSOC);

    // Buscar todos os usuários elegíveis (admin e usuario)
    $stmt_usuarios = $pdo->query("SELECT id, nome FROM usuarios ORDER BY nome");
    $todos_usuarios = $stmt_usuarios->fetchAll(PDO::FETCH_ASSOC);
}

// Buscar o cabeçalho padrão do PDF para o administrador
$cabecalho_padrao_pdf = '';
if ($_SESSION['permissao'] == 'Administrador') {
    $stmt_cabecalho = $pdo->query("SELECT valor FROM configuracoes WHERE chave = 'cabecalho_padrao_pdf'");
    $cabecalho_padrao_pdf = $stmt_cabecalho->fetchColumn();
}

// (O resto do seu código PHP de paginação e busca continua aqui...)
// Configurações de paginação
$itens_por_pagina_opcoes = [10, 25, 50, 100, 200];
$itens_por_pagina = isset($_GET['per_page']) && in_array((int)$_GET['per_page'], $itens_por_pagina_opcoes) ? (int)$_GET['per_page'] : 50;
$pagina_atual = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$offset = ($pagina_atual - 1) * $itens_por_pagina;

// Variáveis de pesquisa e filtros
$search_by = isset($_GET['search_by']) ? $_GET['search_by'] : 'todos';
$search_query = isset($_GET['search_query']) ? $_GET['search_query'] : '';
$filtro_status = isset($_GET['filtro_status']) ? $_GET['filtro_status'] : '';
$filtro_estado = isset($_GET['filtro_estado']) ? $_GET['filtro_estado'] : '';
$filtro_disponivel = isset($_GET['filtro_disponivel']) ? $_GET['filtro_disponivel'] : '';

// Buscar estatísticas (otimizado com uma única query)
$where_stats = "WHERE i.estado != 'Excluido'";
$params_stats = [];
if ($_SESSION['permissao'] != 'Administrador') {
    $where_stats .= " AND i.responsavel_id = ?";
    $params_stats[] = $_SESSION['id'];
}

$sql_stats = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN i.status_confirmacao = 'Pendente' THEN 1 ELSE 0 END) as pendentes,
    SUM(CASE WHEN i.status_confirmacao = 'Confirmado' THEN 1 ELSE 0 END) as confirmados,
    SUM(CASE WHEN i.status_confirmacao = 'Nao Confirmado' THEN 1 ELSE 0 END) as nao_confirmados,
    SUM(CASE WHEN i.disponivel_emprestimo = 1 THEN 1 ELSE 0 END) as disponiveis,
    SUM(CASE WHEN i.disponivel_emprestimo = 0 THEN 1 ELSE 0 END) as indisponiveis,
    SUM(CASE WHEN i.estado = 'Em Uso' THEN 1 ELSE 0 END) as em_uso,
    SUM(CASE WHEN i.estado = 'Ocioso' THEN 1 ELSE 0 END) as ocioso,
    SUM(CASE WHEN i.estado = 'Inservivel' THEN 1 ELSE 0 END) as inservivel,
    SUM(CASE WHEN i.estado = 'Manutenção' THEN 1 ELSE 0 END) as manutencao,
    SUM(CASE WHEN i.estado = 'Emprestado' THEN 1 ELSE 0 END) as emprestado,
    SUM(CASE WHEN i.estado = 'Reservado' THEN 1 ELSE 0 END) as reservado
FROM itens i $where_stats";

$stmt_stats = $pdo->prepare($sql_stats);
if (!empty($params_stats)) {
    $stmt_stats->execute($params_stats);
} else {
    $stmt_stats->execute();
}
$stats_all = $stmt_stats->fetch(PDO::FETCH_ASSOC);

$stats = [
    'total' => $stats_all['total'],
    'pendentes' => $stats_all['pendentes'],
    'confirmados' => $stats_all['confirmados'],
    'nao_confirmados' => $stats_all['nao_confirmados']
];

$disponibilidade = [
    'disponiveis' => $stats_all['disponiveis'],
    'indisponiveis' => $stats_all['indisponiveis']
];

$estados = [];
if ($stats_all['em_uso'] > 0) $estados['Em Uso'] = $stats_all['em_uso'];
if ($stats_all['ocioso'] > 0) $estados['Ocioso'] = $stats_all['ocioso'];
if ($stats_all['inservivel'] > 0) $estados['Inservivel'] = $stats_all['inservivel'];
if ($stats_all['manutencao'] > 0) $estados['Manutenção'] = $stats_all['manutencao'];
if ($stats_all['emprestado'] > 0) $estados['Emprestado'] = $stats_all['emprestado'];
if ($stats_all['reservado'] > 0) $estados['Reservado'] = $stats_all['reservado'];

// SQL base para contagem total de itens
$sql_count_base = "SELECT COUNT(*) FROM itens i LEFT JOIN locais l ON i.local_id = l.id JOIN usuarios u ON i.responsavel_id = u.id WHERE i.estado != 'Excluido'";
$sql_base = "SELECT i.id, i.nome, i.patrimonio_novo, i.patrimonio_secundario, l.id as local_id, COALESCE(l.nome, 'Sem Local') AS local, u.nome AS responsavel, i.estado, i.responsavel_id, i.status_confirmacao FROM itens i LEFT JOIN locais l ON i.local_id = l.id JOIN usuarios u ON i.responsavel_id = u.id WHERE i.estado != 'Excluido'";

$where_clause = "";
$params = [];
$param_types = "";

// Lógica de pesquisa para todos os usuários
if (!empty($search_query)) {
    $search_term = '%' . $search_query . '%';
    $search_conditions = [];
    $search_params = [];
    $search_param_types = "";

    switch ($search_by) {
        case 'id':
            $search_conditions[] = "i.id LIKE ?";
            $search_params[] = $search_term;
            $search_param_types .= "s";
            break;
        case 'patrimonio_novo':
            $search_conditions[] = "i.patrimonio_novo LIKE ?";
            $search_params[] = $search_term;
            $search_param_types .= "s";
            break;
        case 'patrimonio_secundario':
            $search_conditions[] = "i.patrimonio_secundario LIKE ?";
            $search_params[] = $search_term;
            $search_param_types .= "s";
            break;
        case 'local':
            $search_conditions[] = "l.nome LIKE ?";
            $search_params[] = $search_term;
            $search_param_types .= "s";
            break;
        case 'responsavel':
            $search_conditions[] = "u.nome LIKE ?";
            $search_params[] = $search_term;
            $search_param_types .= "s";
            break;
        case 'todos':
            $search_conditions[] = "(i.nome LIKE ? OR i.patrimonio_novo LIKE ? OR i.patrimonio_secundario LIKE ? OR l.nome LIKE ? OR u.nome LIKE ?)";
            $search_params = array_merge($search_params, [$search_term, $search_term, $search_term, $search_term, $search_term]);
            $search_param_types .= "sssss";
            break;
        default:
            $search_conditions[] = "i.nome LIKE ?";
            $search_params[] = $search_term;
            $search_param_types .= "s";
            break;
    }

    if (!empty($search_conditions)) {
        $where_clause .= " AND (" . implode(" OR ", $search_conditions) . ")";
        $params = array_merge($params, $search_params);
        $param_types .= $search_param_types;
    }
}

// Aplicar filtros
if (!empty($filtro_status)) {
    $where_clause .= " AND i.status_confirmacao = ?";
    $params[] = $filtro_status;
    $param_types .= "s";
}
if (!empty($filtro_estado)) {
    $where_clause .= " AND i.estado = ?";
    $params[] = $filtro_estado;
    $param_types .= "s";
}
if ($filtro_disponivel !== '') {
    $where_clause .= " AND i.disponivel_emprestimo = ?";
    $params[] = $filtro_disponivel;
    $param_types .= "i";
}

// Se for admin, mostra tudo. Se for usuário, mostra apenas os seus itens.
if ($_SESSION['permissao'] != 'Administrador') {
    $where_clause .= " AND i.responsavel_id = ?";
    $params[] = $_SESSION['id'];
    $param_types .= "i";
}

// Sempre excluir itens marcados como 'Excluido'
$where_clause .= " AND i.estado != 'Excluido'";

// Consulta para contagem total
$sql_count = $sql_count_base . $where_clause;
if($stmt_count = mysqli_prepare($link, $sql_count)){
    if (!empty($params)) {
        $refs = [];
        foreach($params as $key => $value)
            $refs[$key] = &$params[$key];
        call_user_func_array('mysqli_stmt_bind_param', array_merge([$stmt_count, $param_types], $refs));
    }
    mysqli_stmt_execute($stmt_count);
    $result_count = mysqli_stmt_get_result($stmt_count);
    $total_itens = mysqli_fetch_row($result_count)[0];
    mysqli_stmt_close($stmt_count);
} else {
    $total_itens = 0; // Em caso de erro na contagem
}

$total_paginas = ceil($total_itens / $itens_por_pagina);

// Consulta para os itens da página atual
$sql = $sql_base . $where_clause . " ORDER BY i.id DESC LIMIT ? OFFSET ?";

if($stmt = mysqli_prepare($link, $sql)){
    $bind_params = [];
    $bind_types = $param_types . "ii";
    if (!empty($params)) {
        $bind_params = array_merge($params, [$itens_por_pagina, $offset]);
    } else {
        $bind_params = [$itens_por_pagina, $offset];
    }
    $refs = [];
    foreach($bind_params as $key => $value)
        $refs[$key] = &$bind_params[$key];
    call_user_func_array('mysqli_stmt_bind_param', array_merge([$stmt, $bind_types], $refs));
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
} else {
    $result = false; // Em caso de erro na consulta principal
}

?>

<h2>Itens do Inventário</h2>

<div style="display: flex; gap: 15px; margin: 15px 0; overflow-x: auto;">
    <div style="display: flex; gap: 8px; padding: 10px; border: 2px solid #dee2e6; border-radius: 6px; background: #fff; flex-shrink: 0;">
        <a href="itens.php" class="stat-card" style="background: #f8f9fa; color: #495057; padding: 10px; border-radius: 4px; border: 1px solid #dee2e6; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#6c757d'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#dee2e6'; this.style.boxShadow='none'">
            <div style="font-size: 11px; color: #6c757d;">Total</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['total']; ?></div>
        </a>
        <a href="itens.php?filtro_status=Pendente" class="stat-card" style="background: #fff3cd; color: #856404; padding: 10px; border-radius: 4px; border: 1px solid #ffeaa7; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#ffc107'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#ffeaa7'; this.style.boxShadow='none'">
            <div style="font-size: 11px; color: #856404;">Pendentes</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['pendentes']; ?></div>
        </a>
        <a href="itens.php?filtro_status=Confirmado" class="stat-card" style="background: #d4edda; color: #155724; padding: 10px; border-radius: 4px; border: 1px solid #c3e6cb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#28a745'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#c3e6cb'; this.style.boxShadow='none'">
            <div style="font-size: 11px; color: #155724;">Confirmados</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $stats['confirmados']; ?></div>
        </a>
        <a href="itens.php?filtro_status=Nao Confirmado" class="stat-card" style="background: #f8d7da; color: #721c24; padding: 10px; border-radius: 4px; border: 1px solid #f5c6cb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.borderColor='#dc3545'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.borderColor='#f5c6cb'; this.style.boxShadow='none'">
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
        <a href="itens.php?filtro_estado=<?php echo urlencode($estado); ?>" class="stat-card" style="background: <?php echo $cor['bg']; ?>; color: <?php echo $cor['text']; ?>; padding: 10px; border-radius: 4px; border: 1px solid <?php echo $cor['border']; ?>; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 90px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
            <div style="font-size: 11px;"><?php echo htmlspecialchars($estado); ?></div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $total; ?></div>
        </a>
        <?php endforeach; ?>
    </div>
    <div style="display: flex; gap: 8px; padding: 10px; border: 2px solid #dee2e6; border-radius: 6px; background: #fff; flex-shrink: 0;">
        <a href="itens.php?filtro_disponivel=1" class="stat-card" style="background: #d1f2eb; color: #0c5460; padding: 10px; border-radius: 4px; border: 1px solid #bee5eb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
            <div style="font-size: 11px;">Disp. Emp.</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $disponibilidade['disponiveis']; ?></div>
        </a>
        <a href="itens.php?filtro_disponivel=0" class="stat-card" style="background: #f8d7da; color: #721c24; padding: 10px; border-radius: 4px; border: 1px solid #f5c6cb; text-decoration: none; cursor: pointer; transition: all 0.2s; min-width: 100px; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;" onmouseover="this.style.boxShadow='0 2px 4px rgba(0,0,0,0.1)'" onmouseout="this.style.boxShadow='none'">
            <div style="font-size: 11px;">Indisp. Emp.</div>
            <div style="font-size: 20px; font-weight: 600;"><?php echo $disponibilidade['indisponiveis']; ?></div>
        </a>
    </div>
</div>

<?php if(!empty($filtro_status) || !empty($filtro_estado) || $filtro_disponivel !== ''): ?>
<div class="alert alert-info" style="margin: 15px 0;">
    <i class="fas fa-filter"></i> <strong>Filtros ativos:</strong> 
    <?php if(!empty($filtro_status)) echo 'Status: ' . htmlspecialchars($filtro_status) . ' '; ?>
    <?php if(!empty($filtro_estado)) echo 'Estado: ' . htmlspecialchars($filtro_estado) . ' '; ?>
    <?php if($filtro_disponivel !== '') echo 'Disponível: ' . ($filtro_disponivel == '1' ? 'Sim' : 'Não'); ?>
    <a href="itens.php" class="btn btn-sm btn-secondary ml-2">
        <i class="fas fa-times"></i> Remover filtros
    </a>
</div>
<?php endif; ?>

<?php if(isset($_GET['status']) && $_GET['status'] == 'item_adicionado'): ?>
    <div class="alert alert-success">
        <strong>Sucesso!</strong> Item "<?php echo isset($_GET['nome']) ? htmlspecialchars($_GET['nome']) : 'Novo item'; ?>" foi adicionado com sucesso!
        <?php if(isset($_GET['email_status'])): ?>
            <br>
            <?php if($_GET['email_status'] == 'enviado'): ?>
                <span class="badge badge-success">E-mail de notificação enviado.</span>
            <?php else: ?>
                <span class="badge badge-warning">Falha ao enviar e-mail de notificação.</span>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if(isset($_GET['status']) && $_GET['status'] == 'item_editado'): ?>
    <div class="alert alert-success">
        <strong>Sucesso!</strong> Item "<?php echo isset($_GET['nome']) ? htmlspecialchars($_GET['nome']) : 'Item'; ?>" foi editado com sucesso!
        <?php if(isset($_GET['email_status'])): ?>
            <br>
            <?php if($_GET['email_status'] == 'enviado'): ?>
                <span class="badge badge-success">E-mail de notificação enviado.</span>
            <?php else: ?>
                <span class="badge badge-warning">Falha ao enviar e-mail de notificação.</span>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="controls-container">
    <div class="main-actions">
        <?php if($_SESSION['permissao'] == 'Administrador' || $_SESSION['permissao'] == 'Gestor'): ?>
            <a href="item_add.php" class="btn-custom">Adicionar Novo Item</a>
        <?php endif; ?>
        <?php if($_SESSION['permissao'] == 'Administrador'): ?>
            <a href="itens_excluidos.php" class="btn-custom btn-icon" title="Ver Itens Excluídos">
                <i class="fas fa-trash-alt"></i>
            </a>
        <?php endif; ?>
    </div>

    <?php if($_SESSION['permissao'] == 'Administrador'): ?>
        <div class="bulk-actions" id="bulkActions" style="display: none;">
            <button id="movimentarBtn" class="btn-custom"><i class="fas fa-exchange-alt"></i> Movimentar Selecionados</button>
            <button id="disponibilizarBtn" class="btn-custom btn-success"><i class="fas fa-handshake"></i> Disponibilizar para Empréstimo</button>
            <button id="excluirBtn" class="btn-custom btn-danger"><i class="fas fa-trash"></i> Excluir Selecionados</button>
        </div>
    <?php endif; ?>

    <?php if(in_array($_SESSION['permissao'], ['Administrador', 'Gestor', 'Visualizador'])): ?>
    <div class="search-form">
        <form action="" method="GET" id="searchForm">
            <div class="search-input">
                <input type="text" name="search_query" id="searchInput" placeholder="Pesquisar em qualquer campo..." value="<?php echo isset($_GET['search_query']) ? htmlspecialchars($_GET['search_query']) : ''; ?>" oninput="autoSearch(this)">
                <input type="hidden" name="search_by" value="todos">
                <input type="hidden" name="per_page" value="<?php echo $itens_por_pagina; ?>">
                <?php if(!empty($filtro_status)): ?>
                <input type="hidden" name="filtro_status" value="<?php echo htmlspecialchars($filtro_status); ?>">
                <?php endif; ?>
                <?php if(!empty($filtro_estado)): ?>
                <input type="hidden" name="filtro_estado" value="<?php echo htmlspecialchars($filtro_estado); ?>">
                <?php endif; ?>
                <?php if($filtro_disponivel !== ''): ?>
                <input type="hidden" name="filtro_disponivel" value="<?php echo htmlspecialchars($filtro_disponivel); ?>">
                <?php endif; ?>
            </div>
        </form>
    </div>
    <?php endif; ?>
    
    <?php if(!empty($search_query)): ?>
    <div class="alert alert-info" style="margin: 15px 0;">
        <i class="fas fa-search"></i> <strong>Resultado da busca:</strong> 
        <span style="font-size: 1.2em; font-weight: bold; color: #0056b3;"><?php echo $total_itens; ?></span> <?php echo $total_itens == 1 ? 'item encontrado' : 'itens encontrados'; ?> 
        para "<?php echo htmlspecialchars($search_query); ?>"
        <?php if($search_by != 'todos'): ?>
            em <strong><?php 
                $campos = [
                    'id' => 'ID',
                    'patrimonio_novo' => 'Patrimônio',
                    'patrimonio_secundario' => 'Patrimônio Secundário',
                    'local' => 'Local',
                    'responsavel' => 'Responsável',
                    'nome' => 'Nome'
                ];
                echo $campos[$search_by] ?? $search_by;
            ?></strong>
        <?php endif; ?>
        <a href="itens.php" class="btn btn-sm btn-secondary ml-2">
            <i class="fas fa-times"></i> Limpar busca
        </a>
    </div>
    <?php endif; ?>
    
    <div class="pagination-controls">
        <div class="items-per-page">
            <label for="perPageSelect">Itens por página:</label>
            <select id="perPageSelect" onchange="changeItemsPerPage(this.value)">
                <?php foreach($itens_por_pagina_opcoes as $opcao): ?>
                    <option value="<?php echo $opcao; ?>" <?php echo ($opcao == $itens_por_pagina) ? 'selected' : ''; ?>>
                        <?php echo $opcao; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="pagination-info">
            <?php 
            $inicio = ($pagina_atual - 1) * $itens_por_pagina + 1;
            $fim = min($pagina_atual * $itens_por_pagina, $total_itens);
            echo "Mostrando $inicio-$fim de $total_itens itens";
            ?>
        </div>
    </div>
</div>

<?php if($_SESSION['permissao'] == 'Administrador'): ?>
<div class="pdf-form-container card mt-4" id="relatorioSection" style="display: none;">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="card-title mb-0">Gerar Relatório</h5>
            <button type="button" class="btn btn-sm btn-secondary" id="ocultarRelatorioBtn">
                <i class="fas fa-eye-slash"></i> Ocultar
            </button>
        </div>
        <form action="gerar_pdf_itens.php" method="post" target="_blank">
            <div class="form-group">
                <label for="cabecalho_pdf">Cabeçalho do Relatório (opcional):</label>
                <textarea name="cabecalho_pdf" id="cabecalho_pdf" class="form-control" rows="3"><?php echo htmlspecialchars($cabecalho_padrao_pdf); ?></textarea>
            </div>
            
            <!-- Campos ocultos para passar os filtros de pesquisa -->
            <input type="hidden" name="search_by" value="<?php echo htmlspecialchars($search_by); ?>">
            <input type="hidden" name="search_query" value="<?php echo htmlspecialchars($search_query); ?>">
            
            <button type="submit" class="btn btn-primary mt-2">Gerar PDF</button>
        </form>
    </div>
</div>

<div class="csv-actions" style="justify-content: flex-end;">
    <button type="button" class="btn btn-primary btn-icon" id="mostrarRelatorioBtn" title="Gerar Relatório">
        <i class="fas fa-file-pdf"></i>
    </button>
    
    <!-- Formulário para exportar CSV -->
    <form action="exportar_itens_csv.php" method="post" target="_blank" class="d-inline">
        <!-- Campos ocultos para passar os filtros de pesquisa -->
        <input type="hidden" name="search_by" value="<?php echo htmlspecialchars($search_by); ?>">
        <input type="hidden" name="search_query" value="<?php echo htmlspecialchars($search_query); ?>">
        
        <button type="submit" class="btn btn-success btn-icon" title="Exportar para CSV">
            <i class="fas fa-file-export"></i>
        </button>
    </form>
    
    <!-- Botão para importar itens -->
    <a href="importar_novos_itens_csv.php" class="btn btn-warning btn-icon" title="Importar Itens via CSV">
        <i class="fas fa-download"></i>
    </a>
</div>
<?php endif; ?>

<table class="table-striped table-hover">
    <thead>
        <tr>
            <?php if($_SESSION['permissao'] == 'Administrador'): ?>
                <th><input type="checkbox" id="selectAll"></th>
            <?php endif; ?>
            <th data-column="id">ID <span class="sort-arrow"></span></th>
            <th data-column="nome">Nome <span class="sort-arrow"></span></th>
            <th data-column="patrimonio_novo">Patrimônio <span class="sort-arrow"></span></th>
            <th data-column="patrimonio_secundario">Patri_Sec <span class="sort-arrow"></span></th>
            <th data-column="local">Local <span class="sort-arrow"></span></th>
            <th data-column="responsavel">Responsável <span class="sort-arrow"></span></th>
            <th data-column="estado">Estado <span class="sort-arrow"></span></th>
            <th>Status Confirmação</th>
            <?php if($_SESSION['permissao'] == 'Administrador'): ?>
                <th>Ações</th>
            <?php endif; ?>
        </tr>
    </thead>
    <tbody>
        <?php if ($result && mysqli_num_rows($result) > 0): ?>
            <?php while($row = mysqli_fetch_assoc($result)): ?>
            <tr>
                <?php if($_SESSION['permissao'] == 'Administrador'): ?>
                    <td><input type="checkbox" class="item-checkbox" data-item-id="<?php echo $row['id']; ?>" data-item-name="<?php echo htmlspecialchars($row['nome']); ?>" data-item-patrimonio="<?php echo htmlspecialchars($row['patrimonio_novo']); ?>"></td>
                <?php endif; ?>
                <td><?php echo $row['id']; ?></td>
                <td><a href="item_details.php?id=<?php echo $row['id']; ?>"><?php echo $row['nome']; ?></a></td>
                <td><?php echo $row['patrimonio_novo']; ?></td>
                <td><?php echo $row['patrimonio_secundario']; ?></td>
                <td><a href="local_itens.php?id=<?php echo $row['local_id']; ?>"><?php echo $row['local']; ?></a></td>
                <td><a href="usuario_itens.php?id=<?php echo $row['responsavel_id']; ?>"><?php echo $row['responsavel']; ?></a></td>
                <td class="editable-estado" data-item-id="<?php echo $row['id']; ?>" data-estado-atual="<?php echo htmlspecialchars($row['estado']); ?>">
                    <?php if($_SESSION['permissao'] == 'Administrador'): ?>
                        <span class="estado-value"><?php echo htmlspecialchars($row['estado']); ?></span>
                        <select class="estado-select" style="display: none;">
                            <option value="Em Uso" <?php echo ($row['estado'] == 'Em Uso') ? 'selected' : ''; ?>>Em Uso</option>
                            <option value="Ocioso" <?php echo ($row['estado'] == 'Ocioso') ? 'selected' : ''; ?>>Ocioso</option>
                            <option value="Manutenção" <?php echo ($row['estado'] == 'Manutenção') ? 'selected' : ''; ?>>Manutenção</option>
                            <option value="Inservível" <?php echo ($row['estado'] == 'Inservível') ? 'selected' : ''; ?>>Inservível</option>
                            <option value="Emprestado" <?php echo ($row['estado'] == 'Emprestado') ? 'selected' : ''; ?>>Emprestado</option>
                            <option value="Reservado" <?php echo ($row['estado'] == 'Reservado') ? 'selected' : ''; ?>>Reservado</option>
                        </select>
                        <span class="edit-icon" style="display: none;">✏️</span>
                    <?php else: ?>
                        <?php echo htmlspecialchars($row['estado']); ?>
                    <?php endif; ?>
                </td>
                <td style="white-space: nowrap;">
                    <?php
                        $status_confirmacao = $row['status_confirmacao'];
                        $badge_class = '';
                        $status_texto = $status_confirmacao;
                        if ($status_confirmacao == 'Pendente') {
                            $badge_class = 'badge-warning';
                        } elseif ($status_confirmacao == 'Confirmado') {
                            $badge_class = 'badge-success';
                        } elseif ($status_confirmacao == 'Nao Confirmado') {
                            $badge_class = 'badge-danger';
                            $status_texto = 'Não Conf.';
                        }
                    ?>
                    <span class="badge <?php echo $badge_class; ?>"><?php echo htmlspecialchars($status_texto); ?></span>
                </td>
                <?php if($_SESSION['permissao'] == 'Administrador'): ?>
                <td>
                    <a href="item_edit.php?id=<?php echo $row['id']; ?>" title="Editar" class="action-icon edit-icon"><i class="fas fa-edit"></i></a>
                    <?php if($row['status_confirmacao'] == 'Pendente'): ?>
                        <a href="item_cancel_transfer.php?id=<?php echo $row['id']; ?>" title="Desfazer Transferência" class="action-icon" style="color: #dc3545;" onclick="return confirm('Tem certeza que deseja desfazer esta transferência pendente? O status será definido como Não Confirmado.');"><i class="fas fa-undo"></i></a>
                    <?php endif; ?>
                    <a href="item_delete.php?id=<?php echo $row['id']; ?>" title="Excluir" class="action-icon delete-icon" onclick="return confirm('Tem certeza que deseja excluir este item?');"><i class="fas fa-trash"></i></a>
                </td>
                <?php endif; ?>
            </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="10">Nenhum item encontrado.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>

<div class="pagination-container">
    <?php if($total_paginas > 1): ?>
        <div class="pagination">
            <?php
            // Parâmetros para manter na URL
            $params = [];
            if(!empty($search_query)) $params['search_query'] = $search_query;
            if(!empty($search_by)) $params['search_by'] = $search_by;
            if(!empty($filtro_status)) $params['filtro_status'] = $filtro_status;
            if(!empty($filtro_estado)) $params['filtro_estado'] = $filtro_estado;
            if($filtro_disponivel !== '') $params['filtro_disponivel'] = $filtro_disponivel;
            $params['per_page'] = $itens_por_pagina;
            $query_string = http_build_query($params);
            $base_url = '?' . $query_string . ($query_string ? '&' : '') . 'pagina=';
            
            // Botão Primeira Página
            if($pagina_atual > 1): ?>
                <a href="<?php echo $base_url . '1'; ?>" class="pagination-btn">&laquo; Primeira</a>
                <a href="<?php echo $base_url . ($pagina_atual - 1); ?>" class="pagination-btn">&lsaquo; Anterior</a>
            <?php endif; ?>
            
            <?php
            // Lógica para mostrar números de página
            $inicio = max(1, $pagina_atual - 2);
            $fim = min($total_paginas, $pagina_atual + 2);
            
            // Ajustar para sempre mostrar 5 páginas quando possível
            if($fim - $inicio < 4) {
                if($inicio == 1) {
                    $fim = min($total_paginas, $inicio + 4);
                } else {
                    $inicio = max(1, $fim - 4);
                }
            }
            
            // Mostrar "..." se necessário
            if($inicio > 1): ?>
                <a href="<?php echo $base_url . '1'; ?>" class="pagination-btn">1</a>
                <?php if($inicio > 2): ?>
                    <span class="pagination-dots">...</span>
                <?php endif; ?>
            <?php endif; ?>
            
            <?php for($i = $inicio; $i <= $fim; $i++): ?>
                <?php if($i == $pagina_atual): ?>
                    <span class="pagination-btn active"><?php echo $i; ?></span>
                <?php else: ?>
                    <a href="<?php echo $base_url . $i; ?>" class="pagination-btn"><?php echo $i; ?></a>
                <?php endif; ?>
            <?php endfor; ?>
            
            <?php if($fim < $total_paginas): ?>
                <?php if($fim < $total_paginas - 1): ?>
                    <span class="pagination-dots">...</span>
                <?php endif; ?>
                <a href="<?php echo $base_url . $total_paginas; ?>" class="pagination-btn"><?php echo $total_paginas; ?></a>
            <?php endif; ?>
            
            <?php if($pagina_atual < $total_paginas): ?>
                <a href="<?php echo $base_url . ($pagina_atual + 1); ?>" class="pagination-btn">Próxima &rsaquo;</a>
                <a href="<?php echo $base_url . $total_paginas; ?>" class="pagination-btn">Última &raquo;</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Modal de Movimentação -->
<div id="movimentarModal" class="modal">
    <div class="modal-content">
        <span class="close-button">&times;</span>
        <h3>Movimentar Itens</h3>
        <p>Você está movimentando os seguintes itens:</p>
        <div class="items-scroll-container">
            <ul id="itemsToMoveList"></ul>
        </div>
        <hr>
        <form id="movimentarForm">
            <div class="form-group autocomplete-container">
                <label for="searchLocal">Para onde o equipamento vai? (Novo Local)</label>
                <input type="text" id="searchLocal" name="search_local" class="form-control" placeholder="Digite para pesquisar..." required>
                <input type="hidden" id="novoLocalId" name="novo_local_id">
                <div id="localSuggestions" class="suggestions-list"></div>
            </div>
            <div class="form-group autocomplete-container">
                <label for="searchResponsavel">Para Quem? (Novo Responsável)</label>
                <input type="text" id="searchResponsavel" name="search_responsavel" class="form-control" placeholder="Digite para pesquisar..." required>
                <input type="hidden" id="novoResponsavelId" name="novo_responsavel_id">
                <div id="responsavelSuggestions" class="suggestions-list"></div>
            </div>
            <button type="submit" class="btn btn-primary">Confirmar Movimentação</button>
        </form>
    </div>
</div>

<script>
// Cache buster: v3.0
var searchTimeout = null;

function autoSearch(input) {
    clearTimeout(searchTimeout);
    var searchTerm = input.value;
    var form = input.form;
    
    searchTimeout = setTimeout(function() {
        if (searchTerm.length >= 3 || searchTerm.length === 0) {
            form.submit();
        }
    }, 500);
}

function changeItemsPerPage(perPage) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', perPage);
    url.searchParams.set('pagina', '1');
    window.location.href = url.toString();
}

document.addEventListener('DOMContentLoaded', function() {
    // Restaurar foco no campo de pesquisa após reload
    var searchInput = document.getElementById('searchInput');
    if (searchInput && searchInput.value.length > 0) {
        searchInput.focus();
        var len = searchInput.value.length;
        searchInput.setSelectionRange(len, len);
    }
    
    // --- Lógica de Movimentação com Autocomplete ---
    const movimentarBtn = document.getElementById('movimentarBtn');
    const modal = document.getElementById('movimentarModal');
    const closeBtn = modal.querySelector('.close-button');
    const itemsToMoveList = document.getElementById('itemsToMoveList');
    const movimentarForm = document.getElementById('movimentarForm');

    const searchLocalInput = document.getElementById('searchLocal');
    const novoLocalIdInput = document.getElementById('novoLocalId');
    const localSuggestions = document.getElementById('localSuggestions');

    const searchResponsavelInput = document.getElementById('searchResponsavel');
    const novoResponsavelIdInput = document.getElementById('novoResponsavelId');
    const responsavelSuggestions = document.getElementById('responsavelSuggestions');

    // Função genérica para busca com autocomplete
    function setupAutocomplete(inputEl, suggestionsEl, hiddenIdEl, searchUrl) {
        inputEl.addEventListener('input', function() {
            const searchTerm = this.value;
            suggestionsEl.innerHTML = '';
            hiddenIdEl.value = ''; // Limpa o ID ao digitar

            if (searchTerm.length < 3) {
                suggestionsEl.style.display = 'none';
                return;
            }

            fetch(`${searchUrl}?term=${searchTerm}`)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        console.error(data.error);
                        return;
                    }
                    if (data.length > 0) {
                        data.forEach(item => {
                            const div = document.createElement('div');
                            div.textContent = item.nome;
                            div.dataset.id = item.id;
                            div.addEventListener('click', function() {
                                inputEl.value = this.textContent;
                                hiddenIdEl.value = this.dataset.id;
                                suggestionsEl.innerHTML = '';
                                suggestionsEl.style.display = 'none';
                            });
                            suggestionsEl.appendChild(div);
                        });
                        suggestionsEl.style.display = 'block';
                    } else {
                        suggestionsEl.style.display = 'none';
                    }
                })
                .catch(error => console.error('Erro no autocomplete:', error));
        });
         // Esconder sugestões se clicar fora
        document.addEventListener('click', function(e) {
            if (e.target !== inputEl) {
                suggestionsEl.style.display = 'none';
            }
        });
    }

    setupAutocomplete(searchLocalInput, localSuggestions, novoLocalIdInput, 'api/search_locais.php');
    setupAutocomplete(searchResponsavelInput, responsavelSuggestions, novoResponsavelIdInput, 'api/search_usuarios.php');


    // --- Lógica de Abrir/Fechar a Modal (semelhante ao anterior) ---
    movimentarBtn.addEventListener('click', function() {
        // ... (código para popular a lista de itens a movimentar) ...
        itemsToMoveList.innerHTML = '';
        const selectedItems = Array.from(document.querySelectorAll('.item-checkbox')).filter(cb => cb.checked);
        
        if(selectedItems.length === 0) {
            alert('Por favor, selecione pelo menos um item para movimentar.');
            return;
        }

        selectedItems.forEach(item => {
            const li = document.createElement('li');
            const itemName = item.getAttribute('data-item-name');
            const itemPatrimonio = item.getAttribute('data-item-patrimonio');
            li.textContent = `${itemName} (Patrimônio: ${itemPatrimonio})`;
            itemsToMoveList.appendChild(li);
        });

        modal.style.display = 'flex';
    });

    const closeModal = () => {
        modal.style.display = 'none';
        movimentarForm.reset();
        localSuggestions.innerHTML = '';
        responsavelSuggestions.innerHTML = '';
    };

    closeBtn.addEventListener('click', closeModal);
    window.addEventListener('click', (event) => {
        if (event.target == modal) {
            closeModal();
        }
    });

    // --- Lógica de Submissão do Formulário ---
    movimentarForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const selectedItemIds = Array.from(document.querySelectorAll('.item-checkbox')).filter(cb => cb.checked).map(cb => cb.getAttribute('data-item-id'));

        if (selectedItemIds.length === 0) {
            alert('Nenhum item selecionado.');
            return;
        }
        if (!novoLocalIdInput.value || !novoResponsavelIdInput.value) {
            alert('Por favor, selecione um novo local e um novo responsável a partir das sugestões.');
            return;
        }

        const data = {
            item_ids: selectedItemIds,
            novo_local_id: novoLocalIdInput.value,
            novo_responsavel_id: novoResponsavelIdInput.value
        };

        fetch('api/movimentar_itens.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        })
        .then(response => response.json())
        .then(result => {
            alert(result.message);
            if (result.success) {
                closeModal();
                location.reload();
            }
        })
        .catch(error => {
            console.error('Erro:', error);
            alert('Ocorreu um erro ao tentar movimentar os itens.');
        });
    });
    
    // --- Lógica de Seleção e Botão de Movimentar/Excluir (existente) ---
    const selectAllCheckbox = document.getElementById('selectAll');
    const itemCheckboxes = document.querySelectorAll('.item-checkbox');
    const excluirBtn = document.getElementById('excluirBtn');
    const disponibilizarBtn = document.getElementById('disponibilizarBtn');
    const bulkActions = document.getElementById('bulkActions');

    function toggleActionButtons() {
        const anyChecked = Array.from(itemCheckboxes).some(cb => cb.checked);
        movimentarBtn.style.display = 'inline-block';
        disponibilizarBtn.style.display = 'inline-block';
        excluirBtn.style.display = 'inline-block';
        bulkActions.style.display = anyChecked ? 'flex' : 'none';
    }

    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            itemCheckboxes.forEach(cb => cb.checked = this.checked);
            toggleActionButtons();
        });
    }

    itemCheckboxes.forEach(cb => {
        cb.addEventListener('change', toggleActionButtons);
    });

    // --- Lógica de Disponibilizar para Empréstimo ---
    disponibilizarBtn.addEventListener('click', function() {
        const selectedItems = Array.from(document.querySelectorAll('.item-checkbox')).filter(cb => cb.checked);
        
        if(selectedItems.length === 0) {
            alert('Por favor, selecione pelo menos um item.');
            return;
        }

        if(!confirm(`Deseja disponibilizar ${selectedItems.length} item(ns) para empréstimo?`)) {
            return;
        }

        const selectedItemIds = selectedItems.map(item => item.getAttribute('data-item-id'));

        fetch('api/disponibilizar_emprestimo.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ item_ids: selectedItemIds, disponivel: true })
        })
        .then(response => response.json())
        .then(result => {
            alert(result.message);
            if (result.success) {
                location.reload();
            }
        })
        .catch(error => {
            console.error('Erro:', error);
            alert('Ocorreu um erro ao tentar disponibilizar os itens.');
        });
    });

    // --- Lógica de Exclusão em Massa ---
    excluirBtn.addEventListener('click', function() {
        const selectedItems = Array.from(document.querySelectorAll('.item-checkbox')).filter(cb => cb.checked);
        
        if(selectedItems.length === 0) {
            alert('Por favor, selecione pelo menos um item para excluir.');
            return;
        }

        // Confirmar a exclusão
        if(!confirm(`Tem certeza que deseja excluir ${selectedItems.length} item(s)? Esta ação não pode ser desfeita.`)) {
            return;
        }

        // Obter os IDs dos itens selecionados
        const selectedItemIds = selectedItems.map(item => item.getAttribute('data-item-id'));

        // Enviar solicitação para excluir os itens
        fetch('excluir_itens_em_massa.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ item_ids: selectedItemIds })
        })
        .then(response => response.json())
        .then(result => {
            alert(result.message);
            if (result.success) {
                // Recarregar a página para atualizar a lista
                location.reload();
            }
        })
        .catch(error => {
            console.error('Erro:', error);
            alert('Ocorreu um erro ao tentar excluir os itens.');
        });
    });
    
    // --- Lógica para mostrar/ocultar seção de relatório ---
    const mostrarRelatorioBtn = document.getElementById('mostrarRelatorioBtn');
    const ocultarRelatorioBtn = document.getElementById('ocultarRelatorioBtn');
    const relatorioSection = document.getElementById('relatorioSection');
    
    if (mostrarRelatorioBtn && ocultarRelatorioBtn && relatorioSection) {
        mostrarRelatorioBtn.addEventListener('click', function() {
            relatorioSection.style.display = 'block';
            this.style.display = 'none';
        });
        
        ocultarRelatorioBtn.addEventListener('click', function() {
            relatorioSection.style.display = 'none';
            mostrarRelatorioBtn.style.display = 'inline-block';
        });
    }
    
    // --- Lógica para adicionar itens selecionados ao formulário de PDF ---
    const pdfForm = document.querySelector('form[action="gerar_pdf_itens.php"]');
    if (pdfForm) {
        pdfForm.addEventListener('submit', function(e) {
            // Remover campos hidden de itens selecionados anteriores, se existirem
            const existingItemInputs = pdfForm.querySelectorAll('input[name="selected_item_ids[]"]');
            existingItemInputs.forEach(input => input.remove());
            
            // Obter itens selecionados
            const selectedItems = Array.from(document.querySelectorAll('.item-checkbox')).filter(cb => cb.checked);
            
            // Se houver itens selecionados, adicionar como campos hidden
            if (selectedItems.length > 0) {
                selectedItems.forEach(item => {
                    const itemId = item.getAttribute('data-item-id');
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'selected_item_ids[]';
                    hiddenInput.value = itemId;
                    pdfForm.appendChild(hiddenInput);
                });
            }
        });
    }
    
    // Pesquisa automática agora usa oninput inline no HTML
    
    // --- Lógica de ordenação de colunas ---
    const sortableHeaders = document.querySelectorAll('th[data-column]');
    let currentSortColumn = null;
    let currentSortDirection = 'asc';
    
    // Função para obter o valor da célula
    function getCellValue(tr, idx) {
        const cell = tr.children[idx];
        // Se for um link, retorna o texto do link
        const link = cell.querySelector('a');
        if (link) {
            return link.textContent || link.innerText || '';
        }
        // Se for um elemento com classe badge, retorna o texto do badge
        const badge = cell.querySelector('.badge');
        if (badge) {
            return badge.textContent || badge.innerText || '';
        }
        // Caso contrário, retorna o conteúdo da célula
        return cell.textContent || cell.innerText || '';
    }
    
    // Função de comparação
    function comparer(idx, asc) {
        return function(a, b) {
            const v1 = getCellValue(asc ? a : b, idx);
            const v2 = getCellValue(asc ? b : a, idx);
            
            // Verificar se são números
            const num1 = parseFloat(v1);
            const num2 = parseFloat(v2);
            
            // Se ambos forem números válidos, comparar como números
            if (!isNaN(num1) && !isNaN(num2)) {
                return num1 - num2;
            }
            
            // Caso contrário, comparar como strings
            return v1.toString().localeCompare(v2.toString());
        };
    }
    
    sortableHeaders.forEach(header => {
        // Adicionar seta padrão para todas as colunas
        const arrow = header.querySelector('.sort-arrow');
        if (arrow) {
            arrow.classList.add('none');
        }
        
        header.style.cursor = 'pointer';
        header.addEventListener('click', () => {
            const table = header.closest('table');
            const tbody = table.querySelector('tbody');
            const columnIndex = Array.from(header.parentNode.children).indexOf(header);
            
            // Remover classes de ordenação de todas as setas
            document.querySelectorAll('.sort-arrow').forEach(arrow => {
                arrow.classList.remove('up', 'down');
                arrow.classList.add('none');
            });
            
            // Determinar a direção da ordenação
            if (currentSortColumn === columnIndex) {
                currentSortDirection = currentSortDirection === 'asc' ? 'desc' : 'asc';
            } else {
                currentSortDirection = 'asc';
                currentSortColumn = columnIndex;
            }
            
            // Atualizar a seta da coluna clicada
            const clickedArrow = header.querySelector('.sort-arrow');
            if (clickedArrow) {
                clickedArrow.classList.remove('none');
                if (currentSortDirection === 'asc') {
                    clickedArrow.classList.add('up');
                } else {
                    clickedArrow.classList.add('down');
                }
            }
            
            // Ordenar as linhas
            const rows = Array.from(tbody.querySelectorAll('tr'));
            rows.sort(comparer(columnIndex, currentSortDirection === 'asc'));
            
            // Reordenar as linhas no tbody
            rows.forEach(row => tbody.appendChild(row));
        });
    });
    
    // --- Lógica de Edição Inline do Estado ---
    // Esta seção implementa a funcionalidade que permite ao administrador
    // editar o estado de um item diretamente na tabela, sem precisar
    // acessar a página de edição do item.
    <?php if($_SESSION['permissao'] == 'Administrador'): ?>
    // Seleciona todas as células da tabela que contêm o estado do item
    const editableEstados = document.querySelectorAll('.editable-estado');
    
    // Para cada célula, configura os event listeners para a edição inline
    editableEstados.forEach(cell => {
        // Elementos dentro da célula
        const estadoValue = cell.querySelector('.estado-value'); // Span que mostra o valor atual
        const estadoSelect = cell.querySelector('.estado-select'); // Select para escolher o novo valor
        const editIcon = cell.querySelector('.edit-icon'); // Ícone de edição (lápis)
        
        // Mostrar o ícone de edição ao passar o mouse sobre a célula
        // Isso fornece uma dica visual de que o campo é editável
        cell.addEventListener('mouseenter', () => {
            editIcon.style.display = 'inline';
        });
        
        // Esconder o ícone de edição ao retirar o mouse da célula
        // Mas apenas se não estiver em modo de edição
        cell.addEventListener('mouseleave', () => {
            if (estadoSelect.style.display === 'none') {
                editIcon.style.display = 'none';
            }
        });
        
        // Clique no valor do estado para iniciar a edição
        // Esconde o texto e mostra o select e o ícone de edição
        estadoValue.addEventListener('click', () => {
            estadoValue.style.display = 'none';
            estadoSelect.style.display = 'inline';
            editIcon.style.display = 'none';
            estadoSelect.focus(); // Coloca o foco no select para facilitar a seleção
        });
        
        // Clique fora do select para finalizar a edição
        // Se o usuário clicar em qualquer lugar da página fora da célula de edição,
        // a edição será finalizada
        document.addEventListener('click', (event) => {
            if (!cell.contains(event.target) && estadoSelect.style.display === 'inline') {
                finishEditing(cell, estadoValue, estadoSelect);
            }
        });
        
        // Pressionar Enter no select para finalizar a edição
        // Oferece uma alternativa ao clique fora para confirmar a edição
        estadoSelect.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                finishEditing(cell, estadoValue, estadoSelect);
            }
        });
    });
    
    /**
     * Função para finalizar a edição do estado do item
     * 
     * Esta função coleta o novo valor selecionado, envia uma requisição AJAX
     * para atualizar o banco de dados e atualiza a interface do usuário com
     * o novo valor.
     * 
     * @param {HTMLElement} cell - A célula da tabela que está sendo editada
     * @param {HTMLElement} estadoValue - O elemento span que mostra o valor do estado
     * @param {HTMLElement} estadoSelect - O elemento select para escolher o novo estado
     */
    function finishEditing(cell, estadoValue, estadoSelect) {
        // Obter o ID do item e o novo estado selecionado
        const itemId = cell.getAttribute('data-item-id');
        const novoEstado = estadoSelect.value;
        const estadoAtual = cell.getAttribute('data-estado-atual');
        // Obter o ícone de edição
        const editIcon = cell.querySelector('.edit-icon');
        
        // Se o valor não mudou, apenas voltar ao modo de visualização
        // Isso evita requisições desnecessárias ao servidor
        if (novoEstado === estadoAtual) {
            estadoValue.style.display = 'inline';
            estadoSelect.style.display = 'none';
            editIcon.style.display = 'none';
            return;
        }
        
        // Enviar requisição AJAX para atualizar o estado
        // Utiliza fetch API para enviar os dados de forma assíncrona
        fetch('api/update_estado_item.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            // Codifica os dados para envio no formato application/x-www-form-urlencoded
            body: `item_id=${encodeURIComponent(itemId)}&novo_estado=${encodeURIComponent(novoEstado)}`
        })
        .then(response => response.json()) // Converte a resposta para JSON
        .then(result => {
            if (result.success) {
                // Sucesso: Atualizar a interface com o novo valor
                estadoValue.textContent = novoEstado;
                cell.setAttribute('data-estado-atual', novoEstado);
                alert('Estado atualizado com sucesso!');
            } else {
                // Erro: Reverter para o valor anterior e mostrar mensagem de erro
                estadoSelect.value = estadoAtual;
                alert('Erro ao atualizar o estado: ' + result.message);
            }
            
            // Voltar ao modo de visualização
            estadoValue.style.display = 'inline';
            estadoSelect.style.display = 'none';
            editIcon.style.display = 'none';
        })
        .catch(error => {
            // Erro de rede ou outro erro inesperado
            console.error('Erro:', error);
            // Reverter para o valor anterior
            estadoSelect.value = estadoAtual;
            alert('Ocorreu um erro ao tentar atualizar o estado.');
            
            // Voltar ao modo de visualização
            estadoValue.style.display = 'inline';
            estadoSelect.style.display = 'none';
            editIcon.style.display = 'none';
        });
    }
    <?php endif; ?>
});
</script>

<style>
.items-scroll-container {
    max-height: 300px;
    overflow-y: auto;
    border: 1px solid #ddd;
    padding: 10px;
    margin: 10px 0;
    background: #f9f9f9;
    border-radius: 4px;
}

.items-scroll-container ul {
    margin: 0;
    padding-left: 20px;
}

.items-scroll-container li {
    padding: 5px 0;
}

.pagination-controls {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 20px 0;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 5px;
}

.items-per-page {
    display: flex;
    align-items: center;
    gap: 10px;
}

.items-per-page label {
    font-weight: 600;
    color: #495057;
}

.items-per-page select {
    padding: 5px 10px;
    border: 1px solid #ced4da;
    border-radius: 4px;
    background: white;
    font-size: 14px;
}

.pagination-info {
    color: #6c757d;
    font-size: 14px;
    font-weight: 500;
}

.pagination-container {
    display: flex;
    justify-content: center;
    margin: 30px 0;
}

.pagination {
    display: flex;
    align-items: center;
    gap: 5px;
}

.pagination-btn {
    display: inline-block;
    padding: 8px 12px;
    text-decoration: none;
    border: 1px solid #dee2e6;
    color: #007bff;
    background: white;
    border-radius: 4px;
    font-size: 14px;
    transition: all 0.2s;
}

.pagination-btn:hover {
    background: #e9ecef;
    border-color: #adb5bd;
    text-decoration: none;
}

.pagination-btn.active {
    background: #007bff;
    color: white;
    border-color: #007bff;
    font-weight: 600;
}

.pagination-dots {
    padding: 8px 4px;
    color: #6c757d;
}

@media (max-width: 768px) {
    .pagination-controls {
        flex-direction: column;
        gap: 15px;
        text-align: center;
    }
    
    .pagination {
        flex-wrap: wrap;
        justify-content: center;
    }
    
    .pagination-btn {
        padding: 6px 10px;
        font-size: 13px;
    }
}
</style>

<?php
mysqli_close($link);
require_once 'includes/footer.php';
?>