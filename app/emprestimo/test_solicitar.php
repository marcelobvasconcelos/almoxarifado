<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../config/db.php';

echo "Testando solicitação...<br>";

// Simular POST
$_POST['itens_json'] = '[{"id":1,"nome":"Teste","patrimonio_novo":"123","responsavel_nome":"Admin"}]';
$_POST['data_devolucao_prevista'] = date('Y-m-d', strtotime('+7 days'));
$_POST['local_uso_id'] = 1;
$_POST['observacao'] = 'Teste';
$_POST['tipo_uso'] = 'interno';
$_POST['termo_tipo'] = 'interno';
$_POST['termo_aceito'] = 1;

$itens = json_decode($_POST['itens_json'], true);
echo "Itens decodificados: ";
var_dump($itens);
echo "<br>";

$uso_externo = (isset($_POST['tipo_uso']) && $_POST['tipo_uso'] == 'externo') ? 1 : 0;
echo "Uso externo: $uso_externo<br>";

$local_uso_externo = ($uso_externo && isset($_POST['local_uso_externo'])) ? $_POST['local_uso_externo'] : null;
$finalidade_uso_externo = ($uso_externo && isset($_POST['finalidade_uso_externo'])) ? $_POST['finalidade_uso_externo'] : null;

echo "Local externo: " . ($local_uso_externo ?? 'NULL') . "<br>";
echo "Finalidade: " . ($finalidade_uso_externo ?? 'NULL') . "<br>";

// Buscar termos
$stmt_termos = $pdo->query("SELECT id, tipo_termo, texto FROM configuracoes_termos_responsabilidade");
$termos = [];
while($row = $stmt_termos->fetch(PDO::FETCH_ASSOC)){
    $termos[$row['tipo_termo']] = $row;
}

echo "Termos carregados: " . count($termos) . "<br>";

$termo_tipo = $_POST['termo_tipo'];
$termo_id = $termos[$termo_tipo]['id'];

echo "Termo ID: $termo_id<br>";

// Testar INSERT
$sql = "INSERT INTO emprestimos (item_id, solicitante_id, data_devolucao_prevista, local_uso_id, observacao, uso_externo, local_uso_externo, finalidade_uso_externo, termo_aceito_tipo, termo_aceito_data, termo_aceito_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, 'Pendente')";

echo "SQL preparado<br>";

try {
    $stmt = $pdo->prepare($sql);
    echo "Statement preparado<br>";
    
    $result = $stmt->execute([1, $_SESSION['id'], $_POST['data_devolucao_prevista'], $_POST['local_uso_id'], $_POST['observacao'], $uso_externo, $local_uso_externo, $finalidade_uso_externo, $termo_tipo, $termo_id]);
    
    echo "Executado: " . ($result ? 'SIM' : 'NÃO') . "<br>";
    
    if(!$result) {
        echo "Erro: ";
        print_r($stmt->errorInfo());
    }
} catch(Exception $e) {
    echo "ERRO: " . $e->getMessage();
}
?>
