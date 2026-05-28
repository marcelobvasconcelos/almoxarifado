<?php
require_once 'config/db.php';

if(!isset($_SESSION["permissao"]) || $_SESSION["permissao"] != 'Administrador'){
    die("Acesso negado.");
}

echo "<h2>Corrigir Item Pendente SEM Notificacao</h2>";

// Buscar item pendente SEM notificacao_movimentacao
$sql = "SELECT i.id, i.nome, i.patrimonio_novo, i.responsavel_id, i.local_id, i.criado_por,
               u.nome as responsavel_nome
        FROM itens i
        LEFT JOIN notificacoes_movimentacao nm ON i.id = nm.item_id
        LEFT JOIN usuarios u ON i.responsavel_id = u.id
        WHERE i.status_confirmacao = 'Pendente'
        AND i.estado != 'Excluido'
        AND nm.id IS NULL";

$stmt = $pdo->query($sql);
$itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($itens)) {
    echo "<p style='color:green;'>Nenhum item pendente sem notificacao encontrado!</p>";
    echo "<p><a href='dashboard.php'>Voltar</a></p>";
    exit;
}

echo "<p>Encontrados " . count($itens) . " item(ns):</p>";
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>ID</th><th>Nome</th><th>Patrimonio</th><th>Responsavel</th></tr>";
foreach ($itens as $item) {
    echo "<tr>";
    echo "<td>{$item['id']}</td>";
    echo "<td>{$item['nome']}</td>";
    echo "<td>{$item['patrimonio_novo']}</td>";
    echo "<td>{$item['responsavel_nome']} (ID: {$item['responsavel_id']})</td>";
    echo "</tr>";
}
echo "</table>";

if (!isset($_POST['corrigir'])) {
    echo "<form method='post'>";
    echo "<button type='submit' name='corrigir' value='1' style='padding:10px 20px; background:#28a745; color:white; border:none; cursor:pointer; margin-top:10px;'>Criar Notificacoes</button>";
    echo "</form>";
    exit;
}

// Criar notificacoes
$pdo->beginTransaction();
try {
    foreach ($itens as $item) {
        $admin_id = $item['criado_por'] ?? 1;
        $mensagem = "Item pendente: {$item['nome']} (Patrimonio: {$item['patrimonio_novo']})";
        
        // 1. notificacoes_movimentacao
        $sql1 = "INSERT INTO notificacoes_movimentacao (item_id, usuario_id, status, data_notificacao) 
                 VALUES (?, ?, 'Pendente', NOW())";
        $stmt1 = $pdo->prepare($sql1);
        $stmt1->execute([$item['id'], $item['responsavel_id']]);
        
        // 2. notificacoes
        $sql2 = "INSERT INTO notificacoes (usuario_id, administrador_id, tipo, mensagem, status) 
                 VALUES (?, ?, 'transferencia', ?, 'Pendente')";
        $stmt2 = $pdo->prepare($sql2);
        $stmt2->execute([$item['responsavel_id'], $admin_id, $mensagem]);
        
        $notif_id = $pdo->lastInsertId();
        
        // 3. notificacoes_itens_detalhes
        $sql3 = "INSERT INTO notificacoes_itens_detalhes (notificacao_id, item_id, status_item) 
                 VALUES (?, ?, 'Pendente')";
        $stmt3 = $pdo->prepare($sql3);
        $stmt3->execute([$notif_id, $item['id']]);
        
        echo "<p style='color:green;'>Item {$item['id']} corrigido!</p>";
    }
    
    $pdo->commit();
    echo "<hr><h3 style='color:green;'>Correcao concluida!</h3>";
    echo "<p><a href='diagnostico_notificacoes.php'>Ver Diagnostico</a> | <a href='dashboard.php'>Dashboard</a></p>";
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo "<p style='color:red;'>Erro: " . $e->getMessage() . "</p>";
}
?>
