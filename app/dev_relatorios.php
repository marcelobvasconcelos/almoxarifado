<?php
// Página de Índice de Relatórios exclusiva para o perfil Dev
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/header.php';
require_once 'config/db.php';

// Controle de acesso: permitir Dev direto, ou Dev promovido (is_dev ou permissao_original)
$__dev_access = (isset($_SESSION['permissao']) && $_SESSION['permissao'] === 'Dev')
    || (!empty($_SESSION['is_dev']))
    || (isset($_SESSION['permissao_original']) && $_SESSION['permissao_original'] === 'Dev');

if (!$__dev_access) {
    echo "<div class='alert alert-danger'>Acesso negado. Esta página é exclusiva para o perfil Dev.</div>";
    require_once 'includes/footer.php';
    exit;
}
?>

<style>
.dev-reports {
    max-width: 1000px;
    margin: 0 auto;
}
.dev-reports h2 {
    margin-bottom: 10px;
}
.dev-reports .section {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 16px 20px;
    margin: 16px 0;
}
.dev-reports .section h3 {
    margin-top: 0;
    color: #495057;
}
.dev-reports ul {
    list-style: none;
    padding-left: 0;
    margin: 0;
}
.dev-reports li {
    margin: 8px 0;
}
.dev-reports a {
    text-decoration: none;
}
.dev-reports small.note {
    color: #6c757d;
    margin-left: 6px;
}
.badge-mod {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 12px;
    margin-right: 6px;
    color: #fff;
}
.badge-patr { background: #6f42c1; }
.badge-transf { background: #17a2b8; }
.badge-almox { background: #28a745; }
</style>

<div class="dev-reports">
    <h2><i class="fas fa-tools"></i> Índice de Relatórios (DEV)</h2>
    <p>Lista de relatórios e telas correlatas para apoio ao desenvolvimento. Alguns endpoints podem exigir permissões específicas (ex.: Administrador/Almoxarife) ou submissão via POST. Utilize para navegação rápida.</p>

    <div class="section">
        <h3><span class="badge-mod badge-patr">Patrimônio</span> Relatórios e Listagens</h3>
        <ul>
            <li>
                <a href="itens.php" target="_blank">Listagem de Itens</a>
                <small class="note">Busca/Paginação, Ações em massa, PDF/CSV via UI</small>
            </li>
            <li>
                <a href="gerar_pdf_itens.php" target="_blank">Gerar PDF de Itens</a>
                <small class="note">Requer Administrador e POST (use a seção de relatório na listagem de itens)</small>
            </li>
            <li>
                <a href="exportar_itens_csv.php" target="_blank">Exportar Itens CSV</a>
                <small class="note">Requer Administrador e POST (acionado via listagem de itens)</small>
            </li>
            <li>
                <a href="movimentacoes.php" target="_blank">Registro de Movimentações</a>
                <small class="note">Histórico, filtros por texto e data</small>
            </li>
        </ul>
    </div>

    <div class="section">
        <h3><span class="badge-mod badge-transf">Transferências</span> Telas Relacionadas</h3>
        <ul>
            <li>
                <a href="movimentacoes.php" target="_blank">Histórico de Movimentações</a>
                <small class="note">Consulta de movimentações</small>
            </li>
            <li>
                <a href="movimentacao_add.php" target="_blank">Registrar Nova Movimentação</a>
                <small class="note">Exige Administrador (validações e transação)</small>
            </li>
        </ul>
    </div>

    <div class="section">
        <h3><span class="badge-mod badge-almox">Almoxarifado</span> Relatórios e Estatísticas</h3>
        <ul>
            <li>
                <a href="almoxarifado/relatorios.php" target="_blank">Relatórios do Almoxarifado</a>
                <small class="note">Entradas, Saídas, Estoque, Estatística (pode exigir Administrador/Almoxarife)</small>
            </li>
            <li>
                <a href="almoxarifado/gerar_pdf_relatorio.php" target="_blank">Gerar PDF (Relatórios Almoxarifado)</a>
                <small class="note">Requer POST a partir da tela de Relatórios</small>
            </li>
            <li>
                <a href="almoxarifado/gerar_pdf_relatorio_corrigido.php" target="_blank">Gerar PDF (Versão Corrigida)</a>
                <small class="note">Alternativa de geração de PDF; requer POST</small>
            </li>
            <li>
                <a href="almoxarifado/estatisticas.php" target="_blank">Estatísticas do Almoxarifado</a>
                <small class="note">Painéis e gráficos</small>
            </li>
            <li>
                <a href="almoxarifado/index.php" target="_blank">Estoque do Almoxarifado</a>
                <small class="note">Listagem de materiais, filtros, acesso a detalhes/edição</small>
            </li>
        </ul>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
