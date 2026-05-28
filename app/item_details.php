<?php
require_once 'config/db.php';
// Verificar se ID foi fornecido
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    require_once 'includes/header.php';
    echo "<div class='alert alert-danger'>ID do item inválido.</div>";
    require_once 'includes/footer.php';
    exit;
}

$item_id = (int)$_GET['id'];

// Processar alteração de disponibilidade de empréstimo (Permitido para todos os usuários logados)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['toggle_emprestimo'])) {
    $novo_status = isset($_POST['novo_status']) && $_POST['novo_status'] == '1' ? 1 : 0;
    
    try {
        $stmt_update = $pdo->prepare("UPDATE itens SET disponivel_emprestimo = ? WHERE id = ?");
        if ($stmt_update->execute([$novo_status, $item_id])) {
            // Redirecionar para evitar reenvio do formulário
            header("Location: item_details.php?id=" . $item_id . "&status=atualizado");
            exit;
        }
    } catch (PDOException $e) {
        $erro_msg = "Erro ao atualizar status: " . $e->getMessage();
    }
}

require_once 'includes/header.php';

// Verificar se PDO está disponível
if (!isset($pdo)) {
    echo "<div class='alert alert-danger'>Erro de conexão com o banco de dados.</div>";
    require_once 'includes/footer.php';
    exit;
}

$sql_item = "SELECT 
                i.id, i.processo_documento, i.fornecedor, i.cnpj_cpf_fornecedor, i.nome, i.descricao_detalhada, i.numero_serie, i.quantidade, i.valor, i.nota_fiscal_documento, i.data_entrada_aceitacao, i.patrimonio_novo, i.patrimonio_secundario, i.data_cadastro, i.estado, i.observacao, i.disponivel_emprestimo,
                l.nome as local_nome, 
                u.nome as responsavel_nome, u.email as responsavel_email
              FROM itens i
              LEFT JOIN locais l ON i.local_id = l.id
              LEFT JOIN usuarios u ON i.responsavel_id = u.id
              WHERE i.id = ?";

try {
    $stmt_item = $pdo->prepare($sql_item);
    $stmt_item->execute([$item_id]);
    $item = $stmt_item->fetch(PDO::FETCH_ASSOC);
    
    if(!$item) {
        echo "<div class='alert alert-danger'>Item não encontrado.</div>";
        require_once 'includes/footer.php';
        exit;
    }
} catch (PDOException $e) {
    error_log("Erro ao buscar item: " . $e->getMessage());
    echo "<div class='alert alert-danger'>Erro ao carregar detalhes do item.</div>";
    require_once 'includes/footer.php';
    exit;
} catch (Exception $e) {
    error_log("Erro geral: " . $e->getMessage());
    echo "<div class='alert alert-danger'>Erro interno do sistema.</div>";
    require_once 'includes/footer.php';
    exit;
}
?>

<div class="item-details-container">
    <div class="item-header">
        <h2><i class="fas fa-box"></i> Detalhes do Item</h2>
        <div class="header-actions">
            <a href="javascript:history.back()" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
            <?php if($_SESSION["permissao"] == 'Administrador' || $_SESSION["permissao"] == 'Gestor'): ?>
                <a href="item_edit.php?id=<?php echo $item['id']; ?>" class="btn btn-primary">
                    <i class="fas fa-edit"></i> Editar
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if($item && is_array($item)): ?>
        <div class="item-title">
            <h3><?php echo htmlspecialchars($item['nome']); ?></h3>
            <span class="item-id">ID: #<?php echo $item['id']; ?></span>
        </div>

        <div class="details-grid">
            <!-- Informações Básicas -->
            <div class="detail-section">
                <h4><i class="fas fa-info-circle"></i> Informações Básicas</h4>
                <div class="detail-content">
                    <div class="detail-item">
                        <label>Nome:</label>
                        <span><?php echo !empty($item['nome']) ? htmlspecialchars($item['nome']) : '<em>Não informado</em>'; ?></span>
                    </div>
                    <div class="detail-item">
                        <label>Descrição:</label>
                        <span><?php echo !empty($item['descricao_detalhada']) ? htmlspecialchars($item['descricao_detalhada']) : '<em>Não informado</em>'; ?></span>
                    </div>
                    <div class="detail-item">
                        <label>Número de Série:</label>
                        <span><?php echo !empty($item['numero_serie']) ? htmlspecialchars($item['numero_serie']) : '<em>Não informado</em>'; ?></span>
                    </div>
                    <div class="detail-item">
                        <label>Estado:</label>
                        <span class="badge badge-<?php
                            $estado = $item['estado'];
                            if ($estado == 'Em uso') {
                                echo 'success';
                            } elseif ($estado == 'Ocioso') {
                                echo 'info';
                            } elseif ($estado == 'Recuperável') {
                                echo 'warning';
                            } elseif ($estado == 'Inservível') {
                                echo 'danger';
                            } else {
                                echo 'secondary';
                            }
                        ?>">
                            <?php echo !empty($item['estado']) ? htmlspecialchars($item['estado']) : 'Não informado'; ?>
                        </span>
                    </div>
                </div>
            </div>

            </div>

            <!-- Disponibilidade para Empréstimo -->
            <div class="detail-section">
                <h4><i class="fas fa-hand-holding"></i> Disponibilidade para Empréstimo</h4>
                <div class="detail-content">
                    <div class="detail-item" style="align-items: center;">
                        <label>Status:</label>
                        <span class="badge badge-<?php echo !empty($item['disponivel_emprestimo']) ? 'success' : 'secondary'; ?>">
                            <?php echo !empty($item['disponivel_emprestimo']) ? 'Disponível' : 'Indisponível'; ?>
                        </span>
                    </div>
                    
                    <form method="POST" style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">
                        <input type="hidden" name="toggle_emprestimo" value="1">
                        <input type="hidden" name="novo_status" value="<?php echo !empty($item['disponivel_emprestimo']) ? '0' : '1'; ?>">
                        <button type="submit" class="btn btn-sm btn-<?php echo !empty($item['disponivel_emprestimo']) ? 'danger' : 'success'; ?>" style="width: 100%;">
                            <i class="fas fa-<?php echo !empty($item['disponivel_emprestimo']) ? 'times' : 'check'; ?>"></i>
                            <?php echo !empty($item['disponivel_emprestimo']) ? 'Tornar Indisponível' : 'Tornar Disponível'; ?>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Informações Financeiras -->
            <div class="detail-section">
                <h4><i class="fas fa-dollar-sign"></i> Informações Financeiras</h4>
                <div class="detail-content">
                    <div class="detail-item">
                        <label>Quantidade:</label>
                        <span class="quantity"><?php echo isset($item['quantidade']) ? number_format($item['quantidade'], 0, ',', '.') : '<em>Não informado</em>'; ?></span>
                    </div>
                    <div class="detail-item">
                        <label>Valor Unitário:</label>
                        <span class="value"><?php echo isset($item['valor']) ? 'R$ ' . number_format($item['valor'], 2, ',', '.') : '<em>Não informado</em>'; ?></span>
                    </div>
                    <div class="detail-item">
                        <label>Valor Total:</label>
                        <span class="total-value">
                            <?php 
                            if(isset($item['valor']) && isset($item['quantidade'])) {
                                echo 'R$ ' . number_format($item['valor'] * $item['quantidade'], 2, ',', '.');
                            } else {
                                echo '<em>Não calculado</em>';
                            }
                            ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Fornecedor -->
            <div class="detail-section">
                <h4><i class="fas fa-truck"></i> Fornecedor</h4>
                <div class="detail-content">
                    <div class="detail-item">
                        <label>Nome:</label>
                        <span><?php echo !empty($item['fornecedor']) ? htmlspecialchars($item['fornecedor']) : '<em>Não informado</em>'; ?></span>
                    </div>
                    <div class="detail-item">
                        <label>CNPJ/CPF:</label>
                        <span><?php echo !empty($item['cnpj_cpf_fornecedor']) ? htmlspecialchars($item['cnpj_cpf_fornecedor']) : '<em>Não informado</em>'; ?></span>
                    </div>
                </div>
            </div>

            <!-- Documentação -->
            <div class="detail-section">
                <h4><i class="fas fa-file-alt"></i> Documentação</h4>
                <div class="detail-content">
                    <div class="detail-item">
                        <label>Processo/Documento:</label>
                        <span><?php echo !empty($item['processo_documento']) ? htmlspecialchars($item['processo_documento']) : '<em>Não informado</em>'; ?></span>
                    </div>
                    <div class="detail-item">
                        <label>Nota Fiscal:</label>
                        <span><?php echo !empty($item['nota_fiscal_documento']) ? htmlspecialchars($item['nota_fiscal_documento']) : '<em>Não informado</em>'; ?></span>
                    </div>
                </div>
            </div>

            <!-- Patrimônio -->
            <div class="detail-section">
                <h4><i class="fas fa-tag"></i> Patrimônio</h4>
                <div class="detail-content">
                    <div class="detail-item">
                        <label>Patrimônio Principal:</label>
                        <span class="patrimonio"><?php echo !empty($item['patrimonio_novo']) ? htmlspecialchars($item['patrimonio_novo']) : '<em>Não informado</em>'; ?></span>
                    </div>
                    <div class="detail-item">
                        <label>Patrimônio Secundário:</label>
                        <span class="patrimonio"><?php echo !empty($item['patrimonio_secundario']) ? htmlspecialchars($item['patrimonio_secundario']) : '<em>Não informado</em>'; ?></span>
                    </div>
                </div>
            </div>

            <!-- Localização e Responsabilidade -->
            <div class="detail-section">
                <h4><i class="fas fa-map-marker-alt"></i> Localização e Responsabilidade</h4>
                <div class="detail-content">
                    <div class="detail-item">
                        <label>Local:</label>
                        <span class="location"><?php echo !empty($item['local_nome']) ? htmlspecialchars($item['local_nome']) : '<em>Não informado</em>'; ?></span>
                    </div>
                    <div class="detail-item">
                        <label>Responsável:</label>
                        <span class="responsible">
                            <?php if(!empty($item['responsavel_nome'])): ?>
                                <?php echo htmlspecialchars($item['responsavel_nome']); ?>
                                <?php if(!empty($item['responsavel_email'])): ?>
                                    <br><small class="email"><?php echo htmlspecialchars($item['responsavel_email']); ?></small>
                                <?php endif; ?>
                            <?php else: ?>
                                <em>Não informado</em>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Datas -->
            <div class="detail-section">
                <h4><i class="fas fa-calendar"></i> Datas</h4>
                <div class="detail-content">
                    <div class="detail-item">
                        <label>Data de Entrada:</label>
                        <span><?php 
                            if (!empty($item['data_entrada_aceitacao'])) {
                                $data = strtotime($item['data_entrada_aceitacao']);
                                echo $data ? date('d/m/Y', $data) : htmlspecialchars($item['data_entrada_aceitacao']);
                            } else {
                                echo '<em>Não informado</em>';
                            }
                        ?></span>
                    </div>
                    <div class="detail-item">
                        <label>Data de Cadastro:</label>
                        <span><?php 
                            if (!empty($item['data_cadastro'])) {
                                $data = strtotime($item['data_cadastro']);
                                echo $data ? date('d/m/Y H:i', $data) : htmlspecialchars($item['data_cadastro']);
                            } else {
                                echo '<em>Não informado</em>';
                            }
                        ?></span>
                    </div>
                </div>
            </div>

            <!-- Observações -->
            <?php if(!empty($item['observacao'])): ?>
            <div class="detail-section full-width">
                <h4><i class="fas fa-sticky-note"></i> Observações</h4>
                <div class="detail-content">
                    <div class="observation">
                        <?php echo nl2br(htmlspecialchars($item['observacao'])); ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            

        </div>
    <?php endif; ?>
</div>

<style>
.item-details-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
}

.item-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    padding-bottom: 20px;
    border-bottom: 2px solid #e9ecef;
}

.item-header h2 {
    margin: 0;
    color: #495057;
    font-size: 1.8em;
}

.header-actions {
    display: flex;
    gap: 10px;
}

.item-title {
    text-align: center;
    margin-bottom: 30px;
    padding: 20px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 10px;
}

.item-title h3 {
    margin: 0 0 10px 0;
    font-size: 1.5em;
}

.item-id {
    background: rgba(255,255,255,0.2);
    padding: 5px 15px;
    border-radius: 20px;
    font-size: 0.9em;
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 20px;
}

.detail-section {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.detail-section.full-width {
    grid-column: 1 / -1;
}

.detail-section h4 {
    background: #f8f9fa;
    margin: 0;
    padding: 15px 20px;
    color: #495057;
    font-size: 1.1em;
    border-bottom: 1px solid #e9ecef;
}

.detail-content {
    padding: 20px;
}

.detail-item {
    display: flex;
    margin-bottom: 15px;
    align-items: flex-start;
}

.detail-item:last-child {
    margin-bottom: 0;
}

.detail-item label {
    font-weight: 600;
    color: #6c757d;
    min-width: 140px;
    margin-right: 15px;
    flex-shrink: 0;
}

.detail-item span {
    flex: 1;
    word-break: break-word;
}

.detail-item em {
    color: #adb5bd;
    font-style: italic;
}

.quantity, .value, .total-value {
    font-weight: 600;
    color: #28a745;
}

.total-value {
    font-size: 1.1em;
}

.patrimonio {
    font-family: 'Courier New', monospace;
    background: #f8f9fa;
    padding: 2px 6px;
    border-radius: 4px;
    font-weight: 600;
}

.location {
    color: #007bff;
    font-weight: 600;
}

.responsible {
    color: #6f42c1;
}

.email {
    color: #6c757d;
    font-style: italic;
}

.observation {
    background: #f8f9fa;
    padding: 15px;
    border-radius: 6px;
    border-left: 4px solid #007bff;
    line-height: 1.6;
}

.emprestimos-table {
    width: 100%;
    border-collapse: collapse;
}

.emprestimos-table th,
.emprestimos-table td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #e9ecef;
}

.emprestimos-table th {
    background: #f8f9fa;
    font-weight: 600;
    color: #495057;
}

.emprestimos-table tbody tr:hover {
    background: #f8f9fa;
}

.badge-info { background-color: #d1ecf1; color: #0c5460; }
.badge-secondary { background-color: #e2e3e5; color: #383d41; }

.badge {
    display: inline-block;
    padding: 4px 8px;
    font-size: 0.875em;
    font-weight: 600;
    border-radius: 4px;
    text-transform: uppercase;
}

.badge-success { background-color: #d4edda; color: #155724; }
.badge-warning { background-color: #fff3cd; color: #856404; }
.badge-danger { background-color: #f8d7da; color: #721c24; }

.btn {
    display: inline-block;
    padding: 8px 16px;
    text-decoration: none;
    border-radius: 4px;
    font-weight: 500;
    transition: all 0.2s;
}

.btn-primary {
    background-color: #007bff;
    color: white;
}

.btn-secondary {
    background-color: #6c757d;
    color: white;
}

.btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

@media (max-width: 768px) {
    .item-header {
        flex-direction: column;
        gap: 15px;
        text-align: center;
    }
    
    .details-grid {
        grid-template-columns: 1fr;
    }
    
    .detail-item {
        flex-direction: column;
    }
    
    .detail-item label {
        min-width: auto;
        margin-bottom: 5px;
    }
}
</style>

<?php
require_once 'includes/footer.php';
?>