<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "1. Iniciando...<br>";

try {
    require_once '../config/db.php';
    echo "2. DB conectado<br>";
    
    if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
        die("3. Não logado");
    }
    echo "3. Usuário logado: " . $_SESSION['nome'] . "<br>";
    
    $emprestimo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    echo "4. ID: $emprestimo_id<br>";
    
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
    echo "5. Empréstimo carregado<br>";
    
    if(!$emprestimo){
        die("6. Empréstimo não encontrado");
    }
    echo "6. Empréstimo existe<br>";
    
    // Verificar permissão
    if($emprestimo['responsavel_id'] != $_SESSION['id'] && !in_array($_SESSION['permissao'], ['Administrador', 'Dev'])){
        die("7. Sem permissão");
    }
    echo "7. Permissão OK<br>";
    
    if($_SERVER["REQUEST_METHOD"] == "POST"){
        echo "8. POST recebido<br>";
        
        require_once 'criar_notificacao.php';
        echo "9. criar_notificacao.php incluído<br>";
        
        // Verificar se já existe empréstimo aprovado/em uso para este item
        $sql_check = "SELECT COUNT(*) FROM emprestimos WHERE item_id = ? AND status IN ('Aprovado', 'Em Uso') AND data_devolucao_real IS NULL";
        $stmt_check = $pdo->prepare($sql_check);
        $stmt_check->execute([$emprestimo['item_id']]);
        
        if($stmt_check->fetchColumn() > 0){
            die("10. Item já emprestado");
        }
        echo "10. Item disponível<br>";
        
        $sql_update = "UPDATE emprestimos SET status = 'Aprovado', aprovador_id = ?, responsavel_temporario_id = ?, data_aprovacao = NOW() WHERE id = ?";
        $stmt_update = $pdo->prepare($sql_update);
        
        if($stmt_update->execute([$_SESSION['id'], $emprestimo['solicitante_id'], $emprestimo_id])){
            echo "11. UPDATE executado<br>";
            
            // Criar notificação
            criarNotificacaoEmprestimo(
                $pdo,
                $emprestimo['solicitante_id'],
                'emprestimo_aprovado',
                'Seu empréstimo do item ' . $emprestimo['item_nome'] . ' foi aprovado!',
                'emprestimo/meus_emprestimos.php'
            );
            echo "12. Notificação criada<br>";
            
            echo "13. Redirecionando...<br>";
            header("location: minhas_solicitacoes.php?msg=aprovado");
            exit;
        } else {
            die("11. Erro no UPDATE");
        }
    }
    
    echo "<hr><h3>Formulário de Aprovação</h3>";
    echo "<p>Item: " . htmlspecialchars($emprestimo['item_nome']) . "</p>";
    echo "<form method='post'>";
    echo "<button type='submit'>Aprovar</button>";
    echo "</form>";
    
} catch(Exception $e) {
    echo "<br><strong>ERRO:</strong> " . $e->getMessage();
    echo "<br><pre>" . $e->getTraceAsString() . "</pre>";
}
?>
