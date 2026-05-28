<?php
require_once 'config/db.php';

// Validação da sessão e permissão
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || $_SESSION["permissao"] != 'Administrador'){
    require_once 'includes/header.php';
    echo "<main><h2>Acesso negado.</h2></main>";
    require_once 'includes/footer.php';
    exit;
}

// Validação do ID do usuário
if(!isset($_GET['id']) || empty(trim($_GET['id'])) || !ctype_digit($_GET['id'])){
    require_once 'includes/header.php';
    echo "<main><h2>ID de usuário inválido.</h2></main>";
    require_once 'includes/footer.php';
    exit;
}

$id = $_GET['id'];

// --- INÍCIO DO BLOCO DE SEGURANÇA ---
// Busca o perfil do usuário que está sendo editado
$sql_check_perfil = "SELECT p.nome FROM usuarios u JOIN perfis p ON u.permissao_id = p.id WHERE u.id = ?";
if($stmt_check = mysqli_prepare($link, $sql_check_perfil)){
    mysqli_stmt_bind_param($stmt_check, "i", $id);
    if(mysqli_stmt_execute($stmt_check)){
        $result_check = mysqli_stmt_get_result($stmt_check);
        if(mysqli_num_rows($result_check) == 1){
            $perfil_editado = mysqli_fetch_assoc($result_check)['nome'];
            
            // Apenas Admin (não-Dev) não pode editar Dev
            if($perfil_editado == 'Dev' && $_SESSION['permissao'] == 'Administrador'){
                require_once 'includes/header.php';
                echo "<main><div class='alert alert-danger'>Acesso negado. Apenas Dev pode editar outro Dev.</div></main>";
                require_once 'includes/footer.php';
                mysqli_close($link);
                exit;
            }
        }
    }
    mysqli_stmt_close($stmt_check);
}
// --- FIM DO BLOCO DE SEGURANÇA ---

$nome = $email = $permissao_id = $siape = "";
$senha_err = $nome_err = $email_err = $siape_err = "";

// Obter perfis disponíveis
// Dev vê todos os perfis, Admin não vê Dev
$filtro_perfil_dev = '';
if ($_SESSION['permissao'] == 'Administrador') {
    $filtro_perfil_dev = " WHERE nome != 'Dev'";
}
$perfis_sql = "SELECT id, nome FROM perfis{$filtro_perfil_dev} ORDER BY nome ASC";
$perfis_result = mysqli_query($link, $perfis_sql);

// Processamento do formulário quando enviado
if($_SERVER["REQUEST_METHOD"] == "POST"){
    // Validação dos campos (exemplo simples)
    if(empty(trim($_POST["nome"]))){
        $nome_err = "Por favor, insira um nome.";
    } else {
        $nome = trim($_POST["nome"]);
    }

    if(empty(trim($_POST["email"]))){
        $email_err = "Por favor, insira um email.";
    } else {
        $email = trim($_POST["email"]);
    }
    
    if(empty(trim($_POST["siape"]))){
        $siape_err = "Por favor, insira o SIAPE.";
    } else {
        $siape = trim($_POST["siape"]);
    }

    $permissao_id = $_POST["permissao_id"];

    // Se não houver erros, atualize o banco de dados
    if(empty($nome_err) && empty($email_err) && empty($siape_err)){
        // Buscar valores anteriores
        $sql_old = "SELECT nome, email, siape, permissao_id FROM usuarios WHERE id = ?";
        $stmt_old = mysqli_prepare($link, $sql_old);
        mysqli_stmt_bind_param($stmt_old, "i", $id);
        mysqli_stmt_execute($stmt_old);
        $result_old = mysqli_stmt_get_result($stmt_old);
        $old_data = mysqli_fetch_assoc($result_old);
        mysqli_stmt_close($stmt_old);
        
        // Prepara a query de atualização
        $sql = "UPDATE usuarios SET nome = ?, email = ?, siape = ?, permissao_id = ? WHERE id = ?";

        if($stmt = mysqli_prepare($link, $sql)){
            mysqli_stmt_bind_param($stmt, "sssii", $nome, $email, $siape, $permissao_id, $id);

            if(mysqli_stmt_execute($stmt)){
                // Registrar logs das alterações
                $motivo = isset($_POST['motivo']) ? trim($_POST['motivo']) : NULL;
                
                if($old_data['nome'] != $nome){
                    $log_sql = "INSERT INTO usuarios_logs (usuario_id, acao, campo_alterado, valor_anterior, valor_novo, motivo, executado_por) VALUES (?, 'editado', 'nome', ?, ?, ?, ?)";
                    $stmt_log = mysqli_prepare($link, $log_sql);
                    mysqli_stmt_bind_param($stmt_log, "isssi", $id, $old_data['nome'], $nome, $motivo, $_SESSION['id']);
                    mysqli_stmt_execute($stmt_log);
                    mysqli_stmt_close($stmt_log);
                }
                
                if($old_data['email'] != $email){
                    $log_sql = "INSERT INTO usuarios_logs (usuario_id, acao, campo_alterado, valor_anterior, valor_novo, motivo, executado_por) VALUES (?, 'editado', 'email', ?, ?, ?, ?)";
                    $stmt_log = mysqli_prepare($link, $log_sql);
                    mysqli_stmt_bind_param($stmt_log, "isssi", $id, $old_data['email'], $email, $motivo, $_SESSION['id']);
                    mysqli_stmt_execute($stmt_log);
                    mysqli_stmt_close($stmt_log);
                }
                
                if($old_data['siape'] != $siape){
                    $log_sql = "INSERT INTO usuarios_logs (usuario_id, acao, campo_alterado, valor_anterior, valor_novo, motivo, executado_por) VALUES (?, 'editado', 'siape', ?, ?, ?, ?)";
                    $stmt_log = mysqli_prepare($link, $log_sql);
                    mysqli_stmt_bind_param($stmt_log, "isssi", $id, $old_data['siape'], $siape, $motivo, $_SESSION['id']);
                    mysqli_stmt_execute($stmt_log);
                    mysqli_stmt_close($stmt_log);
                }
                
                if($old_data['permissao_id'] != $permissao_id){
                    $log_sql = "INSERT INTO usuarios_logs (usuario_id, acao, campo_alterado, valor_anterior, valor_novo, motivo, executado_por) VALUES (?, 'editado', 'permissao', ?, ?, ?, ?)";
                    $stmt_log = mysqli_prepare($link, $log_sql);
                    mysqli_stmt_bind_param($stmt_log, "isssi", $id, $old_data['permissao_id'], $permissao_id, $motivo, $_SESSION['id']);
                    mysqli_stmt_execute($stmt_log);
                    mysqli_stmt_close($stmt_log);
                }
                
                header("location: usuarios.php?status=usuario_editado&nome=" . urlencode($nome));
                exit();
            } else{
                $erro_msg = "Erro ao editar usuário.";
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// Busca os dados atuais do usuário para preencher o formulário
$sql_user = "SELECT u.nome, u.email, u.siape, u.permissao_id, p.nome as perfil_nome FROM usuarios u JOIN perfis p ON u.permissao_id = p.id WHERE u.id = ?";
if($stmt_user = mysqli_prepare($link, $sql_user)){
    mysqli_stmt_bind_param($stmt_user, "i", $id);
    if(mysqli_stmt_execute($stmt_user)){
        $result = mysqli_stmt_get_result($stmt_user);
        if(mysqli_num_rows($result) == 1){
            $usuario = mysqli_fetch_assoc($result);
            $nome = $usuario['nome'];
            $email = $usuario['email'];
            $siape = $usuario['siape'] ?? '';
            $permissao_id = $usuario['permissao_id'];
        } else {
            require_once 'includes/header.php';
            echo "<main><h2>Usuário não encontrado.</h2></main>";
            require_once 'includes/footer.php';
            exit;
        }
    }
    mysqli_stmt_close($stmt_user);
}

mysqli_close($link);

require_once 'includes/header.php';
?>

<main>
    <h2>Editar Usuário</h2>
    <p>Preencha os campos para editar o usuário.</p>

    <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] . '?id=' . $id); ?>" method="post">
        <div>
            <label>Nome</label>
            <input type="text" name="nome" value="<?php echo htmlspecialchars($nome); ?>">
            <span class="help-block"><?php echo $nome_err; ?></span>
        </div>
        <div>
            <label>Email</label>
            <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>">
            <span class="help-block"><?php echo $email_err; ?></span>
        </div>
        <div>
            <label>SIAPE</label>
            <input type="text" name="siape" value="<?php echo htmlspecialchars($siape); ?>" required>
            <span class="help-block"><?php echo $siape_err; ?></span>
        </div>
        <div>
            <label>Permissão</label>
            <select name="permissao_id">
                <?php 
                // Resetar o ponteiro do resultado para o início para usar novamente
                mysqli_data_seek($perfis_result, 0);
                while($perfil = mysqli_fetch_assoc($perfis_result)): 
                ?>
                    <option value="<?php echo $perfil['id']; ?>" <?php echo ($perfil['id'] == $permissao_id) ? 'selected' : ''; ?>><?php echo $perfil['nome']; ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div>
            <label>Motivo da Edição (opcional)</label>
            <textarea name="motivo" rows="3" placeholder="Descreva o motivo da edição..."></textarea>
        </div>
        <div>
            <input type="submit" class="btn btn-primary" value="Salvar Alterações">
            <button type="button" class="btn btn-warning" id="btn-gerar-senha" style="margin-left: 10px;">Gerar Senha Temporária</button>
            <a href="usuarios.php" class="btn btn-default">Cancelar</a>
        </div>
    </form>
</main>

<script>
document.getElementById('btn-gerar-senha').addEventListener('click', function() {
    if (confirm('Tem certeza que deseja gerar uma nova senha temporária para este usuário? A senha atual será substituída e a nova será enviada por e-mail.')) {
        const userId = <?php echo $id; ?>;
        
        // Desabilitar botão para evitar duplo clique
        this.disabled = true;
        this.textContent = 'Gerando...';

        fetch('api/admin_gerar_senha.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ user_id: userId })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert(data.message);
            } else {
                alert('Erro: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Erro:', error);
            alert('Erro ao processar a solicitação.');
        })
        .finally(() => {
            // Reabilitar botão
            document.getElementById('btn-gerar-senha').disabled = false;
            document.getElementById('btn-gerar-senha').textContent = 'Gerar Senha Temporária';
        });
    }
});
</script>

<?php
require_once 'includes/footer.php';
?>
