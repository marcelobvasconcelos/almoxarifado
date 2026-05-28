<?php
session_start();
require_once '../config/db.php';

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../login.php");
    exit;
}

$emprestimo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$sql = "SELECT e.*, i.responsavel_id, i.nome as item_nome
        FROM emprestimos e
        JOIN itens i ON e.item_id = i.id
        WHERE e.id = ? AND i.responsavel_id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$emprestimo_id, $_SESSION['id']]);
$emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$emprestimo || empty($emprestimo['prorrogacao_solicitada'])){
    header("location: index.php");
    exit;
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $motivo = trim($_POST['motivo_rejeicao']);
    
    if(empty($motivo)){
        $erro = "O motivo da rejeição é obrigatório.";
    } else {
        date_default_timezone_set('America/Sao_Paulo');
        $resposta = "\n\n[REJEITADO por " . $_SESSION['nome'] . " em " . date('d/m/Y H:i') . "]\nMotivo: " . $motivo;
        $sql_update = "UPDATE emprestimos SET prorrogacao_solicitada = NULL, justificativa_prorrogacao = CONCAT(COALESCE(justificativa_prorrogacao, ''), ?), data_resposta_prorrogacao = NOW() WHERE id = ?";
        $stmt_update = $pdo->prepare($sql_update);
        $stmt_update->execute([$resposta, $emprestimo_id]);
        
        header("location: minhas_solicitacoes.php?msg=prorrogacao_rejeitada");
        exit;
    }
}

require_once '../includes/header.php';
?>

<h2><i class="fas fa-times-circle"></i> Rejeitar Prorrogação</h2>

<div class="card">
    <div class="card-header">Rejeitar Solicitação de Prorrogação</div>
    <div class="card-body">
        <?php if(isset($erro)): ?>
        <div class="alert alert-danger"><?php echo $erro; ?></div>
        <?php endif; ?>
        
        <p><strong>Item:</strong> <?php echo htmlspecialchars($emprestimo['item_nome']); ?></p>
        <p><strong>Data Atual:</strong> <?php echo date('d/m/Y', strtotime($emprestimo['data_devolucao_prevista'])); ?></p>
        <p><strong>Nova Data Solicitada:</strong> <?php echo date('d/m/Y', strtotime($emprestimo['prorrogacao_solicitada'])); ?></p>
        <div>
            <strong>Justificativa:</strong>
            <?php
                // Formata a justificativa em blocos legíveis, separados por eventos entre colchetes
                $hist = isset($emprestimo['justificativa_prorrogacao']) ? $emprestimo['justificativa_prorrogacao'] : '';
                if(trim($hist) === ''){
                    echo '<div class="text-muted">-</div>';
                } else {
                    // Divide nos pontos onde começa um bloco '[...]' (mantém ordem cronológica de concatenação)
                    $chunks = preg_split('/\n(?=\[)/', $hist);
                    foreach($chunks as $chunk){
                        $chunk = trim($chunk);
                        if($chunk === '') continue;
                        // Extrai a tag inicial entre colchetes e o restante do texto
                        if(preg_match('/^\[([^\]]+)\]\s*(.*)$/s', $chunk, $m)){
                            $tag = htmlspecialchars($m[1]);
                            $body = trim($m[2]);
                        } else {
                            $tag = '';
                            $body = $chunk;
                        }
                        $body = nl2br(htmlspecialchars($body));
                        echo '<div class="border rounded p-2 mb-2">';
                        if($tag){
                            echo '<div class="small text-muted font-weight-bold">' . $tag . '</div>';
                        }
                        echo '<div>' . $body . '</div>';
                        echo '</div>';
                    }
                }
            ?>
        </div>
        
        <form method="post">
            <div class="form-group">
                <label>Motivo da Rejeição</label>
                <textarea name="motivo_rejeicao" class="form-control" rows="3" required placeholder="Explique o motivo da rejeição..."></textarea>
            </div>
            
            <button type="submit" class="btn btn-danger">Confirmar Rejeição</button>
            <a href="minhas_solicitacoes.php" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
