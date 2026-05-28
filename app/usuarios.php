<?php
// Inicia a sessão se ainda não foi iniciada.
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/db.php';

// Verifica a permissão do usuário
if(!isset($_SESSION["permissao"]) || ($_SESSION["permissao"] != 'Administrador' && $_SESSION["permissao"] != 'Dev' && $_SESSION["permissao"] != 'Almoxarife')){
    header("location: login.php");
    exit;
}

// Adiciona filtro para não exibir usuários 'Dev' para não-Devs
$is_dev_user = ($_SESSION['permissao'] === 'Dev');
$is_temp_dev = (isset($_SESSION['is_dev']) && $_SESSION['is_dev'] === true);

$filtro_dev = '';
if (!$is_dev_user && !$is_temp_dev) {
    $filtro_dev = " AND p.nome != 'Dev'";
}

// Lógica para aprovar/rejeitar/marcar como pendente usuários (ANTES de qualquer saída HTML)
if(isset($_GET['acao']) && isset($_GET['id'])){
    $acao = $_GET['acao'];
    $usuario_id = $_GET['id'];
    $novo_status = null;

    if($acao == 'aprovar'){
        $novo_status = 'aprovado';
    } elseif($acao == 'rejeitar'){
        $novo_status = 'rejeitado';
    } elseif($acao == 'pendente'){
        $novo_status = 'pendente';
    } elseif($acao == 'restaurar'){
        $novo_status = 'pendente'; // Restaura como pendente para que possa ser editado/aprovado
    }

    if(isset($novo_status)){
        $update_sql = "UPDATE usuarios SET status = ? WHERE id = ?";
        if($stmt = mysqli_prepare($link, $update_sql)){
            mysqli_stmt_bind_param($stmt, "si", $novo_status, $usuario_id);
            
            if(mysqli_stmt_execute($stmt)){
                // Registrar log
                $log_sql = "INSERT INTO usuarios_logs (usuario_id, acao, campo_alterado, valor_novo, executado_por) VALUES (?, ?, 'status', ?, ?)";
                if($stmt_log = mysqli_prepare($link, $log_sql)){
                    mysqli_stmt_bind_param($stmt_log, "issi", $usuario_id, $acao, $novo_status, $_SESSION['id']);
                    mysqli_stmt_execute($stmt_log);
                    mysqli_stmt_close($stmt_log);
                }
                
                // Enviar email se foi aprovado
                if ($acao == 'aprovar') {
                    // Buscar email e nome do usuário
                    $sql_user_email = "SELECT nome, email FROM usuarios WHERE id = ?";
                    if($stmt_email = mysqli_prepare($link, $sql_user_email)){
                        mysqli_stmt_bind_param($stmt_email, "i", $usuario_id);
                        mysqli_stmt_execute($stmt_email);
                        $result_email = mysqli_stmt_get_result($stmt_email);
                        if($user_email_data = mysqli_fetch_assoc($result_email)){
                            require_once 'includes/email_helper.php';
                            EmailHelper::emailCadastroAprovado($user_email_data['email'], $user_email_data['nome']);
                        }
                        mysqli_stmt_close($stmt_email);
                    }
                }

                header("location: usuarios.php");
                exit();
            } else {
                $erro_status = "Erro ao atualizar o status do usuário.";
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Processar ação de gerar senha temporária
if(isset($_POST['gerar_senha_temporaria']) && isset($_POST['usuario_id'])){
    $usuario_id = $_POST['usuario_id'];
    
    // Gerar uma nova senha temporária
    $senha_temporaria = substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 8);
    $senha_hash = password_hash($senha_temporaria, PASSWORD_DEFAULT);
    
    // Buscar dados do usuário para envio de email
    $sql_user = "SELECT nome, email FROM usuarios WHERE id = ?";
    $stmt_user = mysqli_prepare($link, $sql_user);
    mysqli_stmt_bind_param($stmt_user, "i", $usuario_id);
    mysqli_stmt_execute($stmt_user);
    $result_user = mysqli_stmt_get_result($stmt_user);
    $user_data = mysqli_fetch_assoc($result_user);
    mysqli_stmt_close($stmt_user);

    // Atualizar a senha do usuário e marcar como senha temporária
    $sql_update = "UPDATE usuarios SET senha = ?, senha_temporaria = 1 WHERE id = ?";
    if($stmt_update = mysqli_prepare($link, $sql_update)){
        mysqli_stmt_bind_param($stmt_update, "si", $senha_hash, $usuario_id);
        if(mysqli_stmt_execute($stmt_update)){
            // Armazenar a senha em sessão para exibir (múltiplas senhas)
            if(!isset($_SESSION['senhas_temp_geradas'])){
                $_SESSION['senhas_temp_geradas'] = [];
            }
            $_SESSION['senhas_temp_geradas'][$usuario_id] = $senha_temporaria;
            
            // Enviar email
            if ($user_data) {
                require_once 'includes/email_helper.php';
                EmailHelper::emailSenhaTemporariaAdmin($user_data['email'], $user_data['nome'], $senha_temporaria);
            }

            header("location: usuarios.php?senha_gerada=1");
            exit;
        } else {
            $mensagem = "Erro ao gerar senha temporária.";
        }
        mysqli_stmt_close($stmt_update);
    }
}

// Incluir header após toda lógica de redirecionamento
require_once 'includes/header.php';

// Verificar se é almoxarife
$is_almoxarife = ($_SESSION['permissao'] == 'Almoxarife');

// Consultas para os diferentes status de usuários
// Consultas para os diferentes status de usuários
// Filtra excluídos para todos, exceto se for uma consulta específica de excluídos (que faremos abaixo)
$filtro_excluidos = " AND u.status != 'excluido'";

$sql_pendentes = "SELECT u.id, u.nome, u.email, u.siape, p.nome as perfil_nome FROM usuarios u JOIN perfis p ON u.permissao_id = p.id WHERE u.status = 'pendente' AND u.nome != 'Lixeira'{$filtro_dev}{$filtro_excluidos} ORDER BY u.nome ASC";
$result_pendentes = mysqli_query($link, $sql_pendentes);
$count_pendentes = mysqli_num_rows($result_pendentes);

if($is_almoxarife){
    // Almoxarife vê apenas pendentes
    $result_rejeitados = false;
    $result_aprovados = false;
    $result_excluidos = false;
    $stats = [];
} else {
    $sql_rejeitados = "SELECT u.id, u.nome, u.email, u.siape, p.nome as perfil_nome FROM usuarios u JOIN perfis p ON u.permissao_id = p.id WHERE u.status = 'rejeitado' AND u.nome != 'Lixeira'{$filtro_dev}{$filtro_excluidos} ORDER BY u.nome ASC";
    $result_rejeitados = mysqli_query($link, $sql_rejeitados);

    $sql_aprovados = "SELECT u.id, u.nome, u.email, u.siape, p.nome as perfil_nome FROM usuarios u JOIN perfis p ON u.permissao_id = p.id WHERE u.status = 'aprovado' AND u.nome != 'Lixeira'{$filtro_dev}{$filtro_excluidos} ORDER BY u.nome ASC";
    $result_aprovados = mysqli_query($link, $sql_aprovados);

    // Consulta para usuários excluídos (apenas para Dev)
    $result_excluidos = false;
    if($is_dev_user || $is_temp_dev){
        $sql_excluidos = "SELECT u.id, u.nome, u.email, u.siape, p.nome as perfil_nome FROM usuarios u JOIN perfis p ON u.permissao_id = p.id WHERE u.status = 'excluido' AND u.nome != 'Lixeira'{$filtro_dev} ORDER BY u.nome ASC";
        $result_excluidos = mysqli_query($link, $sql_excluidos);
    }

    // Contar usuários por perfil (apenas aprovados e não excluídos)
    $sql_stats = "SELECT p.nome as perfil, COUNT(*) as total FROM usuarios u JOIN perfis p ON u.permissao_id = p.id WHERE u.status = 'aprovado' AND u.nome != 'Lixeira'{$filtro_dev}{$filtro_excluidos} GROUP BY p.nome";
    $result_stats = mysqli_query($link, $sql_stats);
    $stats = ['Administrador' => 0, 'Gestor' => 0, 'Visualizador' => 0, 'Almoxarife' => 0];
    while($row = mysqli_fetch_assoc($result_stats)) {
        $stats[$row['perfil']] = $row['total'];
    }
}
?>

<h2><?php echo $is_almoxarife ? 'Usuários Pendentes de Aprovação' : 'Gerenciar Usuários'; ?></h2>

<?php if(isset($erro_status)): ?>
    <div class="alert alert-danger"><?php echo $erro_status; ?></div>
<?php endif; ?>

<?php if(isset($_GET['erro'])): ?>
    <?php 
    $erro_msg = "";
    switch($_GET['erro']) {
        case 'auto_exclusao':
            $erro_msg = "Você não pode excluir seu próprio usuário.";
            break;
        case 'exclusao_falhou':
            $erro_msg = "Erro ao excluir usuário. Tente novamente.";
            break;
        case 'preparacao_falhou':
            $erro_msg = "Erro interno. Tente novamente mais tarde.";
            break;
        case 'possui_itens':
            $erro_msg = "Não é possível excluir este usuário pois ele possui itens sob sua responsabilidade. Transfira todos os itens para outra pessoa antes de excluir.";
            break;
    }
    ?>
    <?php if($erro_msg): ?>
        <div class="alert alert-danger"><?php echo $erro_msg; ?></div>
    <?php endif; ?>
<?php endif; ?>

<?php if(isset($_GET['motivo'])): ?>
    <div class="alert alert-info">
        <strong>Usuário redirecionado para rejeição:</strong><br>
        Este usuário não pode ser excluído pois possui <?php echo htmlspecialchars($_GET['motivo']); ?>. 
        O sistema automaticamente sugeriu rejeitar o usuário em vez de excluí-lo para preservar o histórico.
    </div>
<?php endif; ?>

<!-- Barra de ferramentas com botão de adicionar e pesquisa -->
<?php if(!$is_almoxarife): ?>
<div style="display: flex; align-items: center; gap: 10px; margin-bottom: 20px;">
    <a href="usuario_add.php" class="btn-custom" title="Adicionar Novo Usuário" style="padding: 10px 15px;">
        <i class="fas fa-user-plus"></i>
    </a>
    
    <!-- Campo de pesquisa -->
    <div style="flex: 1; max-width: 400px;">
        <input type="text" id="pesquisa-usuario" placeholder="Pesquisar usuários (digite pelo menos 3 letras)" style="padding: 10px; width: 100%; border: 1px solid #ddd; border-radius: 5px;">
    </div>
    
    <button id="limpar-pesquisa" class="btn-custom" title="Limpar pesquisa" style="padding: 10px 15px;">
        <i class="fas fa-times"></i>
    </button>
    
    <!-- Estatísticas de usuários (clicáveis para filtrar) -->
    <div style="display: flex; gap: 10px; padding: 5px 10px; background: #f8f9fa; border-radius: 5px; border: 1px solid #ddd;">
        <div class="stat-filter" data-perfil="todos" style="text-align: center; padding-right: 10px; border-right: 2px solid #ddd; cursor: pointer; transition: all 0.3s;" title="Mostrar todos os usuários">
            <div style="font-size: 20px; font-weight: bold; color: #2c3e50;"><?php echo array_sum($stats); ?></div>
            <div style="font-size: 11px; color: #666;">Total</div>
        </div>
        <div class="stat-filter" data-perfil="Administrador" style="text-align: center; cursor: pointer; transition: all 0.3s;" title="Filtrar por Administrador">
            <div style="font-size: 18px; font-weight: bold; color: #ff6b6b;"><?php echo $stats['Administrador']; ?></div>
            <div style="font-size: 11px; color: #666;">Admin</div>
        </div>
        <div class="stat-filter" data-perfil="Gestor" style="text-align: center; cursor: pointer; transition: all 0.3s;" title="Filtrar por Gestor">
            <div style="font-size: 18px; font-weight: bold; color: #4ecdc4;"><?php echo $stats['Gestor']; ?></div>
            <div style="font-size: 11px; color: #666;">Gestor</div>
        </div>
        <div class="stat-filter" data-perfil="Visualizador" style="text-align: center; cursor: pointer; transition: all 0.3s;" title="Filtrar por Visualizador">
            <div style="font-size: 18px; font-weight: bold; color: #45b7d1;"><?php echo $stats['Visualizador']; ?></div>
            <div style="font-size: 11px; color: #666;">Visual.</div>
        </div>
        <div class="stat-filter" data-perfil="Almoxarife" style="text-align: center; cursor: pointer; transition: all 0.3s;" title="Filtrar por Almoxarife">
            <div style="font-size: 18px; font-weight: bold; color: #95a5a6;"><?php echo $stats['Almoxarife']; ?></div>
            <div style="font-size: 11px; color: #666;">Almox.</div>
        </div>
    </div>
    
    <button id="toggle-view" class="btn-custom" title="Alternar visualização" style="padding: 10px 15px;">
        <i class="fas fa-th-list"></i>
    </button>
    
    <?php if($is_dev_user || $is_temp_dev): ?>
    <a href="#usuarios-excluidos" class="btn-custom" title="Ver Usuários Excluídos" style="padding: 10px 15px; background-color: #343a40; color: white;">
        <i class="fas fa-user-slash"></i>
    </a>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Container para resultados da pesquisa -->
<div id="resultados-pesquisa" style="display: none; margin: 20px 0;">
    <h3>Resultados da Pesquisa</h3>
    <div id="lista-resultados" class="user-list"></div>
</div>

<style>
.stat-filter:hover {
    background: #e9ecef;
    border-radius: 5px;
    transform: scale(1.05);
}
.stat-filter.active {
    background: #007bff;
    border-radius: 5px;
    padding: 5px;
}
.stat-filter.active div {
    color: white !important;
}
.alert-success {
    background-color: #d4edda;
    border-color: #c3e6cb;
    color: #155724;
    padding: 15px;
    margin-bottom: 20px;
    border: 1px solid transparent;
    border-radius: .25rem;
}
.alert-success strong {
    font-size: 1.2em;
}
.alert-success span {
    display: block;
    margin: 10px 0;
    font-size: 1.5em;
    font-weight: bold;
    color: #d9534f;
    font-family: 'Courier New', monospace;
    background-color: #f8f9fa;
    padding: 10px;
    border-radius: 4px;
    border: 1px dashed #ccc;
}
.btn-sm {
    padding: 5px 10px;
    font-size: 12px;
    line-height: 1.5;
    border-radius: 3px;
}
.btn-aprovar, .btn-rejeitar, .btn-editar, .btn-excluir, .btn-pendente, .btn-warning {
    margin: 2px;
}
.user-section {
    margin-top: 30px;
    padding: 15px;
    border: 1px solid #ddd;
    border-radius: 5px;
    background-color: #f9f9f9;
}
.user-section h3 {
    margin-top: 0;
    border-bottom: 1px solid #eee;
    padding-bottom: 10px;
}
.user-list {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px;
}
.user-card {
    background: white;
    border: 1px solid #ddd;
    border-radius: 5px;
    padding: 10px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}
.user-list.list-view {
    display: block;
}
.user-list.list-view .user-card {
    display: flex;
    justify-content: space-between;
    align-items: center;
    width: 100%;
    margin-bottom: 10px;
    padding: 15px;
}
.user-list.list-view .user-card > div:first-child {
    flex: 1;
    display: flex;
    gap: 20px;
    align-items: center;
}
.user-list.list-view .user-card > div:last-child {
    display: flex;
    gap: 5px;
    align-items: center;
}
@media (max-width: 1400px) {
    .user-list {
        grid-template-columns: repeat(3, 1fr);
    }
}
@media (max-width: 1024px) {
    .user-list {
        grid-template-columns: repeat(2, 1fr);
    }
}
@media (max-width: 768px) {
    .user-list {
        grid-template-columns: 1fr;
    }
}
</style>

<?php if(isset($_GET['status']) && $_GET['status'] == 'usuario_rejeitado'): ?>
    <div class="alert alert-success">
        <strong>Usuário rejeitado com sucesso!</strong><br>
        <small>O usuário foi movido para a seção de usuários rejeitados.</small>
    </div>
<?php endif; ?>

<?php if(isset($_GET['status']) && $_GET['status'] == 'usuario_excluido'): ?>
    <div class="alert alert-success">
        <strong>Usuário excluído com sucesso!</strong><br>
        <small>O usuário foi excluído permanentemente do sistema.</small>
    </div>
<?php endif; ?>

<?php if ($count_pendentes > 0): ?>
    <!-- PENDENTES DE ACEITAÇÃO (no topo quando há pendências) -->
    <div class="user-section">
        <h3>PENDENTES DE ACEITAÇÃO</h3>
        <div class="user-list">
            <?php mysqli_data_seek($result_pendentes, 0); // Reseta o ponteiro do resultado ?>
            <?php if ($result_pendentes && mysqli_num_rows($result_pendentes) > 0): ?>
                <?php while($row = mysqli_fetch_assoc($result_pendentes)): ?>
                    <?php
                    $cor_perfil = '#95a5a6'; // Cor padrão
                    switch($row['perfil_nome']) {
                        case 'Administrador': $cor_perfil = '#ff6b6b'; break;
                        case 'Gestor': $cor_perfil = '#4ecdc4'; break;
                        case 'Visualizador': $cor_perfil = '#45b7d1'; break;
                    }
                    ?>
                    <div class="user-card">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                            <div>
                                <strong>
                                    <?php echo htmlspecialchars($row['nome']); ?>
                                    <?php if($row['siape'] == '2026'): ?>
                                        <i class="fas fa-exclamation-triangle text-warning" title="É necessário atualizar o número SIAPE" data-bs-toggle="tooltip"></i>
                                    <?php endif; ?>
                                </strong><br>
                                <small>ID: <?php echo $row['id']; ?></small><br>
                                <small><?php echo htmlspecialchars($row['email']); ?></small><br>
                                <a href="usuario_itens.php?id=<?php echo $row['id']; ?>" style="color: #3498db; text-decoration: none; font-size: 0.9em;">
                                    <i class="fas fa-box"></i> Itens do usuário
                                </a>
                            </div>
                        </div>
                        <div style="margin-top: 10px;">
                            <span class="badge" style="background-color: <?php echo $cor_perfil; ?>;"><?php echo htmlspecialchars($row['perfil_nome']); ?></span>
                            <span class="badge" style="background-color: #ffc107; color: white;">Pendente</span>
                        </div>
                        <div style="margin-top: 10px;">
                            <a href="usuarios.php?acao=aprovar&id=<?php echo $row['id']; ?>" class="btn btn-aprovar btn-sm" title="Aprovar" onclick="showGlobalLoading('Aprovando usuário e enviando email...');">
                                <i class="fas fa-check"></i> Aprovar
                            </a>
                            <a href="usuarios.php?acao=rejeitar&id=<?php echo $row['id']; ?>" class="btn btn-rejeitar btn-sm" title="Rejeitar">
                                <i class="fas fa-times"></i> Rejeitar
                            </a>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p>Nenhum usuário pendente encontrado.</p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- USUÁRIOS APROVADOS -->
<?php if(!$is_almoxarife): ?>
<div class="user-section">
    <h3>USUÁRIOS APROVADOS</h3>
    <div class="user-list">
        <?php if ($result_aprovados && mysqli_num_rows($result_aprovados) > 0): ?>
            <?php while($row = mysqli_fetch_assoc($result_aprovados)): ?>
                <?php
                // Consulta para verificar solicitações pendentes
                $sql_solicitacoes = "SELECT COUNT(*) as solicitacoes_pendentes FROM solicitacoes_senha WHERE usuario_id = ? AND status = 'pendente'";
                $stmt_solicitacoes = mysqli_prepare($link, $sql_solicitacoes);
                mysqli_stmt_bind_param($stmt_solicitacoes, "i", $row['id']);
                mysqli_stmt_execute($stmt_solicitacoes);
                $result_solicitacoes = mysqli_stmt_get_result($stmt_solicitacoes);
                $solicitacoes = mysqli_fetch_assoc($result_solicitacoes);
                $solicitacoes_pendentes = $solicitacoes['solicitacoes_pendentes'];
                mysqli_stmt_close($stmt_solicitacoes);
                
                // Verificar se há senha temporária ativa
                $tem_senha_temporaria = false;
                $senha_temporaria_texto = '';
                if(isset($_SESSION['senhas_temp_geradas'][$row['id']])){
                    $sql_check_temp = "SELECT senha_temporaria FROM usuarios WHERE id = ? AND senha_temporaria = 1";
                    if($stmt_check_temp = mysqli_prepare($link, $sql_check_temp)){
                        mysqli_stmt_bind_param($stmt_check_temp, "i", $row['id']);
                        mysqli_stmt_execute($stmt_check_temp);
                        $result_temp = mysqli_stmt_get_result($stmt_check_temp);
                        if(mysqli_num_rows($result_temp) > 0){
                            $tem_senha_temporaria = true;
                            $senha_temporaria_texto = $_SESSION['senhas_temp_geradas'][$row['id']];
                        } else {
                            unset($_SESSION['senhas_temp_geradas'][$row['id']]);
                        }
                        mysqli_stmt_close($stmt_check_temp);
                    }
                }
                
                $cor_perfil = '#95a5a6'; // Cor padrão
                switch($row['perfil_nome']) {
                    case 'Administrador': $cor_perfil = '#ff6b6b'; break;
                    case 'Gestor': $cor_perfil = '#4ecdc4'; break;
                    case 'Visualizador': $cor_perfil = '#45b7d1'; break;
                }
                ?>
                <div class="user-card" <?php echo ($solicitacoes_pendentes > 0) ? 'style="border: 2px solid #f39c12; box-shadow: 0 0 10px rgba(243, 156, 18, 0.5);"' : ''; ?>>
                    <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <strong>
                                <?php echo htmlspecialchars($row['nome']); ?>
                                <?php if($row['siape'] == '2026'): ?>
                                    <i class="fas fa-exclamation-triangle text-warning" title="É necessário atualizar o número SIAPE" data-bs-toggle="tooltip"></i>
                                <?php endif; ?>
                            </strong><br>
                            <small>ID: <?php echo $row['id']; ?></small><br>
                            <small><?php echo htmlspecialchars($row['email']); ?></small><br>
                            <a href="usuario_itens.php?id=<?php echo $row['id']; ?>" style="color: #3498db; text-decoration: none; font-size: 0.9em;">
                                <i class="fas fa-box"></i> Itens do usuário
                            </a>
                        </div>
                    </div>
                    <div style="margin-top: 10px;">
                        <span class="badge" style="background-color: <?php echo $cor_perfil; ?>;"><?php echo htmlspecialchars($row['perfil_nome']); ?></span>
                        <span class="badge" style="background-color: #28a745; color: white;">Aprovado</span>
                        <?php if($solicitacoes_pendentes > 0): ?>
                            <br><span class="badge badge-warning" style="margin-top: 5px; display: inline-block;"><?php echo $solicitacoes_pendentes; ?> solicitação(ões)</span>
                        <?php endif; ?>
                        <?php if($tem_senha_temporaria): ?>
                            <br><div style="margin-top: 8px; padding: 8px; background: #e8f5e8; border-radius: 4px; border: 1px solid #28a745;">
                                <small><strong><?php echo htmlspecialchars($row['email']); ?>:</strong></small><br>
                                <small><strong>Senha temporária:</strong> 
                                    <span style="font-family: 'Courier New', monospace; color: #d9534f; font-weight: bold;"><?php echo htmlspecialchars($senha_temporaria_texto); ?></span>
                                    <button type="button" class="btn-copiar-temp" data-senha="<?php echo htmlspecialchars($senha_temporaria_texto); ?>" style="margin-left: 5px; background: #28a745; color: white; border: none; padding: 2px 6px; border-radius: 3px; cursor: pointer; font-size: 11px;" title="Copiar senha">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </small>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div style="margin-top: 10px;">
                        <?php if($_SESSION['permissao'] == 'Dev'): ?>
                        <a href="usuario_logs.php?id=<?php echo $row['id']; ?>" class="btn btn-sm" style="background: #6f42c1; color: white;" title="Ver Logs">
                            <i class="fas fa-history"></i>
                        </a>
                        <?php endif; ?>
                        <a href="usuario_edit.php?id=<?php echo $row['id']; ?>" class="btn btn-editar btn-sm" title="Editar">
                            <i class="fas fa-edit"></i>
                        </a>
                        <?php 
                        // Verificar se o usuário tem movimentações
                        $sql_check_mov = "SELECT COUNT(*) as total FROM movimentacoes WHERE usuario_id = ?";
                        $stmt_check_mov = mysqli_prepare($link, $sql_check_mov);
                        mysqli_stmt_bind_param($stmt_check_mov, "i", $row['id']);
                        mysqli_stmt_execute($stmt_check_mov);
                        $result_check_mov = mysqli_stmt_get_result($stmt_check_mov);
                        $movimentacoes = mysqli_fetch_assoc($result_check_mov);
                        $tem_movimentacoes = $movimentacoes['total'] > 0;
                        mysqli_stmt_close($stmt_check_mov);
                        
                        if (!$tem_movimentacoes): ?>
                            <a href="usuario_delete.php?id=<?php echo $row['id']; ?>" class="btn btn-excluir btn-sm" title="Excluir" onclick="return confirm('Tem certeza que deseja excluir este usuário?');">
                                <i class="fas fa-trash"></i>
                            </a>
                        <?php else: ?>
                            <a href="usuarios.php?acao=rejeitar&id=<?php echo $row['id']; ?>" class="btn btn-rejeitar btn-sm" title="Rejeitar" onclick="return confirm('Tem certeza que deseja rejeitar este usuário? Ele será movido para a seção de usuários rejeitados.');">
                                <i class="fas fa-user-times"></i>
                            </a>
                        <?php endif; ?>
                        <a href="usuarios.php?acao=pendente&id=<?php echo $row['id']; ?>" class="btn btn-pendente btn-sm" title="Marcar como Pendente">
                            <i class="fas fa-clock"></i>
                        </a>
                        
                        <!-- Botão para gerar senha temporária -->
                        <form method="post" style="display: inline;" onsubmit="if(confirm('Tem certeza que deseja gerar uma senha temporária para este usuário?')) { showGlobalLoading('Gerando senha e enviando email...'); return true; } else { return false; }">
                            <input type="hidden" name="usuario_id" value="<?php echo $row['id']; ?>">
                            <button type="submit" name="gerar_senha_temporaria" class="btn btn-warning btn-sm" title="Gerar Senha Temporária">
                                <i class="fas fa-key"></i>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p>Nenhum usuário aprovado encontrado.</p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($count_pendentes == 0 && !$is_almoxarife): ?>
    <!-- PENDENTES DE ACEITAÇÃO (posição original se não houver pendências) -->
    <div class="user-section">
        <h3>PENDENTES DE ACEITAÇÃO</h3>
        <div class="user-list">
             <p>Nenhum usuário pendente encontrado.</p>
        </div>
    </div>
<?php endif; ?>

<!-- REJEITADOS -->
<?php if(!$is_almoxarife): ?>
<div class="user-section">
    <h3>REJEITADOS</h3>
    <div class="user-list">
        <?php if ($result_rejeitados && mysqli_num_rows($result_rejeitados) > 0): ?>
            <?php while($row = mysqli_fetch_assoc($result_rejeitados)): ?>
                <?php
                $cor_perfil = '#95a5a6'; // Cor padrão
                switch($row['perfil_nome']) {
                    case 'Administrador': $cor_perfil = '#ff6b6b'; break;
                    case 'Gestor': $cor_perfil = '#4ecdc4'; break;
                    case 'Visualizador': $cor_perfil = '#45b7d1'; break;
                }
                ?>
                <div class="user-card">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <strong>
                                <?php echo htmlspecialchars($row['nome']); ?>
                                <?php if($row['siape'] == '2026'): ?>
                                    <i class="fas fa-exclamation-triangle text-warning" title="É necessário atualizar o número SIAPE" data-bs-toggle="tooltip"></i>
                                <?php endif; ?>
                            </strong><br>
                            <small>ID: <?php echo $row['id']; ?></small><br>
                            <small><?php echo htmlspecialchars($row['email']); ?></small><br>
                             <a href="usuario_itens.php?id=<?php echo $row['id']; ?>" style="color: #3498db; text-decoration: none; font-size: 0.9em;">
                                <i class="fas fa-box"></i> Itens do usuário
                            </a>
                        </div>
                    </div>
                    <div style="margin-top: 10px;">
                        <span class="badge" style="background-color: <?php echo $cor_perfil; ?>;"><?php echo htmlspecialchars($row['perfil_nome']); ?></span>
                        <span class="badge" style="background-color: #dc3545; color: white;">Rejeitado</span>
                    </div>
                    <div style="margin-top: 10px;">
                        <a href="usuarios.php?acao=aprovar&id=<?php echo $row['id']; ?>" class="btn btn-aprovar btn-sm" title="Aprovar" onclick="showGlobalLoading('Aprovando usuário e enviando email...');">
                            <i class="fas fa-check"></i> Aprovar
                        </a>
                        <a href="usuarios.php?acao=pendente&id=<?php echo $row['id']; ?>" class="btn btn-pendente btn-sm" title="Marcar como Pendente">
                            <i class="fas fa-clock"></i> Pendente
                        </a>
                        <a href="usuario_delete.php?id=<?php echo $row['id']; ?>" class="btn btn-excluir btn-sm" title="Excluir" onclick="return confirm('Tem certeza que deseja excluir este usuário? Os itens no nome desse usuário aparecerão como \'usuário excluído\'.');">
                            <i class="fas fa-trash"></i> Excluir
                        </a>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p>Nenhum usuário rejeitado encontrado.</p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- USUÁRIOS EXCLUÍDOS (Apenas Dev) -->
<?php if(!$is_almoxarife && ($is_dev_user || $is_temp_dev)): ?>
<div id="usuarios-excluidos" class="user-section" style="border-color: #343a40;">
    <h3 style="color: #343a40;">USUÁRIOS EXCLUÍDOS (Visível apenas para Dev)</h3>
    <div class="user-list">
        <?php if ($result_excluidos && mysqli_num_rows($result_excluidos) > 0): ?>
            <?php while($row = mysqli_fetch_assoc($result_excluidos)): ?>
                <?php
                $cor_perfil = '#95a5a6'; // Cor padrão
                switch($row['perfil_nome']) {
                    case 'Administrador': $cor_perfil = '#ff6b6b'; break;
                    case 'Gestor': $cor_perfil = '#4ecdc4'; break;
                    case 'Visualizador': $cor_perfil = '#45b7d1'; break;
                }
                ?>
                <div class="user-card" style="background-color: #f8f9fa; opacity: 0.8;">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <strong>
                                <?php echo htmlspecialchars($row['nome']); ?>
                                <?php if($row['siape'] == '2026'): ?>
                                    <i class="fas fa-exclamation-triangle text-warning" title="É necessário atualizar o número SIAPE" data-bs-toggle="tooltip"></i>
                                <?php endif; ?>
                            </strong><br>
                            <small>ID: <?php echo $row['id']; ?></small><br>
                            <small><?php echo htmlspecialchars($row['email']); ?></small><br>
                            <a href="usuario_itens.php?id=<?php echo $row['id']; ?>" style="color: #3498db; text-decoration: none; font-size: 0.9em;">
                                <i class="fas fa-box"></i> Itens do usuário
                            </a>
                        </div>
                    </div>
                    <div style="margin-top: 10px;">
                        <span class="badge" style="background-color: <?php echo $cor_perfil; ?>;"><?php echo htmlspecialchars($row['perfil_nome']); ?></span>
                        <span class="badge" style="background-color: #343a40; color: white;">Excluído</span>
                    </div>
                    <div style="margin-top: 10px;">
                        <a href="usuario_logs.php?id=<?php echo $row['id']; ?>" class="btn btn-sm" style="background: #6f42c1; color: white;" title="Ver Logs">
                            <i class="fas fa-history"></i> Logs
                        </a>
                        <a href="usuarios.php?acao=restaurar&id=<?php echo $row['id']; ?>" class="btn btn-sm" style="background: #28a745; color: white;" title="Restaurar Usuário" onclick="return confirm('Tem certeza que deseja restaurar este usuário? Ele voltará como Pendente.');">
                            <i class="fas fa-trash-restore"></i> Restaurar
                        </a>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p>Nenhum usuário excluído encontrado.</p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<script>
// Função para formatar o status do usuário
function formatarStatus(status) {
    const statusMap = {
        'pendente': 'Pendente',
        'aprovado': 'Aprovado',
        'rejeitado': 'Rejeitado'
    };
    return statusMap[status] || status;
}

// Função para obter a cor do perfil
function getCorPerfil(perfil) {
    switch(perfil) {
        case 'Administrador': return '#ff6b6b';
        case 'Gestor': return '#4ecdc4';
        case 'Visualizador': return '#45b7d1';
        default: return '#95a5a6';
    }
}

// Função para criar um card de usuário para os resultados da busca
function criarCardUsuario(usuario) {
    const card = document.createElement('div');
    card.className = 'user-card';
    
    const temSolicitacoes = parseInt(usuario.solicitacoes_pendentes) > 0;
    
    if (temSolicitacoes) {
        card.style.border = '2px solid #f39c12';
        card.style.boxShadow = '0 0 10px rgba(243, 156, 18, 0.5)';
    }
    
    const corPerfil = getCorPerfil(usuario.perfil_nome);
    
    // Simplificando a criação do HTML interno com template literals
    card.innerHTML = `
        <div style="display: flex; justify-content: space-between; align-items: flex-start;">
            <div>
                <strong>
                    ${usuario.nome}
                    ${usuario.siape === '2026' ? '<i class="fas fa-exclamation-triangle text-warning" title="É necessário atualizar o número SIAPE" data-bs-toggle="tooltip"></i>' : ''}
                </strong><br>
                <small>ID: ${usuario.id}</small><br>
                <small>${usuario.email}</small><br>
                <a href="usuario_itens.php?id=${usuario.id}" style="color: #3498db; text-decoration: none; font-size: 0.9em;">
                    <i class="fas fa-box"></i> Itens do usuário
                </a>
            </div>
        </div>
        <div style="margin-top: 10px;">
            <span class="badge" style="background-color: ${corPerfil};">${usuario.perfil_nome}</span>
            <span class="badge" style="background-color: ${usuario.status === 'aprovado' ? '#28a745' : usuario.status === 'pendente' ? '#ffc107' : '#dc3545'}; color: white;">
                ${formatarStatus(usuario.status)}
            </span>
            ${temSolicitacoes ? `<br><span class="badge badge-warning" style="margin-top: 5px; display: inline-block;">${usuario.solicitacoes_pendentes} solicitação(ões)</span>` : ''}
        </div>
        <div style="margin-top: 10px;">
            ${ getActionButtons(usuario) }
        </div>
    `;
    
    return card;
}

// Função auxiliar para gerar botões de ação
function getActionButtons(usuario) {
    if (usuario.status === 'pendente') {
        return `
            <a href="usuarios.php?acao=aprovar&id=${usuario.id}" class="btn btn-aprovar btn-sm" title="Aprovar" onclick="showGlobalLoading('Aprovando usuário e enviando email...');"><i class="fas fa-check"></i></a>
            <a href="usuarios.php?acao=rejeitar&id=${usuario.id}" class="btn btn-rejeitar btn-sm" title="Rejeitar"><i class="fas fa-times"></i></a>
        `;
    } else if (usuario.status === 'rejeitado') {
        return `
            <a href="usuarios.php?acao=aprovar&id=${usuario.id}" class="btn btn-aprovar btn-sm" title="Aprovar" onclick="showGlobalLoading('Aprovando usuário e enviando email...');"><i class="fas fa-check"></i></a>
            <a href="usuarios.php?acao=pendente&id=${usuario.id}" class="btn btn-pendente btn-sm" title="Marcar como Pendente"><i class="fas fa-clock"></i></a>
            <a href="usuario_delete.php?id=${usuario.id}" class="btn btn-excluir btn-sm" title="Excluir" onclick="return confirm('Tem certeza que deseja excluir este usuário? Os itens no nome desse usuário aparecerão como \\'usuário excluído\\'.');"><i class="fas fa-trash"></i></a>
        `;
    } else if (usuario.status === 'excluido') {
        return `
            <a href="usuario_logs.php?id=${usuario.id}" class="btn btn-sm" style="background: #6f42c1; color: white;" title="Ver Logs"><i class="fas fa-history"></i></a>
            <a href="usuarios.php?acao=restaurar&id=${usuario.id}" class="btn btn-sm" style="background: #28a745; color: white;" title="Restaurar Usuário" onclick="return confirm('Tem certeza que deseja restaurar este usuário? Ele voltará como Pendente.');"><i class="fas fa-trash-restore"></i></a>
        `;
    } else {
        const temSolicitacoes = parseInt(usuario.solicitacoes_pendentes) > 0;
        return `
            <a href="usuario_edit.php?id=${usuario.id}" class="btn btn-editar btn-sm" title="Editar"><i class="fas fa-edit"></i></a>
            <a href="usuario_delete.php?id=${usuario.id}" class="btn btn-excluir btn-sm" title="Excluir" onclick="return confirm('Tem certeza que deseja excluir este usuário?');"><i class="fas fa-trash"></i></a>
            <a href="usuarios.php?acao=pendente&id=${usuario.id}" class="btn btn-pendente btn-sm" title="Marcar como Pendente"><i class="fas fa-clock"></i></a>
            <form method="post" style="display: inline;" onsubmit="if(confirm('Tem certeza que deseja gerar uma senha temporária para este usuário?')) { showGlobalLoading('Gerando senha e enviando email...'); return true; } else { return false; }">
                <input type="hidden" name="usuario_id" value="${usuario.id}">
                <button type="submit" name="gerar_senha_temporaria" class="btn btn-warning btn-sm" title="Gerar Senha Temporária">
                    <i class="fas fa-key"></i>
                </button>
            </form>
        `;
    }
}

// Função para buscar usuários via AJAX
function buscarUsuarios(termo) {
    if (termo.length < 3) {
        document.getElementById('resultados-pesquisa').style.display = 'none';
        return;
    }
    
    // ATENÇÃO: Verifique se este caminho para a API está correto no seu ambiente.
    fetch(`api/buscar_usuarios.php?q=${encodeURIComponent(termo)}`)
        .then(response => response.json())
        .then(usuarios => {
            const container = document.getElementById('lista-resultados');
            container.innerHTML = '';
            
            if (usuarios.length > 0) {
                usuarios.forEach(usuario => {
                    container.appendChild(criarCardUsuario(usuario));
                });
            } else {
                container.innerHTML = '<p>Nenhum usuário encontrado.</p>';
            }
            document.getElementById('resultados-pesquisa').style.display = 'block';
        })
        .catch(error => {
            console.error('Erro ao buscar usuários:', error);
            document.getElementById('lista-resultados').innerHTML = '<p>Erro ao buscar usuários.</p>';
            document.getElementById('resultados-pesquisa').style.display = 'block';
        });
}

// Função para copiar texto para a área de transferência
function copiarTexto(texto, botao) {
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(texto).then(() => mostrarFeedbackCopia(botao));
    } else {
        // Fallback para contextos não seguros (ex: http)
        const textArea = document.createElement('textarea');
        textArea.value = texto;
        textArea.style.position = 'fixed';
        textArea.style.left = '-999999px';
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        try {
            document.execCommand('copy');
            mostrarFeedbackCopia(botao);
        } catch (err) {
            console.error('Fallback: Falha ao copiar texto: ', err);
        }
        document.body.removeChild(textArea);
    }
}

// Mostra um feedback visual no botão de copiar
function mostrarFeedbackCopia(botao) {
    const originalHTML = botao.innerHTML;
    botao.innerHTML = '<i class="fas fa-check"></i>';
    botao.disabled = true;
    
    setTimeout(() => {
        botao.innerHTML = originalHTML;
        botao.disabled = false;
    }, 2000); // <-- CORREÇÃO: Faltava o tempo e o fechamento da função
} // <-- CORREÇÃO: Faltava fechar a função

// Adiciona os event listeners quando o DOM estiver carregado
document.addEventListener('DOMContentLoaded', function() {
    const pesquisaInput = document.getElementById('pesquisa-usuario');
    const limparPesquisaBtn = document.getElementById('limpar-pesquisa');
    const toggleViewBtn = document.getElementById('toggle-view');
    
    // Filtro por perfil
    let perfilAtivo = 'todos';
    const statFilters = document.querySelectorAll('.stat-filter');
    
    function filtrarPorPerfil(perfil) {
        perfilAtivo = perfil;
        
        // Atualizar visual dos filtros
        statFilters.forEach(filter => {
            if (filter.dataset.perfil === perfil) {
                filter.classList.add('active');
            } else {
                filter.classList.remove('active');
            }
        });
        
        // Filtrar cards
        const userCards = document.querySelectorAll('.user-card');
        userCards.forEach(card => {
            if (perfil === 'todos') {
                card.style.display = '';
            } else {
                const badges = card.querySelectorAll('.badge');
                let mostrar = false;
                badges.forEach(badge => {
                    if (badge.textContent.trim() === perfil) {
                        mostrar = true;
                    }
                });
                card.style.display = mostrar ? '' : 'none';
            }
        });
    }
    
    statFilters.forEach(filter => {
        filter.addEventListener('click', function() {
            filtrarPorPerfil(this.dataset.perfil);
        });
    });

    // Debounce para a busca não ser executada a cada tecla
    let timeoutId;
    pesquisaInput.addEventListener('keyup', function() {
        clearTimeout(timeoutId);
        timeoutId = setTimeout(() => buscarUsuarios(this.value), 300);
    });

    limparPesquisaBtn.addEventListener('click', function() {
        pesquisaInput.value = '';
        document.getElementById('resultados-pesquisa').style.display = 'none';
    });
    
    // Toggle entre visualização em cards e lista
    let isListView = localStorage.getItem('userViewMode') === 'list';
    const userLists = document.querySelectorAll('.user-list');
    
    function updateView() {
        userLists.forEach(list => {
            if (isListView) {
                list.classList.add('list-view');
            } else {
                list.classList.remove('list-view');
            }
        });
        toggleViewBtn.innerHTML = isListView ? '<i class="fas fa-th"></i>' : '<i class="fas fa-th-list"></i>';
        toggleViewBtn.title = isListView ? 'Visualização em cards' : 'Visualização em lista';
    }
    
    updateView();
    
    toggleViewBtn.addEventListener('click', function() {
        isListView = !isListView;
        localStorage.setItem('userViewMode', isListView ? 'list' : 'cards');
        updateView();
    });
    
    // Delegação de evento para os botões de copiar
    document.body.addEventListener('click', function(event) {
        const botaoCopiar = event.target.closest('.btn-copiar-temp');
        if (botaoCopiar) {
            const senha = botaoCopiar.dataset.senha;
            copiarTexto(senha, botaoCopiar);
        }
    });
});
</script> <!-- CORREÇÃO: Faltava fechar a tag script -->

<?php
// Inclui o rodapé da página
require_once 'includes/footer.php';
?>
