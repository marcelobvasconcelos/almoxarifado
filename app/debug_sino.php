<?php
require_once 'config/db.php';
session_start();
if (!isset($_SESSION['id'])) {
    die("<h1>Erro: Usuário não logado.</h1><p>Por favor, faça login no sistema e depois acesse esta página novamente.</p><a href='login.php'>Ir para Login</a>");
}

$user_id = $_SESSION['id'];
$nome = $_SESSION['nome'];

echo "<style>body{font-family: sans-serif; padding: 20px; line-height: 1.6;} h2 {border-bottom: 2px solid #ccc; padding-bottom: 5px;} .badge {background: #ccc; padding: 2px 6px; border-radius: 4px; font-weight: bold;} .badge-warn {background: #f1c40f;} .badge-success {background: #2ecc71; color: white;}</style>";
echo "<h1>Diagnóstico de Notificações (Sino)</h1>";
echo "<p>Usuário: <strong>$nome</strong> (ID: $user_id)</p>";

// 1. Inventário
$sql_inv = "SELECT COUNT(DISTINCT i.id) FROM itens i JOIN notificacoes_movimentacao nm ON i.id = nm.item_id WHERE i.responsavel_id = ? AND nm.usuario_notificado_id = ? AND i.status_confirmacao = 'Pendente' AND i.estado != 'Excluido'";
$stmt_inv = $pdo->prepare($sql_inv);
$stmt_inv->execute([$user_id, $user_id]);
$count_inv = $stmt_inv->fetchColumn();

echo "<h2>1. Notificações de Inventário</h2>";
echo "<p>Contagem calculada para o sino: <span class='badge " . ($count_inv > 0 ? "badge-warn" : "badge-success") . "'>$count_inv</span></p>";

$sql_list_inv = "SELECT i.id, i.nome, i.status_confirmacao, i.estado FROM itens i JOIN notificacoes_movimentacao nm ON i.id = nm.item_id WHERE i.responsavel_id = ? AND nm.usuario_notificado_id = ? AND i.status_confirmacao = 'Pendente' AND i.estado != 'Excluido'";
$stmt_li = $pdo->prepare($sql_list_inv);
$stmt_li->execute([$user_id, $user_id]);
$items = $stmt_li->fetchAll(PDO::FETCH_ASSOC);

if($items) {
    echo "<ul>";
    foreach($items as $it) {
        echo "<li>Item ID: <strong>{$it['id']}</strong> - Nome: <strong>{$it['nome']}</strong> (Status: {$it['status_confirmacao']}, Estado: {$it['estado']})</li>";
    }
    echo "</ul>";
} else {
    echo "<p><em>Nenhum item pendente encontrado no inventário.</em></p>";
}

// 2. Almoxarifado
$sql_req = "SELECT COUNT(id) FROM almoxarifado_requisicoes WHERE usuario_id = ? AND status IN ('discussao', 'aprovada')";
$stmt_req = $pdo->prepare($sql_req);
$stmt_req->execute([$user_id]);
$count_req = $stmt_req->fetchColumn();

echo "<h2>2. Notificações de Almoxarifado (Requisições)</h2>";
echo "<p>Contagem calculada para o sino: <span class='badge " . ($count_req > 0 ? "badge-warn" : "badge-success") . "'>$count_req</span></p>";

$sql_list_req = "SELECT id, status FROM almoxarifado_requisicoes WHERE usuario_id = ? AND status IN ('discussao', 'aprovada')";
$stmt_lr = $pdo->prepare($sql_list_req);
$stmt_lr->execute([$user_id]);
$reqs = $stmt_lr->fetchAll(PDO::FETCH_ASSOC);

if($reqs) {
    echo "<ul>";
    foreach($reqs as $r) {
        echo "<li>Requisição ID: <strong>{$r['id']}</strong> - Status: <strong>{$r['status']}</strong></li>";
    }
    echo "</ul>";
    echo "<p><strong>Nota:</strong> Estas notificações vêm do módulo de Almoxarifado, mas são somadas ao sino geral.</p>";
} else {
    echo "<p><em>Nenhuma requisição pendente no almoxarifado.</em></p>";
}

// Total
$total = (int)$count_inv + (int)$count_req;
echo "<h2>Resumo Final</h2>";
echo "<p>Total exibido no Sino: <span style='font-size: 1.5em; font-weight: bold;'>$total</span></p>";

if ($count_inv == 0 && $count_req > 0) {
    echo "<div style='border: 1px solid #e67e22; background: #fff3e0; padding: 15px; border-radius: 5px;'>";
    echo "<strong>Análise:</strong> O sino mostra <strong>$total</strong>, mas quando você clica nele, vai para 'Notificações de Usuário' (Inventário), que está vazia ($count_inv). ";
    echo "A pendência vem do <strong>Almoxarifado ($count_req)</strong>. Verifique o módulo de Almoxarifado.";
    echo "</div>";
}
?>
