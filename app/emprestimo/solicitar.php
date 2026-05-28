<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$mensagem = '';
$item_preselect = isset($_GET['item_id']) ? intval($_GET['item_id']) : 0;
$items_preselect = [];
if(isset($_GET['item_ids'])){
    $items_preselect = array_filter(array_map('intval', explode(',', $_GET['item_ids'])));
}

// Buscar todos os locais
$stmt_locais = $pdo->query("SELECT id, nome FROM locais ORDER BY nome");
$locais = $stmt_locais->fetchAll(PDO::FETCH_ASSOC);

// Buscar termos de responsabilidade
$stmt_termos = $pdo->query("SELECT id, tipo_termo, texto FROM configuracoes_termos_responsabilidade");
$termos = [];
while($row = $stmt_termos->fetch(PDO::FETCH_ASSOC)){
    $termos[$row['tipo_termo']] = $row;
}

// Buscar itens pré-selecionados
$items_data = [];
if($item_preselect > 0){
    $stmt_item = $pdo->prepare("SELECT i.id, i.nome, i.patrimonio_novo, u.nome as responsavel_nome FROM itens i JOIN usuarios u ON i.responsavel_id = u.id WHERE i.id = ? AND i.disponivel_emprestimo = TRUE");
    $stmt_item->execute([$item_preselect]);
    $item_data = $stmt_item->fetch(PDO::FETCH_ASSOC);
    if($item_data) $items_data[] = $item_data;
} elseif(!empty($items_preselect)){
    $placeholders = implode(',', array_fill(0, count($items_preselect), '?'));
    $stmt_items = $pdo->prepare("SELECT i.id, i.nome, i.patrimonio_novo, u.nome as responsavel_nome FROM itens i JOIN usuarios u ON i.responsavel_id = u.id WHERE i.id IN ($placeholders) AND i.disponivel_emprestimo = TRUE AND i.estado != 'Excluido'");
    $stmt_items->execute($items_preselect);
    $items_data = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $itens = json_decode($_POST['itens_json'], true);
    $data_devolucao_prevista = $_POST['data_devolucao_prevista'];
    $local_uso_id = $_POST['local_uso_id'];
    $observacao = $_POST['observacao'];
    $uso_externo = (isset($_POST['tipo_uso']) && $_POST['tipo_uso'] == 'externo') ? 1 : 0;
    $local_uso_externo = ($uso_externo && isset($_POST['local_uso_externo'])) ? $_POST['local_uso_externo'] : null;
    $finalidade_uso_externo = ($uso_externo && isset($_POST['finalidade_uso_externo'])) ? $_POST['finalidade_uso_externo'] : null;
    $termo_aceito = isset($_POST['termo_aceito']) ? 1 : 0;
    $termo_tipo = $_POST['termo_tipo'];
    
    // Validar aceite do termo
    if(!$termo_aceito){
        $mensagem = "Erro: Você deve aceitar o termo de responsabilidade.";
    } elseif($uso_externo && (empty($local_uso_externo) || empty($finalidade_uso_externo))){
        $mensagem = "Erro: Para uso externo, informe o local e a finalidade.";
    } else {
    $data_hoje = strtotime(date('Y-m-d'));
    $data_dev = strtotime($data_devolucao_prevista);
    if($data_dev < $data_hoje){
        $mensagem = "Erro: A data de devolução não pode ser anterior à data atual.";
    } elseif($data_dev > strtotime('+1 year', $data_hoje)){
        $mensagem = "Erro: O período máximo de empréstimo é de 1 ano.";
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
            
            // Verificar se já existe solicitação pendente ou empréstimo ativo
            $stmt_pending = $pdo->prepare("SELECT COUNT(*) FROM emprestimos WHERE item_id = ? AND solicitante_id = ? AND status IN ('Pendente', 'Aprovado', 'Em Uso', 'Aguardando Confirmacao')");
            $stmt_pending->execute([$item['id'], $_SESSION['id']]);
            if($stmt_pending->fetchColumn() > 0){
                $itens_invalidos[] = $item['nome'] . ' (já possui solicitação ou empréstimo ativo)';
                continue;
            }
            
            // Verificar se o item já está emprestado
            $stmt_emprestado = $pdo->prepare("SELECT COUNT(*) FROM emprestimos WHERE item_id = ? AND status IN ('Aprovado', 'Em Uso') AND data_devolucao_real IS NULL");
            $stmt_emprestado->execute([$item['id']]);
            if($stmt_emprestado->fetchColumn() > 0){
                $itens_invalidos[] = $item['nome'] . ' (já está emprestado)';
                continue;
            }
            
            $itens_validos[] = $item;
        }
        
        if(!empty($itens_validos)){
            require_once 'criar_notificacao.php';
            
            $termo_id = $termos[$termo_tipo]['id'];
            $sql = "INSERT INTO emprestimos (item_id, solicitante_id, data_devolucao_prevista, local_uso_id, observacao, uso_externo, local_uso_externo, finalidade_uso_externo, termo_aceito_tipo, termo_aceito_data, termo_aceito_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, 'Pendente')";
            $stmt = $pdo->prepare($sql);
            
            foreach($itens_validos as $item){
                $stmt->execute([$item['id'], $_SESSION['id'], $data_devolucao_prevista, $local_uso_id, $observacao, $uso_externo, $local_uso_externo, $finalidade_uso_externo, $termo_tipo, $termo_id]);
                
                // Criar notificação para o responsável do item
                $stmt_resp = $pdo->prepare("SELECT responsavel_id FROM itens WHERE id = ?");
                $stmt_resp->execute([$item['id']]);
                $responsavel_id = $stmt_resp->fetchColumn();
                
                if($responsavel_id){
                    criarNotificacaoEmprestimo(
                        $pdo, 
                        $responsavel_id, 
                        'emprestimo_solicitacao', 
                        $_SESSION['nome'] . ' solicitou empréstimo do item: ' . $item['nome'],
                        'emprestimo/minhas_solicitacoes.php'
                    );
                }
            }
            
            $msg = urlencode("Solicitação de " . count($itens_validos) . " item(ns) enviada com sucesso!");
            $invalidos = !empty($itens_invalidos) ? '&invalidos=' . count($itens_invalidos) : '';
            header("Location: solicitar.php?msg=sucesso&total=" . count($itens_validos) . $invalidos);
            exit;
        }
        
        if(!empty($itens_invalidos)){
            $mensagem .= "\n\nItens não solicitados:\n" . implode("\n", $itens_invalidos);
        }
    } else {
        $mensagem = "Erro: Selecione pelo menos um item.";
    }
    }
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-handshake"></i> Gestão de Empréstimos</h2>

<div class="emprestimo-menu mb-4">
    <a href="dashboard.php" class="btn btn-success"><i class="fas fa-chart-line"></i> Dashboard</a>
    <a href="solicitar.php" class="btn btn-primary active"><i class="fas fa-plus"></i> Nova Solicitação</a>
    <a href="minhas_solicitacoes.php" class="btn btn-secondary"><i class="fas fa-user"></i> Meus Itens</a>
    <a href="meus_emprestimos.php" class="btn btn-warning"><i class="fas fa-box"></i> Empréstimos Ativos</a>
    <?php if($_SESSION['permissao']=='Administrador' || $_SESSION['permissao']=='Dev'): ?>
        <a href="index.php" class="btn btn-secondary"><i class="fas fa-tasks"></i> Gerenciar Solicitações</a>
        <a href="configuracoes_termos.php" class="btn btn-info"><i class="fas fa-cog"></i> Configurar Termos</a>
    <?php endif; ?>
</div>

<?php if($mensagem): ?>
<div class="alert alert-success"><?php echo nl2br(htmlspecialchars($mensagem)); ?></div>
<?php endif; ?>

<?php if(isset($_GET['msg']) && $_GET['msg'] == 'sucesso'): ?>
<div class="alert alert-success">
    Solicitação de <?php echo intval($_GET['total']); ?> item(ns) enviada com sucesso!
    <?php if(isset($_GET['invalidos'])): ?>
        <br><small><?php echo intval($_GET['invalidos']); ?> item(ns) não puderam ser solicitados.</small>
    <?php endif; ?>
</div>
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
    <input type="hidden" name="termo_tipo" id="termo_tipo" value="interno">
    
    <div class="mb-3">
        <label class="form-label"><strong>Tipo de Uso</strong></label>
        <div class="form-check">
            <input class="form-check-input" type="radio" name="tipo_uso" id="uso_interno" value="interno" checked>
            <label class="form-check-label" for="uso_interno">Uso Interno (dentro da instituição)</label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="radio" name="tipo_uso" id="uso_externo_radio" value="externo">
            <label class="form-check-label" for="uso_externo_radio">Uso Externo (fora da instituição)</label>
        </div>
    </div>
    
    <div id="campos_uso_externo" style="display:none;">
        <div class="mb-3">
            <label>Local de Uso Externo <span class="text-danger">*</span></label>
            <input type="text" name="local_uso_externo" class="form-control" placeholder="Informe o endereço ou local onde o item será utilizado">
        </div>
        <div class="mb-3">
            <label>Finalidade do Uso <span class="text-danger">*</span></label>
            <textarea name="finalidade_uso_externo" class="form-control" rows="2" placeholder="Descreva a finalidade do uso externo"></textarea>
        </div>
    </div>
    
    <div class="mb-3">
        <label>Local de Uso (Setor)</label>
        <select name="local_uso_id" class="form-control" required>
            <option value="">Selecione o setor</option>
            <?php foreach($locais as $local): ?>
                <option value="<?php echo $local['id']; ?>"><?php echo htmlspecialchars($local['nome']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <div class="mb-3">
        <label>Data de Devolução Prevista</label>
        <input type="date" name="data_devolucao_prevista" class="form-control" min="<?php echo date('Y-m-d'); ?>" required>
    </div>
    
    <div class="mb-3">
        <label>Observação</label>
        <textarea name="observacao" class="form-control" rows="3"></textarea>
    </div>
    
    <div class="card mb-3" id="termo_container">
        <div class="card-header bg-warning"><strong>Termo de Responsabilidade</strong></div>
        <div class="card-body">
            <div id="termo_texto" style="white-space: pre-line; max-height: 300px; overflow-y: auto; border: 1px solid #ddd; padding: 15px; background: #f9f9f9;"><?php echo htmlspecialchars($termos['interno']['texto']); ?></div>
            <div class="form-check mt-3">
                <input class="form-check-input" type="checkbox" name="termo_aceito" id="termo_aceito" required>
                <label class="form-check-label" for="termo_aceito">
                    <strong>Li e aceito os termos de responsabilidade acima</strong>
                </label>
            </div>
        </div>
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
                        WHEN EXISTS(SELECT 1 FROM emprestimos e WHERE e.item_id = i.id AND e.status IN ('Aprovado', 'Em Uso', 'Aguardando Confirmacao')) THEN 'Emprestado'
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

const termos = <?php echo json_encode($termos); ?>;
const usoInternoRadio = document.getElementById('uso_interno');
const usoExternoRadio = document.getElementById('uso_externo_radio');
const camposUsoExterno = document.getElementById('campos_uso_externo');
const termoTexto = document.getElementById('termo_texto');
const termoTipoInput = document.getElementById('termo_tipo');
const termoAceito = document.getElementById('termo_aceito');

function atualizarTermo() {
    const tipo = usoExternoRadio.checked ? 'externo' : 'interno';
    termoTexto.textContent = termos[tipo].texto;
    termoTipoInput.value = tipo;
    termoAceito.checked = false;
    
    if(usoExternoRadio.checked) {
        camposUsoExterno.style.display = 'block';
        document.querySelector('[name="local_uso_externo"]').required = true;
        document.querySelector('[name="finalidade_uso_externo"]').required = true;
    } else {
        camposUsoExterno.style.display = 'none';
        document.querySelector('[name="local_uso_externo"]').required = false;
        document.querySelector('[name="finalidade_uso_externo"]').required = false;
    }
}

usoInternoRadio.addEventListener('change', atualizarTermo);
usoExternoRadio.addEventListener('change', atualizarTermo);

document.getElementById('form_emprestimo').addEventListener('submit', function(e) {
    console.log('Itens selecionados:', selectedItems);
    console.log('JSON:', document.getElementById('itens_json').value);
    
    if(selectedItems.length === 0) {
        e.preventDefault();
        alert('Selecione pelo menos um item!');
        return;
    }
    if(!termoAceito.checked) {
        e.preventDefault();
        alert('Você deve aceitar o termo de responsabilidade!');
        return;
    }
    
    showGlobalLoading('Enviando solicitação de empréstimo...');
});
</script>

<?php require_once '../includes/footer.php'; ?>
