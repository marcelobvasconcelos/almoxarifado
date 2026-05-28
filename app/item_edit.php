<?php
require_once 'config/db.php';

$id = $_GET['id'];

// Busca o item completo no início do script
$sql_fetch_item = "SELECT i.*, u.nome AS responsavel_nome FROM itens i JOIN usuarios u ON i.responsavel_id = u.id WHERE i.id = ?";
try {
    $stmt_fetch_item = $pdo->prepare($sql_fetch_item);
    $stmt_fetch_item->execute([$id]);
    $item = $stmt_fetch_item->fetch(PDO::FETCH_ASSOC);
    if (!$item) {
        require_once 'includes/header.php';
        echo "<div class='alert alert-danger'>Item não encontrado.</div>";
        require_once 'includes/footer.php';
        exit;
    }
} catch (Exception $e) {
    require_once 'includes/header.php';
    echo "<div class='alert alert-danger'>Erro ao buscar detalhes do item.</div>";
    require_once 'includes/footer.php';
    exit;
}

// Verifica permissão
if($_SESSION["permissao"] != 'Administrador' && !($_SESSION["permissao"] == 'Gestor' && $item['responsavel_id'] == $_SESSION['id'])){
    require_once 'includes/header.php';
    echo "<div class='alert alert-danger'>Acesso negado. Você não tem permissão para executar esta ação.</div>";
    require_once 'includes/footer.php';
    exit;
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $nome = trim($_POST['nome']);
    $patrimonio_novo = trim($_POST['patrimonio_novo']);
    $patrimonio_secundario = trim($_POST['patrimonio_secundario']);
    $local_id = $_POST['local_id'];
    $estado = $_POST['estado'];
    $observacao = trim($_POST['observacao']);
    $disponivel_emprestimo = isset($_POST['disponivel_emprestimo']) ? 1 : 0;

    // Campos adicionais (opcionais)
    $descricao_detalhada = trim($_POST['descricao_detalhada'] ?? '');
    $numero_serie = trim($_POST['numero_serie'] ?? '');
    $quantidade = trim($_POST['quantidade'] ?? '');
    $quantidade = $quantidade === '' ? null : (int)$quantidade;
    $valor = trim($_POST['valor'] ?? '');
    $valor = $valor === '' ? null : (float)str_replace(',', '.', $valor);
    $nota_fiscal_documento = trim($_POST['nota_fiscal_documento'] ?? '');
    $data_entrada_aceitacao = trim($_POST['data_entrada_aceitacao'] ?? '');
    $data_entrada_aceitacao = $data_entrada_aceitacao === '' ? null : $data_entrada_aceitacao;
    $processo_documento = trim($_POST['processo_documento'] ?? '');
    $empenho = trim($_POST['empenho'] ?? '');
    $data_emissao_empenho = trim($_POST['data_emissao_empenho'] ?? '');
    $data_emissao_empenho = $data_emissao_empenho === '' ? null : $data_emissao_empenho;
    $fornecedor = trim($_POST['fornecedor'] ?? '');
    $cnpj_fornecedor = trim($_POST['cnpj_fornecedor'] ?? '');
    $categoria = trim($_POST['categoria'] ?? '');

    try {
        $pdo->beginTransaction();
        
        // Verificar se houve mudança de local ou responsável
        $local_mudou = ($local_id != $item['local_id']);
        $responsavel_mudou = false;
        $novo_responsavel_id = $item['responsavel_id'];
        
        if($_SESSION["permissao"] == 'Administrador'){
            $novo_responsavel_id = $_POST['responsavel_id'];
            $responsavel_mudou = ($novo_responsavel_id != $item['responsavel_id']);
        }
        
        // Se houve mudança de local OU responsável, validar
        if($local_mudou || $responsavel_mudou) {
            // Validação 1: Status deve ser Confirmado
            // Validação 1: Status deve ser Confirmado OU Nao Confirmado
            if(!in_array($item['status_confirmacao'], ['Confirmado', 'Nao Confirmado']) && !empty($item['status_confirmacao'])) {
                throw new Exception("Não é possível alterar local ou responsável: item está com status '{$item['status_confirmacao']}'. Apenas itens confirmados ou não confirmados podem ser movimentados.");
            }
            
            // Validação 2: Local OU responsável devem ser diferentes (não ambos iguais)
            if(!$local_mudou && !$responsavel_mudou) {
                throw new Exception("Não é possível movimentar: o local e o responsável são os mesmos. Altere pelo menos um deles.");
            }
            
            // Registrar movimentação
            $sql_mov = "INSERT INTO movimentacoes (item_id, local_origem_id, local_destino_id, usuario_id, usuario_anterior_id, usuario_destino_id, data_movimentacao) VALUES (?, ?, ?, ?, ?, ?, NOW())";
            $stmt_mov = $pdo->prepare($sql_mov);
            $stmt_mov->execute([$id, $item['local_id'], $local_id, $_SESSION['id'], $item['responsavel_id'], $novo_responsavel_id]);
            $movimentacao_id = $pdo->lastInsertId();
            
            // Criar notificação
            $sql_notif = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, ?, 'Pendente')";
            $stmt_notif = $pdo->prepare($sql_notif);
            $stmt_notif->execute([$movimentacao_id, $id, $novo_responsavel_id]);
            
            // Criar notificação geral
            $mensagem = "Item transferido para você: {$nome} (Patrimônio: {$patrimonio_novo}). Status: Pendente de confirmação.";
            $sql_notif_geral = "INSERT INTO notificacoes (usuario_id, administrador_id, tipo, mensagem, status) VALUES (?, ?, 'transferencia', ?, 'Pendente')";
            $stmt_notif_geral = $pdo->prepare($sql_notif_geral);
            $stmt_notif_geral->execute([$novo_responsavel_id, $_SESSION['id'], $mensagem]);
            $notificacao_id = $pdo->lastInsertId();
            // Vincular item à notificação
            $sql_detalhes = "INSERT INTO notificacoes_itens_detalhes (notificacao_id, item_id, status_item) VALUES (?, ?, 'Pendente')";
            $stmt_detalhes = $pdo->prepare($sql_detalhes);
            $stmt_detalhes->execute([$notificacao_id, $id]);

            // Enviar Email DETALHADO
            require_once 'includes/email_helper.php';
            $sql_email = "SELECT email, nome FROM usuarios WHERE id = ?";
            $stmt_email = $pdo->prepare($sql_email);
            $stmt_email->execute([$novo_responsavel_id]);
            $user_data = $stmt_email->fetch(PDO::FETCH_ASSOC);
            $email_enviado = false;
            
            if($user_data && !empty($user_data['email'])){
                // Construir HTML da tabela de detalhes
                $html_detalhes = '<table style="width: 100%; border-collapse: collapse; border: 1px solid #ddd;">';
                $html_detalhes .= '<thead style="background-color: #f2f2f2;"><tr>
                    <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Item</th>
                    <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Patrimônio</th>
                    <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Marca/Modelo</th>
                    <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Descrição</th>
                </tr></thead><tbody>';

                $nome_item = htmlspecialchars($nome);
                $patrimonio_item = htmlspecialchars($patrimonio_novo);
                if (!empty($item['patrimonio_antigo'])) {
                    $patrimonio_item .= "<br><small>(Antigo: " . htmlspecialchars($item['patrimonio_antigo']) . ")</small>";
                }
                $marca_modelo = htmlspecialchars($item['marca'] ?? '') . " / " . htmlspecialchars($item['modelo'] ?? '');
                if (!empty($item['numero_serie'])) {
                    $marca_modelo .= "<br><small>S/N: " . htmlspecialchars($item['numero_serie']) . "</small>";
                }
                $descricao_item = htmlspecialchars($item['descricao'] ?? '');

                $html_detalhes .= "<tr>
                    <td style='padding: 8px; border: 1px solid #ddd;'>{$nome_item}</td>
                    <td style='padding: 8px; border: 1px solid #ddd;'>{$patrimonio_item}</td>
                    <td style='padding: 8px; border: 1px solid #ddd;'>{$marca_modelo}</td>
                    <td style='padding: 8px; border: 1px solid #ddd;'>{$descricao_item}</td>
                </tr>";
                
                $html_detalhes .= '</tbody></table>';

                $email_enviado = EmailHelper::emailMovimentacaoDetalhada($user_data['email'], $user_data['nome'], $html_detalhes);
            }
            
            // Atualizar status para Pendente e desabilitar empréstimo
            $disponivel_emprestimo = 0;
        }
        
        // Atualizar item
        if($_SESSION["permissao"] == 'Administrador'){
            if($local_mudou || $responsavel_mudou) {
                $sql_update = "UPDATE itens SET nome = ?, patrimonio_novo = ?, patrimonio_secundario = ?, local_id = ?, responsavel_id = ?, estado = ?, observacao = ?, disponivel_emprestimo = ?, descricao_detalhada = ?, numero_serie = ?, quantidade = ?, valor = ?, nota_fiscal_documento = ?, data_entrada_aceitacao = ?, processo_documento = ?, empenho = ?, data_emissao_empenho = ?, fornecedor = ?, cnpj_fornecedor = ?, categoria = ?, status_confirmacao = 'Pendente' WHERE id = ?";
                $bind_params = [$nome, $patrimonio_novo, $patrimonio_secundario, $local_id, $novo_responsavel_id, $estado, $observacao, $disponivel_emprestimo, $descricao_detalhada, $numero_serie, $quantidade, $valor, $nota_fiscal_documento, $data_entrada_aceitacao, $processo_documento, $empenho, $data_emissao_empenho, $fornecedor, $cnpj_fornecedor, $categoria, $id];
            } else {
                $sql_update = "UPDATE itens SET nome = ?, patrimonio_novo = ?, patrimonio_secundario = ?, local_id = ?, responsavel_id = ?, estado = ?, observacao = ?, disponivel_emprestimo = ?, descricao_detalhada = ?, numero_serie = ?, quantidade = ?, valor = ?, nota_fiscal_documento = ?, data_entrada_aceitacao = ?, processo_documento = ?, empenho = ?, data_emissao_empenho = ?, fornecedor = ?, cnpj_fornecedor = ?, categoria = ? WHERE id = ?";
                $bind_params = [$nome, $patrimonio_novo, $patrimonio_secundario, $local_id, $novo_responsavel_id, $estado, $observacao, $disponivel_emprestimo, $descricao_detalhada, $numero_serie, $quantidade, $valor, $nota_fiscal_documento, $data_entrada_aceitacao, $processo_documento, $empenho, $data_emissao_empenho, $fornecedor, $cnpj_fornecedor, $categoria, $id];
            }
        } else {
            $sql_update = "UPDATE itens SET nome = ?, patrimonio_novo = ?, patrimonio_secundario = ?, local_id = ?, estado = ?, observacao = ?, disponivel_emprestimo = ?, descricao_detalhada = ?, numero_serie = ?, quantidade = ?, valor = ?, nota_fiscal_documento = ?, data_entrada_aceitacao = ?, processo_documento = ?, empenho = ?, data_emissao_empenho = ?, fornecedor = ?, cnpj_fornecedor = ?, categoria = ? WHERE id = ?";
            $bind_params = [$nome, $patrimonio_novo, $patrimonio_secundario, $local_id, $estado, $observacao, $disponivel_emprestimo, $descricao_detalhada, $numero_serie, $quantidade, $valor, $nota_fiscal_documento, $data_entrada_aceitacao, $processo_documento, $empenho, $data_emissao_empenho, $fornecedor, $cnpj_fornecedor, $categoria, $id];
        }
        
        $stmt_update = $pdo->prepare($sql_update);
        $stmt_update->execute($bind_params);
        
        $pdo->commit();
        $redirect_url = "itens.php?status=item_editado&nome=" . urlencode($nome);
        if(isset($email_enviado)){
            $redirect_url .= "&email_status=" . ($email_enviado ? 'enviado' : 'falha');
        }
        header("location: " . $redirect_url);
        exit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $erro_msg = $e->getMessage();
        require_once 'includes/header.php';
        echo "<div class='alert alert-danger'>Erro: " . htmlspecialchars($erro_msg) . "</div>";
        require_once 'includes/footer.php';
        exit;
    }
}

$locais = $pdo->query("SELECT id, nome FROM locais")->fetchAll(PDO::FETCH_ASSOC);
$usuarios = $pdo->query("SELECT id, nome FROM usuarios")->fetchAll(PDO::FETCH_ASSOC);

// Incluir header após toda lógica de processamento
require_once 'includes/header.php';
?>

<h2>Editar Item</h2>

<form action="" method="post" onsubmit="showGlobalLoading('Salvando alterações e enviando notificações...')">
    <div>
        <label>Nome</label>
        <input type="text" name="nome" value="<?php echo $item['nome']; ?>">
    </div>
    <div>
        <label>Patrimônio Novo</label>
        <input type="text" name="patrimonio_novo" value="<?php echo $item['patrimonio_novo']; ?>">
    </div>
    <div>
        <label>Patrimônio Secundário (Opcional)</label>
        <input type="text" name="patrimonio_secundario" value="<?php echo $item['patrimonio_secundario']; ?>">
    </div>
    <div>
        <label>Local</label>
        <select name="local_id">
            <?php foreach($locais as $local): ?>
                <option value="<?php echo $local['id']; ?>" <?php echo ($local['id'] == $item['local_id']) ? 'selected' : ''; ?>><?php echo $local['nome']; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label>Responsável</label>
        <?php if($_SESSION['permissao'] == 'Administrador'): ?>
            <select name="responsavel_id">
                <?php foreach($usuarios as $usuario): ?>
                    <option value="<?php echo $usuario['id']; ?>" <?php echo ($usuario['id'] == $item['responsavel_id']) ? 'selected' : ''; ?>><?php echo $usuario['nome']; ?></option>
                <?php endforeach; ?>
            </select>
        <?php else: // Gestor ou Visualizador ?>
            <input type="text" value="<?php echo isset($item['responsavel_nome']) ? $item['responsavel_nome'] : ''; ?>" disabled>
            <input type="hidden" name="responsavel_id" value="<?php echo $item['responsavel_id']; ?>">
        <?php endif; ?>
    </div>
    <div>
        <label>Estado</label>
        <select name="estado">
            <option value="Em uso" <?php echo ($item['estado'] == 'Em uso') ? 'selected' : ''; ?>>Em uso</option>
            <option value="Ocioso" <?php echo ($item['estado'] == 'Ocioso') ? 'selected' : ''; ?>>Ocioso</option>
            <option value="Recuperável" <?php echo ($item['estado'] == 'Recuperável') ? 'selected' : ''; ?>>Recuperável</option>
            <option value="Inservível" <?php echo ($item['estado'] == 'Inservível') ? 'selected' : ''; ?>>Inservível</option>
        </select>
    </div>
    <div>
        <label>Observação (Opcional)</label>
        <textarea name="observacao"><?php echo $item['observacao']; ?></textarea>
    </div>

    <!-- Campos Adicionais (Opcionais) - Recolhível -->
    <div style="margin-top: 20px; border: 1px solid #dee2e6; border-radius: 5px; overflow: hidden;">
        <button type="button" onclick="toggleInfoAdicionais()" style="width: 100%; padding: 12px 15px; background-color: #f8f9fa; border: none; cursor: pointer; text-align: left; font-weight: 600; color: #495057; display: flex; justify-content: space-between; align-items: center;">
            <span>📋 Informações Adicionais</span>
            <span id="infoAdicionaisArrow">▼</span>
        </button>
        <div id="infoAdicionaisContent" style="display: none; padding: 15px; background-color: #fff;">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div>
                    <label>Descrição Detalhada (Opcional)</label>
                    <textarea name="descricao_detalhada" rows="3"><?php echo $item['descricao_detalhada']; ?></textarea>
                </div>
                <div>
                    <label>Número de Série (Opcional)</label>
                    <input type="text" name="numero_serie" value="<?php echo $item['numero_serie']; ?>">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-top: 15px;">
                <div>
                    <label>Quantidade (Opcional)</label>
                    <input type="number" name="quantidade" value="<?php echo $item['quantidade']; ?>" min="1">
                </div>
                <div>
                    <label>Valor (Opcional)</label>
                    <input type="number" name="valor" value="<?php echo $item['valor']; ?>" step="0.01" placeholder="0,00">
                </div>
                <div>
                    <label>Nota Fiscal (Opcional)</label>
                    <input type="text" name="nota_fiscal_documento" value="<?php echo $item['nota_fiscal_documento']; ?>">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-top: 15px;">
                <div>
                    <label>Data Entrada/Aceitação (Opcional)</label>
                    <input type="date" name="data_entrada_aceitacao" value="<?php echo $item['data_entrada_aceitacao']; ?>">
                </div>
                <div>
                    <label>Processo/Documento (Opcional)</label>
                    <input type="text" name="processo_documento" value="<?php echo $item['processo_documento']; ?>">
                </div>
                <div>
                    <label>Categoria (Opcional)</label>
                    <input type="text" name="categoria" value="<?php echo $item['categoria']; ?>">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-top: 15px;">
                <div>
                    <label>Empenho (Opcional)</label>
                    <input type="text" name="empenho" value="<?php echo $item['empenho']; ?>">
                </div>
                <div>
                    <label>Data Emissão Empenho (Opcional)</label>
                    <input type="date" name="data_emissao_empenho" value="<?php echo $item['data_emissao_empenho']; ?>">
                </div>
                <div>
                    <label>Fornecedor (Opcional)</label>
                    <input type="text" name="fornecedor" value="<?php echo $item['fornecedor']; ?>">
                </div>
            </div>

            <div style="margin-top: 15px;">
                <label>CNPJ do Fornecedor (Opcional)</label>
                <input type="text" name="cnpj_fornecedor" value="<?php echo $item['cnpj_fornecedor']; ?>" placeholder="00.000.000/0000-00">
            </div>
        </div>
    </div>

    <script>
    function toggleInfoAdicionais() {
        var content = document.getElementById('infoAdicionaisContent');
        var arrow = document.getElementById('infoAdicionaisArrow');
        if (content.style.display === 'none') {
            content.style.display = 'block';
            arrow.innerHTML = '▲';
        } else {
            content.style.display = 'none';
            arrow.innerHTML = '▼';
        }
    }
    </script>
    
    <?php if($_SESSION['permissao'] == 'Administrador' || $item['responsavel_id'] == $_SESSION['id']): ?>
    <div>
        <label>
            <input type="checkbox" name="disponivel_emprestimo" value="1" <?php echo $item['disponivel_emprestimo'] ? 'checked' : ''; ?>>
            Disponibilizar para empréstimo
        </label>
        <p style="font-size: 0.9em; color: #666; margin-top: 5px;">Marque esta opção para permitir que outros usuários solicitem este item emprestado.</p>
    </div>
    <?php endif; ?>
    
    <div>
        <input type="submit" value="Salvar Alterações">
        <a href="itens.php" class="btn-custom">Cancelar</a>
    </div>
</form>

<?php
require_once 'includes/footer.php';
?>