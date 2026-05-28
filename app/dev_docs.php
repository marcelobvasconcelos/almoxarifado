<?php
// Página de Documentação (somente DEV)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/header.php';
require_once 'config/db.php';

// Permitir acesso se for Dev direto, ou se foi promovido (is_dev/permissao_original)
$__dev_access = (isset($_SESSION['permissao']) && $_SESSION['permissao'] === 'Dev')
    || (!empty($_SESSION['is_dev']))
    || (isset($_SESSION['permissao_original']) && $_SESSION['permissao_original'] === 'Dev');

if (!$__dev_access) {
    echo "<div class='alert alert-danger'>Acesso negado. Esta página é exclusiva para o perfil Dev.</div>";
    require_once 'includes/footer.php';
    exit;
}

$projectRootForDocs = realpath(__DIR__);
$ignoreDirsForDocs = ['vendor', 'node_modules', '.git'];

// Coletar arquivos .md recursivamente
$docs = [];
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($projectRootForDocs, FilesystemIterator::SKIP_DOTS));
foreach ($rii as $file) {
    $skip = false;
    foreach ($ignoreDirsForDocs as $d) {
        if (strpos($file->getRealPath(), $projectRootForDocs . DIRECTORY_SEPARATOR . $d) === 0) { $skip = true; break; }
    }
    if ($skip) continue;

    if ($file->isFile() && strtolower($file->getExtension()) === 'md') {
        $abs = $file->getRealPath();
        $rel = ltrim(str_replace($projectRootForDocs, '', $abs), DIRECTORY_SEPARATOR);
        $docs[] = $rel;
    }
}
sort($docs, SORT_NATURAL | SORT_FLAG_CASE);

// Scripts de teste definidos manualmente
$projectRoot = realpath(__DIR__);
$testScripts = [];
$testScripts[] = 'towr/test_itens_workflow.php';

// Se um arquivo foi solicitado, validar e carregar conteúdo
$requestedFile = isset($_GET['file']) ? $_GET['file'] : '';
$requestedContent = '';
$error = '';
if ($requestedFile !== '') {
    // Sanitização básica e validação rigorosa por realpath
    $requestedFile = str_replace(['..', "\0"], '', $requestedFile);
    $target = realpath($projectRootForDocs . DIRECTORY_SEPARATOR . $requestedFile);
    if ($target === false || strpos($target, $projectRootForDocs) !== 0 || strtolower(pathinfo($target, PATHINFO_EXTENSION)) !== 'md') {
        $error = 'Arquivo inválido ou fora do diretório de documentação.';
    } elseif (!is_readable($target)) {
        $error = 'Arquivo não pode ser lido.';
    } else {
        $requestedContent = file_get_contents($target);
        if ($requestedContent === false) {
            $error = 'Falha ao carregar o arquivo solicitado.';
        }
    }
}
?>

<style>
.dev-docs {
    display: grid;
    grid-template-columns: 320px 1fr;
    gap: 16px;
    align-items: start;
}
.dev-docs .sidebar {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 12px;
    max-height: calc(100vh - 200px);
    overflow: auto;
}
.dev-docs .content {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 16px 20px;
    min-height: 60vh;
}
.dev-docs h2 {
    margin-bottom: 10px;
}
.doc-search { margin-bottom: 10px; }
.doc-list { list-style: none; padding-left: 0; margin: 0; }
.doc-list li { margin: 6px 0; }
.doc-list a { text-decoration: none; }
.doc-list small { color: #6c757d; }
.module-badge {
    display:inline-block; padding:2px 8px; border-radius:10px; font-size:12px; margin-right:6px; color:#fff;
}
.badge-patr { background:#6f42c1; }
.badge-transf { background:#17a2b8; }
.badge-almox { background:#28a745; }
.badge-outros { background:#6c757d; }
#doc-render { line-height: 1.5; }
#doc-render h1, #doc-render h2, #doc-render h3 { margin-top: 1em; }
#doc-render pre { background:#f8f9fa; padding:10px; border-radius:6px; overflow:auto; }
#doc-render code { background:#f1f3f5; padding:2px 4px; border-radius:4px; }

/* Cards de Scripts de Teste */
.dev-tools-header { display:flex; justify-content: space-between; align-items:center; gap: 10px; }
.dev-card-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px; margin: 12px 0 20px; }
.dev-card { border:1px solid #e9ecef; border-left-width:4px; border-radius:8px; padding:12px; background:#fff; transition:box-shadow .2s ease, transform .1s ease; }
.dev-card:hover { box-shadow: 0 4px 10px rgba(0,0,0,0.08); transform: translateY(-1px); }
.dev-card-title { font-weight:600; color:#343a40; }
.dev-card-path { font-family: "Courier New", monospace; color:#6c757d; font-size:12px; margin:6px 0; word-break: break-all; }
.dev-card-meta { display:flex; gap:10px; font-size:12px; color:#6c757d; margin-bottom:8px; }
.dev-card-actions { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
.dev-card.util { border-left-color:#28a745; }
.dev-card.revisar { border-left-color:#ffc107; }
.dev-card.remover { border-left-color:#dc3545; }
.status-group .btn { min-width: 70px; }

/* Card de Documentação */
.doc-card { border:1px solid #e9ecef; border-radius:8px; background:#fff; }
.doc-card-header { display:flex; justify-content: space-between; align-items:center; padding:12px 16px; border-bottom:1px solid #e9ecef; }
.doc-card-header h3 { margin:0; font-size:1.1rem; color:#343a40; }
.doc-card-body { padding:16px; }
</style>

<div class="dev-docs">
    <div class="sidebar">
        <h3>Documentação</h3>
        <div class="doc-search">
            <input type="text" id="filterInput" class="form-control" placeholder="Filtrar por nome...">
        </div>
        <ul class="doc-list" id="docList">
            <?php if (empty($docs)): ?>
                <li><small>Nenhum arquivo de documentação encontrado.</small></li>
            <?php else: ?>
                <?php foreach ($docs as $rel): 
                    $badge = 'outros';
                    $upper = strtoupper($rel);
                    if (strpos($upper, 'CADASTRO_PATRIMONIO_') === 0) $badge = 'patr';
                    elseif (strpos($upper, 'TRANSFERENCIAS_') === 0) $badge = 'transf';
                    elseif (strpos($upper, 'ALMOXARIFADO_') === 0) $badge = 'almox';
                ?>
                <li data-name="<?php echo htmlspecialchars($rel); ?>">
                    <span class="module-badge badge-<?php echo $badge; ?>">&nbsp;</span>
                    <a href="?file=<?php echo urlencode($rel); ?>" class="doc-link"><?php echo htmlspecialchars($rel); ?></a>
                </li>
                <?php endforeach; ?>
            <?php endif; ?>
        </ul>
    </div>
    <div class="content">
        <?php if (!empty($testScripts)): ?>
        <div class="dev-tools-header">
            <h2><i class="fas fa-wrench"></i> Ferramentas Dev - Scripts de Teste</h2>
            <input type="text" id="toolFilter" class="form-control" style="max-width:280px;" placeholder="Filtrar scripts...">
        </div>
        <div class="dev-card-grid" id="toolCards">
            <?php foreach ($testScripts as $rel):
                $abs = $projectRoot . DIRECTORY_SEPARATOR . $rel;
                $size = @filesize($abs);
                $mtime = @filemtime($abs);
                $href = '/' . str_replace('\\','/',$rel);
            ?>
            <div class="dev-card" data-name="<?php echo htmlspecialchars($rel); ?>" data-path="<?php echo htmlspecialchars($rel); ?>">
                <div class="dev-card-title"><?php echo htmlspecialchars(basename($rel)); ?></div>
                <div class="dev-card-path"><?php echo htmlspecialchars($rel); ?></div>
                <div class="dev-card-meta">
                    <span><?php echo is_int($size) ? round($size/1024,1).' KB' : ''; ?></span>
                    <span><?php echo $mtime ? date('d/m/Y H:i',$mtime) : ''; ?></span>
                </div>
                <div class="dev-card-actions">
                    <a class="btn btn-sm btn-outline-primary" href="<?php echo $href; ?>" target="_blank">Abrir</a>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-path" data-path="<?php echo htmlspecialchars($rel); ?>">Copiar path</button>
                    <div class="status-group">
                        <button type="button" class="btn btn-sm btn-success status-btn" data-status="util">Útil</button>
                        <button type="button" class="btn btn-sm btn-warning status-btn" data-status="revisar">Revisar</button>
                        <button type="button" class="btn btn-sm btn-danger status-btn" data-status="remover">Remover</button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <hr>
        <?php else: ?>
            <div class="alert alert-info">Nenhum script de teste identificado automaticamente.</div>
        <?php endif; ?>

        <div class="doc-card">
            <div class="doc-card-header">
                <h3><i class="fas fa-book"></i> Documentação</h3>
                <?php if (!$error && $requestedFile): ?>
                    <div class="doc-current-file">
                        <small class="text-muted">Arquivo:</small>
                        <strong><?php echo htmlspecialchars($requestedFile); ?></strong>
                        <a href="<?php echo 'docs/' . htmlspecialchars($requestedFile); ?>" target="_blank" class="btn btn-sm btn-outline-secondary ml-2">Abrir arquivo bruto</a>
                    </div>
                <?php endif; ?>
            </div>
            <div class="doc-card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                <?php if (!$error && $requestedFile && $requestedContent !== ''): ?>
                    <div id="doc-render"></div>
                    <textarea id="md-source" class="d-none" style="display:none;"><?php echo htmlspecialchars($requestedContent); ?></textarea>
                <?php else: ?>
                    <p>Selecione um documento na lista ao lado para visualizá-lo aqui.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
<script>
(function(){
    // Filtro de lista de documentos
    const filterInput = document.getElementById('filterInput');
    const docList = document.getElementById('docList');
    if (filterInput && docList) {
        filterInput.addEventListener('input', function(){
            const term = this.value.toLowerCase();
            docList.querySelectorAll('li[data-name]').forEach(li => {
                const name = li.getAttribute('data-name').toLowerCase();
                li.style.display = name.includes(term) ? '' : 'none';
            });
        });
    }

    // Renderizar Markdown se houver conteúdo carregado
    const mdTextarea = document.getElementById('md-source');
    const renderDiv = document.getElementById('doc-render');
    if (mdTextarea && renderDiv) {
        const raw = mdTextarea.value;
        // Configuração básica do marked
        marked.setOptions({ breaks: true, gfm: true });
        renderDiv.innerHTML = marked.parse(raw);
    }

    // Ferramentas Dev - Scripts de Teste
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

    function applyStatus(card, status) {
        card.classList.remove('util','revisar','remover');
        if (status) card.classList.add(status);
    }

    function persistStatus(path, status) {
        try { localStorage.setItem('devToolStatus:' + path, status || ''); } catch(e) {}
    }

    function readStatus(path) {
        try { return localStorage.getItem('devToolStatus:' + path); } catch(e) { return null; }
    }

    if (toolCards) {
        toolCards.querySelectorAll('.dev-card').forEach(card => {
            const path = card.getAttribute('data-path');
            // Restaurar status salvo
            const saved = readStatus(path);
            if (saved) applyStatus(card, saved);

            // Botões de status
            card.querySelectorAll('.status-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const status = btn.getAttribute('data-status');
                    applyStatus(card, status);
                    persistStatus(path, status);
                });
            });

            // Copiar path
            const copyBtn = card.querySelector('.copy-path');
            if (copyBtn && navigator.clipboard) {
                copyBtn.addEventListener('click', async () => {
                    try {
                        await navigator.clipboard.writeText(copyBtn.getAttribute('data-path'));
                        copyBtn.textContent = 'Copiado!';
                        setTimeout(() => copyBtn.textContent = 'Copiar path', 1200);
                    } catch(e) { /* ignore */ }
                });
            }
        });
    }
})();
</script>

<?php require_once 'includes/footer.php'; ?>

