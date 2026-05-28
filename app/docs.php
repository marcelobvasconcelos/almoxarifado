<?php
require_once 'includes/header.php';
require_once 'vendor/autoload.php';

// Instancia o Parsedown
$parsedown = new Parsedown();
$parsedown->setSafeMode(false); // Permite HTML para ícones, etc.

// Diretório onde os arquivos de documentação .md estão localizados
$docs_dir = __DIR__ . '/docs/';
$doc_files = glob($docs_dir . '*.md');

// Array para armazenar o conteúdo HTML final
$html_content = '';

// Títulos para organizar a documentação
$user_docs_html = '';
$admin_docs_html = '';
$other_docs_html = '';

// Mapeamento de permissões para os títulos
$permission_map = [
    'VISUALIZADOR' => '<h3><i class="fas fa-eye"></i> Manual do Visualizador</h3>',
    'GESTOR' => '<h3><i class="fas fa-user-tie"></i> Manual do Gestor</h3>',
    'ADMINISTRADOR' => '<h3><i class="fas fa-user-shield"></i> Manual do Administrador</h3>'
];

// Estrutura para agrupar os manuais
$manuals = [
    'VISUALIZADOR' => '',
    'GESTOR' => '',
    'ADMINISTRADOR' => '',
    'OUTROS' => ''
];

// Verifica parâmetros opcionais: perfil solicitado ou página/tópico
$requested_perfil = isset($_GET['perfil']) ? strtoupper(trim($_GET['perfil'])) : null;
$requested_page = isset($_GET['page']) ? strtoupper(trim($_GET['page'])) : null;

// Função auxiliar para validar se o usuário tem acesso ao perfil solicitado
function user_can_view_profile($user_perm, $perfil){
    if (!$perfil) return true; // sem filtro
    if ($user_perm == 'Administrador' || $user_perm == 'Dev') return true;
    if ($user_perm == 'Gestor') return in_array($perfil, ['VISUALIZADOR','GESTOR']);
    if ($user_perm == 'Visualizador') return $perfil === 'VISUALIZADOR';
    if ($user_perm == 'Almoxarife') return in_array($perfil, ['VISUALIZADOR','GESTOR']);
    return false;
}

// Valida acesso ao perfil requisitado, caso exista
$user_permission_check = isset($_SESSION['permissao']) ? $_SESSION['permissao'] : '';
if ($requested_perfil && !user_can_view_profile($user_permission_check, $requested_perfil)){
    // Caso o usuário tente acessar um manual não permitido, mostra mensagem e encerra
    $html_content = "<h2>Acesso Negado</h2><p>Você não tem permissão para visualizar este manual.</p>";
    echo $html_content;
    require_once 'includes/footer.php';
    exit;
}

foreach ($doc_files as $file) {
    $manual_content = file_get_contents($file);
    
    // Extrai o título do manual do nome do arquivo para usar como link
    $manual_title = basename($file, '.md');
    $manual_title_formatted = ucwords(str_replace('_', ' ', $manual_title));

    $lines = explode("\n", $manual_content);
    $current_section_allowed = false;
    $is_public_doc = true; // Assume que o documento é público até encontrar um marcador
    $doc_permission = 'OUTROS';

    // Primeira passagem para determinar a qual categoria o documento pertence
    foreach ($lines as $line) {
        if (preg_match('/^# \[(ADMINISTRADOR|GESTOR|VISUALIZADOR)\]/', $line, $matches)) {
            $is_public_doc = false;
            $doc_permission = $matches[1];
            break; // Encontrou a permissão principal do arquivo
        }
    }

    // Se o documento não tem um marcador de permissão principal, verificamos os secundários
    if ($is_public_doc) {
        foreach ($lines as $line) {
            if (preg_match('/^## \[(ADMINISTRADOR|GESTOR|VISUALIZADOR)\]/', $line, $matches)) {
                 $is_public_doc = false;
                 // Seção específica encontrada, mas o documento em si é geral
                 $doc_permission = 'OUTROS'; 
                 break;
            }
        }
    }
    
    // Filtra o conteúdo baseado na permissão do usuário e no perfil requisitado
    $user_permission = isset($_SESSION['permissao']) ? $_SESSION['permissao'] : '';
    $sections_by_profile = ['VISUALIZADOR' => [], 'GESTOR' => [], 'ADMINISTRADOR' => []];
    $current_section = [];
    $current_profile = null;

    foreach ($lines as $line) {
        if (preg_match('/^## \[(ADMINISTRADOR|GESTOR|VISUALIZADOR)\] (.*)$/', $line, $matches)) {
            // Salva seção anterior se existir
            if ($current_profile && !empty($current_section)) {
                $sections_by_profile[$current_profile][] = implode("\n", $current_section);
            }
            
            $required_permission = $matches[1];
            $section_title = $matches[2];
            $current_profile = $required_permission;
            
            // Verifica se usuário pode ver esta seção
            $can_view = false;
            if ($user_permission == 'Administrador' || $user_permission == 'Dev') {
                $can_view = true;
            } elseif ($user_permission == 'Gestor' && in_array($required_permission, ['GESTOR','VISUALIZADOR'])) {
                $can_view = true;
            } elseif ($user_permission == 'Visualizador' && $required_permission == 'VISUALIZADOR') {
                $can_view = true;
            } elseif ($user_permission == 'Almoxarife' && in_array($required_permission, ['GESTOR','VISUALIZADOR'])) {
                $can_view = true;
            }
            
            // Filtro adicional por perfil requisitado
            if ($requested_perfil && $required_permission !== $requested_perfil) {
                $can_view = false;
            }
            
            if ($can_view) {
                $current_section = ["## " . $section_title];
            } else {
                $current_section = [];
                $current_profile = null;
            }
        } elseif (preg_match('/^# \[(ADMINISTRADOR|GESTOR|VISUALIZADOR)\] (.*)$/', $line, $matches)) {
            // Ignora título principal, não adiciona em nenhum perfil
            continue;
        } else {
            // Adiciona linha à seção atual se estiver permitida
            if ($current_profile && !empty($current_section)) {
                $current_section[] = $line;
            }
        }
    }
    
    // Salva última seção
    if ($current_profile && !empty($current_section)) {
        $sections_by_profile[$current_profile][] = implode("\n", $current_section);
    }
    
    // Converte seções em HTML e adiciona aos manuais
    foreach ($sections_by_profile as $profile => $sections) {
        if (!empty($sections)) {
            $profile_markdown = implode("\n\n", $sections);
            if (trim($profile_markdown)) {
                $manuals[$profile] .= $parsedown->text($profile_markdown);
            }
        }
    }
}

// Monta o HTML final, organizando por perfil
$user_permission = $_SESSION['permissao'];

$html_content .= "<h2><i class='fas fa-book-open'></i> Central de Ajuda do Sistema</h2>";
$html_content .= "<p>Bem-vindo à Central de Ajuda. Aqui você encontrará guias e manuais sobre como utilizar o sistema de acordo com o seu perfil.</p>";

// Se foi requisitado um perfil específico, mostra apenas os manuais desse perfil
if ($requested_perfil) {
    if ($requested_perfil === 'VISUALIZADOR' && !empty($manuals['VISUALIZADOR'])) {
        $html_content .= $permission_map['VISUALIZADOR'];
        $html_content .= $manuals['VISUALIZADOR'];
    } elseif ($requested_perfil === 'GESTOR' && !empty($manuals['GESTOR'])) {
        $html_content .= $permission_map['GESTOR'];
        $html_content .= $manuals['GESTOR'];
    } elseif ($requested_perfil === 'ADMINISTRADOR' && !empty($manuals['ADMINISTRADOR'])) {
        $html_content .= $permission_map['ADMINISTRADOR'];
        $html_content .= $manuals['ADMINISTRADOR'];
    }
    // NÃO mostra OUTROS quando perfil específico for requisitado
} else {
    // Comportamento padrão: mostra APENAS manuais do próprio perfil
    if ($user_permission == 'Visualizador') {
        if(!empty($manuals['VISUALIZADOR'])){
            $html_content .= $permission_map['VISUALIZADOR'];
            $html_content .= $manuals['VISUALIZADOR'];
        }
    } elseif ($user_permission == 'Gestor' || $user_permission == 'Almoxarife') {
        if(!empty($manuals['GESTOR'])){
            $html_content .= $permission_map['GESTOR'];
            $html_content .= $manuals['GESTOR'];
        }
    } elseif ($user_permission == 'Administrador' || $user_permission == 'Dev') {
        // Admin vê tudo
        if(!empty($manuals['VISUALIZADOR'])){
            $html_content .= $permission_map['VISUALIZADOR'];
            $html_content .= $manuals['VISUALIZADOR'];
        }
        if(!empty($manuals['GESTOR'])){
            $html_content .= $permission_map['GESTOR'];
            $html_content .= $manuals['GESTOR'];
        }
        if(!empty($manuals['ADMINISTRADOR'])){
            $html_content .= $permission_map['ADMINISTRADOR'];
            $html_content .= $manuals['ADMINISTRADOR'];
        }
        if (!empty($manuals['OUTROS'])) {
            $html_content .= '<h3><i class="fas fa-cogs"></i> Manuais Gerais e Técnicos</h3>';
            $html_content .= $manuals['OUTROS'];
        }
    }
}


// Decodifica entidades HTML para renderizar ícones
$html_content = html_entity_decode($html_content);

?>

<main>
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-12">
                <div id="markdown-content" class="documentacao-container">
                    <?php echo $html_content; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
require_once 'includes/footer.php';
?>
