<?php
require_once '../includes/header.php';
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$mensagem = '';
$item_preselect = isset($_GET['item_id']) ? intval($_GET['item_id']) : 0;
$items_preselect = isset($_GET['item_ids']) ? explode(',', $_GET['item_ids']) : [];

// Buscar todos os locais
$stmt_locais = $pdo->query("SELECT id, nome FROM locais ORDER BY nome");
$locais = $stmt_locais->fetchAll(PDO::FETCH_ASSOC);

// Buscar itens pré-selecionados
$items_data = [];
if($item_preselect > 0){
    $stmt_item = $pdo->prepare("SELECT i.id, i.nome, i.patrimonio_novo, u.nome as responsavel_nome FROM itens i JOIN usuarios u ON i.responsavel_id = u.id WHERE i.id = ? AND i.disponivel_emprestimo = TRUE");
    $stmt_item->execute([$item_preselect]);
    $item_data = $stmt_item->fetch(PDO::FETCH_ASSOC);
    if($item_data) $items_data[] = $item_data;
} elseif(!empty($items_preselect)){
    $placeholders = implode(',', array_fill(0, count($items_preselect), '?'));
    $stmt_items = $pdo->prepare("SELECT i.id, i.nome, i.patrimonio_novo, u.nome as responsavel_nome FROM itens i JOIN usuarios u ON i.responsavel_id = u.id WHERE i.id IN ($placeholders) AND i.disponivel_emprestimo = TRUE");
    $stmt_items->execute($items_preselect);
    $items_data = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $itens = json_decode($_POST['itens_json'], true);
    $data_devolucao_prevista = $_POST['data_devolucao_prevista'];
    $local_uso_id = $_POST['local_uso_id'];
    $observacao = $_POST['observacao'];
    
    // Validar data de devolução
    if(strtotime($data_devolucao_prevista) < strtotime(date('Y-m-d'))){
        $mensagem = "Erro: A data de devolução não pode ser anterior à data atual.";
    } elseif(!empty($itens)){
        $itens_validos = [];
        $itens_invalidos = [];
        
        foreach($itens as $item){
            // Verificar se o item é do próprio usuário
            $stmt_check = $pdo->prepare("SELECT responsavel_id FROM itens WHERE id = ?");
            $stmt_check->execute([$item['id']]);
            $item_data = $stmt_check->fetch(PDO::FETCH_ASSOC);
            
            if($item_data['responsavel_id'] == $_SESSION['id']){
                $itens_invalidos[] = $item['nome'] . ' (você já é o responsável)';
                continue;
            }
            
            // Verificar se já existe solicitação pendente
            $stmt_pending = $pdo->prepare("SELECT COUNT(*) FROM emprestimos WHERE item_id = ? AND solicitante_id = ? AND status = 'Pendente'");
            $stmt_pending->execute([$item['id'], $_SESSION['id']]);
            if($stmt_pending->fetchColumn() > 0){
                $itens_invalidos[] = $item['nome'] . ' (já possui solicitação pendente)';
                continue;
            }
            
            $itens_validos[] = $item;
        }
        
        if(!empty($itens_validos)){
            $sql = "INSERT INTO emprestimos (item_id, solicitante_id, data_devolucao_prevista, local_uso_id, observacao) VALUES (?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            
            foreach($itens_validos as $item){
                $stmt->execute([$item['id'], $_SESSION['id'], $data_devolucao_prevista, $local_uso_id, $observacao]);
            }
            
            $mensagem = "Solicitação de " . count($itens_validos) . " item(ns) enviada com sucesso!";
        }
        
        if(!empty($itens_invalidos)){
            $mensagem .= "\n\nItens não solicitados:\n" . implode("\n", $itens_invalidos);
        }
    } else {
        $mensagem = "Erro: Selecione pelo menos um item.";
    }
}
?>

<h2><i class="fas fa-handshake"></i> Gestão de Empréstimos</h2>

<div class="emprestimo-menu mb-4">
    <a href="dashboard.php" class="btn btn-success"><i class="fas fa-chart-line"></i> Dashboard</a>
    <a href="solicitar.php" class="btn btn-primary active"><i class="fas fa-plus"></i> Nova Solicitação</a>
    <!-- 'Todos os Itens' moved below the form to appear inline with Nova Solicitação -->
    <a href="minhas_solicitacoes.php" class="btn btn-secondary"><i class="fas fa-user"></i> Meus Itens</a>
    <a href="meus_emprestimos.php" class="btn btn-warning"><i class="fas fa-box"></i> Empréstimos Ativos</a>
    <?php if($_SESSION['permissao']=='Administrador' || $_SESSION['permissao']=='Dev'): ?>
        <a href="index.php" class="btn btn-secondary"><i class="fas fa-tasks"></i> Gerenciar Solicitações</a>
    <?php endif; ?>
</div>

<?php if($mensagem): ?>
<div class="alert alert-success"><?php echo $mensagem; ?></div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header">Buscar Itens</div>
    <div class="card-body">
        <div style="position: relative;">
            <input type="text" id="search_item" class="form-control" placeholder="Digite para buscar item..." autocomplete="off">
            <div id="item_results" class="search-results"></div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header">Itens Selecionados (<span id="item_count">0</span>)</div>
    <div class="card-body">
        <table class="table table-bordered" id="selected_items_table">
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Patrimônio</th>
                    <th>Responsável</th>
                    <th>Ação</th>
                </tr>
            </thead>
            <tbody id="selected_items">
                <tr id="empty_row">
                    <td colspan="4" class="text-center text-muted">Nenhum item selecionado</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<form method="post" id="form_emprestimo">
    <input type="hidden" name="itens_json" id="itens_json">
    
    <div>
        <label>Local de Uso</label>
        <select name="local_uso_id" class="form-control" required>
            <option value="">Selecione o local onde o item será utilizado</option>
            <?php foreach($locais as $local): ?>
                <option value="<?php echo $local['id']; ?>"><?php echo htmlspecialchars($local['nome']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <div>
        <label>Data de Devolução Prevista</label>
        <input type="date" name="data_devolucao_prevista" class="form-control" min="<?php echo date('Y-m-d'); ?>" required>
    </div>
    
    <div>
        <label>Observação</label>
        <textarea name="observacao" class="form-control" rows="3"></textarea>
    </div>
    
    <div class="mt-3">
        <button type="submit" class="btn btn-primary">Solicitar Empréstimo</button>
        <a href="index.php" class="btn btn-secondary">Cancelar</a>
    </div>
</form>

<?php
// Inserir aqui a tabela de itens disponiveis para emprestimo abaixo do formulário
$sql_disponiveis = "SELECT i.id, i.nome, i.patrimonio_novo, i.estado, i.responsavel_id, u.nome as responsavel_nome,
                    CASE 
                        WHEN EXISTS(SELECT 1 FROM emprestimos e WHERE e.item_id = i.id AND e.status IN ('Aprovado', 'Em Uso')) THEN 'Emprestado'
                        WHEN EXISTS(SELECT 1 FROM emprestimos e WHERE e.item_id = i.id AND e.status = 'Pendente') THEN 'Solicitado'
                        ELSE 'Disponível'
                    END as status_emprestimo
                    FROM itens i 
                    JOIN usuarios u ON i.responsavel_id = u.id 
                    WHERE i.disponivel_emprestimo = TRUE AND i.estado != 'Excluido' 
                    ORDER BY i.nome";

$stmt_disponiveis = $pdo->prepare($sql_disponiveis);
$stmt_disponiveis->execute();
$itens_disponiveis = $stmt_disponiveis->fetchAll(PDO::FETCH_ASSOC);
?>

<h3 class="mt-4"><i class="fas fa-box-open"></i> Itens Disponíveis</h3>
<div class="card mb-3">
    <div class="card-body">
        <p>Itens que você pode adicionar à sua solicitação. Use <strong>Solicitar</strong> para incluir o item no formulário acima.</p>
    </div>
</div>

<table class="table table-striped table-hover">
    <thead>
        <tr>
            <th>ID</th>
            <th>Nome</th>
            <th>Patrimônio</th>
            <th>Responsável</th>
            <th>Status</th>
            <th>Ação</th>
        </tr>
    </thead>
    <tbody>
        <?php if(empty($itens_disponiveis)): ?>
            <tr>
                <td colspan="6" class="text-center text-muted">Nenhum item disponível para empréstimo no momento.</td>
            </tr>
        <?php else: ?>
            <?php foreach($itens_disponiveis as $item): ?>
                <tr>
                    <td><?php echo $item['id']; ?></td>
                    <td><?php echo htmlspecialchars($item['nome']); ?></td>
                    <td><?php echo htmlspecialchars($item['patrimonio_novo']); ?></td>
                    <td><?php echo htmlspecialchars($item['responsavel_nome']); ?></td>
                    <td><?php echo htmlspecialchars($item['status_emprestimo']); ?></td>
                    <td>
                        <?php if($item['status_emprestimo'] === 'Disponível' && $item['responsavel_id'] != $_SESSION['id']): ?>
                                <button type="button" class="btn btn-sm btn-primary" onclick='addItem(<?php echo json_encode($item); ?>)'>Solicitar</button>
                            <?php elseif($item['status_emprestimo'] === 'Disponível' && $item['responsavel_id'] == $_SESSION['id']): ?>
                                <button class="btn btn-sm btn-secondary" disabled>Você é responsável</button>
                            <?php else: ?>
                                <button class="btn btn-sm btn-secondary" disabled>Não disponível</button>
                            <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<script>
let selectedItems = <?php echo !empty($items_data) ? json_encode($items_data) : '[]'; ?>;

<?php if(!empty($items_data)): ?>
updateTable();
<?php endif; ?>

document.getElementById('search_item').addEventListener('input', function() {
    const term = this.value;
    const results = document.getElementById('item_results');
    
    if(term.length < 2) {
        results.innerHTML = '';
        return;
    }
    
    fetch(`../api/search_itens.php?term=${encodeURIComponent(term)}&emprestimo=1`)
        .then(r => r.json())
        .then(data => {
            results.innerHTML = '';
            if(data.length === 0){
                const div = document.createElement('div');
                div.className = 'search-result-item';
                div.textContent = 'Nenhum item disponível para empréstimo';
                div.style.cursor = 'default';
                results.appendChild(div);
                return;
            }
            data.forEach(item => {
                const div = document.createElement('div');
                div.className = 'search-result-item';
                div.innerHTML = `<strong>${item.nome}</strong> (${item.patrimonio_novo})<br><small>Responsável: ${item.responsavel_nome}</small>`;
                div.onclick = () => {
                    addItem(item);
                    document.getElementById('search_item').value = '';
                    results.innerHTML = '';
                };
                results.appendChild(div);
            });
        });
});

function addItem(item) {
    // Verificar se já foi adicionado
    if(selectedItems.find(i => i.id === item.id)) {
        alert('Item já adicionado!');
        return;
    }
    
    selectedItems.push(item);
    updateTable();
}

window.removeItem = function(itemId) {
    selectedItems = selectedItems.filter(i => i.id !== itemId);
    updateTable();
}

function updateTable() {
    const tbody = document.getElementById('selected_items');
    const emptyRow = document.getElementById('empty_row');
    const itemCount = document.getElementById('item_count');
    
    // Remover todas as linhas exceto empty_row
    const rows = Array.from(tbody.querySelectorAll('tr:not(#empty_row)'));
    rows.forEach(row => row.remove());
    
    if(selectedItems.length === 0) {
        emptyRow.style.display = '';
        itemCount.textContent = '0';
    } else {
        emptyRow.style.display = 'none';
        itemCount.textContent = selectedItems.length;
        
        // Adicionar novas linhas
        selectedItems.forEach(item => {
            const tr = document.createElement('tr');
            const td1 = document.createElement('td');
            td1.textContent = item.nome;
            const td2 = document.createElement('td');
            td2.textContent = item.patrimonio_novo;
            const td3 = document.createElement('td');
            td3.textContent = item.responsavel_nome || '-';
            const td4 = document.createElement('td');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm btn-danger';
            btn.innerHTML = '<i class="fas fa-times"></i>';
            btn.onclick = () => window.removeItem(item.id);
            td4.appendChild(btn);
            tr.appendChild(td1);
            tr.appendChild(td2);
            tr.appendChild(td3);
            tr.appendChild(td4);
            tbody.appendChild(tr);
        });
    }
    
    // Atualizar campo hidden
    document.getElementById('itens_json').value = JSON.stringify(selectedItems);
}

document.getElementById('form_emprestimo').addEventListener('submit', function(e) {
    if(selectedItems.length === 0) {
        e.preventDefault();
        alert('Selecione pelo menos um item!');
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>
