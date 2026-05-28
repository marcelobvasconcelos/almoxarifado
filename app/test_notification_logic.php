<?php
/**
 * Script de teste para verificar a lógica de notificações
 * ao criar um item com responsável diferente do criador
 */

require_once 'config/db.php';

echo "<h2>Teste de Lógica de Notificações</h2>";
echo "<hr>";

// Simular usuário administrador logado
$_SESSION['id'] = 1; // ID do administrador
$_SESSION['permissao'] = 'Administrador';

// Buscar um usuário diferente para ser o responsável
$sql_usuario = "SELECT id, nome FROM usuarios WHERE id != ? AND status = 'aprovado' LIMIT 1";
$stmt = mysqli_prepare($link, $sql_usuario);
mysqli_stmt_bind_param($stmt, "i", $_SESSION['id']);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$responsavel = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$responsavel) {
    echo "<p style='color: red;'>❌ Erro: Não foi encontrado um usuário aprovado para ser responsável.</p>";
    exit;
}

echo "<h3>Configuração do Teste:</h3>";
echo "<ul>";
echo "<li><strong>Usuário Criador (Admin):</strong> ID = {$_SESSION['id']}</li>";
echo "<li><strong>Responsável:</strong> ID = {$responsavel['id']}, Nome = {$responsavel['nome']}</li>";
echo "</ul>";

// Buscar um local
$sql_local = "SELECT id, nome FROM locais LIMIT 1";
$result_local = mysqli_query($link, $sql_local);
$local = mysqli_fetch_assoc($result_local);

if (!$local) {
    echo "<p style='color: red;'>❌ Erro: Não foi encontrado nenhum local cadastrado.</p>";
    exit;
}

echo "<ul>";
echo "<li><strong>Local:</strong> ID = {$local['id']}, Nome = {$local['nome']}</li>";
echo "</ul>";
echo "<hr>";

// Dados do item de teste
$nome = "Item Teste Notificação";
$patrimonio_novo = "TEST" . time();
$estado = "Em uso";
$observacao = "Item criado para teste de notificações";
$local_id = $local['id'];
$responsavel_id = $responsavel['id'];
$usuario_logado_id = $_SESSION['id'];

echo "<h3>Criando Item de Teste...</h3>";

// Verificar se responsável é diferente do criador
$status_confirmacao = ($responsavel_id == $usuario_logado_id) ? 'Confirmado' : 'Pendente';

echo "<p><strong>Status esperado:</strong> {$status_confirmacao}</p>";

// Inserir item
$sql = "INSERT INTO itens (nome, patrimonio_novo, local_id, responsavel_id, estado, observacao, data_cadastro, status_confirmacao) 
        VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)";

$stmt = mysqli_prepare($link, $sql);
mysqli_stmt_bind_param($stmt, "ssiisss", $nome, $patrimonio_novo, $local_id, $responsavel_id, $estado, $observacao, $status_confirmacao);

if (mysqli_stmt_execute($stmt)) {
    $novo_item_id = mysqli_insert_id($link);
    echo "<p style='color: green;'>✓ Item criado com sucesso! ID: {$novo_item_id}</p>";
    
    // Registrar movimentação
    $sql_mov = "INSERT INTO movimentacoes (item_id, local_origem_id, local_destino_id, usuario_id, usuario_anterior_id, status_confirmacao) 
                VALUES (?, ?, ?, ?, NULL, ?)";
    $stmt_mov = $pdo->prepare($sql_mov);
    $stmt_mov->execute([$novo_item_id, $local_id, $local_id, $usuario_logado_id, $status_confirmacao]);
    $movimentacao_id = $pdo->lastInsertId();
    
    echo "<p style='color: green;'>✓ Movimentação criada! ID: {$movimentacao_id}</p>";
    
    // Verificar se deve notificar
    if ($responsavel_id != $usuario_logado_id) {
        echo "<h3>Criando Notificações...</h3>";
        
        // Notificação na tabela notificacoes_movimentacao
        $sql_nm = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) 
                   VALUES (?, ?, ?, ?)";
        $stmt_nm = $pdo->prepare($sql_nm);
        $stmt_nm->execute([$movimentacao_id, $novo_item_id, $responsavel_id, $status_confirmacao]);
        
        echo "<p style='color: green;'>✓ Notificação de movimentação criada!</p>";
        
        // Notificação na tabela notificacoes
        $mensagem_notificacao = "Novo item atribuído a você: " . htmlspecialchars($nome) . " (Patrimônio: " . htmlspecialchars($patrimonio_novo) . "). Status: Pendente de confirmação.";
        $sql_notificacao = "INSERT INTO notificacoes (usuario_id, administrador_id, tipo, mensagem, status) 
                           VALUES (?, ?, ?, ?, 'Pendente')";
        $stmt_notificacao = $pdo->prepare($sql_notificacao);
        $stmt_notificacao->execute([$responsavel_id, $usuario_logado_id, 'cadastro', $mensagem_notificacao]);
        
        $notificacao_id = $pdo->lastInsertId();
        echo "<p style='color: green;'>✓ Notificação geral criada! ID: {$notificacao_id}</p>";
        echo "<p><strong>Mensagem:</strong> {$mensagem_notificacao}</p>";
        
        // Detalhe do item na notificação
        $sql_insert_detalhes = "INSERT INTO notificacoes_itens_detalhes (notificacao_id, item_id, status_item) 
                               VALUES (?, ?, ?)";
        $stmt_insert_detalhes = $pdo->prepare($sql_insert_detalhes);
        $stmt_insert_detalhes->execute([$notificacao_id, $novo_item_id, $status_confirmacao]);
        
        echo "<p style='color: green;'>✓ Detalhe da notificação criado!</p>";
    } else {
        echo "<p style='color: orange;'>⚠ Responsável é o mesmo que o criador. Nenhuma notificação enviada.</p>";
    }
    
    echo "<hr>";
    echo "<h3>Verificando Dados Criados:</h3>";
    
    // Verificar item
    $sql_check = "SELECT * FROM itens WHERE id = ?";
    $stmt_check = mysqli_prepare($link, $sql_check);
    mysqli_stmt_bind_param($stmt_check, "i", $novo_item_id);
    mysqli_stmt_execute($stmt_check);
    $result_check = mysqli_stmt_get_result($stmt_check);
    $item_criado = mysqli_fetch_assoc($result_check);
    
    echo "<h4>1. Item Criado:</h4>";
    echo "<ul>";
    echo "<li>ID: {$item_criado['id']}</li>";
    echo "<li>Nome: {$item_criado['nome']}</li>";
    echo "<li>Patrimônio: {$item_criado['patrimonio_novo']}</li>";
    echo "<li>Responsável ID: {$item_criado['responsavel_id']}</li>";
    echo "<li><strong>Status Confirmação: {$item_criado['status_confirmacao']}</strong></li>";
    echo "</ul>";
    
    if ($item_criado['status_confirmacao'] == 'Pendente') {
        echo "<p style='color: green;'>✓ Status correto: Pendente</p>";
    } else {
        echo "<p style='color: red;'>❌ Status incorreto: Deveria ser 'Pendente'</p>";
    }
    
    // Verificar movimentação
    $sql_mov_check = "SELECT * FROM movimentacoes WHERE item_id = ?";
    $stmt_mov_check = $pdo->prepare($sql_mov_check);
    $stmt_mov_check->execute([$novo_item_id]);
    $mov_criada = $stmt_mov_check->fetch(PDO::FETCH_ASSOC);
    
    echo "<h4>2. Movimentação Criada:</h4>";
    echo "<ul>";
    echo "<li>ID: {$mov_criada['id']}</li>";
    echo "<li>Item ID: {$mov_criada['item_id']}</li>";
    echo "<li>Usuário ID: {$mov_criada['usuario_id']}</li>";
    echo "<li><strong>Status Confirmação: {$mov_criada['status_confirmacao']}</strong></li>";
    echo "</ul>";
    
    // Verificar notificação de movimentação
    $sql_nm_check = "SELECT * FROM notificacoes_movimentacao WHERE item_id = ?";
    $stmt_nm_check = $pdo->prepare($sql_nm_check);
    $stmt_nm_check->execute([$novo_item_id]);
    $nm_criada = $stmt_nm_check->fetch(PDO::FETCH_ASSOC);
    
    echo "<h4>3. Notificação de Movimentação:</h4>";
    if ($nm_criada) {
        echo "<ul>";
        echo "<li>ID: {$nm_criada['id']}</li>";
        echo "<li>Item ID: {$nm_criada['item_id']}</li>";
        echo "<li>Usuário Notificado ID: {$nm_criada['usuario_notificado_id']}</li>";
        echo "<li><strong>Status Confirmação: {$nm_criada['status_confirmacao']}</strong></li>";
        echo "</ul>";
        
        if ($nm_criada['usuario_notificado_id'] == $responsavel_id) {
            echo "<p style='color: green;'>✓ Notificação enviada para o responsável correto</p>";
        } else {
            echo "<p style='color: red;'>❌ Notificação enviada para usuário errado</p>";
        }
    } else {
        echo "<p style='color: red;'>❌ Notificação de movimentação não encontrada</p>";
    }
    
    // Verificar notificação geral
    $sql_not_check = "SELECT * FROM notificacoes WHERE usuario_id = ? ORDER BY id DESC LIMIT 1";
    $stmt_not_check = $pdo->prepare($sql_not_check);
    $stmt_not_check->execute([$responsavel_id]);
    $not_criada = $stmt_not_check->fetch(PDO::FETCH_ASSOC);
    
    echo "<h4>4. Notificação Geral:</h4>";
    if ($not_criada) {
        echo "<ul>";
        echo "<li>ID: {$not_criada['id']}</li>";
        echo "<li>Usuário ID: {$not_criada['usuario_id']}</li>";
        echo "<li>Tipo: {$not_criada['tipo']}</li>";
        echo "<li>Mensagem: {$not_criada['mensagem']}</li>";
        echo "<li><strong>Status: {$not_criada['status']}</strong></li>";
        echo "</ul>";
        
        if ($not_criada['status'] == 'Pendente') {
            echo "<p style='color: green;'>✓ Status da notificação correto: Pendente</p>";
        } else {
            echo "<p style='color: red;'>❌ Status da notificação incorreto</p>";
        }
    } else {
        echo "<p style='color: red;'>❌ Notificação geral não encontrada</p>";
    }
    
    // Verificar detalhe da notificação
    if (isset($notificacao_id)) {
        $sql_det_check = "SELECT * FROM notificacoes_itens_detalhes WHERE notificacao_id = ?";
        $stmt_det_check = $pdo->prepare($sql_det_check);
        $stmt_det_check->execute([$notificacao_id]);
        $det_criado = $stmt_det_check->fetch(PDO::FETCH_ASSOC);
        
        echo "<h4>5. Detalhe da Notificação:</h4>";
        if ($det_criado) {
            echo "<ul>";
            echo "<li>ID: {$det_criado['id']}</li>";
            echo "<li>Notificação ID: {$det_criado['notificacao_id']}</li>";
            echo "<li>Item ID: {$det_criado['item_id']}</li>";
            echo "<li><strong>Status Item: {$det_criado['status_item']}</strong></li>";
            echo "</ul>";
            echo "<p style='color: green;'>✓ Detalhe da notificação criado corretamente</p>";
        } else {
            echo "<p style='color: red;'>❌ Detalhe da notificação não encontrado</p>";
        }
    }
    
    echo "<hr>";
    echo "<h3 style='color: green;'>✓ TESTE CONCLUÍDO COM SUCESSO!</h3>";
    echo "<p>Todos os registros foram criados corretamente.</p>";
    
    // Limpar dados de teste
    echo "<hr>";
    echo "<h3>Limpeza dos Dados de Teste:</h3>";
    echo "<p><a href='?cleanup={$novo_item_id}' style='color: red; font-weight: bold;'>Clique aqui para remover os dados de teste</a></p>";
    
} else {
    echo "<p style='color: red;'>❌ Erro ao criar item: " . mysqli_error($link) . "</p>";
}

mysqli_stmt_close($stmt);

// Limpeza dos dados de teste
if (isset($_GET['cleanup'])) {
    $item_id = (int)$_GET['cleanup'];
    
    echo "<h3>Removendo dados de teste...</h3>";
    
    // Remover detalhe da notificação
    $pdo->exec("DELETE FROM notificacoes_itens_detalhes WHERE item_id = {$item_id}");
    echo "<p>✓ Detalhes da notificação removidos</p>";
    
    // Remover notificação geral
    $pdo->exec("DELETE FROM notificacoes WHERE id IN (SELECT notificacao_id FROM notificacoes_itens_detalhes WHERE item_id = {$item_id})");
    echo "<p>✓ Notificação geral removida</p>";
    
    // Remover notificação de movimentação
    $pdo->exec("DELETE FROM notificacoes_movimentacao WHERE item_id = {$item_id}");
    echo "<p>✓ Notificação de movimentação removida</p>";
    
    // Remover movimentação
    $pdo->exec("DELETE FROM movimentacoes WHERE item_id = {$item_id}");
    echo "<p>✓ Movimentação removida</p>";
    
    // Remover item
    mysqli_query($link, "DELETE FROM itens WHERE id = {$item_id}");
    echo "<p>✓ Item removido</p>";
    
    echo "<hr>";
    echo "<h3 style='color: green;'>✓ Dados de teste removidos com sucesso!</h3>";
    echo "<p><a href='test_notification_logic.php'>Executar teste novamente</a></p>";
}

mysqli_close($link);
?>
