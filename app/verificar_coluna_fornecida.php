<?php
require_once 'config/db.php';

$sql = "SHOW COLUMNS FROM almoxarifado_requisicoes_itens";
$result = mysqli_query($link, $sql);

echo "<h3>Colunas da tabela almoxarifado_requisicoes_itens:</h3>";
echo "<pre>";
while($row = mysqli_fetch_assoc($result)) {
    print_r($row);
}
echo "</pre>";

// Adicionar coluna se não existir
$sql_add = "ALTER TABLE almoxarifado_requisicoes_itens ADD COLUMN quantidade_fornecida INT DEFAULT 0 AFTER quantidade_solicitada";
if(mysqli_query($link, $sql_add)) {
    echo "<p style='color: green;'>Coluna quantidade_fornecida adicionada com sucesso!</p>";
} else {
    echo "<p style='color: red;'>Erro ao adicionar coluna: " . mysqli_error($link) . "</p>";
}

mysqli_close($link);
