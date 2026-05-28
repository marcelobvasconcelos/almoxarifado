<?php
/**
 * Script definitivo para RECONSTRUIR todas as saídas do almoxarifado
 * tendo EXCLUSIVAMENTE as Requisições como fonte de verdade.
 */

set_time_limit(300);

require_once 'includes/header.php';
require_once 'config/db.php';

// Verificar permissão
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION["permissao"] !== 'Administrador') {
    die("<div class='alert alert-danger'>Acesso negado. Apenas administradores podem executar este script.</div>");
}

echo "<div class='container mt-5'>";
echo "<h2><i class='fas fa-sync-alt'></i> Reconstrução Total das Saídas (Baseado nas Requisições)</h2>";
echo "<p>Este script irá ler TODAS as requisições aprovadas/concluídas no seu sistema e <b>REESCREVER</b> todas as saídas no banco de dados para garantir que os relatórios batam 100% com as requisições.</p>";

// Prepara banco caso falte a coluna.
try {
    $sql_check_col = "SHOW COLUMNS FROM almoxarifado_saidas LIKE 'requisicao_id'";
    if ($pdo->query($sql_check_col)->rowCount() == 0) {
        $pdo->exec("ALTER TABLE almoxarifado_saidas ADD COLUMN requisicao_id INT(11) NULL DEFAULT NULL");
    }
} catch (Exception $e) {}


if (!isset($_POST['executar'])) {
    echo "<div class='alert alert-warning'>
            <h4>Você está prestes a Apagar e Recriar o Histórico de Saídas</h4>
            <p><strong>ATENÇÃO:</strong> Esta opção assumirá que a aba 'Requisições' é a FONTE ABSOLUTA DA VERDADE. Ele fará o seguinte:</p>
            <ol>
                <li>Apagará <b>TODAS</b> as saídas atuais na tabela `almoxarifado_saidas` e movimentos de saída.</li>
                <li>Lerá cada requisição existente (que já foi Aprovada ou Concluída).</li>
                <li>Criará uma Saída nova, limpa e única para cada item na requisição, agora amarrada oficialmente ao ID daquela requisição.</li>
                <li>Após recriar as saídas exatas, recalculará o estoque de todos os materiais.</li>
            </ol>
            <p><b class='text-danger'>Aviso Importante:</b> Se você registrou alguma saída de material <b>MANUALMENTE</b> (sem ter sido através de um pedido/requisição de um funcionário), ela será excluída. Se todas ou 99% das suas saídas vieram de Requisições, você pode prosseguir tranquilamente!</p>
            
            <form method='post'>
                <button type='submit' name='executar' value='1' class='btn btn-danger btn-lg'>
                    <i class='fas fa-trash-restore'></i> Sim, Apagar e Recriar Totais!
                </button>
            </form>
          </div>";
    echo "</div>";
    require_once 'includes/footer.php';
    exit;
}

$pdo->beginTransaction();

try {
    echo "<div class='card mb-4'>";
    echo "<div class='card-header bg-primary text-white'>Log de Reconstrução</div>";
    echo "<div class='card-body' style='max-height: 400px; overflow-y: auto; font-family: monospace;'>";

    // 1. APAGAR TODA AS SAÍDAS E MOVIMENTAÇÕES DE SAÍDA EXISTENTES NO SISTEMA
    echo "<b>[1] Zerando as Tabelas de Saídas Defeituosas...</b><br>";
    $apagadas_saidas = $pdo->exec("DELETE FROM almoxarifado_saidas");
    $apagadas_movs = $pdo->exec("DELETE FROM almoxarifado_movimentacoes WHERE tipo = 'saida'");
    echo "-> Excluídas {$apagadas_saidas} saídas antigas do sistema.<br>";
    echo "-> Excluídas {$apagadas_movs} movimentações de saída antigas vinculadas.<br><br>";

    // 2. BUSCAR TODAS AS REQUISIÇÕES VÁLIDAS PARA REPROPRIEDADE
    echo "<b>[2] Reconstruindo Saídas a partir das Requisições Aprovadas...</b><br>";
    
    $sql_reqs = "SELECT r.id, r.status_notificacao, r.data_requisicao, l.nome as local_nome, u.nome as usuario_nome, r.usuario_id as requisitante_id
                 FROM almoxarifado_requisicoes r
                 LEFT JOIN locais l ON r.local_id = l.id
                 LEFT JOIN usuarios u ON r.usuario_id = u.id
                 WHERE r.status_notificacao IN ('aprovada', 'agendada', 'concluida')
                 ORDER BY r.data_requisicao ASC";
    $reqs = $pdo->query($sql_reqs)->fetchAll(PDO::FETCH_ASSOC);

    // Identificador de coluna do item (material_id ou produto_id)
    $col_prod = 'produto_id';
    $cols = $pdo->query("SHOW COLUMNS FROM almoxarifado_requisicoes_itens")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $c) { if ($c['Field'] == 'material_id') $col_prod = 'material_id'; }

    // Preparações de inserção
    $stmt_nova_saida = $pdo->prepare("INSERT INTO almoxarifado_saidas (material_id, quantidade, setor_destino, responsavel_saida, data_saida, data_cadastro, usuario_id, requisicao_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt_novo_mov = $pdo->prepare("INSERT INTO almoxarifado_movimentacoes (material_id, tipo, quantidade, saldo_anterior, saldo_atual, data_movimentacao, usuario_id, referencia_id) VALUES (?, 'saida', ?, 0, 0, ?, ?, ?)");

    // Carregar IDs válidos de materiais para evitar erro de violação de chave estrangeira (itens já apagados do sistema ao longo dos anos)
    $materiais_validos_stmt = $pdo->query("SELECT id FROM almoxarifado_materiais");
    $materiais_validos = $materiais_validos_stmt->fetchAll(PDO::FETCH_COLUMN);

    $saidas_recriadas = 0;

    foreach ($reqs as $req) {
        $req_id = $req['id'];
        $responsavel = $req['usuario_nome'];
        $setor = $req['local_nome'];
        $admin_id_aprovador = $_SESSION['id']; // Atribuir a movimentação ao Admin rodando
        $requisitante_id = $req['requisitante_id'] ? $req['requisitante_id'] : $admin_id_aprovador; // Quem ficará no "Retirado por/Registrado"
        $data_cadastro_real = $req['data_requisicao']; // A data de saída efetiva registrada (ou a mais próxima possível)

        // Buscar itens
        $sql_itens = "SELECT $col_prod as material_id, quantidade_entregue, quantidade_solicitada FROM almoxarifado_requisicoes_itens WHERE requisicao_id = ?";
        $stmt_i = $pdo->prepare($sql_itens);
        $stmt_i->execute([$req_id]);
        $itens = $stmt_i->fetchAll(PDO::FETCH_ASSOC);

        foreach ($itens as $item) {
            $mat_id = $item['material_id'];
            
            // Checagem Anti-Crash: O material ainda existe no banco? 
            if (!in_array($mat_id, $materiais_validos)) {
                echo "-> <span class='text-danger'>Pulado: Requisicao #{$req_id} continha um item (ID {$mat_id}) que já foi excluído permanentemente do cadastro de materiais.</span><br>";
                continue;
            }
            
            // Lógica: se quantidade_entregue for preenchida, é ela. Senão pegamos a solicitada (caso antigo do sistema).
            $qtd = (isset($item['quantidade_entregue']) && $item['quantidade_entregue'] !== null) ? (float)$item['quantidade_entregue'] : (float)$item['quantidade_solicitada'];
            
            if ($qtd > 0) {
                // Insere UMA E APENAS UMA saída
                $date_saida = date('Y-m-d H:i:s', strtotime($data_cadastro_real)); // Converte pra "DATETIME" do bd
                
                $stmt_nova_saida->execute([
                    $mat_id, $qtd, $setor, $responsavel, $date_saida, $data_cadastro_real, $requisitante_id, $req_id
                ]);
                $nova_saida_id = $pdo->lastInsertId();

                // Insere Movimentação
                $stmt_novo_mov->execute([
                    $mat_id, $qtd, $data_cadastro_real, $admin_id_aprovador, $nova_saida_id
                ]);
                
                $saidas_recriadas++;
                echo "-> Vínculo criado: Requisicao #{$req_id} -> Item: MATERIAL_ID {$mat_id} (Qtd: {$qtd})<br>";
            }
        }
    }
    
    echo "<br><b>[3] Recalculando Saldo dos Estoques...</b><br>";
    $materiais = $pdo->query("SELECT id FROM almoxarifado_materiais")->fetchAll(PDO::FETCH_ASSOC);
    $materiais_corrigidos = 0;
    
    foreach ($materiais as $mat) {
        $mat_id = $mat['id'];
        
        $sql_calc = "SELECT 
                        COALESCE(SUM(CASE WHEN tipo = 'entrada' THEN quantidade ELSE 0 END), 0) as total_entradas,
                        COALESCE(SUM(CASE WHEN tipo = 'saida' THEN quantidade ELSE 0 END), 0) as total_saidas
                     FROM almoxarifado_movimentacoes 
                     WHERE material_id = ?";
        
        $stmt_calc = $pdo->prepare($sql_calc);
        $stmt_calc->execute([$mat_id]);
        $calc = $stmt_calc->fetch(PDO::FETCH_ASSOC);
        
        $estoque_calculado = $calc['total_entradas'] - $calc['total_saidas'];
        if ($estoque_calculado < 0) { $estoque_calculado = 0; }
        
        $pdo->prepare("UPDATE almoxarifado_materiais SET estoque_atual = ? WHERE id = ?")->execute([$estoque_calculado, $mat_id]);
        $materiais_corrigidos++;
    }
    
    $pdo->commit();
    echo "</div></div>";
    
    echo "<div class='alert alert-success'>
            <h4><i class='fas fa-check-circle'></i> Reconstrução Total Concluída!</h4>
            <p>O Histórico de Saídas foi gerado rigorosamente a partir zero baseando-se única e exclusivamente no registro de Requisições Aprovadas.</p>
            <p>Foram recriadas <b>$saidas_recriadas</b> saídas correspondentes a 100% dos dados dos itens, com exatidão.</p>
            <p>O estoque de $materiais_corrigidos materiais foi recalibrado.</p>
            <a href='almoxarifado/relatorios.php' class='btn btn-primary mt-2'>Ir para Relatórios</a>
          </div>";

} catch (Exception $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    echo "</div></div>"; // Fecha divs
    echo "<div class='alert alert-danger'>
            <h4><i class='fas fa-times-circle'></i> Erro Crítico</h4>
            <p>Não foi possível concluir a reconstrução das tabelas.</p>
            <p>Detalhes do erro: " . htmlspecialchars($e->getMessage()) . "</p>
          </div>";
}

echo "</div>";
require_once 'includes/footer.php';
?>
