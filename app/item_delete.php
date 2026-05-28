<?php
require_once 'config/db.php';

if(!isset($_SESSION["permissao"]) || $_SESSION["permissao"] != 'Administrador'){
    die("Acesso negado.");
}

$id = $_GET['id'];

$pdo->beginTransaction();

try {
    // Obter ID do usuario Lixeira
    $stmt = $pdo->query("SELECT id FROM usuarios WHERE nome = 'Lixeira'");
    $lixeira = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$lixeira) {
        throw new Exception("Usuario Lixeira nao encontrado.");
    }
    
    $lixeira_id = $lixeira['id'];
    
    // Buscar dados atuais do item
    $stmt = $pdo->prepare("SELECT local_id, responsavel_id FROM itens WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$item) {
        throw new Exception("Item nao encontrado.");
    }
    
    // Atualizar item para Excluido
    $stmt = $pdo->prepare("UPDATE itens SET estado = 'Excluido', responsavel_id = ?, status_confirmacao = 'Confirmado' WHERE id = ?");
    $stmt->execute([$lixeira_id, $id]);
    
    // Criar movimentacao de exclusao
    $stmt = $pdo->prepare("INSERT INTO movimentacoes (item_id, local_origem_id, local_destino_id, usuario_id, usuario_anterior_id, status_confirmacao, data_movimentacao) VALUES (?, ?, ?, ?, ?, 'Confirmado', NOW())");
    $stmt->execute([$id, $item['local_id'], $item['local_id'], $_SESSION['id'], $item['responsavel_id']]);
    
    // Atualizar notificacoes para Confirmado
    $stmt = $pdo->prepare("UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado' WHERE item_id = ?");
    $stmt->execute([$id]);
    
    $pdo->commit();
    header("location: itens.php");
    exit();
    
} catch (Exception $e) {
    $pdo->rollBack();
    die("Erro ao excluir item: " . $e->getMessage());
}
?>