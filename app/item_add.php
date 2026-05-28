<?php
// Inicia a sessão PHP para gerenciar o estado do usuário
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Inclui apenas a conexão com o banco de dados
require_once 'config/db.php';

// Verifica se o usuário tem permissão para adicionar itens (Administrador ou Gestor)
if(!isset($_SESSION["permissao"]) || ($_SESSION["permissao"] != 'Administrador' && $_SESSION["permissao"] != 'Gestor')){
    require_once 'includes/header.php';
    echo "<div class='alert alert-danger'>Acesso negado. Você não tem permissão para executar esta ação.</div>";
    require_once 'includes/footer.php';
    exit;
}

// Inicializa variáveis para os campos do formulário e mensagens de erro
$nome = $patrimonio_novo = $patrimonio_secundario = $local_id = $responsavel_id = $estado = $observacao = "";
$nome_err = $patrimonio_novo_err = $local_id_err = $responsavel_id_err = $estado_err = "";

// Variáveis para campos adicionais (opcionais)
$descricao_detalhada = $numero_serie = $quantidade = $valor = $nota_fiscal_documento = "";
$data_entrada_aceitacao = $processo_documento = $categoria = $empenho = $data_emissao_empenho = "";
$fornecedor = $cnpj_fornecedor = "";

// Variável de controle para gestores sem local associado
$is_gestor_sem_local = false;

// Variáveis para exibir o nome do local e responsável nos campos de texto
$local_nome_display = '';
$responsavel_nome_display = '';

// Lógica específica para usuários com permissão de 'Gestor'
if($_SESSION["permissao"] == 'Gestor'){
    $usuario_logado_id = $_SESSION['id'];
    // Verifica se o gestor já tem algum item cadastrado sob sua responsabilidade
    $check_itens_sql = "SELECT COUNT(*) FROM itens WHERE responsavel_id = ?";
    if($stmt_check_itens = mysqli_prepare($link, $check_itens_sql)){
        mysqli_stmt_bind_param($stmt_check_itens, "i", $usuario_logado_id);
        mysqli_stmt_execute($stmt_check_itens);
        mysqli_stmt_bind_result($stmt_check_itens, $count_itens);
        mysqli_stmt_fetch($stmt_check_itens);
        mysqli_stmt_close($stmt_check_itens);

        // Se o gestor não tem itens, ele precisa selecionar um local primeiro
        if($count_itens == 0){
            $is_gestor_sem_local = true;
        }
    } else {
        // Em caso de erro, assume que o gestor não tem itens para forçar a seleção de local
        $is_gestor_sem_local = true;
        error_log("Erro ao verificar itens do gestor: " . mysqli_error($link));
    }
    $responsavel_id = $_SESSION['id']; // O próprio gestor é o responsável
    $responsavel_nome_display = $_SESSION['nome'];
} else { // Lógica para Administradores
    // Se o responsavel_id já estiver definido (ex: após erro de validação), busca o nome
    if (!empty($responsavel_id)) {
        $sql_resp_name = "SELECT nome FROM usuarios WHERE id = ?";
        if ($stmt_resp_name = mysqli_prepare($link, $sql_resp_name)) {
            mysqli_stmt_bind_param($stmt_resp_name, "i", $responsavel_id);
            mysqli_stmt_execute($stmt_resp_name);
            mysqli_stmt_bind_result($stmt_resp_name, $responsavel_nome_display);
            mysqli_stmt_fetch($stmt_resp_name);
            mysqli_stmt_close($stmt_resp_name);
        }
    }
}

// Se o local_id já estiver definido (ex: após erro de validação ou seleção inicial do gestor), busca o nome
if (!empty($local_id)) {
    $sql_local_name = "SELECT nome FROM locais WHERE id = ?";
    if ($stmt_local_name = mysqli_prepare($link, $sql_local_name)) {
        mysqli_stmt_bind_param($stmt_local_name, "i", $local_id);
        mysqli_stmt_execute($stmt_local_name);
        mysqli_stmt_bind_result($stmt_local_name, $local_nome_display);
        mysqli_stmt_fetch($stmt_local_name);
        mysqli_stmt_close($stmt_local_name);
    }
}

// Processa o formulário quando ele é submetido (método POST)
if($_SERVER["REQUEST_METHOD"] == "POST"){
    // Lógica para gestores que precisam selecionar um local primeiro
    if($is_gestor_sem_local && isset($_POST['selecionar_local_primeiro'])){
        $local_id = $_POST['local_id'];
        if(empty($local_id)){
            $local_id_err = "Por favor, selecione um local.";
        } else {
            // Redireciona para a própria página com o local_id selecionado na URL
            // Isso fará com que o formulário completo seja exibido com o local pré-selecionado
            header("location: item_add.php?local_id=" . $local_id);
            exit();
        }
    } else {
        // Validação e sanitização dos campos do formulário
        if(empty(trim($_POST["nome"]))){
            $nome_err = "Por favor, insira o nome do item.";
        } else {
            $nome = trim($_POST["nome"]);
        }

        if(empty(trim($_POST["patrimonio_novo"]))){
            $patrimonio_novo_err = "Por favor, insira o patrimônio.";
        } else {
            $patrimonio_novo = trim($_POST["patrimonio_novo"]);
        }

        $patrimonio_secundario = trim($_POST["patrimonio_secundario"]);
        $estado = $_POST["estado"];
        $observacao = trim($_POST["observacao"]);

        // Campos adicionais (opcionais)
        $descricao_detalhada = trim($_POST["descricao_detalhada"] ?? '');
        $numero_serie = trim($_POST["numero_serie"] ?? '');
        $quantidade = trim($_POST["quantidade"] ?? '');
        $quantidade = $quantidade === '' ? null : (int)$quantidade;
        $valor = trim($_POST["valor"] ?? '');
        $valor = $valor === '' ? null : (float)str_replace(',', '.', $valor);
        $nota_fiscal_documento = trim($_POST["nota_fiscal_documento"] ?? '');
        $data_entrada_aceitacao = trim($_POST["data_entrada_aceitacao"] ?? '');
        $data_entrada_aceitacao = $data_entrada_aceitacao === '' ? null : $data_entrada_aceitacao;
        $processo_documento = trim($_POST["processo_documento"] ?? '');
        $categoria = trim($_POST["categoria"] ?? '');
        $empenho = trim($_POST["empenho"] ?? '');
        $data_emissao_empenho = trim($_POST["data_emissao_empenho"] ?? '');
        $data_emissao_empenho = $data_emissao_empenho === '' ? null : $data_emissao_empenho;
        $fornecedor = trim($_POST["fornecedor"] ?? '');
        $cnpj_fornecedor = trim($_POST["cnpj_fornecedor"] ?? '');

        // Validação do local_id
        $local_id = $_POST['local_id'];
        if(empty($local_id)){
            $local_id_err = "Por favor, selecione um local.";
        } else {
            // Validação adicional para Gestores: verificar se o local é permitido
            if($_SESSION["permissao"] == 'Gestor' && !$is_gestor_sem_local){ // Apenas se o gestor já tem itens
                $usuario_logado_id = $_SESSION['id'];
                $check_local_sql = "SELECT COUNT(*) FROM itens WHERE responsavel_id = ? AND local_id = ?";
                if($stmt_check_local = mysqli_prepare($link, $check_local_sql)){
                    mysqli_stmt_bind_param($stmt_check_local, "ii", $usuario_logado_id, $local_id);
                    mysqli_stmt_execute($stmt_check_local);
                    mysqli_stmt_bind_result($stmt_check_local, $count);
                    mysqli_stmt_fetch($stmt_check_local);
                    mysqli_stmt_close($stmt_check_local);
                    if($count == 0){
                        $local_id_err = "Você não tem permissão para adicionar itens neste local.";
                    }
                } else {
                    echo "Erro ao verificar permissão do local: " . mysqli_error($link);
                }
            }
        }

        // Define o responsavel_id com base na permissão do usuário logado
        if($_SESSION["permissao"] == 'Gestor'){
            $responsavel_id = $_SESSION['id'];
        } else { // Administrador
            $responsavel_id = $_POST['responsavel_id'];
            if(empty($responsavel_id)){
                $responsavel_id_err = "Por favor, selecione um responsável.";
            }
        }

        // Validação: local e responsável não podem ser ambos iguais (sem movimentação real)
        // No 1º cadastro, local_origem = local_destino, então sempre é válido
        
        // Se não houver erros de validação, insere o item no banco de dados
        if(empty($nome_err) && empty($patrimonio_novo_err) && empty($local_id_err) && empty($responsavel_id_err)){
            // Define status_confirmacao: se o responsável for o próprio usuário logado, já fica 'Confirmado'
            $status_confirmacao = ($responsavel_id == $_SESSION['id']) ? 'Confirmado' : 'Pendente';
            $sql = "INSERT INTO itens (nome, patrimonio_novo, patrimonio_secundario, local_id, responsavel_id, estado, observacao, descricao_detalhada, numero_serie, quantidade, valor, nota_fiscal_documento, data_entrada_aceitacao, processo_documento, categoria, empenho, data_emissao_empenho, fornecedor, cnpj_fornecedor, data_cadastro, status_confirmacao) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)";

            if($stmt = mysqli_prepare($link, $sql)){
                // Tipos: s=string, i=integer, d=double (float), n=null
                $bind_types = "sssiissssidsssssssss";
                mysqli_stmt_bind_param($stmt, $bind_types, $nome, $patrimonio_novo, $patrimonio_secundario, $local_id, $responsavel_id, $estado, $observacao, $descricao_detalhada, $numero_serie, $quantidade, $valor, $nota_fiscal_documento, $data_entrada_aceitacao, $processo_documento, $categoria, $empenho, $data_emissao_empenho, $fornecedor, $cnpj_fornecedor, $status_confirmacao);

                if(mysqli_stmt_execute($stmt)){
                    $novo_item_id = mysqli_insert_id($link);

                    // Registrar movimentação (1º cadastro)
                    $usuario_logado_id = $_SESSION['id'];
                    $sql_mov = "INSERT INTO movimentacoes (item_id, local_origem_id, local_destino_id, usuario_id, usuario_anterior_id, usuario_destino_id, status_confirmacao) VALUES (?, ?, ?, ?, NULL, ?, ?)";
                    $stmt_mov = $pdo->prepare($sql_mov);
                    $stmt_mov->execute([$novo_item_id, $local_id, $local_id, $usuario_logado_id, $responsavel_id, $status_confirmacao]);
                    $movimentacao_id = $pdo->lastInsertId();

                    // Notificar o responsável se for diferente do usuário logado
                    if($responsavel_id != $usuario_logado_id){
                        $sql_nm = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, ?, ?)";
                        $stmt_nm = $pdo->prepare($sql_nm);
                        $stmt_nm->execute([$movimentacao_id, $novo_item_id, $responsavel_id, $status_confirmacao]);
                        
                        // Notifica o responsável sobre o item pendente
                        $mensagem_notificacao = "Novo item atribuído a você: " . htmlspecialchars($nome) . " (Patrimônio: " . htmlspecialchars($patrimonio_novo) . "). Status: Pendente de confirmação.";
                        $sql_notificacao = "INSERT INTO notificacoes (usuario_id, administrador_id, tipo, mensagem, status) VALUES (?, ?, ?, ?, 'Pendente')";
                        $stmt_notificacao = $pdo->prepare($sql_notificacao);
                        $stmt_notificacao->execute([$responsavel_id, $usuario_logado_id, 'cadastro', $mensagem_notificacao]);
                        
                        $notificacao_id = $pdo->lastInsertId();
                        $sql_insert_detalhes = "INSERT INTO notificacoes_itens_detalhes (notificacao_id, item_id, status_item) VALUES (?, ?, ?)";
                        $stmt_insert_detalhes = $pdo->prepare($sql_insert_detalhes);
                        $stmt_insert_detalhes->execute([$notificacao_id, $novo_item_id, $status_confirmacao]);

                        // Enviar Email DETALHADO
                        require_once 'includes/email_helper.php';
                        $sql_email = "SELECT email, nome FROM usuarios WHERE id = ?";
                        $stmt_email = $pdo->prepare($sql_email);
                        $stmt_email->execute([$responsavel_id]);
                        $user_data = $stmt_email->fetch(PDO::FETCH_ASSOC);
                        $email_enviado = false;
                        
                        if($user_data && !empty($user_data['email'])){
                            // Construir HTML da tabela de detalhes
                            $html_detalhes = '<table style="width: 100%; border-collapse: collapse; border: 1px solid #ddd;">';
                            $html_detalhes .= '<thead style="background-color: #f2f2f2;"><tr>
                                <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Item</th>
                                <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Patrimônio</th>
                                <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Descrição</th>
                                <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Nº Série</th>
                                <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Estado</th>
                                <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Fornecedor</th>
                                <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Nota Fiscal</th>
                                <th style="padding: 8px; border: 1px solid #ddd; text-align: left;">Observação</th>
                            </tr></thead><tbody>';

                            $nome_item = htmlspecialchars($nome);
                            $patrimonio_item = htmlspecialchars($patrimonio_novo);
                            $estado_item = htmlspecialchars($estado);
                            $observacao_item = htmlspecialchars($observacao);
                            $descricao_item = htmlspecialchars($descricao_detalhada);
                            $numero_serie_item = htmlspecialchars($numero_serie);
                            $fornecedor_item = htmlspecialchars($fornecedor);
                            $nota_fiscal_item = htmlspecialchars($nota_fiscal_documento);

                            $html_detalhes .= "<tr>
                                <td style='padding: 8px; border: 1px solid #ddd;'>{$nome_item}</td>
                                <td style='padding: 8px; border: 1px solid #ddd;'>{$patrimonio_item}</td>
                                <td style='padding: 8px; border: 1px solid #ddd;'>{$descricao_item}</td>
                                <td style='padding: 8px; border: 1px solid #ddd;'>{$numero_serie_item}</td>
                                <td style='padding: 8px; border: 1px solid #ddd;'>{$estado_item}</td>
                                <td style='padding: 8px; border: 1px solid #ddd;'>{$fornecedor_item}</td>
                                <td style='padding: 8px; border: 1px solid #ddd;'>{$nota_fiscal_item}</td>
                                <td style='padding: 8px; border: 1px solid #ddd;'>{$observacao_item}</td>
                            </tr>";

                            $html_detalhes .= '</tbody></table>';

                            $email_enviado = EmailHelper::emailMovimentacaoDetalhada($user_data['email'], $user_data['nome'], $html_detalhes);
                        }
                    }

                    $redirect_url = "itens.php?status=item_adicionado&nome=" . urlencode($nome);
                    if(isset($email_enviado)){
                        $redirect_url .= "&email_status=" . ($email_enviado ? 'enviado' : 'falha');
                    }
                    header("location: " . $redirect_url);
                    exit();
                } else{
                    // Verifica se o erro é de entrada duplicada
                    if (mysqli_errno($link) == 1062 && strpos(mysqli_error($link), 'patrimonio_novo') !== false) {
                        preg_match("/Duplicate entry '([^']+)' for key 'patrimonio_novo'/", mysqli_error($link), $matches);
                        $patrimonio_duplicado = isset($matches[1]) ? $matches[1] : '';
                        echo "<div class='alert alert-danger'>Este patrimônio " . htmlspecialchars($patrimonio_duplicado) . " já está cadastrado!</div>";
                    } else {
                        echo "<div class='alert alert-danger'>Oops! Algo deu errado. Por favor, tente novamente mais tarde.</div>";
                    }
                }
            } else {
                echo "Erro ao preparar a consulta de inserção: " . mysqli_error($link);
            }
        }
    }
}

// Se o local_id foi passado via GET (após o gestor selecionar o local na primeira etapa)
if(isset($_GET['local_id']) && $_SESSION["permissao"] == 'Gestor' && $is_gestor_sem_local){
    $local_id = $_GET['local_id'];
}

// Incluir header após toda lógica de processamento
require_once 'includes/header.php';
?>

<h2>Adicionar Novo Item</h2>

<?php if($is_gestor_sem_local && empty($local_id)): ?>
    <div class="alert alert-info">
        Você ainda não possui nenhum item cadastrado. Para começar, por favor, selecione um local para associar ao seu primeiro item.
    </div>
    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" onsubmit="showGlobalLoading('Carregando...')">
        <div>
            <label for="searchLocalInitial">Selecione um Local</label>
            <input type="text" id="searchLocalInitial" name="search_local_display_initial" placeholder="Digite para buscar um local..." autocomplete="off" required>
            <input type="hidden" name="local_id" id="local_id_initial" value="<?php echo htmlspecialchars($local_id); ?>">
            <div id="local_search_results_initial" class="search-results"></div>
            <span class="help-block"><?php echo $local_id_err; ?></span>
        </div>
        <div>
            <input type="hidden" name="selecionar_local_primeiro" value="1">
            <input type="submit" value="Continuar">
        </div>
    </form>
    <div class="alert alert-info" style="margin-top: 20px;">
        Não encontrou seu local? <a href="local_request.php" class="btn-custom">Solicitar Novo Local</a>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Configura autocomplete para Local na etapa inicial do gestor
        setupAutocomplete('searchLocalInitial', 'local_id_initial', 'local_search_results_initial', 'api/search_locais.php');
    });
    </script>
<?php else: ?>
    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" onsubmit="showGlobalLoading('Adicionando item e enviando notificações...')">
        <div>
            <label>Nome</label>
            <input type="text" name="nome" value="<?php echo htmlspecialchars($nome); ?>" required>
            <span class="help-block"><?php echo $nome_err; ?></span>
        </div>
        <div>
            <label>Patrimônio Novo</label>
            <input type="text" name="patrimonio_novo" id="patrimonio_novo" value="<?php echo htmlspecialchars($patrimonio_novo); ?>" required>
            <span class="help-block" id="patrimonio_feedback"><?php echo $patrimonio_novo_err; ?></span>
        </div>
        <div>
            <label>Patrimônio Secundário (Opcional)</label>
            <input type="text" name="patrimonio_secundario" value="<?php echo htmlspecialchars($patrimonio_secundario); ?>">
        </div>
        <div>
            <label for="searchLocal">Local</label>
            <input type="text" id="searchLocal" name="search_local_display" value="<?php echo htmlspecialchars($local_nome_display); ?>" placeholder="Digite para buscar um local..." autocomplete="off" required <?php echo ($is_gestor_sem_local && !empty($local_id)) ? 'disabled' : ''; ?>>
            <input type="hidden" name="local_id" id="local_id" value="<?php echo htmlspecialchars($local_id); ?>">
            <div id="local_search_results" class="search-results"></div>
            <span class="help-block"><?php echo $local_id_err; ?></span>
        </div>
        <div>
            <label for="searchResponsavel">Responsável</label>
            <?php if($_SESSION["permissao"] == 'Gestor'): ?>
                <input type="text" value="<?php echo $_SESSION['nome']; ?>" disabled>
                <input type="hidden" name="responsavel_id" id="responsavel_id" value="<?php echo $_SESSION['id']; ?>">
            <?php else: // Administrador ?>
                <input type="text" id="searchResponsavel" name="search_responsavel_display" value="<?php echo htmlspecialchars($responsavel_nome_display); ?>" placeholder="Digite para buscar um responsável..." autocomplete="off" required>
                <input type="hidden" name="responsavel_id" id="responsavel_id" value="<?php echo htmlspecialchars($responsavel_id); ?>">
                <div id="responsavel_search_results" class="search-results"></div>
                <span class="help-block"><?php echo $responsavel_id_err; ?></span>
            <?php endif; ?>
        </div>
        <div>
            <label>Estado</label>
            <select name="estado" required>
                <option value="">Selecione o Estado</option>
                <option value="Em uso" <?php echo ($estado == 'Em uso') ? 'selected' : ''; ?>>Em uso</option>
                <option value="Ocioso" <?php echo ($estado == 'Ocioso') ? 'selected' : ''; ?>>Ocioso</option>
                <option value="Recuperável" <?php echo ($estado == 'Recuperável') ? 'selected' : ''; ?>>Recuperável</option>
                <option value="Inservível" <?php echo ($estado == 'Inservível') ? 'selected' : ''; ?>>Inservível</option>
            </select>
            <span class="help-block"><?php echo $estado_err; ?></span>
        </div>
        <div>
            <label>Observação (Opcional)</label>
            <textarea name="observacao"><?php echo htmlspecialchars($observacao); ?></textarea>
        </div>

        <!-- Campos Adicionais (Opcionais) - Recolhível -->
        <div style="margin-top: 20px; border: 1px solid #dee2e6; border-radius: 5px; overflow: hidden;">
            <button type="button" onclick="toggleInfoAdicionais()" style="width: 100%; padding: 12px 15px; background-color: #f8f9fa; border: none; cursor: pointer; text-align: left; font-weight: 600; color: #495057; display: flex; justify-content: space-between; align-items: center;">
                <span>📋 Informações Adicionais</span>
                <span id="infoAdicionaisArrow">▼</span>
            </button>
            <div id="infoAdicionaisContent" style="display: none; padding: 15px; background-color: #fff;">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                    <div>
                        <label>Descrição Detalhada (Opcional)</label>
                        <textarea name="descricao_detalhada" rows="3"><?php echo htmlspecialchars($descricao_detalhada); ?></textarea>
                    </div>
                    <div>
                        <label>Número de Série (Opcional)</label>
                        <input type="text" name="numero_serie" value="<?php echo htmlspecialchars($numero_serie); ?>">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-top: 15px;">
                    <div>
                        <label>Quantidade (Opcional)</label>
                        <input type="number" name="quantidade" value="<?php echo htmlspecialchars($quantidade); ?>" min="1">
                    </div>
                    <div>
                        <label>Valor (Opcional)</label>
                        <input type="number" name="valor" value="<?php echo htmlspecialchars($valor); ?>" step="0.01" placeholder="0,00">
                    </div>
                    <div>
                        <label>Nota Fiscal (Opcional)</label>
                        <input type="text" name="nota_fiscal_documento" value="<?php echo htmlspecialchars($nota_fiscal_documento); ?>">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-top: 15px;">
                    <div>
                        <label>Data Entrada/Aceitação (Opcional)</label>
                        <input type="date" name="data_entrada_aceitacao" value="<?php echo htmlspecialchars($data_entrada_aceitacao); ?>">
                    </div>
                    <div>
                        <label>Processo/Documento (Opcional)</label>
                        <input type="text" name="processo_documento" value="<?php echo htmlspecialchars($processo_documento); ?>">
                    </div>
                    <div>
                        <label>Categoria (Opcional)</label>
                        <input type="text" name="categoria" value="<?php echo htmlspecialchars($categoria); ?>">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-top: 15px;">
                    <div>
                        <label>Empenho (Opcional)</label>
                        <input type="text" name="empenho" value="<?php echo htmlspecialchars($empenho); ?>">
                    </div>
                    <div>
                        <label>Data Emissão Empenho (Opcional)</label>
                        <input type="date" name="data_emissao_empenho" value="<?php echo htmlspecialchars($data_emissao_empenho); ?>">
                    </div>
                    <div>
                        <label>Fornecedor (Opcional)</label>
                        <input type="text" name="fornecedor" value="<?php echo htmlspecialchars($fornecedor); ?>">
                    </div>
                </div>

                <div style="margin-top: 15px;">
                    <label>CNPJ do Fornecedor (Opcional)</label>
                    <input type="text" name="cnpj_fornecedor" value="<?php echo htmlspecialchars($cnpj_fornecedor); ?>" placeholder="00.000.000/0000-00">
                </div>
            </div>
        </div>

        <script>
        function toggleInfoAdicionais() {
            var content = document.getElementById('infoAdicionaisContent');
            var arrow = document.getElementById('infoAdicionaisArrow');
            if (content.style.display === 'none') {
                content.style.display = 'block';
                arrow.innerHTML = '▲';
            } else {
                content.style.display = 'none';
                arrow.innerHTML = '▼';
            }
        }
        </script>

        <div>
            <input type="submit" value="Adicionar">
            <a href="itens.php" class="btn-custom">Cancelar</a>
        </div>
    </form>
<?php endif; ?>

<?php
mysqli_close($link);
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Função genérica para configurar autocomplete
    function setupAutocomplete(inputElementId, hiddenElementId, resultsContainerId, apiUrl) {
        const inputEl = document.getElementById(inputElementId);
        const hiddenEl = document.getElementById(hiddenElementId);
        const resultsContainer = document.getElementById(resultsContainerId);
        let debounceTimeout;

        if (!inputEl || !hiddenEl || !resultsContainer) return;

        inputEl.addEventListener('input', function() {
            clearTimeout(debounceTimeout);
            const searchTerm = this.value;
            resultsContainer.innerHTML = '';
            hiddenEl.value = ''; // Limpa o ID ao digitar

            if (searchTerm.length < 2) {
                resultsContainer.style.display = 'none';
                return;
            }

            debounceTimeout = setTimeout(() => {
                fetch(`${apiUrl}?term=${encodeURIComponent(searchTerm)}`)
                    .then(response => response.json())
                    .then(data => {
                        resultsContainer.innerHTML = '';
                        if (data.error) {
                            console.error('Erro no autocomplete:', data.error);
                            resultsContainer.style.display = 'none';
                            return;
                        }
                        if (data.length > 0) {
                            data.forEach(item => {
                                const div = document.createElement('div');
                                div.textContent = item.nome;
                                div.dataset.id = item.id;
                                div.classList.add('search-result-item');
                                div.addEventListener('click', function() {
                                    inputEl.value = this.textContent;
                                    hiddenEl.value = this.dataset.id;
                                    resultsContainer.innerHTML = '';
                                    resultsContainer.style.display = 'none';
                                });
                                resultsContainer.appendChild(div);
                            });
                            resultsContainer.style.display = 'block';
                        } else {
                            resultsContainer.innerHTML = '<div class="search-result-item">Nenhum resultado encontrado</div>';
                            resultsContainer.style.display = 'block';
                        }
                    })
                    .catch(error => {
                        console.error('Erro na requisição de autocomplete:', error);
                        resultsContainer.style.display = 'none';
                    });
            }, 300);
        });

        // Esconder sugestões se clicar fora
        document.addEventListener('click', function(e) {
            if (!inputEl.contains(e.target) && !resultsContainer.contains(e.target)) {
                resultsContainer.style.display = 'none';
            }
        });

        // Preencher o campo de texto se o hidden_id já tiver um valor (ex: após erro de validação)
        if (hiddenEl.value && inputEl.value === '') {
            fetch(`${apiUrl}?id=${encodeURIComponent(hiddenEl.value)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.length > 0 && data[0].nome) {
                        inputEl.value = data[0].nome;
                    }
                })
                .catch(error => console.error('Erro ao buscar nome pelo ID:', error));
        }
    }

    // Configura autocomplete para Local
    setupAutocomplete('searchLocal', 'local_id', 'local_search_results', 'api/search_locais.php');

    // Configura autocomplete para Responsável (apenas para Administrador)
    <?php if($_SESSION["permissao"] == 'Administrador'): ?>
        setupAutocomplete('searchResponsavel', 'responsavel_id', 'responsavel_search_results', 'api/search_usuarios.php');
    <?php endif; ?>

    // Validação de patrimônio duplicado
    const patrimonioInput = document.getElementById('patrimonio_novo');
    const patrimonioFeedback = document.getElementById('patrimonio_feedback');
    let patrimonioTimeout;

    if (patrimonioInput && patrimonioFeedback) {
        patrimonioInput.addEventListener('input', function() {
            clearTimeout(patrimonioTimeout);
            const valor = this.value.trim();
            
            if (valor.length < 1) {
                patrimonioFeedback.textContent = '';
                patrimonioFeedback.style.color = '';
                return;
            }

            patrimonioTimeout = setTimeout(() => {
                fetch(`api/check_patrimonio.php?patrimonio=${encodeURIComponent(valor)}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.exists) {
                            patrimonioFeedback.textContent = `Patrimônio já cadastrado: ${data.nome}`;
                            patrimonioFeedback.style.color = 'red';
                        } else {
                            patrimonioFeedback.textContent = '';
                            patrimonioFeedback.style.color = '';
                        }
                    })
                    .catch(error => console.error('Erro ao verificar patrimônio:', error));
            }, 500);
        });
    }
});
</script>

<?php
require_once 'includes/footer.php';
?>