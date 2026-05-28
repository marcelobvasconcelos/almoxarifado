<?php
require_once 'config/db.php';

// Verifica se o usuário é administrador ou almoxarife
if(!isset($_SESSION["permissao"]) || !in_array($_SESSION["permissao"], ['Administrador', 'Almoxarife'])){
    header("location: index.php");
    exit;
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $nome_local = trim($_POST['nome']);
    
    if(!empty($nome_local)){
        $sql = "INSERT INTO locais (nome) VALUES (?)";

        if($stmt = mysqli_prepare($link, $sql)){
            mysqli_stmt_bind_param($stmt, "s", $nome_local);
            
            if(mysqli_stmt_execute($stmt)){
                mysqli_stmt_close($stmt);
                mysqli_close($link);
                header("location: locais.php?status=local_adicionado&nome=" . urlencode($nome_local));
                exit();
            } else{
                $erro_msg = "Erro ao adicionar local: " . mysqli_error($link);
            }
            mysqli_stmt_close($stmt);
        } else {
            $erro_msg = "Erro ao preparar consulta: " . mysqli_error($link);
        }
    } else {
        $erro_msg = "Nome do local é obrigatório.";
    }
}

require_once 'includes/header.php';
?>

<h2>Adicionar Novo Local</h2>

<form action="" method="post">
    <div>
        <label>Nome do Local</label>
        <input type="text" name="nome">
    </div>
    <div>
        <input type="submit" value="Adicionar">
        <a href="locais.php" class="btn-custom">Cancelar</a>
    </div>
</form>

<?php
require_once 'includes/footer.php';
?>