<?php
// Inicia a sessão PHP se ainda não estiver iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Redireciona para a página de login se o usuário não estiver logado
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: login.php");
    exit;
}

// Inclui a conexão com o banco de dados para buscar notificações
require_once __DIR__ . '/../config/db.php';

// Inclui a verificação de integridade da sessão
require_once __DIR__ . '/verificar_sessao.php';

// Sincronizar status de notificações com itens automaticamente
if(isset($_SESSION['permissao']) && $_SESSION['permissao'] == 'Administrador'){
    try {
        $pdo->exec("UPDATE notificacoes_movimentacao nm JOIN itens i ON nm.item_id = i.id SET nm.status_confirmacao = i.status_confirmacao WHERE nm.status_confirmacao != i.status_confirmacao");
    } catch (Exception $e) {}
    
    // --- PSEUDO-CRON AUTOMÁTICO ---
    // Verifica devoluções pendentes uma vez ao dia quando um admin acessa o sistema
    include_once __DIR__ . '/../almoxarifado/cron_verificar_devolucoes.php';
}

// Busca o número de notificações pendentes para o usuário logado
$notif_count = 0;
$draft_count = 0;
$tema_usuario = 'padrao';

if (isset($_SESSION['id'])) {
    try {
        // Atualizar timestamp de atividade do usuário (incluindo Dev)
        $user_id = $_SESSION['id'];
        $stmt_activity = $pdo->prepare("UPDATE usuarios SET last_activity_timestamp = NOW() WHERE id = ?");
        $stmt_activity->execute([$user_id]);
        
        $stmt_tema = $pdo->prepare("SELECT tema_preferido FROM usuarios WHERE id = ?");
        $stmt_tema->execute([$_SESSION['id']]);
        $tema_result = $stmt_tema->fetchColumn();
        if ($tema_result) {
            $tema_usuario = $tema_result;
        }
        $_SESSION['tema_preferido'] = $tema_usuario;
    } catch (Exception $e) {
        $tema_usuario = 'padrao';
        $_SESSION['tema_preferido'] = $tema_usuario;
    }
    
    try {
        $sql_count = "SELECT COUNT(DISTINCT i.id) FROM itens i JOIN notificacoes_movimentacao nm ON i.id = nm.item_id WHERE i.responsavel_id = ? AND nm.usuario_notificado_id = ? AND i.status_confirmacao = 'Pendente' AND i.estado != 'Excluido'";
        $stmt_count = $pdo->prepare($sql_count);
        $stmt_count->execute([$_SESSION['id'], $_SESSION['id']]);
        $notif_count = $stmt_count->fetchColumn();
        
        $req_count = 0;
        if (in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife'])) {
            $sql_req_count = "SELECT COUNT(id) FROM almoxarifado_requisicoes WHERE LOWER(status_notificacao) IN ('pendente', 'aprovada', 'em discussão', 'em discussao', 'em discursão', 'em_discussao')";
            $stmt_req_count = $pdo->prepare($sql_req_count);
            $stmt_req_count->execute();
            $req_count = $stmt_req_count->fetchColumn();
        }
        
        // Contagem do sino APENAS para notificações gerais (Inventário), conforme solicitado
        $total_notif_count = (int)$notif_count;
        
        if ($_SESSION["permissao"] == 'Administrador' || $_SESSION["permissao"] == 'Dev') {
            $sql_draft_count = "SELECT COUNT(id) FROM rascunhos_itens";
            $stmt_draft_count = $pdo->prepare($sql_draft_count);
            $stmt_draft_count->execute();
            $draft_count = $stmt_draft_count->fetchColumn();
        }
    } catch (Exception $e) {
        // Em caso de erro (ex: tabela não existe), define contadores como 0
        $notif_count = 0;
        $req_count = 0;
        $total_notif_count = 0;
        $draft_count = 0;
    }
    
    // Contagem de empréstimos
    try {
        $sql_solicitante = "SELECT COUNT(id) as count FROM emprestimos WHERE solicitante_id = ? AND status IN ('Pendente', 'Aprovado', 'Em Uso', 'Aguardando Confirmacao')";
        $stmt_solic = $pdo->prepare($sql_solicitante);
        $stmt_solic->execute([$_SESSION['id']]);
        $emprestimo_solicitante_count = (int)$stmt_solic->fetchColumn();

        $sql_resp = "SELECT COUNT(e.id) as resp_count FROM emprestimos e JOIN itens i ON e.item_id = i.id WHERE i.responsavel_id = ? AND TRIM(COALESCE(e.status, '')) <> '' AND e.status NOT IN ('Devolvido','Cancelado','Rejeitado','Rejeitado (Ignorado)')";
        $stmt_resp = $pdo->prepare($sql_resp);
        $stmt_resp->execute([$_SESSION['id']]);
        $emprestimo_responsavel_count = (int)$stmt_resp->fetchColumn();
        $emprestador_count = $emprestimo_responsavel_count;
    } catch (Exception $e) {
        $emprestimo_solicitante_count = 0;
        $emprestimo_responsavel_count = 0;
        $emprestador_count = 0;
    }
}
?><!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>SIGAP-UAST</title>
    <link rel="icon" type="image/png" href="/logo_ufrpe-uast.png">
    <?php
    $css_path = '';
    $js_path = '';
    $is_almoxarifado = (strpos($_SERVER['REQUEST_URI'], '/almoxarifado/') !== false);
    $is_emprestimo = (strpos($_SERVER['REQUEST_URI'], '/emprestimo/') !== false);
    
    if ($is_almoxarifado) {
        $request_uri = $_SERVER['REQUEST_URI'];
        $almoxarifado_pos = strpos($request_uri, '/almoxarifado/');
        if ($almoxarifado_pos !== false) {
            $path_after_almoxarifado = substr($request_uri, $almoxarifado_pos + strlen('/almoxarifado/'));
            $level_count = substr_count($path_after_almoxarifado, '/');
            if ($level_count > 0) {
                $css_path = str_repeat('../', $level_count) . '../';
                $js_path = str_repeat('../', $level_count) . '../';
            } else {
                $css_path = '../';
                $js_path = '../';
            }
        } else {
            $css_path = '../';
            $js_path = '../';
        }
    } elseif ($is_emprestimo) {
        $css_path = '../';
        $js_path = '../';
    }
    
    // Calcular caminho absoluto da raiz para APIs
    $script_dir = dirname($_SERVER['SCRIPT_NAME']);
    $script_dir = str_replace('\\', '/', $script_dir);
    
    // Remover subdiretórios conhecidos para encontrar a raiz
    $remove_dirs = ['/almoxarifado', '/emprestimo', '/config', '/includes', '/api'];
    foreach ($remove_dirs as $dir) {
        $script_dir = str_ireplace($dir, '', $script_dir);
    }
    
    // Garantir barra no final
    $api_root = rtrim($script_dir, '/') . '/';
    ?>
    <link rel="stylesheet" href="<?php echo $css_path; ?>css/style.css">
    <link rel="stylesheet" id="tema-css" href="<?php echo $css_path; ?>css/tema_<?php echo htmlspecialchars($tema_usuario); ?>.css">
    <link rel="stylesheet" href="<?php echo $css_path; ?>css/temas.css">
    <link rel="stylesheet" href="<?php echo $css_path; ?>css/notificacoes.css">
    <?php if($is_almoxarifado): ?>
        <link rel="stylesheet" href="<?php echo $css_path; ?>css/almoxarifado.css">
        <?php if(strpos($_SERVER['REQUEST_URI'], 'requisicao.php') !== false): ?>
            <link rel="stylesheet" href="<?php echo $css_path; ?>css/requisicao.css">
        <?php endif; ?>
    <?php endif; ?>
    <?php if($is_emprestimo): ?>
        <link rel="stylesheet" href="<?php echo $css_path; ?>css/emprestimo.css">
    <?php endif; ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
    <!-- jsPDF and AutoTable for PDF export -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.31/jspdf.plugin.autotable.min.js"></script>
    <style>
        .logo-title-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
        }
        .logo-title-wrapper .title-container {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        .logo-title-wrapper .subtitle {
            font-size: 1.9em;
            font-weight: 500;
            color: #ecf0f1;
            text-align: center;
            margin: 0;
            letter-spacing: 0.5px;
        }
        .header-logo {
            max-height: 60px;
            filter: drop-shadow(0 2px 4px rgba(0,0,0,0.1));
        }
        .main-header {
            background: radial-gradient(ellipse at center, var(--cor-primaria, #24375c) 1%, var(--cor-primaria-escura, #1B2D4F) 100%);
            padding: 15px 30px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            border-bottom: 3px solid var(--cor-secundaria, #3498db);
            position: relative;
        }
        .main-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, transparent, var(--cor-secundaria, #3498db), transparent);
        }
        .main-header h1 {
            color: white;
            margin: 0;
            text-shadow: 0 2px 4px rgba(0,0,0,0.3);
        }
        /* Estilos para badges de menu (usados por almoxarifado e empréstimos) */
        .notification-dot {
            position: absolute;
            top: 0;
            right: 0;
            background: #e74c3c;
            color: white;
            border-radius: 50%;
            padding: 3px 6px;
            font-size: 0.6rem;
            font-weight: bold;
            min-width: 12px;
            height: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
            transform: translate(15%, -35%);
        }

        .emprestimo-count-topleft {
            position: absolute;
            top: 0;
            left: 0;
            background: #007bff;
            color: white;
            border-radius: 50%;
            padding: 2px 5px;
            font-size: 0.6rem;
            font-weight: 700;
            min-width: 14px;
            height: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.15);
            transform: translate(-35%, -35%);
        }
        /* Layout do cabeçalho: título central, navegação abaixo centralizada, menu do usuário no topo direito */
        .main-header { display: grid; grid-template-columns: 1fr; grid-template-rows: auto auto; align-items: center; }
        .main-header .logo-title-wrapper { justify-self: center; margin-right: 0; }
        .main-header nav { grid-row: 2; justify-self: center; display: flex; justify-content: center; align-items: center; flex-wrap: wrap; margin-top: 8px; }
        .user-menu { position: absolute; top: 10px; right: 20px; display: flex; flex-direction: column; align-items: flex-end; gap: 8px; margin-left: 0; }
        @media (max-width: 1400px) {
            .main-header nav a {
                padding: 10px 15px;
                font-size: 0.9rem;
                margin: 0 2px;
            }
        }
        @media (max-width: 1200px) {
            .main-header nav a {
                padding: 8px 12px;
                font-size: 0.85rem;
            }
            .user-menu-button {
                padding: 8px 14px;
                font-size: 0.85rem;
                max-width: 200px;
            }
            .notification-bell {
                padding: 10px;
                margin-right: 10px;
            }
        }
        @media (max-width: 992px) {
            .main-header nav {
                flex-wrap: wrap;
            }
            .main-header nav a {
                padding: 6px 10px;
                font-size: 0.8rem;
            }
            .user-menu-button {
                max-width: 150px;
            }
        }
        body.almoxarifado .main-header h1::after {
            content: ' - ALMOXARIFADO';
            color: var(--cor-acento, #f39c12);
            font-size: 0.8em;
            font-weight: 700;
            background: var(--cor-destaque-transparente, rgba(230, 126, 34, 0.2));
            padding: 4px 12px;
            border-radius: 15px;
            margin-left: 15px;
            border: 1px solid var(--cor-destaque, #e67e22);
            text-shadow: 0 1px 2px rgba(0,0,0,0.5);
        }
        body.emprestimo .main-header h1::after {
            content: ' - EMPRÉSTIMOS';
            color: #fff;
            font-size: 0.8em;
            font-weight: 700;
            background: rgba(255, 255, 255, 0.2);
            padding: 4px 12px;
            border-radius: 15px;
            margin-left: 15px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            text-shadow: 0 1px 2px rgba(0,0,0,0.5);
        }
        .main-header nav a {
            color: #bdc3c7;
            text-decoration: none;
            padding: 12px 20px;
            margin: 0 5px;
            border-radius: 8px;
            transition: all 0.3s ease;
            font-weight: 500;
            font-size: 0.95rem;
        }
        .main-header nav a:hover {
            background-color: var(--cor-secundaria-transparente, rgba(52, 152, 219, 0.2));
            color: var(--cor-secundaria, #3498db);
            transform: translateY(-2px);
        }
        .main-header nav a.active {
            background-color: var(--cor-secundaria, #3498db);
            color: white;
            box-shadow: 0 2px 8px var(--cor-secundaria-sombra, rgba(52, 152, 219, 0.3));
        }
        body.almoxarifado .main-header nav a:hover {
            background-color: var(--cor-destaque-transparente, rgba(230, 126, 34, 0.2));
            color: var(--cor-acento, #f39c12);
        }
        body.almoxarifado .main-header nav a.active {
            background-color: var(--cor-destaque, #e67e22);
            color: white;
            box-shadow: 0 2px 8px var(--cor-destaque-sombra, rgba(230, 126, 34, 0.3));
        }
        .user-menu-button {
            background: var(--cor-secundaria-light, rgba(52, 152, 219, 0.1));
            border: 2px solid var(--cor-secundaria, #3498db);
            color: #ecf0f1;
            padding: 10px 18px;
            border-radius: 25px;
            font-weight: 500;
            transition: all 0.3s ease;
            line-height: 1.4;
            text-align: center;
        }
        .user-menu-button:hover {
            background: var(--cor-secundaria, #3498db);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px var(--cor-secundaria-sombra, rgba(52, 152, 219, 0.3));
        }
        body.almoxarifado .user-menu-button {
            background: var(--cor-destaque-transparente-light, rgba(230, 126, 34, 0.1));
            border: 2px solid var(--cor-destaque, #e67e22);
        }
        body.almoxarifado .user-menu-button:hover {
            background: var(--cor-destaque, #e67e22);
            box-shadow: 0 4px 12px var(--cor-destaque-sombra, rgba(230, 126, 34, 0.3));
        }
        .notification-bell {
            background: var(--cor-perigo-light, rgba(231, 76, 60, 0.1));
            border: 2px solid var(--cor-perigo, #e74c3c);
            color: var(--cor-perigo, #e74c3c);
            padding: 12px;
            border-radius: 50%;
            margin-right: 15px;
            transition: all 0.3s ease;
            position: relative;
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .notification-bell:hover {
            background: var(--cor-perigo, #e74c3c);
            color: white;
            transform: scale(1.1);
        }
        .notification-badge {
            background: #e74c3c;
            color: white;
            border-radius: 50%;
            padding: 4px 8px;
            font-size: 0.75rem;
            font-weight: bold;
            position: absolute;
            top: -5px;
            right: -5px;
            min-width: 20px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        .icone-tema {
            color: var(--cor-icones, var(--cor-primaria));
        }
        .action-icon.delete-icon {
            font-size: 1.2em;
        }
        .notification-dot {
            position: absolute;
            top: 0;
            right: 0;
            background: #e74c3c;
            color: white;
            border-radius: 50%;
            padding: 3px 6px;
            font-size: 0.6rem;
            font-weight: bold;
            min-width: 12px;
            height: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
            transform: translate(15%, -35%);
        }
    /* Ajustes de z-index para o menu do usuário ficar acima de outros elementos em resoluções baixas */
    .main-header { z-index: 5000; }
    .user-menu { z-index: 5100; }
    .user-menu-dropdown { position: relative; }
    /* Dropdown fixado no topo direito e acima de todos os elementos */
    .user-menu-content {
        display: none;
        position: fixed;
        right: 20px;
        top: 80px; /* valor padrão; ajustado por JS para alinhar abaixo do header */
        background: #fff;
        border: 1px solid rgba(0,0,0,0.1);
        border-radius: 6px;
        min-width: 240px;
        box-shadow: 0 12px 24px rgba(0,0,0,0.2);
        z-index: 100000; /* garantir sobreposição máxima */
    }
    .user-menu-dropdown.open .user-menu-content { display: block; }
    /* Garantir que o nav não sobreponha o dropdown em telas menores */
    @media (max-width: 1200px) {
        .main-header nav { position: relative; z-index: 100; }
    }
    /* Menu principal em ícones com rótulo pequeno */
        .main-header nav a {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 4px;
            padding: 8px 10px;
            margin: 4px 8px;
            min-width: 70px;
        }
        .main-header nav a i {
            font-size: 16px;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border: 2px solid currentColor;
            border-radius: 50%;
        }
        .main-header nav a .menu-label {
            font-size: 11px;
            line-height: 1;
            letter-spacing: 0.2px;
        }
    </style>
    <script>
    // Controle do dropdown do usuário para manter sobreposto no topo direito
    document.addEventListener('DOMContentLoaded', function(){
        const header = document.querySelector('.main-header');
        const dropdown = document.querySelector('.user-menu-dropdown');
        const button = document.querySelector('.user-menu-button');
        const content = document.querySelector('.user-menu-content');
        if (!dropdown || !button || !content || !header) return;

        function positionContent(){
            const rect = button.getBoundingClientRect();
            const top = rect.top + rect.height + window.scrollY + 8; // 8px abaixo do botão
            content.style.top = top + 'px';
            content.style.right = '20px';
        }
        function toggleDropdown(e){
            e.stopPropagation();
            dropdown.classList.toggle('open');
            if (dropdown.classList.contains('open')){
                positionContent();
            }
        }
        function closeDropdown(){ dropdown.classList.remove('open'); }

        button.addEventListener('click', toggleDropdown);
        window.addEventListener('resize', positionContent);
        window.addEventListener('scroll', function(){ if (dropdown.classList.contains('open')) positionContent(); });
        document.addEventListener('click', function(e){
            if (!dropdown.contains(e.target)) closeDropdown();
        });
    });
    </script>
</head>
<body<?php echo $is_almoxarifado ? ' class="almoxarifado"' : ($is_emprestimo ? ' class="emprestimo"' : ''); ?> style="min-height: 100vh; display: flex; flex-direction: column;">
    <header class="main-header">
        <div class="logo-title-wrapper">
            <div class="title-container">
                <img src="/logo_ufrpe-uast.png" alt="Logo UFRPE/UAST" class="header-logo">
                <h1>SIGAP-UAST</h1>
            </div>
            <p class="subtitle">Sistema de Gestão de Almoxarifado e Patrimônio da UAST</p>
        </div>
        <nav>
            <a href="/dashboard.php" <?php echo (strpos($_SERVER['REQUEST_URI'], '/dashboard.php') !== false) ? 'class="active"' : ''; ?>>
                <i class="fas fa-chart-line"></i>
                <span class="menu-label">Dashboard</span>
            </a>
            <a href="/itens.php" <?php echo (strpos($_SERVER['REQUEST_URI'], '/itens.php') !== false) ? 'class="active"' : ''; ?>>
                <i class="fas fa-boxes-stacked"></i>
                <span class="menu-label">Itens</span>
            </a>
            <a href="/locais.php" <?php echo (strpos($_SERVER['REQUEST_URI'], '/locais.php') !== false) ? 'class="active"' : ''; ?>>
                <i class="fas fa-location-dot"></i>
                <span class="menu-label">Locais</span>
            </a>
            <a href="/movimentacoes.php" <?php echo (strpos($_SERVER['REQUEST_URI'], '/movimentacoes.php') !== false) ? 'class="active"' : ''; ?>>
                <i class="fas fa-right-left"></i>
                <span class="menu-label">Movimentações</span>
            </a>
            <?php if(in_array($_SESSION["permissao"], ['Administrador', 'Dev', 'Almoxarife'])): ?>
                <a href="/usuarios.php" <?php echo (strpos($_SERVER['REQUEST_URI'], '/usuarios.php') !== false) ? 'class="active"' : ''; ?> style="position: relative;">
                    <i class="fas fa-users"></i>
                    <span class="menu-label">Usuários</span>
                    <span class="usuarios-pendentes-badge" style="display: none;"></span>
                </a>
            <?php endif; ?>
            <?php if($_SESSION["permissao"] == 'Administrador' || $_SESSION["permissao"] == 'Dev'): ?>
                <a href="/patrimonio_add.php" <?php echo (strpos($_SERVER['REQUEST_URI'], '/patrimonio_add.php') !== false) ? 'class="active"' : ''; ?>>
                    <i class="fas fa-building-columns"></i>
                    <span class="menu-label">Patrimônio</span>
                </a>
                <a href="/notificacoes_admin.php" <?php echo (strpos($_SERVER['REQUEST_URI'], '/notificacoes_admin.php') !== false) ? 'class="active"' : ''; ?>>
                    <i class="fas fa-bell"></i>
                    <span class="menu-label">Notificações</span>
                </a>
            <?php endif; ?>
            <?php if(in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife', 'Visualizador', 'Gestor', 'Dev'])): ?>
                <a href="/almoxarifado/" <?php echo (strpos($_SERVER['REQUEST_URI'], '/almoxarifado/') !== false) ? 'class="active"' : ''; ?> style="position: relative;">
                    <i class="fas fa-warehouse"></i>
                    <span class="menu-label">Almoxarifado</span>
                    <?php if(isset($req_count) && $req_count > 0): ?>
                        <span class="notification-badge" style="position: absolute; top: 5px; right: 10px; background-color: #ffc107; color: #000; font-size: 0.7rem; padding: 2px 5px; border-radius: 50%;"><?php echo $req_count; ?></span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>
            <a href="/emprestimo/" <?php echo (strpos($_SERVER['REQUEST_URI'], '/emprestimo/') !== false) ? 'class="active"' : ''; ?>>
                <i class="fas fa-handshake"></i>
                <span class="menu-label">Empréstimos</span>
            </a>
            <?php if (isset($_SESSION['is_dev']) && $_SESSION['is_dev'] === true): ?>
                <a href="/dev_tools.php" <?php echo (strpos($_SERVER['REQUEST_URI'], 'dev_') !== false) ? 'class="active"' : ''; ?>>
                    <i class="fas fa-wrench"></i>
                    <span class="menu-label">Dev</span>
                </a>
            <?php endif; ?>
        </nav>
        <div class="user-menu">
            <a href="/notificacoes_usuario.php" class="notification-bell">
                <i class="fas fa-envelope"></i>
                <?php if($total_notif_count > 0): ?>
                    <span class="notification-badge"><?php echo $total_notif_count; ?></span>
                <?php endif; ?>
            </a>
            <div class="user-menu-dropdown">
                <button class="user-menu-button">Bem-vindo,<br><?php echo $_SESSION['nome']; ?> <i class="fas fa-caret-down"></i></button>
                <div class="user-menu-content">
                    <a href="/usuario_perfil.php">Meu Perfil</a>
                    <a href="/notificacoes_usuario.php">Notificações <?php if($total_notif_count > 0): ?><span class="badge badge-warning ml-1"><?php echo $total_notif_count; ?></span><?php endif; ?></a>
                    <?php if($_SESSION["permissao"] == 'Administrador' || $_SESSION["permissao"] == 'Dev'): ?>
                        <a href="/configuracoes_pdf.php">Relatórios</a>
                    <?php endif; ?>
                    <a href="#" id="seletor-tema">Aparência</a>
                    <a href="/docs.php?perfil=<?php echo strtoupper($_SESSION['permissao']); ?>" target="_blank">Ajuda</a>
                    <a href="/logout.php">Sair</a>
                </div>
            </div>
        </div>
    </header>
    
    <!-- Modal para seleção de tema -->
    <div id="modal-tema" class="modal">
        <div class="modal-content">
            <span class="close-button">&times;</span>
            <h2>Selecionar Tema</h2>
            <div class="temas-container">
                <div class="tema-opcao" data-tema="padrao">
                    <div class="tema-preview padrao"></div>
                    <span>Padrão</span>
                </div>
                <div class="tema-opcao" data-tema="azul">
                    <div class="tema-preview azul"></div>
                    <span>Azul</span>
                </div>
                <div class="tema-opcao" data-tema="verde">
                    <div class="tema-preview verde"></div>
                    <span>Verde</span>
                </div>
                <div class="tema-opcao" data-tema="roxo">
                    <div class="tema-preview roxo"></div>
                    <span>Roxo</span>
                </div>
                <div class="tema-opcao" data-tema="altocontraste">
                    <div class="tema-preview altocontraste"></div>
                    <span>Alto Contraste</span>
                </div>
            </div>
        </div>
    </div>
    
    <main>
    
    <!-- Inclui o JavaScript para os temas -->
    <script src="<?php echo $js_path; ?>js/temas.js"></script>
    
    <script>
    // Script para verificar notificações do almoxarifado
    document.addEventListener('DOMContentLoaded', function() {
        // Função para verificar notificações do almoxarifado
        function checkAlmoxNotificacoes() {
            fetch('<?php echo $api_root; ?>almoxarifado/api/check_notificacoes.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.count > 0) {
                        // Encontra o link do almoxarifado no menu
                        // Encontra o link do almoxarifado no menu (busca flexível)
                        const almoxLink = document.querySelector('a[href*="/almoxarifado/"]');
                        if (almoxLink) {
                            // Remove notificações antigas se existirem
                            const existingDot = almoxLink.querySelector('.notification-dot');
                            if (existingDot) {
                                existingDot.remove();
                            }
                            
                            // Adiciona o elemento do pontinho vermelho
                            const dot = document.createElement('span');
                            dot.className = 'notification-dot';
                            dot.style.position = 'absolute';
                            dot.style.top = '0';
                            dot.style.right = '0';
                            dot.style.background = '#e74c3c';
                            dot.style.color = 'white';
                            dot.style.borderRadius = '50%';
                            dot.style.padding = '3px 6px';
                            dot.style.fontSize = '0.6rem';
                            dot.style.fontWeight = 'bold';
                            dot.style.minWidth = '12px';
                            dot.style.height = '12px';
                            dot.style.display = 'flex';
                            dot.style.alignItems = 'center';
                            dot.style.justifyContent = 'center';
                            dot.style.boxShadow = '0 2px 4px rgba(0,0,0,0.2)';
                            dot.style.transform = 'translate(15%, -35%)';
                            dot.textContent = data.count;
                            
                            // Adiciona o dot ao link do almoxarifado
                            almoxLink.style.position = 'relative';
                            almoxLink.appendChild(dot);
                        }
                    } else {
                        // Remove o dot se não houver notificações
                        const almoxLink = document.querySelector('a[href*="/almoxarifado/"]');
                        if (almoxLink) {
                            const existingDot = almoxLink.querySelector('.notification-dot');
                            if (existingDot) {
                                existingDot.remove();
                            }
                        }
                    }
                })
                .catch(error => {
                    console.error('Erro ao verificar notificações do almoxarifado:', error);
                });
        }
        
        // Função para verificar notificações de empréstimos
        function checkEmprestimoNotificacoes() {
            // Debug Mode
            const urlParams = new URLSearchParams(window.location.search);
            const isDebug = urlParams.has('debug');
            
            function logDebug(msg) {
                if (!isDebug) return;
                let debugDiv = document.getElementById('debug-overlay');
                if (!debugDiv) {
                    debugDiv = document.createElement('div');
                    debugDiv.id = 'debug-overlay';
                    debugDiv.style.position = 'fixed';
                    debugDiv.style.bottom = '10px';
                    debugDiv.style.left = '10px';
                    debugDiv.style.background = 'rgba(0,0,0,0.8)';
                    debugDiv.style.color = '#0f0';
                    debugDiv.style.padding = '10px';
                    debugDiv.style.zIndex = '99999';
                    debugDiv.style.fontFamily = 'monospace';
                    debugDiv.style.fontSize = '12px';
                    debugDiv.style.maxHeight = '300px';
                    debugDiv.style.overflowY = 'auto';
                    document.body.appendChild(debugDiv);
                }
                const time = new Date().toLocaleTimeString();
                debugDiv.innerHTML += `[${time}] ${msg}<br>`;
                console.log(`[DEBUG] ${msg}`);
            }

            if (isDebug) {
                logDebug('Iniciando verificação de notificações...');
                logDebug('PHP api_root: "<?php echo $api_root; ?>"');
                logDebug('PHP SCRIPT_NAME: "<?php echo $_SERVER['SCRIPT_NAME']; ?>"');
                logDebug('JS window.location.href: "' + window.location.href + '"');
                
                // Adicionar link para testar API
                const debugDiv = document.getElementById('debug-overlay');
                const testLink = document.createElement('a');
                testLink.href = '<?php echo $api_root; ?>emprestimo/api/check_notificacoes.php';
                testLink.target = '_blank';
                testLink.style.color = '#0ff';
                testLink.style.display = 'block';
                testLink.style.marginTop = '10px';
                testLink.textContent = '>> CLIQUE AQUI PARA TESTAR A API DIRETO <<';
                debugDiv.appendChild(testLink);
            }

            const fetchUrl = '<?php echo $api_root; ?>emprestimo/api/check_notificacoes.php';
            if (isDebug) logDebug(`Tentando fetch em: ${fetchUrl}`);

            fetch(fetchUrl)
                .then(response => {
                    if (isDebug) logDebug(`Fetch Emprestimo Status: ${response.status}`);
                    return response.json();
                })
                .then(data => {
                    if (isDebug) logDebug(`Emprestimo Data: ${JSON.stringify(data)}`);
                    if (!data || !data.success) return;

                    // Mapping: root & itens_disponiveis show combined total (data.count)
                    // Usar seletores mais genéricos que funcionem com ou sem /
                    const globalSelectors = ['a[href$="/emprestimo/"]', 'a[href*="/emprestimo/itens_disponiveis.php"]'];
                    // Specific buttons: meus_emprestimos => items I requested (solicitante_count)
                    const meusEmprestimosSelector = 'a[href*="/emprestimo/meus_emprestimos.php"]';
                    // minhas_solicitacoes (Meus Itens) => items requested from me (responsavel_count)
                    const minhasSolicitacoesSelector = 'a[href*="/emprestimo/minhas_solicitacoes.php"]';

                    // Helper to set or remove a right badge (notification-dot)
                    function setRightBadge(link, value) {
                        if (isDebug) logDebug(`Setting badge on ${link.href} with value ${value}`);
                        const existing = link.querySelector('.notification-dot');
                        if (existing) existing.remove();
                        if (!value || value <= 0) return;
                        const dot = document.createElement('span');
                        dot.className = 'notification-dot';
                        dot.style.position = 'absolute';
                        dot.style.top = '0';
                        dot.style.right = '0';
                        dot.style.background = '#e74c3c';
                        dot.style.color = 'white';
                        dot.style.borderRadius = '50%';
                        dot.style.padding = '3px 6px';
                        dot.style.fontSize = '0.6rem';
                        dot.style.fontWeight = 'bold';
                        dot.style.minWidth = '12px';
                        dot.style.height = '12px';
                        dot.style.display = 'flex';
                        dot.style.alignItems = 'center';
                        dot.style.justifyContent = 'center';
                        dot.style.boxShadow = '0 2px 4px rgba(0,0,0,0.2)';
                        dot.style.transform = 'translate(15%, -35%)';
                        dot.textContent = value;
                        link.style.position = 'relative';
                        link.appendChild(dot);
                    }

                    // Helper to set or remove a left small badge (emprestador)
                    function setLeftBadge(link, value) {
                        const existing = link.querySelector('.emprestimo-count-topleft');
                        if (existing) existing.remove();
                        if (!value || value <= 0) return;
                        const leftDot = document.createElement('span');
                        leftDot.className = 'emprestimo-count-topleft';
                        leftDot.style.position = 'absolute';
                        leftDot.style.top = '0';
                        leftDot.style.left = '0';
                        leftDot.style.background = '#007bff';
                        leftDot.style.color = 'white';
                        leftDot.style.borderRadius = '50%';
                        leftDot.style.padding = '2px 5px';
                        leftDot.style.fontSize = '0.6rem';
                        leftDot.style.fontWeight = '700';
                        leftDot.style.minWidth = '14px';
                        leftDot.style.height = '14px';
                        leftDot.style.display = 'flex';
                        leftDot.style.alignItems = 'center';
                        leftDot.style.justifyContent = 'center';
                        leftDot.style.boxShadow = '0 2px 4px rgba(0,0,0,0.15)';
                        leftDot.style.transform = 'translate(-35%, -35%)';
                        leftDot.textContent = value;
                        link.style.position = 'relative';
                        link.appendChild(leftDot);
                    }

                    // Apply badge for root emprestimo link: show only 'Empréstimos Ativos' (solicitante_count)
                    const rootLink = document.querySelector('a[href$="/emprestimo/"]');
                    if (rootLink) {
                        if (isDebug) logDebug('Root link found');
                        const exRight = rootLink.querySelector('.notification-dot'); if (exRight) exRight.remove();
                        const exLeft = rootLink.querySelector('.emprestimo-count-topleft'); if (exLeft) exLeft.remove();
                        // Right badge: empréstimos que eu solicitei (solicitante_count)
                        if (data.solicitante_count && data.solicitante_count > 0) {
                            setRightBadge(rootLink, data.solicitante_count);
                        }
                        // Left small badge: solicitações para meus itens (responsavel_count)
                        if (data.responsavel_count && data.responsavel_count > 0) {
                            setLeftBadge(rootLink, data.responsavel_count);
                        }
                    } else {
                        if (isDebug) logDebug('Root link NOT found');
                    }

                    // Apply badge for itens_disponiveis (if present) showing combined count
                    const itensDisponiveisLink = document.querySelector('a[href*="/emprestimo/itens_disponiveis.php"]');
                    if (itensDisponiveisLink) {
                        const exRight = itensDisponiveisLink.querySelector('.notification-dot'); if (exRight) exRight.remove();
                        const exLeft = itensDisponiveisLink.querySelector('.emprestimo-count-topleft'); if (exLeft) exLeft.remove();
                        if (data.count && data.count > 0) {
                            setRightBadge(itensDisponiveisLink, data.count);
                            setLeftBadge(itensDisponiveisLink, data.responsavel_count || 0);
                        }
                    }

                    // Apply badge specifically to 'Meus Empréstimos' (items I requested)
                    // Support multiple link variants: absolute, relative and partial hrefs
                    const meusEmprestimosSelectors = [
                        meusEmprestimosSelector,
                        'a[href="meus_emprestimos.php"]',
                        'a[href*="meus_emprestimos.php"]',
                        'a[href$="/meus_emprestimos.php"]'
                    ];
                    meusEmprestimosSelectors.forEach(sel => {
                        const nodes = document.querySelectorAll(sel);
                        nodes.forEach(meusLink => {
                            const ex = meusLink.querySelector('.notification-dot'); if (ex) ex.remove();
                            if (data.solicitante_count && data.solicitante_count > 0) {
                                setRightBadge(meusLink, data.solicitante_count);
                            }
                        });
                    });

                    // Apply badge specifically to 'Meus Itens' (items requested from me)
                    const minhasSolicitacoesSelectors = [
                        minhasSolicitacoesSelector,
                        'a[href="minhas_solicitacoes.php"]',
                        'a[href*="minhas_solicitacoes.php"]',
                        'a[href$="/minhas_solicitacoes.php"]'
                    ];
                    minhasSolicitacoesSelectors.forEach(sel => {
                        const nodes = document.querySelectorAll(sel);
                        nodes.forEach(meusItensLink => {
                            const ex = meusItensLink.querySelector('.notification-dot'); if (ex) ex.remove();
                            if (data.responsavel_count && data.responsavel_count > 0) {
                                setRightBadge(meusItensLink, data.responsavel_count);
                            }
                        });
                    });

                })
                .catch(error => {
                    if (isDebug) logDebug(`Fetch Error: ${error}`);
                    console.error('Erro ao verificar notificações de empréstimos:', error);
                });
        }
        
        // Verifica notificações do almoxarifado imediatamente e depois a cada 30 segundos
        checkAlmoxNotificacoes();
        setInterval(checkAlmoxNotificacoes, 30000); // 30 segundos
        
        // Verifica notificações de empréstimos imediatamente e depois a cada 30 segundos
        checkEmprestimoNotificacoes();
        setInterval(checkEmprestimoNotificacoes, 30000); // 30 segundos
        
        // Função para verificar usuários pendentes (para almoxarifes)
        function checkUsuariosPendentes() {
            const badge = document.querySelector('.usuarios-pendentes-badge');
            if (!badge) {
                console.log('Badge de usuários pendentes não encontrado');
                return;
            }
            
            fetch('/api/count_usuarios_pendentes.php')
                .then(response => response.json())
                .then(data => {
                    // console.log('Resposta da API de usuários pendentes:', data);
                    if (data.success && data.count > 0) {
                        badge.textContent = data.count;
                        badge.style.display = 'flex';
                        badge.style.position = 'absolute';
                        badge.style.top = '0';
                        badge.style.right = '0';
                        badge.style.background = '#e74c3c';
                        badge.style.color = 'white';
                        badge.style.borderRadius = '50%';
                        badge.style.padding = '3px 6px';
                        badge.style.fontSize = '0.6rem';
                        badge.style.fontWeight = 'bold';
                        badge.style.minWidth = '12px';
                        badge.style.height = '12px';
                        badge.style.alignItems = 'center';
                        badge.style.justifyContent = 'center';
                        badge.style.boxShadow = '0 2px 4px rgba(0,0,0,0.2)';
                        badge.style.transform = 'translate(15%, -35%)';
                        // console.log('Badge de usuários pendentes exibido com', data.count, 'usuários');
                    } else {
                        badge.style.display = 'none';
                        // console.log('Nenhum usuário pendente ou erro na API');
                    }
                })
                .catch(error => console.error('Erro ao verificar usuários pendentes:', error));
        }
        
        // Verifica usuários pendentes se for almoxarife
        if (document.querySelector('.usuarios-pendentes-badge')) {
            checkUsuariosPendentes();
            setInterval(checkUsuariosPendentes, 30000);
        }
    });
    </script>
