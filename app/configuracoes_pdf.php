<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['permissao'] != 'Administrador') {
    header("Location: login.php");
    exit();
}

require 'config/db.php';
require 'includes/header.php';

$mensagem = '';
$erro = '';

// Processa o formulário ao submeter
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $pdo->beginTransaction();
    try {
        // 1. Atualizar o cabeçalho
        if (isset($_POST['cabecalho_padrao_pdf'])) {
            $novo_cabecalho = $_POST['cabecalho_padrao_pdf'];
            $sql = "INSERT INTO configuracoes (chave, valor) VALUES (:chave, :valor) ON DUPLICATE KEY UPDATE valor = :valor";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':chave' => 'cabecalho_padrao_pdf', ':valor' => $novo_cabecalho]);
            $mensagem = "Configurações salvas com sucesso!";
        }

        // 2. Upload da logo
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] == 0) {
            $logo = $_FILES['logo'];
            $upload_dir = 'uploads/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            $extensao = strtolower(pathinfo($logo['name'], PATHINFO_EXTENSION));
            $novo_nome = "logo." . $extensao;
            $caminho_completo = $upload_dir . $novo_nome;

            $extensoes_permitidas = ['jpg', 'jpeg', 'png', 'gif'];
            if (in_array($extensao, $extensoes_permitidas)) {
                if (move_uploaded_file($logo['tmp_name'], $caminho_completo)) {
                    $sql_logo = "INSERT INTO configuracoes (chave, valor) VALUES (:chave, :valor) ON DUPLICATE KEY UPDATE valor = :valor";
                    $stmt_logo = $pdo->prepare($sql_logo);
                    $stmt_logo->execute([':chave' => 'logo_path', ':valor' => $caminho_completo]);
                    $mensagem = "Configurações salvas com sucesso!";
                } else {
                    throw new Exception("Erro ao mover o arquivo da logo.");
                }
            } else {
                throw new Exception("Formato de arquivo inválido. Apenas JPG, JPEG, PNG e GIF são permitidos.");
            }
        } elseif (isset($_FILES['logo']) && $_FILES['logo']['error'] != UPLOAD_ERR_NO_FILE) {
            throw new Exception("Ocorreu um erro no upload da logo.");
        }
        
        $pdo->commit();

    } catch (Exception $e) {
        $pdo->rollBack();
        $erro = $e->getMessage();
    }
}

// Buscar configurações atuais para exibir na página
$stmt = $pdo->query("SELECT chave, valor FROM configuracoes WHERE chave IN ('cabecalho_padrao_pdf', 'logo_path')");
$configuracoes = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$cabecalho_padrao = $configuracoes['cabecalho_padrao_pdf'] ?? '';
$logo_path = $configuracoes['logo_path'] ?? '';
?>

<div class="container mt-5">
    <h2>Configurações do Relatório PDF</h2>
    <p>Edite o texto padrão do cabeçalho e envie a logo da sua organização.</p>

    <?php if ($mensagem): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($mensagem); ?></div>
    <?php endif; ?>
    <?php if ($erro): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($erro); ?></div>
    <?php endif; ?>

    <form action="configuracoes_pdf.php" method="post" enctype="multipart/form-data">
        <div class="row">
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-body">
                        <h5 class="card-title">Logo Atual</h5>
                        <?php if (!empty($logo_path) && file_exists($logo_path)): ?>
                            <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Logo Atual" class="img-fluid" style="max-height: 150px;">
                        <?php else: ?>
                            <p>Nenhuma logo definida.</p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Alterar Logo</h5>
                        <div class="form-group">
                            <label for="logo">Selecione a nova imagem da logo:</label>
                            <input type="file" class="form-control-file" id="logo" name="logo" accept="image/png, image/jpeg, image/gif">
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-body">
                        <h5 class="card-title">Cabeçalho Padrão do Relatório</h5>
                        <div class="form-group">
                            <label for="cabecalho_padrao_pdf">Texto do cabeçalho:</label>
                            <textarea class="form-control" id="cabecalho_padrao_pdf" name="cabecalho_padrao_pdf" rows="10"><?php echo htmlspecialchars($cabecalho_padrao); ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="mt-4">
            <button type="submit" class="btn btn-primary">Salvar Configurações</button>
        </div>
    </form>
</div>

<?php require 'includes/footer.php'; ?>
