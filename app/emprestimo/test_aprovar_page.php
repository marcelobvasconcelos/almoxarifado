<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../config/db.php';

$emprestimo_id = 13;

// Buscar dados do empréstimo
$sql = "SELECT e.*, i.nome as item_nome, i.patrimonio_novo, i.responsavel_id,
        s.nome as solicitante_nome, l.nome as local_uso_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        JOIN usuarios s ON e.solicitante_id = s.id
        LEFT JOIN locais l ON e.local_uso_id = l.id
        WHERE e.id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$emprestimo_id]);
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

echo "<h3>Teste de Renderização</h3>";

try {
    ?>
    <p><strong>Item:</strong> <?php echo htmlspecialchars($emprestimo['item_nome']); ?> (<?php echo $emprestimo['patrimonio_novo']; ?>)</p>
    <p><strong>Solicitante:</strong> <?php echo htmlspecialchars($emprestimo['solicitante_nome']); ?></p>
    
    <?php if($emprestimo['uso_externo']): ?>
    <p><strong>Tipo de Uso:</strong> <span class="badge badge-danger">Uso Externo</span></p>
    <p><strong>Local de Uso Externo:</strong> <?php echo htmlspecialchars($emprestimo['local_uso_externo']); ?></p>
    <p><strong>Finalidade:</strong> <?php echo htmlspecialchars($emprestimo['finalidade_uso_externo']); ?></p>
    <?php else: ?>
    <p><strong>Tipo de Uso:</strong> <span class="badge badge-success">Uso Interno</span></p>
    <?php endif; ?>
    
    <p><strong>Local de Uso (Setor):</strong> <?php echo htmlspecialchars($emprestimo['local_uso_nome'] ?? '-'); ?></p>
    <p><strong>Data de Devolução Prevista:</strong> <?php echo date('d/m/Y', strtotime($emprestimo['data_devolucao_prevista'])); ?></p>
    <p><strong>Observação:</strong> <?php echo nl2br(htmlspecialchars($emprestimo['observacao'] ?? '-')); ?></p>
    
    <?php if(!empty($emprestimo['termo_aceito_tipo'])): ?>
    <p><strong>Termo Aceito:</strong> <?php echo ucfirst($emprestimo['termo_aceito_tipo']); ?> 
        <?php if(!empty($emprestimo['termo_aceito_data'])): ?>
        <small class="text-muted">(<?php echo date('d/m/Y H:i', strtotime($emprestimo['termo_aceito_data'])); ?>)</small>
        <?php endif; ?>
    </p>
    <?php endif; ?>
    
    <hr>
    <p style="color: green;">✓ Renderização OK!</p>
    <?php
} catch(Exception $e) {
    echo "<p style='color: red;'>ERRO: " . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
?>
