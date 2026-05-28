<?php
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

if($_SESSION['permissao'] != 'Administrador' && $_SESSION['permissao'] != 'Dev'){
    die("Acesso negado. Apenas administradores podem editar empréstimos.");
}

$emprestimo_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$mensagem = '';

// Buscar empréstimo
$stmt = $pdo->prepare("SELECT e.*, i.nome as item_nome, u.nome as solicitante_nome 
                       FROM emprestimos e 
                       JOIN itens i ON e.item_id = i.id 
                       JOIN usuarios u ON e.solicitante_id = u.id 
                       WHERE e.id = ?");
$stmt->execute([$emprestimo_id]);
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emprestimo){
    die("Empréstimo não encontrado.");
}

// Buscar termos
$stmt_termos = $pdo->query("SELECT id, tipo_termo, texto FROM configuracoes_termos_responsabilidade");
$termos = [];
while($row = $stmt_termos->fetch(PDO::FETCH_ASSOC)){
    $termos[$row['tipo_termo']] = $row;
}

// Buscar locais
$stmt_locais = $pdo->query("SELECT id, nome FROM locais ORDER BY nome");
$locais = $stmt_locais->fetchAll(PDO::FETCH_ASSOC);

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $uso_externo = isset($_POST['uso_externo']) ? 1 : 0;
    $local_uso_externo = $uso_externo ? $_POST['local_uso_externo'] : null;
    $finalidade_uso_externo = $uso_externo ? $_POST['finalidade_uso_externo'] : null;
    $termo_tipo = $_POST['termo_tipo'];
    $local_uso_id = $_POST['local_uso_id'];
    $observacao_admin = $_POST['observacao_admin'];
    
    $termo_id = $termos[$termo_tipo]['id'];
    
    // Registrar alterações
    $alteracoes = [];
    
    if($emprestimo['uso_externo'] != $uso_externo){
        $alteracoes[] = [
            'campo' => 'uso_externo',
            'anterior' => $emprestimo['uso_externo'] ? 'Sim' : 'Não',
            'novo' => $uso_externo ? 'Sim' : 'Não'
        ];
    }
    
    if($emprestimo['local_uso_externo'] != $local_uso_externo){
        $alteracoes[] = [
            'campo' => 'local_uso_externo',
            'anterior' => $emprestimo['local_uso_externo'],
            'novo' => $local_uso_externo
        ];
    }
    
    if($emprestimo['finalidade_uso_externo'] != $finalidade_uso_externo){
        $alteracoes[] = [
            'campo' => 'finalidade_uso_externo',
            'anterior' => $emprestimo['finalidade_uso_externo'],
            'novo' => $finalidade_uso_externo
        ];
    }
    
    if($emprestimo['termo_aceito_tipo'] != $termo_tipo){
        $alteracoes[] = [
            'campo' => 'termo_aceito_tipo',
            'anterior' => $emprestimo['termo_aceito_tipo'],
            'novo' => $termo_tipo
        ];
    }
    
    if($emprestimo['local_uso_id'] != $local_uso_id){
        $alteracoes[] = [
            'campo' => 'local_uso_id',
            'anterior' => $emprestimo['local_uso_id'],
            'novo' => $local_uso_id
        ];
    }
    
    // Atualizar empréstimo
    $sql = "UPDATE emprestimos SET 
            uso_externo = ?, 
            local_uso_externo = ?, 
            finalidade_uso_externo = ?, 
            termo_aceito_tipo = ?, 
            termo_aceito_id = ?,
            local_uso_id = ?
            WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$uso_externo, $local_uso_externo, $finalidade_uso_externo, $termo_tipo, $termo_id, $local_uso_id, $emprestimo_id]);
    
    // Registrar auditoria
    $stmt_audit = $pdo->prepare("INSERT INTO emprestimos_auditoria (emprestimo_id, campo_alterado, valor_anterior, valor_novo, alterado_por, observacao) VALUES (?, ?, ?, ?, ?, ?)");
    
    foreach($alteracoes as $alt){
        $stmt_audit->execute([$emprestimo_id, $alt['campo'], $alt['anterior'], $alt['novo'], $_SESSION['id'], $observacao_admin]);
    }
    
    $mensagem = "Empréstimo atualizado com sucesso! " . count($alteracoes) . " alteração(ões) registrada(s).";
    
    // Recarregar dados
    $stmt_reload = $pdo->prepare("SELECT e.*, i.nome as item_nome, u.nome as solicitante_nome 
                                   FROM emprestimos e 
                                   JOIN itens i ON e.item_id = i.id 
                                   JOIN usuarios u ON e.solicitante_id = u.id 
                                   WHERE e.id = ?");
    $stmt_reload->execute([$emprestimo_id]);
    $emprestimo = $stmt_reload->fetch(PDO::FETCH_ASSOC);
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-edit"></i> Editar Empréstimo #<?php echo $emprestimo_id; ?></h2>

<div class="mb-3">
    <a href="index.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
</div>

<?php if($mensagem): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($mensagem); ?></div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header bg-info text-white">
        <strong>Informações do Empréstimo</strong>
    </div>
    <div class="card-body">
        <p><strong>Item:</strong> <?php echo htmlspecialchars($emprestimo['item_nome']); ?></p>
        <p><strong>Solicitante:</strong> <?php echo htmlspecialchars($emprestimo['solicitante_nome']); ?></p>
        <p><strong>Status:</strong> <?php echo htmlspecialchars($emprestimo['status']); ?></p>
        <p><strong>Data Solicitação:</strong> <?php echo date('d/m/Y H:i', strtotime($emprestimo['data_solicitacao'])); ?></p>
    </div>
</div>

<form method="post">
    <div class="card mb-4">
        <div class="card-header bg-warning">
            <strong>Editar Informações de Uso</strong>
        </div>
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label"><strong>Tipo de Uso</strong></label>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="uso_externo" id="uso_externo" value="1" <?php echo $emprestimo['uso_externo'] ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="uso_externo">Uso Externo</label>
                </div>
            </div>
            
            <div id="campos_externo" style="<?php echo $emprestimo['uso_externo'] ? '' : 'display:none;'; ?>">
                <div class="mb-3">
                    <label>Local de Uso Externo</label>
                    <input type="text" name="local_uso_externo" class="form-control" value="<?php echo htmlspecialchars($emprestimo['local_uso_externo'] ?? ''); ?>">
                </div>
                <div class="mb-3">
                    <label>Finalidade do Uso Externo</label>
                    <textarea name="finalidade_uso_externo" class="form-control" rows="3"><?php echo htmlspecialchars($emprestimo['finalidade_uso_externo'] ?? ''); ?></textarea>
                </div>
            </div>
            
            <div class="mb-3">
                <label>Local de Uso (Setor)</label>
                <select name="local_uso_id" class="form-control" required>
                    <option value="">Selecione</option>
                    <?php foreach($locais as $local): ?>
                        <option value="<?php echo $local['id']; ?>" <?php echo $emprestimo['local_uso_id'] == $local['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($local['nome']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="mb-3">
                <label>Termo de Responsabilidade</label>
                <select name="termo_tipo" class="form-control" required>
                    <option value="interno" <?php echo $emprestimo['termo_aceito_tipo'] == 'interno' ? 'selected' : ''; ?>>Interno</option>
                    <option value="externo" <?php echo $emprestimo['termo_aceito_tipo'] == 'externo' ? 'selected' : ''; ?>>Externo</option>
                </select>
            </div>
            
            <div class="mb-3">
                <label>Observação da Alteração <span class="text-danger">*</span></label>
                <textarea name="observacao_admin" class="form-control" rows="2" placeholder="Descreva o motivo da alteração" required></textarea>
            </div>
        </div>
    </div>
    
    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Salvar Alterações</button>
    <a href="index.php" class="btn btn-secondary">Cancelar</a>
</form>

<div class="card mt-4">
    <div class="card-header bg-secondary text-white">
        <strong>Histórico de Alterações</strong>
    </div>
    <div class="card-body">
        <?php
        $stmt_audit = $pdo->prepare("SELECT a.*, u.nome as alterado_por_nome 
                                     FROM emprestimos_auditoria a 
                                     JOIN usuarios u ON a.alterado_por = u.id 
                                     WHERE a.emprestimo_id = ? 
                                     ORDER BY a.data_alteracao DESC");
        $stmt_audit->execute([$emprestimo_id]);
        $auditorias = $stmt_audit->fetchAll(PDO::FETCH_ASSOC);
        ?>
        
        <?php if(empty($auditorias)): ?>
            <p class="text-muted">Nenhuma alteração registrada.</p>
        <?php else: ?>
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Campo</th>
                        <th>Valor Anterior</th>
                        <th>Valor Novo</th>
                        <th>Alterado Por</th>
                        <th>Observação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($auditorias as $audit): ?>
                        <tr>
                            <td><?php echo date('d/m/Y H:i', strtotime($audit['data_alteracao'])); ?></td>
                            <td><?php echo htmlspecialchars($audit['campo_alterado']); ?></td>
                            <td><?php echo htmlspecialchars($audit['valor_anterior'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($audit['valor_novo'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($audit['alterado_por_nome']); ?></td>
                            <td><?php echo htmlspecialchars($audit['observacao'] ?? '-'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<script>
document.getElementById('uso_externo').addEventListener('change', function() {
    document.getElementById('campos_externo').style.display = this.checked ? 'block' : 'none';
});
</script>

<?php require_once '../includes/footer.php'; ?>
