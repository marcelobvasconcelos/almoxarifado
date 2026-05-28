<?php
/**
 * Apaga TODOS os itens, movimentações e notificações relacionadas do banco de dados.
 * Esta ação é IRREVERSÍVEL. Use com extremo cuidado.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Use __DIR__ para garantir que o caminho seja relativo ao arquivo atual
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../config/db.php';

// Segurança: Apenas para Devs
$is_dev_access = isset($_SESSION['is_dev']) && $_SESSION['is_dev'] === true;
if (!$is_dev_access) {
    echo "<div class='container mt-5'><div class='alert alert-danger'>Acesso negado. Esta ferramenta é exclusiva para desenvolvedores.</div></div>";
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$feedback = '';
$feedback_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_deletion'])) {
    try {
        $pdo->beginTransaction();

        // Desativar checagem de chaves estrangeiras temporariamente
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0;');

        // Lista de tabelas a serem limpas
        $tables_to_truncate = [
            'notificacoes_respostas_historico',
            'notificacoes_movimentacao',
            'movimentacoes',
            'itens',
            'rascunhos_itens'
        ];

        foreach ($tables_to_truncate as $table) {
            $pdo->exec("TRUNCATE TABLE `$table`;");
        }

        // Reativar checagem de chaves estrangeiras
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1;');

        $pdo->commit();

        $feedback = '<strong>Sucesso!</strong> Todas as tabelas de itens, movimentações e notificações foram limpas.';
        $feedback_type = 'success';

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $feedback = '<strong>Erro!</strong> Ocorreu um problema ao tentar limpar as tabelas: ' . $e->getMessage();
        $feedback_type = 'danger';
    }
}

?>

<div class="container mt-5">
    <div class="card border-danger">
        <div class="card-header bg-danger text-white">
            <h2 class="mb-0"><i class="fas fa-skull-crossbones"></i> Apagar Todos os Itens do Inventário</h2>
        </div>
        <div class="card-body">
            <div class="alert alert-warning">
                <h4><i class="fas fa-exclamation-triangle"></i> ATENÇÃO! AÇÃO DESTRUTIVA!</h4>
                <p>Este script irá apagar permanentemente <strong>TODOS</strong> os dados das seguintes tabelas:</p>
                <ul>
                    <li><code>itens</code></li>
                    <li><code>movimentacoes</code></li>
                    <li><code>notificacoes_movimentacao</code></li>
                    <li><code>notificacoes_respostas_historico</code></li>
                    <li><code>rascunhos_itens</code></li>
                </ul>
                <p>Esta ação <strong>NÃO PODE SER DESFEITA</strong>. Use apenas em ambiente de desenvolvimento para resetar os dados de teste.</p>
            </div>

            <?php if ($feedback): ?>
                <div class="alert alert-<?php echo $feedback_type; ?>">
                    <?php echo $feedback; ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" onsubmit="return confirm('Você tem ABSOLUTA CERTEZA que deseja apagar todos os dados de itens do banco de dados? Esta ação é irreversível.');">
                <input type="hidden" name="confirm_deletion" value="true">
                <button type="submit" class="btn btn-danger btn-lg btn-block">
                    <i class="fas fa-trash-alt"></i> Sim, eu entendo os riscos. Apagar todos os itens.
                </button>
            </form>
        </div>
        <div class="card-footer">
            <a href="/dev_tools.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Voltar para Ferramentas Dev
            </a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

```

### Próximos Passos

1.  Acesse a página **"Ferramentas Dev"**.
2.  O novo card **"delete_all_items.php"** estará visível.
3.  Clique em "Executar" para abrir a página de confirmação e, se tiver certeza, apagar os dados.

<!--
[PROMPT_SUGGESTION]Crie um script de teste que popule a tabela `itens` com 50 registros de exemplo.[/PROMPT_SUGGESTION]
[PROMPT_SUGGESTION]Refatore o arquivo `dev_tools.php` para que os scripts de teste sejam agrupados por subdiretórios dentro da pasta `/tests`.[/PROMPT_SUGGESTION]

