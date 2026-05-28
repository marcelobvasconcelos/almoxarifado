<?php
require_once 'includes/header.php';
require_once 'config/db.php';

// --- CONFIGURAÇÕES DE PAGINAÇÃO E PESQUISA ---
$itens_por_pagina_opcoes = [10, 25, 50, 100, 200];
$itens_por_pagina = isset($_GET['per_page']) && in_array((int)$_GET['per_page'], $itens_por_pagina_opcoes) ? (int)$_GET['per_page'] : 50;
$pagina_atual = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$offset = ($pagina_atual - 1) * $itens_por_pagina;

// Variáveis de pesquisa
$search_query = isset($_GET['search_query']) ? $_GET['search_query'] : '';
$search_date = isset($_GET['search_date']) ? $_GET['search_date'] : '';

// Variáveis de ordenação
$order_by = isset($_GET['order_by']) ? $_GET['order_by'] : 'data_movimentacao';
$order_dir = isset($_GET['order_dir']) && $_GET['order_dir'] == 'ASC' ? 'ASC' : 'DESC';

// Mapeamento de colunas permitidas
$allowed_columns = [
    'id' => 'm.id',
    'item' => 'i.nome',
    'origem' => 'lo.nome',
    'usuario_origem' => 'u_ant.nome',
    'destino' => 'ld.nome',
    'usuario_destino' => 'u_resp.nome',
    'admin' => 'u_admin.nome',
    'data_movimentacao' => 'm.data_movimentacao'
];

$order_column = isset($allowed_columns[$order_by]) ? $allowed_columns[$order_by] : 'm.data_movimentacao';

// --- EXECUÇÃO DAS CONSULTAS COM PDO ---
try {
    // Filtro de permissão: usuários não-admin só veem suas movimentações
    $user_id = $_SESSION['id'];
    $is_admin = ($_SESSION['permissao'] == 'Administrador');
    
    // Construir WHERE clause para pesquisa
    $where_search = "";
    $search_params = [];
    
    // Filtro de permissão
    if (!$is_admin) {
        $where_search = " WHERE (m.usuario_anterior_id = ? OR m.usuario_destino_id = ?)";
        $search_params = [$user_id, $user_id];
    }
    
    if (!empty($search_query)) {
        $search_term = '%' . $search_query . '%';
        $where_search .= ($where_search == "" ? " WHERE" : " AND") . " (i.nome LIKE ? OR lo.nome LIKE ? OR ld.nome LIKE ? OR u_ant.nome LIKE ? OR u_dest.nome LIKE ? OR m.justificativa_usuario LIKE ?)";
        $search_params = array_merge($search_params, [$search_term, $search_term, $search_term, $search_term, $search_term, $search_term]);
    }
    
    if (!empty($search_date)) {
        $where_search .= ($where_search == "" ? " WHERE" : " AND") . " DATE(m.data_movimentacao) = ?";
        $search_params[] = $search_date;
    }
    
    // Consulta com filtros aplicados
    // Modificado para adicionar "(Excluído)" ao nome se o status for 'excluido'
    $sql_simple = "SELECT m.*, i.nome as item_nome, lo.nome as origem_nome, ld.nome as destino_nome, 
                   IF(u_dest.status = 'excluido', CONCAT(u_dest.nome, ' (Excluído)'), u_dest.nome) as usuario_destino_nome, 
                   IF(u_ant.status = 'excluido', CONCAT(u_ant.nome, ' (Excluído)'), u_ant.nome) as usuario_origem_nome,
                   IF(u_admin.status = 'excluido', CONCAT(u_admin.nome, ' (Excluído)'), u_admin.nome) as admin_nome
                   FROM movimentacoes m 
                   LEFT JOIN itens i ON m.item_id = i.id
                   LEFT JOIN locais lo ON m.local_origem_id = lo.id
                   LEFT JOIN locais ld ON m.local_destino_id = ld.id
                   LEFT JOIN usuarios u_dest ON m.usuario_destino_id = u_dest.id
                   LEFT JOIN usuarios u_ant ON m.usuario_anterior_id = u_ant.id
                   LEFT JOIN usuarios u_admin ON m.usuario_id = u_admin.id
                   $where_search
                   ORDER BY $order_column $order_dir LIMIT ? OFFSET ?";
    
    $stmt = $pdo->prepare($sql_simple);
    $param_index = 1;
    foreach($search_params as $param) {
        $stmt->bindValue($param_index++, $param);
    }
    $stmt->bindValue($param_index++, (int)$itens_por_pagina, PDO::PARAM_INT);
    $stmt->bindValue($param_index, (int)$offset, PDO::PARAM_INT);
    $stmt->execute();
    $movimentacoes_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Contar total para paginação com filtros
    $sql_count = "SELECT COUNT(*) FROM movimentacoes m 
                  LEFT JOIN itens i ON m.item_id = i.id
                  LEFT JOIN locais lo ON m.local_origem_id = lo.id
                  LEFT JOIN locais ld ON m.local_destino_id = ld.id
                  LEFT JOIN usuarios u_dest ON m.usuario_destino_id = u_dest.id
                  LEFT JOIN usuarios u_ant ON m.usuario_anterior_id = u_ant.id
                  $where_search";
    $stmt_count = $pdo->prepare($sql_count);
    foreach($search_params as $index => $param) {
        $stmt_count->bindValue($index + 1, $param);
    }
    $stmt_count->execute();
    $total_movimentacoes = $stmt_count->fetchColumn();
    $total_paginas = ceil($total_movimentacoes / $itens_por_pagina);
    
    // Reformatar para compatibilidade
    $movimentacoes = [];
    foreach($movimentacoes_raw as $row) {
        $movimentacoes[] = [
            'id' => $row['id'],
            'item_id' => $row['item_id'],
            'item' => $row['item_nome'],
            'origem_id' => $row['local_origem_id'],
            'origem' => $row['origem_nome'],
            'destino_id' => $row['local_destino_id'],
            'destino' => $row['destino_nome'],
            'usuario_origem_id' => $row['usuario_anterior_id'],
            'usuario_origem' => $row['usuario_origem_nome'],
            'usuario_destino_id' => $row['usuario_destino_id'] ?? null,
            'usuario_destino' => $row['usuario_destino_nome'],
            'data_movimentacao' => $row['data_movimentacao'],
            'admin_nome' => $row['admin_nome']
        ];
    }
    
} catch (Exception $e) {
    $total_movimentacoes = 0;
    $total_paginas = 0;
    $movimentacoes = [];
    echo "<div class='alert alert-danger'>Erro: " . $e->getMessage() . "</div>";
}

?>

<h2>Registro de movimentações</h2>

<div class="controls-container">
    <div class="search-form">
        <form action="" method="GET">
            <div class="search-input">
                <input type="text" name="search_query" id="searchInput" placeholder="Pesquisar em qualquer campo..." value="<?php echo htmlspecialchars($search_query); ?>">
                <input type="date" name="search_date" value="<?php echo htmlspecialchars($search_date); ?>">
                <input type="hidden" name="per_page" value="<?php echo $itens_por_pagina; ?>">
                <button type="submit" class="btn-custom"><i class="fas fa-search"></i></button>
            </div>
        </form>
    </div>
    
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
    </div>
</div>

<?php
function getSortUrl($column) {
    global $order_by, $order_dir, $search_query, $search_date, $itens_por_pagina;
    $new_dir = ($order_by == $column && $order_dir == 'ASC') ? 'DESC' : 'ASC';
    $params = ['order_by' => $column, 'order_dir' => $new_dir, 'per_page' => $itens_por_pagina];
    if($search_query) $params['search_query'] = $search_query;
    if($search_date) $params['search_date'] = $search_date;
    return '?' . http_build_query($params);
}

function getSortIcon($column) {
    global $order_by, $order_dir;
    if($order_by == $column) {
        return $order_dir == 'ASC' ? ' &#9650;' : ' &#9660;';
    }
    return '';
}
?>

<table class="table-striped table-hover">
    <thead>
        <tr>
            <th><a href="<?php echo getSortUrl('id'); ?>" class="sort-link">ID<?php echo getSortIcon('id'); ?></a></th>
            <th><a href="<?php echo getSortUrl('item'); ?>" class="sort-link">Item<?php echo getSortIcon('item'); ?></a></th>
            <th><a href="<?php echo getSortUrl('origem'); ?>" class="sort-link">Local de Origem<?php echo getSortIcon('origem'); ?></a></th>
            <th><a href="<?php echo getSortUrl('usuario_origem'); ?>" class="sort-link">Usuário de Origem<?php echo getSortIcon('usuario_origem'); ?></a></th>
            <th><a href="<?php echo getSortUrl('destino'); ?>" class="sort-link">Local de Destino<?php echo getSortIcon('destino'); ?></a></th>
            <th><a href="<?php echo getSortUrl('usuario_destino'); ?>" class="sort-link">Usuário de Destino<?php echo getSortIcon('usuario_destino'); ?></a></th>
            <th style="max-width: 120px; white-space: normal; text-align: center;"><a href="<?php echo getSortUrl('admin'); ?>" class="sort-link">Movimentado<br>por<?php echo getSortIcon('admin'); ?></a></th>
            <th><a href="<?php echo getSortUrl('data_movimentacao'); ?>" class="sort-link">Data<?php echo getSortIcon('data_movimentacao'); ?></a></th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($movimentacoes)): ?>
            <?php foreach($movimentacoes as $row): ?>
            <tr>
                <td><?php echo $row['id']; ?></td>
                <td><?php echo $row['item'] ? '<a href="item_details.php?id=' . $row['item_id'] . '">' . htmlspecialchars($row['item']) . '</a>' : 'Item não encontrado'; ?></td>
                <td><?php echo $row['origem'] ? '<a href="local_itens.php?id=' . $row['origem_id'] . '">' . htmlspecialchars($row['origem']) . '</a>' : 'Local não encontrado'; ?></td>
                <td>
                    <?php if($row['usuario_origem']): ?>
                        <a href="usuario_itens.php?id=<?php echo $row['usuario_origem_id']; ?>"><?php echo htmlspecialchars($row['usuario_origem']); ?></a>
                    <?php else: ?>
                        1º cadastro
                    <?php endif; ?>
                </td>
                <td><?php echo $row['destino'] ? '<a href="local_itens.php?id=' . $row['destino_id'] . '">' . htmlspecialchars($row['destino']) . '</a>' : 'Local não encontrado'; ?></td>
                <td><?php echo $row['usuario_destino'] ? '<a href="usuario_itens.php?id=' . $row['usuario_destino_id'] . '">' . htmlspecialchars($row['usuario_destino']) . '</a>' : 'Usuário não encontrado'; ?></td>
                <td style="max-width: 120px;"><?php echo $row['admin_nome'] ? '<span class="badge badge-info">' . htmlspecialchars($row['admin_nome']) . '</span>' : '<span class="badge badge-secondary">-</span>'; ?></td>
                <td><?php echo date('d/m/Y H:i', strtotime($row['data_movimentacao'])); ?></td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="8" class="text-center">Nenhuma movimentação encontrada.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>

<div class="pagination-container">
    <?php if($total_paginas > 1): ?>
        <div class="pagination">
            <?php
            $params = [];
            if(!empty($search_query)) $params['search_query'] = $search_query;
            if(!empty($search_date)) $params['search_date'] = $search_date;
            $params['per_page'] = $itens_por_pagina;
            $params['order_by'] = $order_by;
            $params['order_dir'] = $order_dir;
            $query_string = http_build_query($params);
            $base_url = '?' . $query_string . ($query_string ? '&' : '') . 'pagina=';
            
            if($pagina_atual > 1): ?>
                <a href="<?php echo $base_url . '1'; ?>" class="pagination-btn">&laquo; Primeira</a>
                <a href="<?php echo $base_url . ($pagina_atual - 1); ?>" class="pagination-btn">&lsaquo; Anterior</a>
            <?php endif; ?>
            
            <?php
            $inicio = max(1, $pagina_atual - 2);
            $fim = min($total_paginas, $pagina_atual + 2);
            if($fim - $inicio < 4) {
                if($inicio == 1) {
                    $fim = min($total_paginas, $inicio + 4);
                } else {
                    $inicio = max(1, $fim - 4);
                }
            }
            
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

<script>
let searchTimeout;
const searchInput = document.getElementById('searchInput');

searchInput.addEventListener('input', function() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(function() {
        const form = searchInput.closest('form');
        form.submit();
    }, 500);
});

function changeItemsPerPage(value) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', value);
    url.searchParams.delete('pagina');
    window.location = url;
}
</script>

<style>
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

.badge {
    padding: 5px 10px;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 500;
    word-wrap: break-word;
    white-space: normal;
    display: inline-block;
    max-width: 100%;
}

.badge-info {
    background: #17a2b8;
    color: white;
}

.badge-secondary {
    background: #6c757d;
    color: white;
}

.sort-link {
    color: inherit;
    text-decoration: none;
    display: block;
    cursor: pointer;
}

.sort-link:hover {
    color: #007bff;
    text-decoration: underline;
}
</style>

<?php require_once 'includes/footer.php'; ?>