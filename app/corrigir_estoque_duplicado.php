<?php
/**
 * Script para corrigir inconsistências de estoque no almoxarifado geradas pelo bug
 * do duplo abatimento ao aprovar e entregar requisições.
 * 
 * Este script recalcula o estoque atual de todos os materiais com base nas
 * movimentações (entradas e saídas) registradas, ou baseia-se nas requisições 
 * para encontrar duplicatas nas inserções.
 */

// Permite execução longa se necessário
set_time_limit(300);

require_once 'includes/header.php';
require_once 'config/db.php';

// Verificar permissão
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION["permissao"] !== 'Administrador') {
    die("<div class='alert alert-danger'>Acesso negado. Apenas administradores podem executar este script.</div>");
}

echo "<div class='container mt-5'>";
echo "<h2><i class='fas fa-tools'></i> Correção de Inconsistências de Estoque</h2>";
echo "<p>Este script irá recalcular os estoques com base nas entradas e saídas reais registradas no sistema, ignorando saídas que foram possivelmente inseridas em duplicidade.</p>";

if (!isset($_POST['executar'])) {
    echo "<div class='alert alert-warning'>
            <h4>Atenção!</h4>
            <p>O script irá identificar movimentações de saída criadas na MESMA requisição no MESMO intervalo de tempo estreito que causaram duplo abatimento de estoque.</p>
            <p>Ele fará as seguintes correções:</p>
            <ul>
                <li>Apagará a segunda (e subsequentes) saída duplicada na tabela `almoxarifado_saidas`.</li>
                <li>Apagará a movimentação duplicada na tabela `almoxarifado_movimentacoes`.</li>
                <li>Recalculará o número correto do `estoque_atual` de cada material varrendo TODAS AS ENTRADAS MENOS SAÍDAS oficiais.</li>
            </ul>
            <p><strong>Recomenda-se realizar o backup antes de rodar qualquer script deste tipo.</strong></p>
            <form method='post'>
                <button type='submit' name='executar' value='1' class='btn btn-danger btn-lg'>
                    <i class='fas fa-exclamation-triangle'></i> Executar Correção Definitiva
                </button>
            </form>
          </div>";
    echo "</div>";
    require_once 'includes/footer.php';
    exit;
}

// ---- PREPARAR ESTRUTURA DO BANCO (SE NECESSÁRIO) ----
try {
    $sql_check_col = "SHOW COLUMNS FROM almoxarifado_saidas LIKE 'requisicao_id'";
    $stmt_col = $pdo->query($sql_check_col);
    if ($stmt_col->rowCount() == 0) {
        $pdo->exec("ALTER TABLE almoxarifado_saidas ADD COLUMN requisicao_id INT(11) NULL DEFAULT NULL");
    }
} catch (Exception $e) {
    die("<div class='alert alert-danger'>Erro no banco de dados ao preparar a estrutura para a correção: " . htmlspecialchars($e->getMessage()) . "</div>");
}
// ----------------------------------------------------

$pdo->beginTransaction();

try {
    echo "<div class='card mb-4'>";
    echo "<div class='card-header bg-primary text-white'>Log de Operações</div>";
    echo "<div class='card-body' style='max-height: 400px; overflow-y: auto; font-family: monospace;'>";

    // 1. RASTREAMENTO INTELIGENTE POR REQUISIÇÃO E LIMPEZA DE SAÍDAS DUPLICADAS
    echo "<b>[1] Rastreando Saídas Históricas pelas Requisições...</b><br>";
    
    // Obter todas as requisições que estão num estado onde itens saíram (aprovada, agendada, concluída)
    $sql_reqs = "SELECT r.id, r.status_notificacao, r.data_requisicao, l.nome as local_nome, u.nome as usuario_nome
                 FROM almoxarifado_requisicoes r
                 LEFT JOIN locais l ON r.local_id = l.id
                 LEFT JOIN usuarios u ON r.usuario_id = u.id
                 WHERE r.status_notificacao IN ('aprovada', 'agendada', 'concluida')
                 ORDER BY r.data_requisicao ASC";
    $reqs = $pdo->query($sql_reqs)->fetchAll(PDO::FETCH_ASSOC);

    // Detectar nome da coluna de produto (compatibilidade com diferentes versões do banco)
    $sql_check_col = "SHOW COLUMNS FROM almoxarifado_requisicoes_itens";
    $stmt_check_col = $pdo->query($sql_check_col);
    $columns = $stmt_check_col->fetchAll(PDO::FETCH_ASSOC);
    $col_prod = 'produto_id';
    foreach ($columns as $col) {
        if ($col['Field'] == 'material_id') { $col_prod = 'material_id'; break; }
    }

    $saidas_removidas = 0;
    $saidas_linkadas = 0;

    foreach ($reqs as $req) {
        $req_id = $req['id'];
        $responsavel = $req['usuario_nome'];
        $setor = $req['local_nome'];
        $data_req = $req['data_requisicao']; // Não devemos buscar saídas ANTES dessa data

        // Buscar itens dessa requisição
        $sql_itens = "SELECT $col_prod as material_id, quantidade_entregue FROM almoxarifado_requisicoes_itens WHERE requisicao_id = ?";
        $stmt_itens = $pdo->prepare($sql_itens);
        $stmt_itens->execute([$req_id]);
        $itens = $stmt_itens->fetchAll(PDO::FETCH_ASSOC);

        foreach ($itens as $item) {
            $mat_id = $item['material_id'];
            $qtd_entregue = (float)$item['quantidade_entregue'];
            
            if ($qtd_entregue <= 0) continue; // Não teve saída
            
            // Buscar todas as saídas no painel que BATESSEM com essa exata requisição 
            // no mesmo material, mesma quantidade, mesmo destino/responsável depois da criação
            // (Isso rastreia especificamente o bug entre o APROVAR e o ENTREGAR)
            $sql_busca_saidas = "SELECT id, data_cadastro, requisicao_id 
                                 FROM almoxarifado_saidas 
                                 WHERE material_id = ? AND quantidade = ? 
                                 AND responsavel_saida = ? AND setor_destino = ?
                                 AND data_cadastro >= ?
                                 AND (requisicao_id IS NULL OR requisicao_id = ?)
                                 ORDER BY data_cadastro ASC";
            $stmt_busca_s = $pdo->prepare($sql_busca_saidas);
            $stmt_busca_s->execute([$mat_id, $qtd_entregue, $responsavel, $setor, $data_req, $req_id]);
            $saidas_achadas = $stmt_busca_s->fetchAll(PDO::FETCH_ASSOC);

            // Verificamos se houve duplicação de saídas para ESTE EXATO RASTREAMENTO.
            // Regra: Uma requisição gera apenas UMA saída do item X.
            if (count($saidas_achadas) > 0) {
                // Manteremos a PRINCEIRA saída (a mais antiga logo após a req) e amarraremos ela.
                $saida_valida = $saidas_achadas[0];
                $id_valida = $saida_valida['id'];
                $data_valida = strtotime($saida_valida['data_cadastro']);
                
                // Forçar a inserção do requisicao_id na saída válida para que futuras auditorias fiquem 100% amarradas
                if (empty($saida_valida['requisicao_id'])) {
                    $pdo->prepare("UPDATE almoxarifado_saidas SET requisicao_id = ? WHERE id = ?")
                        ->execute([$req_id, $id_valida]);
                    $saidas_linkadas++;
                }

                // Há duplicatas potenciais para investigar
                if (count($saidas_achadas) > 1) {
                    for ($i = 1; $i < count($saidas_achadas); $i++) {
                        $id_duplicata = $saidas_achadas[$i]['id'];
                        $data_duplicata = strtotime($saidas_achadas[$i]['data_cadastro']);
                        $req_id_duplicata = $saidas_achadas[$i]['requisicao_id'];
                        
                        // DELETAREMOS a saída secundária se e somente se:
                        // 1. Ela já herdou do código novo o mesmo requisicao_id (mesma requisição gerou duas saídas) OU
                        // 2. Ela está orfã E foi registrada na mesma janela de 2 HORAS (7200 segs) da saída principal (clique duplo/bug do entregar)
                        // Se for uma saída de 24 horas depois, é provável que seja uma SEGUNDA requisação legítima do mesmo usuário, e será ignorada aqui para ser capturada e amarrada em seu devido loop depois.
                        if ($req_id_duplicata == $req_id || (empty($req_id_duplicata) && ($data_duplicata - $data_valida) <= 7200)) {

                            $pdo->prepare("DELETE FROM almoxarifado_saidas WHERE id = ?")->execute([$id_duplicata]);
                            
                            // Tentar remover a movimentação fantasma com referencia_id = essa saída
                            $pdo->prepare("DELETE FROM almoxarifado_movimentacoes WHERE tipo = 'saida' AND referencia_id = ?")->execute([$id_duplicata]);
                            
                            $saidas_removidas++;
                        }
                    }
                }
            }
        }
    }
    
    echo "-> Rastreadas e vinculadas definitivamente $saidas_linkadas saída(s) em suas respectivas requisições.<br>";
    if ($saidas_removidas > 0) {
        echo "-> Encontrada(s) e removida(s) $saidas_removidas saída(s) secundária(s) duplicada(s) dentro do ciclo da mesma requisição.<br>";
    } else {
        echo "-> Nenhuma saída duplicada para a mesma requisição encontrada hoje.<br>";
    }

    echo "<br><b>[2] Removendo Movimentações Duplicadas Órfãs (Referencia)...</b><br>";
    // Opcionalmente podemos limpar movimentações cujas saidas equivalentes já não existam na base (já apagadas em outros setups)
    $sql_limpa_movs = "DELETE m FROM almoxarifado_movimentacoes m
                       LEFT JOIN almoxarifado_saidas s ON m.referencia_id = s.id
                       WHERE m.tipo = 'saida' AND s.id IS NULL AND m.referencia_id IS NOT NULL";
    $stmt_limpa_movs = $pdo->exec($sql_limpa_movs);
    if($stmt_limpa_movs > 0){
        echo "-> Removidos $stmt_limpa_movs registro(s) fantasma(s) de movimentação sem saída oficial.<br>";
    }

    // 2. RECALCULAR O ESTOQUE_ATUAL COM BASE EM TODAS AS ENTRADAS MENOS SAÍDAS EXISTENTES APÓS A LIMPEZA
    echo "<br><b>[3] Recalculando Estoque de Todos os Materiais Rigorosamente...</b><br>";
    
    $sql_materiais = "SELECT id, estoque_minimo FROM almoxarifado_materiais";
    $materiais = $pdo->query($sql_materiais)->fetchAll(PDO::FETCH_ASSOC);
    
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
        
        $sql_upd = "UPDATE almoxarifado_materiais SET estoque_atual = ? WHERE id = ?";
        $stmt_upd = $pdo->prepare($sql_upd);
        $stmt_upd->execute([$estoque_calculado, $mat_id]);
        
        $materiais_corrigidos++;
    }
    
    echo "-> Estoque atual recalculado e atualizado baseando-se no novo fluxo exato para $materiais_corrigidos materiais.<br>";
    
    $pdo->commit();
    echo "</div></div>";
    
    echo "<div class='alert alert-success'>
            <h4><i class='fas fa-check-circle'></i> Correção Concluída com Sucesso!</h4>
            <p>O sistema processou os relatórios rastreando e vinculando EXATAMENTE a lógica de Saída -> Requisição.</p>
            <p>Foram removidas $saidas_removidas saídas multiplicadas originadas em datas de aprovação vs conclusão divergentes.</p>
            <p>Os estoques de $materiais_corrigidos materiais foram garantidos com a subtração cirúrgica restritiva.</p>
            <a href='almoxarifado/relatorios.php' class='btn btn-primary mt-2'>Verificar Relatórios</a>
          </div>";

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "</div></div>"; // Fecha divs
    echo "<div class='alert alert-danger'>
            <h4><i class='fas fa-times-circle'></i> Erro na Execução</h4>
            <p>Ocorreu um erro ao tentar corrigir o banco de dados. Nenhuma alteração foi salva.</p>
            <p>Detalhes do erro: " . htmlspecialchars($e->getMessage()) . "</p>
          </div>";
}

echo "</div>";
require_once 'includes/footer.php';
?>
