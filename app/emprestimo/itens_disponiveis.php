<?php
require_once '../includes/header.php';
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

// Buscar itens disponíveis para empréstimo (não excluídos e sem empréstimos ativos/pedentes)
$sql_disponiveis = "SELECT i.id, i.nome, i.patrimonio_novo, i.estado, u.nome as responsavel_nome,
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

<h2><i class="fas fa-box-open"></i> Itens Disponíveis para Empréstimo</h2>

<div class="card mb-3">
    <div class="card-body">
        <p>Lista de itens que podem ser solicitados para empréstimo. Clique em <strong>Solicitar</strong> para iniciar uma solicitação.</p>
    </div>
</div>

<table class="table table-striped table-hover">
    <thead>
        <tr>
            <th>ID</th>
            <th>Nome</th>
            <th>Patrimônio</th>
            <th>Responsável</th>
            <th>Status Empréstimo</th>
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
                        <?php if($item['status_emprestimo'] === 'Disponível'): ?>
                            <a href="solicitar.php?item_id=<?php echo $item['id']; ?>" class="btn btn-sm btn-primary">Solicitar</a>
                        <?php else: ?>
                            <button class="btn btn-sm btn-secondary" disabled>Não disponível</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<?php require_once '../includes/footer.php'; ?>
