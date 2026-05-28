<?php
// Página de Ferramentas de Teste (somente DEV)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/header.php';
require_once 'config/db.php';

// Permitir acesso se for Dev direto, ou se foi promovido (is_dev)
$is_dev_access = isset($_SESSION['is_dev']) && $_SESSION['is_dev'] === true;

if (!$is_dev_access) {
    echo "<div class='alert alert-danger'>Acesso negado. Esta página é exclusiva para o perfil Dev.</div>";
    require_once 'includes/footer.php';
    exit;
}

$projectRoot = realpath(__DIR__);
$testsRoot = $projectRoot . DIRECTORY_SEPARATOR . 'tests';

// Coletar scripts de teste recursivamente do diretório /tests
$testScripts = [];
if (is_dir($testsRoot)) {
    $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testsRoot, FilesystemIterator::SKIP_DOTS));
    foreach ($rii as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $relPath = ltrim(str_replace($projectRoot, '', $file->getRealPath()), DIRECTORY_SEPARATOR);
            $testScripts[] = $relPath;
        }
    }
}
sort($testScripts, SORT_NATURAL | SORT_FLAG_CASE);

?>

<style>
.dev-tools-container {
    max-width: 1200px;
    margin: 0 auto;
}
.dev-tools-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 1rem;
}
.dev-card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 1rem;
}
.dev-card {
    border: 1px solid #e9ecef;
    border-left-width: 4px;
    border-radius: 8px;
    padding: 12px;
    background: #fff;
    transition: box-shadow .2s ease, transform .1s ease;
}
.dev-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    transform: translateY(-2px);
}
.dev-card-title {
    font-weight: 600;
    color: #343a40;
    font-size: 1.1rem;
}
.dev-card-path {
    font-family: "Courier New", monospace;
    color: #6c757d;
    font-size: 12px;
    margin: 6px 0;
    word-break: break-all;
}
.dev-card-meta {
    display: flex;
    gap: 10px;
    font-size: 12px;
    color: #6c757d;
    margin-bottom: 8px;
}
.dev-card-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    align-items: center;
    margin-top: 12px;
}
.dev-card.util { border-left-color: #17a2b8; }
.dev-card.revisar { border-left-color: #ffc107; }
.dev-card.remover { border-left-color: #dc3545; }
</style>

<div class="dev-tools-container">
    <div class="dev-tools-header">
        <h2><i class="fas fa-wrench"></i> Ferramentas Dev - Scripts de Teste</h2>
        <input type="text" id="toolFilter" class="form-control" style="max-width:300px;" placeholder="Filtrar scripts...">
    </div>

    <div class="dev-card-grid" id="toolCards">
        <?php if (empty($testScripts)): ?>
            <div class="alert alert-info">Nenhum script de teste encontrado no diretório <code>/tests</code>.</div>
        <?php else: ?>
            <?php foreach ($testScripts as $rel):
                $abs = $projectRoot . DIRECTORY_SEPARATOR . $rel;
                $size = @filesize($abs);
                $mtime = @filemtime($abs);
                $href = '/' . str_replace('\\','/',$rel);
            ?>
            <div class="dev-card util" data-name="<?php echo htmlspecialchars($rel); ?>">
                <div class="dev-card-title"><?php echo htmlspecialchars(basename($rel)); ?></div>
                <div class="dev-card-path"><?php echo htmlspecialchars($rel); ?></div>
                <div class="dev-card-meta">
                    <span><i class="fas fa-file-alt"></i> <?php echo is_int($size) ? round($size/1024,1).' KB' : 'N/A'; ?></span>
                    <span><i class="fas fa-clock"></i> <?php echo $mtime ? date('d/m/Y H:i',$mtime) : 'N/A'; ?></span>
                </div>
                <div class="dev-card-actions">
                    <a class="btn btn-sm btn-primary" href="<?php echo $href; ?>" target="_blank">Executar</a>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-path" data-path="<?php echo htmlspecialchars($rel); ?>">Copiar Path</button>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
(function(){
    // Filtro de scripts
    const toolFilter = document.getElementById('toolFilter');
    const toolCards = document.getElementById('toolCards');
    if (toolFilter && toolCards) {
        toolFilter.addEventListener('input', function(){
            const term = this.value.toLowerCase();
            toolCards.querySelectorAll('.dev-card').forEach(card => {
                const name = (card.getAttribute('data-name') || '').toLowerCase();
                card.style.display = name.includes(term) ? '' : 'none';
            });
        });
    }

    // Botão de copiar path
    if (toolCards) {
        toolCards.querySelectorAll('.copy-path').forEach(copyBtn => {
            if (copyBtn && navigator.clipboard) {
                copyBtn.addEventListener('click', async () => {
                    try {
                        await navigator.clipboard.writeText(copyBtn.getAttribute('data-path'));
                        const originalText = copyBtn.textContent;
                        copyBtn.textContent = 'Copiado!';
                        setTimeout(() => copyBtn.textContent = originalText, 1500);
                    } catch(e) {
                        console.error('Falha ao copiar path', e);
                    }
                });
            }
        });
    }
})();
</script>

<?php require_once 'includes/footer.php'; ?>
