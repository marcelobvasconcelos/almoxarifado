<?php
require_once 'includes/header.php';
require_once 'config/db.php';

// Configurações de paginação para lazy loading
$itens_por_pagina = 50;
$offset = 0;

// Variáveis de pesquisa
$search_query = isset($_GET['search_query']) ? $_GET['search_query'] : '';

$total_locais = 0;
$sql_count = "";
$sql_fetch = "";
$params = [];
$param_types = "";

// Separar parâmetros de status de feedback dos parâmetros de filtro
$status_filter = 'aprovado'; // Default
if(isset($_GET['status']) && !in_array($_GET['status'], ['local_adicionado', 'local_editado', 'local_excluido'])){
    $status_filter = $_GET['status'];
}

$where_clause = "";

if ($_SESSION['permissao'] == 'Visualizador') {
    $usuario_id = $_SESSION['id'];
    $where_clause = " WHERE i.responsavel_id = ? AND l.status = 'aprovado'";
    
    // Adiciona condição de pesquisa, se houver
    if (!empty($search_query)) {
        $where_clause .= " AND l.nome LIKE ?";
        $params[] = '%' . $search_query . '%';
        $param_types .= "s";
    }
    
    $sql_count = "SELECT COUNT(DISTINCT l.id) FROM locais l JOIN itens i ON l.id = i.local_id" . $where_clause;
    $sql_fetch = "SELECT DISTINCT l.id, l.nome, l.status FROM locais l JOIN itens i ON l.id = i.local_id" . $where_clause;
    $params = array_merge([$usuario_id], $params);
    $param_types = "i" . $param_types;
} else { // Administrador e Gestor podem ver todos os locais aprovados por padrão, ou filtrar
    $sql_count = "SELECT COUNT(*) FROM locais";
    $sql_fetch = "SELECT id, nome, status, solicitado_por FROM locais";

    // Adiciona condições de filtro
    $conditions = [];
    if ($status_filter != 'todos') {
        $conditions[] = "status = ?";
        $params[] = $status_filter;
        $param_types = "s";
    }
    
    // Adiciona condição de pesquisa, se houver
    if (!empty($search_query)) {
        $conditions[] = "nome LIKE ?";
        $params[] = '%' . $search_query . '%';
        $param_types .= "s";
    }
    
    if (!empty($conditions)) {
        $where_clause = " WHERE " . implode(" AND ", $conditions);
    }
    
    $sql_count .= $where_clause;
    $sql_fetch .= $where_clause;
}

// Adiciona limites para o carregamento inicial (offset 0)
$sql_fetch .= " ORDER BY nome ASC LIMIT ? OFFSET ?";

// Consulta para contagem total
if($stmt_count = mysqli_prepare($link, $sql_count)){
    if (!empty($params)) {
        $refs = [];
        foreach($params as $key => $value)
            $refs[$key] = &$params[$key];
        call_user_func_array('mysqli_stmt_bind_param', array_merge([$stmt_count, $param_types], $refs));
    }
    mysqli_stmt_execute($stmt_count);
    $result_count = mysqli_stmt_get_result($stmt_count);
    $total_locais = mysqli_fetch_row($result_count)[0];
    mysqli_stmt_close($stmt_count);
}

// Consulta para os locais da página atual
if($stmt = mysqli_prepare($link, $sql_fetch)){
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
    $result = false;
}

?>

<h2>Locais de Armazenamento</h2>

<?php 
if(isset($_GET['status']) && isset($_GET['nome'])): 
    $nome_local = htmlspecialchars($_GET['nome']);
    $status = $_GET['status'];
?>
    <?php if($status == 'local_adicionado'): ?>
        <div class="alert alert-success">
            <strong>Sucesso!</strong> Local "<?php echo $nome_local; ?>" foi adicionado com sucesso!
        </div>
    <?php elseif($status == 'local_editado'): ?>
        <div class="alert alert-success">
            <strong>Sucesso!</strong> Local "<?php echo $nome_local; ?>" foi editado com sucesso!
        </div>
    <?php elseif($status == 'local_excluido'): ?>
        <div class="alert alert-success">
            <strong>Sucesso!</strong> Local "<?php echo $nome_local; ?>" foi excluído com sucesso!
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if(isset($_GET['erro']) && $_GET['erro'] == 'exclusao_falhou'): ?>
    <div class="alert alert-danger">
        <strong>Erro!</strong> Não foi possível excluir o local. 
        <?php if(isset($_GET['msg'])): ?>
            <br><small><?php echo htmlspecialchars($_GET['msg']); ?></small>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if(isset($_GET['erro']) && $_GET['erro'] == 'local_com_dependencias' && isset($_GET['id'])): ?>
    <div class="alert alert-danger" style="margin-bottom: 20px;">
        <strong>Atenção!</strong> Não é possível excluir o local "<?php echo htmlspecialchars($_GET['nome']); ?>" pois existem dependências: <?php echo htmlspecialchars($_GET['msg']); ?>
        <br><br>
        <strong>Para excluir este local com segurança, você precisa transferir essas informações para outro local:</strong>
        <form action="local_transfer_delete.php" method="POST" style="margin-top: 15px;">
            <input type="hidden" name="id_local_antigo" value="<?php echo (int)$_GET['id']; ?>">
            <input type="hidden" name="nome_local_antigo" value="<?php echo htmlspecialchars($_GET['nome']); ?>">
            
            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <label for="id_local_novo" style="font-weight: bold; margin-bottom: 0;">Transferir histórico para:</label>
                <select name="id_local_novo" id="id_local_novo" required style="padding: 8px; border-radius: 4px; border: 1px solid #ccc; max-width: 400px; flex-grow: 1;">
                    <option value="">-- Selecione o novo local --</option>
                    <?php
                    $id_old = (int)$_GET['id'];
                    $sql_locais = "SELECT id, nome FROM locais WHERE status = 'aprovado' AND id != ? ORDER BY nome ASC";
                    if($stmt_locais = mysqli_prepare($link, $sql_locais)){
                        mysqli_stmt_bind_param($stmt_locais, "i", $id_old);
                        mysqli_stmt_execute($stmt_locais);
                        $res_locais = mysqli_stmt_get_result($stmt_locais);
                        while($l = mysqli_fetch_assoc($res_locais)){
                            echo '<option value="'.$l['id'].'">'.htmlspecialchars($l['nome']).'</option>';
                        }
                        mysqli_stmt_close($stmt_locais);
                    }
                    ?>
                </select>
                <button type="submit" class="btn btn-warning" style="background-color: #f39c12; color: white; border: none; padding: 10px 15px; border-radius: 5px; cursor: pointer; display: flex; align-items: center; gap: 5px;" onclick="return confirm('Tem certeza de que deseja transferir TODAS as dependências e excluir o local atual permanentemente?');">
                    <i class="fas fa-exchange-alt"></i> Transferir e Excluir
                </button>
            </div>
        </form>
    </div>
<?php elseif(isset($_GET['erro']) && $_GET['erro'] == 'local_com_dependencias'): ?>
    <div class="alert alert-danger">
        <strong>Erro!</strong> Não é possível excluir o local "<?php echo htmlspecialchars($_GET['nome']); ?>" pois existem dependências: <?php echo htmlspecialchars($_GET['msg']); ?>
    </div>
<?php endif; ?>

<?php if(isset($_GET['erro']) && $_GET['erro'] == 'local_com_itens'): ?>
    <div class="alert alert-danger" style="margin-bottom: 20px;">
        <strong>Erro!</strong> Não é possível excluir o local "<?php echo htmlspecialchars($_GET['nome']); ?>" pois ele possui <?php echo $_GET['total']; ?> item(ns) cadastrado(s).
        <br><br>
        <?php if(isset($_GET['id'])): ?>
        <strong>Para excluí-lo com segurança, você precisa transferir essas informações para outro local:</strong>
        <form action="local_transfer_delete.php" method="POST" style="margin-top: 15px;">
            <input type="hidden" name="id_local_antigo" value="<?php echo (int)$_GET['id']; ?>">
            <input type="hidden" name="nome_local_antigo" value="<?php echo htmlspecialchars($_GET['nome']); ?>">
            
            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <label for="id_local_novo_itens" style="font-weight: bold; margin-bottom: 0;">Transferir histórico e itens para:</label>
                <select name="id_local_novo" id="id_local_novo_itens" required style="padding: 8px; border-radius: 4px; border: 1px solid #ccc; max-width: 400px; flex-grow: 1;">
                    <option value="">-- Selecione o novo local --</option>
                    <?php
                    $id_old = (int)$_GET['id'];
                    $sql_locais = "SELECT id, nome FROM locais WHERE status = 'aprovado' AND id != ? ORDER BY nome ASC";
                    if($stmt_locais = mysqli_prepare($link, $sql_locais)){
                        mysqli_stmt_bind_param($stmt_locais, "i", $id_old);
                        mysqli_stmt_execute($stmt_locais);
                        $res_locais = mysqli_stmt_get_result($stmt_locais);
                        while($l = mysqli_fetch_assoc($res_locais)){
                            echo '<option value="'.$l['id'].'">'.htmlspecialchars($l['nome']).'</option>';
                        }
                        mysqli_stmt_close($stmt_locais);
                    }
                    ?>
                </select>
                <button type="submit" class="btn btn-warning" style="background-color: #f39c12; color: white; border: none; padding: 10px 15px; border-radius: 5px; cursor: pointer; display: flex; align-items: center; gap: 5px;" onclick="return confirm('Tem certeza de que deseja transferir TODOS os itens e dependências para o novo local e excluir o local atual permanentemente?');">
                    <i class="fas fa-exchange-alt"></i> Transferir e Excluir
                </button>
            </div>
        </form>
        <?php else: ?>
        Mova ou exclua os itens primeiro.
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if(isset($_GET['erro']) && $_GET['erro'] == 'local_com_movimentacoes'): ?>
    <div class="alert alert-warning" style="margin-bottom: 20px;">
        <strong>Atenção!</strong> O local "<?php echo htmlspecialchars($_GET['nome']); ?>" possui <?php echo $_GET['total']; ?> movimentação(ões) registrada(s) no histórico.
        <br><br>
        <?php if(isset($_GET['id'])): ?>
        <strong>Você pode transferir este histórico para outro local e excluir o local atual com segurança:</strong>
        <form action="local_transfer_delete.php" method="POST" style="margin-top: 15px; margin-bottom: 15px;">
            <input type="hidden" name="id_local_antigo" value="<?php echo (int)$_GET['id']; ?>">
            <input type="hidden" name="nome_local_antigo" value="<?php echo htmlspecialchars($_GET['nome']); ?>">
            
            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <label for="id_local_novo_movs" style="font-weight: bold; margin-bottom: 0;">Transferir arquivo histórico para:</label>
                <select name="id_local_novo" id="id_local_novo_movs" required style="padding: 8px; border-radius: 4px; border: 1px solid #ccc; max-width: 400px; flex-grow: 1;">
                    <option value="">-- Selecione o novo local --</option>
                    <?php
                    $id_old = (int)$_GET['id'];
                    $sql_locais = "SELECT id, nome FROM locais WHERE status = 'aprovado' AND id != ? ORDER BY nome ASC";
                    if($stmt_locais = mysqli_prepare($link, $sql_locais)){
                        mysqli_stmt_bind_param($stmt_locais, "i", $id_old);
                        mysqli_stmt_execute($stmt_locais);
                        $res_locais = mysqli_stmt_get_result($stmt_locais);
                        while($l = mysqli_fetch_assoc($res_locais)){
                            echo '<option value="'.$l['id'].'">'.htmlspecialchars($l['nome']).'</option>';
                        }
                        mysqli_stmt_close($stmt_locais);
                    }
                    ?>
                </select>
                <button type="submit" class="btn btn-warning" style="background-color: #f39c12; color: white; border: none; padding: 10px 15px; border-radius: 5px; cursor: pointer; display: flex; align-items: center; gap: 5px;" onclick="return confirm('Tem certeza de que deseja transferir TODO o histórico e excluir o local atual permanentemente?');">
                    <i class="fas fa-exchange-alt"></i> Transferir Histórico e Excluir
                </button>
            </div>
        </form>
        <hr>
        <?php endif; ?>
        <strong>Ou, se preferir excluir de forma destrutiva...</strong>
        <br>Ao excluir este local desta forma, todas as movimentações relacionadas serão permanentemente removidas do histórico.<br><br>
        <a href="local_delete.php?id=<?php echo $_GET['id']; ?>&confirmar=sim" class="btn btn-danger" onclick="return confirm('ATENÇÃO: Esta ação irá excluir <?php echo $_GET['total']; ?> movimentação(ões) do histórico. Tem certeza absoluta?');">Sim, apagar local e movimentações</a>
        <a href="locais.php" class="btn btn-secondary">Cancelar</a>
    </div>
<?php endif; ?>

<div class="controls-container">
    <div class="main-actions">
        <?php if(in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife'])): ?>
        <a href="local_add.php" class="btn-custom">Adicionar Novo Local</a>
        <?php endif; ?>
    </div>
    
    <?php if(in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife'])): ?>
    <div class="search-form">
        <form action="" method="GET" onsubmit="event.preventDefault();">
            <div class="search-input">
                <input type="text" id="search_query_input" name="search_query" placeholder="Pesquisar por nome do setor..." value="<?php echo isset($_GET['search_query']) ? htmlspecialchars($_GET['search_query']) : ''; ?>">
            </div>
        </form>
    </div>

    <div class="filter-status">
        <form action="" method="GET" onsubmit="event.preventDefault();">
            <label for="status_filter">Filtrar por Status:</label>
            <select id="status_filter" name="status">
                <option value="aprovado" <?php echo ($status_filter == 'aprovado') ? 'selected' : ''; ?>>Aprovados</option>
                <option value="pendente" <?php echo ($status_filter == 'pendente') ? 'selected' : ''; ?>>Pendentes</option>
                <option value="rejeitado" <?php echo ($status_filter == 'rejeitado') ? 'selected' : ''; ?>>Rejeitados</option>
                <option value="todos" <?php echo ($status_filter == 'todos') ? 'selected' : ''; ?>>Todos</option>
            </select>
        </form>
    </div>
    <?php endif; ?>
</div>

<table>
    <thead>
        <tr>
            <th data-column="id" style="cursor: pointer;">ID <span class="sort-arrow"></span></th>
            <th data-column="nome" style="cursor: pointer;">Nome <span class="sort-arrow"></span></th>
            <th>Status</th>
            <?php if(in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife'])): ?>
            <th>Solicitado Por</th>
            <th>Ações</th>
            <?php endif; ?>
        </tr>
    </thead>
    <tbody id="locais-table-body">
        <?php 
        $num_inicial_locais = 0;
        if ($result && mysqli_num_rows($result) > 0): 
            $num_inicial_locais = mysqli_num_rows($result);
            while($row = mysqli_fetch_assoc($result)): 
                // Contar itens no local
                $sql_count_itens = "SELECT COUNT(*) as total FROM itens WHERE local_id = ? AND estado != 'Excluido'";
                $stmt_count_itens = mysqli_prepare($link, $sql_count_itens);
                mysqli_stmt_bind_param($stmt_count_itens, "i", $row['id']);
                mysqli_stmt_execute($stmt_count_itens);
                $result_count_itens = mysqli_stmt_get_result($stmt_count_itens);
                $count_itens = mysqli_fetch_assoc($result_count_itens)['total'];
                mysqli_stmt_close($stmt_count_itens);
            ?>
            <tr>
                <td><?php echo $row['id']; ?></td>
                <td><a href="local_itens.php?id=<?php echo $row['id']; ?>"><?php echo $row['nome']; ?> (<?php echo $count_itens; ?>)</a></td>
                <td>
                    <?php
                        if ($row['status'] == 'aprovado') {
                            echo '<i class="fas fa-check-circle" title="Aprovado"></i> Aprovado';
                        } elseif ($row['status'] == 'pendente') {
                            echo '<i class="fas fa-hourglass-half" title="Pendente"></i> Pendente';
                        } elseif ($row['status'] == 'rejeitado') {
                            echo '<i class="fas fa-times-circle" title="Rejeitado"></i> Rejeitado';
                        }
                    ?>
                </td>
                <?php if(in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife'])): ?>
                <td>
                    <?php
                        if ($row['solicitado_por']) {
                            $sql_solicitante = "SELECT nome FROM usuarios WHERE id = ?";
                            if($stmt_solicitante = mysqli_prepare($link, $sql_solicitante)){
                                mysqli_stmt_bind_param($stmt_solicitante, "i", $row['solicitado_por']);
                                mysqli_stmt_execute($stmt_solicitante);
                                mysqli_stmt_bind_result($stmt_solicitante, $solicitante_nome);
                                mysqli_stmt_fetch($stmt_solicitante);
                                echo htmlspecialchars($solicitante_nome);
                                mysqli_stmt_close($stmt_solicitante);
                            } else {
                                echo "Erro";
                            }
                        } else {
                            echo "N/A";
                        }
                    ?>
                </td>
                <td>
                    <?php if ($row['status'] == 'pendente'): ?>
                        <a href="local_approve.php?id=<?php echo $row['id']; ?>" title="Aprovar" class="action-icon approve-icon" onclick="return confirm('Tem certeza que deseja aprovar este local?');"><i class="fas fa-check-circle"></i></a>
                        <a href="local_reject.php?id=<?php echo $row['id']; ?>" title="Rejeitar" class="action-icon reject-icon" onclick="return confirm('Tem certeza que deseja rejeitar este local?');"><i class="fas fa-times-circle"></i></a>
                    <?php else: ?>
                        <a href="local_edit.php?id=<?php echo $row['id']; ?>" title="Editar" class="action-icon edit-icon"><i class="fas fa-edit"></i></a>
                        <a href="local_delete.php?id=<?php echo $row['id']; ?>" title="Excluir" class="action-icon delete-icon" onclick="return confirm('Tem certeza que deseja excluir este local?');"><i class="fas fa-trash"></i></a>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
            </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="<?php echo (in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife'])) ? '5' : '3'; ?>">Nenhum local encontrado.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>

<!-- Loading Indicator -->
<div id="loading-indicator" style="text-align: center; padding: 30px; display: none;">
    <i class="fas fa-spinner fa-spin" style="font-size: 32px; color: #007bff;"></i>
    <p style="margin-top: 10px; color: #6c757d;">Carregando mais locais...</p>
</div>

<!-- Status do Carregamento -->
<div id="load-status" style="text-align: center; padding: 20px; color: #6c757d; display: none;">
    <p><strong>Carregados: <span id="loaded-count"><?php echo $num_inicial_locais; ?></span> de <span id="total-count"><?php echo $total_locais; ?></span> locais</strong></p>
</div>

<!-- Fim dos Resultados -->
<div id="end-of-results" style="text-align: center; padding: 30px; display: none;">
    <i class="fas fa-check-circle" style="font-size: 32px; color: #28a745;"></i>
    <p style="margin-top: 10px; color: #28a745;"><strong>Todos os locais foram carregados!</strong></p>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let currentOffset = <?php echo $num_inicial_locais; ?>;
    let totalItems = <?php echo $total_locais; ?>;
    let isLoading = false;
    let allLoaded = currentOffset >= totalItems;
    let currentSortField = 'nome';
    let currentSortDirection = 'ASC';
    const isPrivilegedUser = <?php echo in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife']) ? 'true' : 'false'; ?>;
    const limit = 50;
    
    const tbody = document.getElementById('locais-table-body');
    const loadingIndicator = document.getElementById('loading-indicator');
    const loadStatus = document.getElementById('load-status');
    const endOfResults = document.getElementById('end-of-results');
    const loadedCountSpan = document.getElementById('loaded-count');
    const totalCountSpan = document.getElementById('total-count');
    const searchInput = document.getElementById('search_query_input');
    const statusFilter = document.getElementById('status_filter');

    // Mostrar status inicial
    if (loadStatus && totalItems > 0) {
        loadStatus.style.display = 'block';
    }
    if (allLoaded && totalItems > 0) {
        if (loadStatus) loadStatus.style.display = 'none';
        if (endOfResults) endOfResults.style.display = 'block';
    }

    function loadLocais(reset = false) {
        if (isLoading) return;
        if (!reset && allLoaded) return;
        
        isLoading = true;
        loadingIndicator.style.display = 'block';
        
        if (reset) {
            currentOffset = 0;
            allLoaded = false;
            tbody.innerHTML = '';
            if (loadStatus) loadStatus.style.display = 'none';
            if (endOfResults) endOfResults.style.display = 'none';
        }
        
        const searchQuery = searchInput ? searchInput.value : '';
        const status = statusFilter ? statusFilter.value : 'aprovado';
        
        const params = new URLSearchParams({
            offset: currentOffset,
            limit: limit,
            search: searchQuery,
            status: status,
            ordem_campo: currentSortField,
            ordem_direcao: currentSortDirection
        });
        
        fetch('api/carregar_locais.php?' + params)
            .then(response => response.json())
            .then(data => {
                loadingIndicator.style.display = 'none';
                isLoading = false;
                
                if (data.success) {
                    renderRows(data.locais, reset);
                    
                    currentOffset += data.loaded;
                    totalItems = data.total;
                    
                    if (loadedCountSpan) loadedCountSpan.textContent = currentOffset;
                    if (totalCountSpan) totalCountSpan.textContent = totalItems;
                    
                    allLoaded = currentOffset >= totalItems || data.loaded === 0;
                    
                    if (allLoaded) {
                        if (loadStatus) loadStatus.style.display = 'none';
                        if (endOfResults && totalItems > 0) endOfResults.style.display = 'block';
                    } else {
                        if (loadStatus) loadStatus.style.display = 'block';
                        if (endOfResults) endOfResults.style.display = 'none';
                    }
                } else {
                    console.error('Erro na resposta da API:', data.message);
                }
            })
            .catch(error => {
                console.error('Erro de rede:', error);
                loadingIndicator.style.display = 'none';
                isLoading = false;
            });
    }

    function renderRows(locais, clear = false) {
        if (clear) {
            tbody.innerHTML = '';
        }
        
        if (locais.length === 0 && currentOffset === 0) {
            const tr = document.createElement('tr');
            const colspan = isPrivilegedUser ? '5' : '3';
            tr.innerHTML = `<td colspan="${colspan}">Nenhum local encontrado.</td>`;
            tbody.appendChild(tr);
            return;
        }
        
        locais.forEach(local => {
            const tr = document.createElement('tr');
            
            let statusHtml = '';
            if (local.status === 'aprovado') {
                statusHtml = '<i class="fas fa-check-circle" title="Aprovado"></i> Aprovado';
            } else if (local.status === 'pendente') {
                statusHtml = '<i class="fas fa-hourglass-half" title="Pendente"></i> Pendente';
            } else if (local.status === 'rejeitado') {
                statusHtml = '<i class="fas fa-times-circle" title="Rejeitado"></i> Rejeitado';
            }
            
            let html = `
                <td>${local.id}</td>
                <td><a href="local_itens.php?id=${local.id}">${local.nome} (${local.total_itens})</a></td>
                <td>${statusHtml}</td>
            `;
            
            if (isPrivilegedUser) {
                const solicitadoPor = local.solicitado_por_nome ? local.solicitado_por_nome : 'N/A';
                let acoesHtml = '';
                if (local.status === 'pendente') {
                    acoesHtml = `
                        <a href="local_approve.php?id=${local.id}" title="Aprovar" class="action-icon approve-icon" onclick="return confirm('Tem certeza que deseja aprovar este local?');"><i class="fas fa-check-circle"></i></a>
                        <a href="local_reject.php?id=${local.id}" title="Rejeitar" class="action-icon reject-icon" onclick="return confirm('Tem certeza que deseja rejeitar este local?');"><i class="fas fa-times-circle"></i></a>
                    `;
                } else {
                    acoesHtml = `
                        <a href="local_edit.php?id=${local.id}" title="Editar" class="action-icon edit-icon"><i class="fas fa-edit"></i></a>
                        <a href="local_delete.php?id=${local.id}" title="Excluir" class="action-icon delete-icon" onclick="return confirm('Tem certeza que deseja excluir este local?');"><i class="fas fa-trash"></i></a>
                    `;
                }
                
                html += `
                    <td>${solicitadoPor}</td>
                    <td>${acoesHtml}</td>
                `;
            }
            
            tr.innerHTML = html;
            tbody.appendChild(tr);
        });
    }

    function checkScroll() {
        const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
        const windowHeight = window.innerHeight;
        const documentHeight = document.documentElement.scrollHeight;
        
        if (scrollTop + windowHeight >= documentHeight - 300) {
            loadLocais(false);
        }
    }
    window.addEventListener('scroll', checkScroll);

    if (searchInput) {
        let searchTimeout = null;
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            const val = this.value;
            
            searchTimeout = setTimeout(function() {
                // Dispara a busca automática se tiver 2 ou mais caracteres, ou se for vazio
                if (val.length >= 2 || val.length === 0) {
                    loadLocais(true);
                }
            }, 300);
        });
        
        // Evita que o formulário recarregue ao apertar Enter
        const parentForm = searchInput.closest('form');
        if (parentForm) {
            parentForm.addEventListener('submit', function(e) {
                e.preventDefault();
            });
        }
    }
    
    if (statusFilter) {
        statusFilter.addEventListener('change', function() {
            loadLocais(true);
        });
        
        // Evita que o formulário recarregue
        const parentForm = statusFilter.closest('form');
        if (parentForm) {
            parentForm.addEventListener('submit', function(e) {
                e.preventDefault();
            });
        }
    }

    const sortableHeaders = document.querySelectorAll('th[data-column]');
    sortableHeaders.forEach(header => {
        header.style.cursor = 'pointer';
        
        const arrow = header.querySelector('.sort-arrow');
        if (arrow) {
            arrow.classList.add('none');
        }
        
        header.addEventListener('click', function() {
            const column = this.getAttribute('data-column');
            
            if (currentSortField === column) {
                currentSortDirection = currentSortDirection === 'ASC' ? 'DESC' : 'ASC';
            } else {
                currentSortField = column;
                currentSortDirection = 'ASC';
            }
            
            // Atualizar indicadores de setas
            document.querySelectorAll('.sort-arrow').forEach(a => {
                a.className = 'sort-arrow none';
            });
            
            const activeArrow = this.querySelector('.sort-arrow');
            if (activeArrow) {
                activeArrow.classList.remove('none');
                if (currentSortDirection === 'ASC') {
                    activeArrow.classList.add('up');
                } else {
                    activeArrow.classList.add('down');
                }
            }
            
            loadLocais(true);
        });
    });

    // Auto-carregamento se a página for curta
    setTimeout(function() {
        const documentHeight = document.documentElement.scrollHeight;
        const windowHeight = window.innerHeight;
        
        if (documentHeight <= windowHeight && !allLoaded) {
            loadLocais(false);
        }
    }, 500);
});
</script>

<?php
mysqli_close($link);
require_once 'includes/footer.php';
?>