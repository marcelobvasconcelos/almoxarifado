<?php
/**
 * Página para importar novos itens via arquivo CSV.
 * Permite que um administrador faça upload de um arquivo CSV contendo
 * patrimônio e descrição dos itens a serem cadastrados, e então registrar
 * esses itens no sistema com notificação automática.
 */

// Bloco de inicialização: Garante que a sessão PHP esteja ativa.
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Inclusão de arquivos essenciais: o cabeçalho da página e a configuração do banco de dados.
require_once 'includes/header.php';
require_once 'config/db.php';
require_once 'includes/email_helper.php';

// --- VERIFICAÇÃO DE PERMISSÃO ---
// Apenas usuários com perfil 'Administrador' podem acessar esta página.
// Se o usuário não for um administrador, exibe uma mensagem de erro e encerra o script.
if($_SESSION["permissao"] != 'Administrador'){
    echo "<div class='alert alert-danger'>Acesso negado. Você não tem permissão para executar esta ação.</div>";
    require_once 'includes/footer.php';
    exit;
}

// --- PROCESSAMENTO DO FORMULÁRIO (quando enviado via POST) ---
$mensagem = '';
$tipo_mensagem = '';

if($_SERVER["REQUEST_METHOD"] == "POST"){
    // Coleta dos dados enviados pelo formulário.
    $local_id = $_POST['local_id'] ?? '';
    $responsavel_id = $_POST['responsavel_id'] ?? '';
    $usuario_id = $_SESSION['id']; // ID do administrador que está realizando a operação.
    
    // Validação para garantir que todos os campos necessários foram preenchidos.
    if (empty($local_id) || empty($responsavel_id)) {
        $mensagem = "Por favor, preencha todos os campos obrigatórios (local e responsável).";
        $tipo_mensagem = "danger";
    } else if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $mensagem = "Por favor, selecione um arquivo CSV válido para upload. Erro do arquivo: " . $_FILES['csv_file']['error'];
        $tipo_mensagem = "danger";
    } else {
        // Verificar se o arquivo é realmente um CSV
        $file_type = mime_content_type($_FILES['csv_file']['tmp_name']);
        // Adicionar verificação adicional para arquivos CSV com diferentes tipos MIME
        $allowed_types = ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'];
        if (!in_array($file_type, $allowed_types)) {
            $mensagem = "O arquivo enviado não é um CSV válido. Tipo detectado: " . $file_type . ". Tipos permitidos: " . implode(', ', $allowed_types);
            $tipo_mensagem = "danger";
        } else {
            // Processar o arquivo CSV
            $csv_file = $_FILES['csv_file']['tmp_name'];
            // Abrir o arquivo com a codificação UTF-8 para lidar com caracteres especiais
            $handle = fopen($csv_file, 'r');
            
            if ($handle) {
                // Tentar detectar a codificação do arquivo
                $sample = fread($handle, 1024);
                fclose($handle);
                
                // Reabrir o arquivo
                $handle = fopen($csv_file, 'r');
                
                // Ler o cabeçalho
                $header = fgetcsv($handle, 1000, ',');
                
                // Verificar se o cabeçalho contém as colunas esperadas
                // Tratar possíveis problemas de codificação
                if ($header) {
                    // Mostrar os cabeçalhos para depuração
                    // error_log("Cabeçalhos do CSV: " . print_r($header, true));
                    
                    // Tentar corrigir a codificação dos cabeçalhos se necessário
                    $header = array_map(function($item) {
                        // Se o item não estiver em UTF-8, tentar converter
                        if (!mb_check_encoding($item, 'UTF-8')) {
                            return mb_convert_encoding($item, 'UTF-8', 'auto');
                        }
                        return $item;
                    }, $header);
                    
                    // Normalizar os cabeçalhos para comparação
                    $normalized_header = array_map('trim', $header);
                    $normalized_header = array_map('mb_strtoupper', $normalized_header);
                    
                    // Verificar se contém as colunas esperadas (com tratamento de maiúsculas)
                    $has_patrimonio = false;
                    $has_descricao = false;
                    
                    foreach ($normalized_header as $col) {
                        if (strpos($col, 'PATRIMÔNIO') !== false && strpos($col, 'NOVO') !== false) {
                            $has_patrimonio = true;
                        }
                        if (strpos($col, 'DESCRIÇÃO') !== false || strpos($col, 'DESCRICAO') !== false) {
                            $has_descricao = true;
                        }
                    }
                }
                
                // Adicionar verificação adicional para mostrar os cabeçalhos normalizados
                // error_log("Cabeçalhos normalizados: " . print_r($normalized_header, true));
                // error_log("Tem patrimônio: " . ($has_patrimonio ? 'Sim' : 'Não'));
                // error_log("Tem descrição: " . ($has_descricao ? 'Sim' : 'Não'));
                
                if ($header && count($header) >= 2 && $has_patrimonio && $has_descricao) {
                    
                    // Encontrar os índices corretos das colunas
                    $patrimonio_index = null;
                    $descricao_index = null;
                    $patrimonio_secundario_index = null;
                    
                    // Normalizar cabeçalhos para comparação
                    $normalized_header = array_map('trim', $header);
                    $normalized_header = array_map('mb_strtoupper', $normalized_header);
                    
                    foreach ($header as $index => $column) {
                        $normalized_column = mb_strtoupper(trim($column));
                        if (strpos($normalized_column, 'PATRIMÔNIO') !== false && strpos($normalized_column, 'NOVO') !== false) {
                            $patrimonio_index = $index;
                        }
                        if (strpos($normalized_column, 'DESCRIÇÃO') !== false || strpos($normalized_column, 'DESCRICAO') !== false) {
                            $descricao_index = $index;
                        }
                        if (strpos($normalized_column, 'PATRIMÔNIO') !== false && strpos($normalized_column, 'ANTIGO') !== false) {
                            $patrimonio_secundario_index = $index;
                        }
                    }
                    $novos_itens = [];
                    
                    // Verificar se os índices foram encontrados
                    if ($patrimonio_index === null || $descricao_index === null) {
                        $mensagem = "Não foi possível encontrar as colunas necessárias no arquivo CSV. Verifique se as colunas estão nomeadas corretamente.";
                        $tipo_mensagem = "danger";
                        fclose($handle);
                        return;
                    }
                    
                    // Ler as linhas do CSV
                    while (($data = fgetcsv($handle, 1000, ',')) !== FALSE) {
                        // Verificar se a linha tem o número correto de colunas
                        if (count($data) < 2) {
                            continue; // Pular linhas inválidas
                        }
                        
                        if (isset($data[$patrimonio_index]) && isset($data[$descricao_index])) {
                            $patrimonio = trim($data[$patrimonio_index]);
                            $descricao = trim($data[$descricao_index]);
                            // Obter patrimônio secundário se a coluna existir
                            $patrimonio_secundario = '';
                            if ($patrimonio_secundario_index !== null && isset($data[$patrimonio_secundario_index])) {
                                $patrimonio_secundario = trim($data[$patrimonio_secundario_index]);
                            }
                            
                            // Verificar se os campos obrigatórios não estão vazios
                    if (!empty($patrimonio) && !empty($descricao)) {
                        // Verificar se o patrimônio já existe
                        $sql_check = "SELECT id FROM itens WHERE patrimonio_novo = ?";
                        $stmt_check = mysqli_prepare($link, $sql_check);
                        mysqli_stmt_bind_param($stmt_check, "s", $patrimonio);
                        mysqli_stmt_execute($stmt_check);
                        $result_check = mysqli_stmt_get_result($stmt_check);
                        
                        if (mysqli_fetch_assoc($result_check)) {
                            $mensagem .= "Item com patrimônio '$patrimonio' já existe e foi ignorado.<br>";
                            $tipo_mensagem = "warning";
                        } else {
                            $novos_itens[] = [
                                'patrimonio' => $patrimonio,
                                'descricao' => $descricao,
                                'patrimonio_secundario' => $patrimonio_secundario
                            ];
                        }
                        mysqli_stmt_close($stmt_check);
                    } else {
                        // Adicionar mensagem de depuração para campos vazios
                        if (empty($patrimonio)) {
                            $mensagem .= "Patrimônio vazio encontrado na linha.<br>";
                        }
                        if (empty($descricao)) {
                            $mensagem .= "Descrição vazia encontrada na linha.<br>";
                        }
                        $tipo_mensagem = "warning";
                    }
                        }
                    }
                    
                    fclose($handle);
                    
                    // Se encontrou itens novos, processar a inserção
                    if (!empty($novos_itens)) {
                        // Mostrar informações de depuração
                        // error_log("Número de itens a importar: " . count($novos_itens));
                        // error_log("Primeiro item: " . print_r($novos_itens[0], true));
                        
                        // --- TRANSAÇÃO DE BANCO DE DADOS ---
                        mysqli_begin_transaction($link);
                        try {
                            $itens_inseridos = 0;
                            
                            // Itera sobre cada item para inserção
                            foreach ($novos_itens as $item) {
                                $patrimonio = $item['patrimonio'];
                                $descricao = $item['descricao'];
                                $patrimonio_secundario = $item['patrimonio_secundario'];
                                $estado = 'Em uso'; // Padrão
                                $observacao = ''; // Padrão vazio
                                $status_confirmacao = ((int)$responsavel_id === $usuario_id) ? 'Confirmado' : 'Pendente';
                                
                                // 1. Inserir o item na tabela `itens`
                                $sql_insert = "INSERT INTO itens (nome, patrimonio_novo, patrimonio_secundario, local_id, responsavel_id, estado, observacao, data_cadastro, status_confirmacao) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)";
                                $stmt_insert = mysqli_prepare($link, $sql_insert);
                                mysqli_stmt_bind_param($stmt_insert, "sssiisss", $descricao, $patrimonio, $patrimonio_secundario, $local_id, $responsavel_id, $estado, $observacao, $status_confirmacao);
                                
                                if (mysqli_stmt_execute($stmt_insert)) {
                                    $novo_item_id = mysqli_insert_id($link);
                                    $itens_inseridos++;
                                    
                                    // 2. Notificação de novo item via notificacoes_movimentacao (pendente para confirmação)
                                    if ($status_confirmacao === 'Pendente') {
                                        // a) Criar uma movimentação inicial (cadastro) com origem = destino = local atual
                                        $sql_mov = "INSERT INTO movimentacoes (item_id, local_origem_id, local_destino_id, usuario_id, usuario_anterior_id, usuario_destino_id) VALUES (?, ?, ?, ?, NULL, ?)";
                                        $stmt_mov = mysqli_prepare($link, $sql_mov);
                                        if ($stmt_mov) {
                                            mysqli_stmt_bind_param($stmt_mov, "iiiii", $novo_item_id, $local_id, $local_id, $usuario_id, $responsavel_id);
                                            mysqli_stmt_execute($stmt_mov);
                                            $movimentacao_id = mysqli_insert_id($link);
                                            mysqli_stmt_close($stmt_mov);
                                            
                                            // b) Criar a notificação pendente atrelada à movimentação
                                            $sql_nm = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, ?, 'Pendente')";
                                            $stmt_nm = mysqli_prepare($link, $sql_nm);
                                            if ($stmt_nm) {
                                                mysqli_stmt_bind_param($stmt_nm, "iii", $movimentacao_id, $novo_item_id, $responsavel_id);
                                                mysqli_stmt_execute($stmt_nm);
                                                mysqli_stmt_close($stmt_nm);
                                            }
                                        }
                                        
                                        // Enviar e-mail de notificação para o responsável
                                        $sql_email = "SELECT email, nome FROM usuarios WHERE id = ?";
                                        $stmt_email = mysqli_prepare($link, $sql_email);
                                        mysqli_stmt_bind_param($stmt_email, "i", $responsavel_id);
                                        mysqli_stmt_execute($stmt_email);
                                        $result_email = mysqli_stmt_get_result($stmt_email);
                                        $user_data = mysqli_fetch_assoc($result_email);
                                        mysqli_stmt_close($stmt_email);

                                        if ($user_data && !empty($user_data['email'])) {
                                            $msg_email = "Novo item cadastrado sob sua responsabilidade: " . $item['descricao'] . " (" . $item['patrimonio'] . ").";
                                            EmailHelper::emailNotificacaoPatrimonio($user_data['email'], $user_data['nome'], $msg_email);
                                        }
                                    }
                                }
                                mysqli_stmt_close($stmt_insert);
                            }
                            
                            // Se todas as operações foram bem-sucedidas, confirma a transação.
                            mysqli_commit($link);
                            $mensagem = "Importação realizada com sucesso! $itens_inseridos itens foram cadastrados.";
                            $tipo_mensagem = "success";
                        } catch (Exception $e) {
                            // Se ocorreu qualquer erro, reverte todas as operações no banco de dados.
                            mysqli_rollback($link);
                            $mensagem = "Erro ao processar a importação: " . $e->getMessage();
                            $tipo_mensagem = "danger";
                        }
                    } else {
                        if (empty($mensagem)) {
                            $mensagem = "Nenhum item novo encontrado no arquivo CSV. Verifique se os dados estão preenchidos corretamente e se o arquivo contém as colunas esperadas.";
                            $tipo_mensagem = "warning";
                        }
                    }
                } else {
                    $mensagem = "Formato de CSV inválido. O arquivo deve conter colunas chamadas 'PATRIMÔNIO NOVO', 'PATRIMÔNIO ANTIGO' (opcional) e 'DESCRIÇÃO'. Cabeçalhos encontrados: " . implode(', ', $header) . ". Verifique se os nomes das colunas estão exatamente como especificado.";
                    $tipo_mensagem = "danger";
                }
            } else {
                $mensagem = "Erro ao ler o arquivo CSV. Verifique se o arquivo está corrompido ou protegido.";
                $tipo_mensagem = "danger";
            }
        }
    }
}

// Busca a lista de todos os locais e usuários para preencher os menus suspensos (dropdowns).
// $locais = mysqli_query($link, "SELECT id, nome FROM locais ORDER BY nome ASC"); // Removido, agora via autocomplete
$usuarios = mysqli_query($link, "SELECT id, nome FROM usuarios WHERE status = 'aprovado' ORDER BY nome ASC");

$local_nome_display = '';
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
?>

<!-- Título da Página -->
<h2>Importar Novos Itens via CSV</h2>

<?php if (!empty($mensagem)): ?>
    <div class="alert alert-<?php echo $tipo_mensagem; ?>">
        <?php echo $mensagem; ?>
    </div>
<?php endif; ?>

<!-- Instruções -->
<div class="alert alert-info">
    <strong>Instruções:</strong>
    <ol>
        <li>Selecione o <strong>Local</strong> para os itens.</li>
        <li>Selecione o <strong>Responsável</strong> pelos itens.</li>
        <li>Faça o upload de um arquivo CSV contendo patrimônio e descrição dos itens a serem cadastrados.</li>
        <li>Clique em "Importar Itens".</li>
    </ol>
    <p><strong>Formato do CSV:</strong> O arquivo deve conter colunas chamadas <code>"PATRIMÔNIO NOVO"</code>, <code>"PATRIMÔNIO ANTIGO"</code> e <code>DESCRIÇÃO</code>.</p>
    <p>Exemplo de conteúdo do CSV:</p>
    <pre>"PATRIMÔNIO NOVO","PATRIMÔNIO ANTIGO",DESCRIÇÃO
123456,ABC123,Notebook Dell Inspiron
789012,XYZ789,Monitor LCD 24 polegadas
345678,DEF456,Teclado sem fio</pre>
</div>

<!-- Formulário de Importação -->
<form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="post" enctype="multipart/form-data">
    <!-- Seleção do Local -->
    <div style="position: relative;">
        <label for="search_local_input">Local</label>
        <input type="text" id="search_local_input" placeholder="Digite para buscar um local..." autocomplete="off" value="<?php echo htmlspecialchars($local_nome_display); ?>" required>
        <input type="hidden" name="local_id" id="local_id" value="<?php echo isset($_POST['local_id']) ? $_POST['local_id'] : ''; ?>">
        <div id="local_search_results" class="search-results"></div>
    </div>

    <!-- Campo de Busca para o Responsável -->
    <div style="position: relative;">
        <label for="search_usuario_input">Responsável</label>
        <input type="text" id="search_usuario_input" placeholder="Digite para buscar um responsável..." autocomplete="off" required>
        <input type="hidden" name="responsavel_id" id="responsavel_id" value="<?php echo isset($_POST['responsavel_id']) ? $_POST['responsavel_id'] : ''; ?>">
        <div id="usuario_search_results" class="search-results"></div>
    </div>

    <!-- Upload do Arquivo CSV -->
    <div>
        <label for="csv_file">Arquivo CSV</label>
        <input type="file" name="csv_file" id="csv_file" accept=".csv,text/csv" required>
    </div>

    <!-- Botão de Submissão -->
    <div>
        <input type="submit" value="Importar Itens">
        <a href="itens.php" class="btn-custom">Cancelar</a>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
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
            hiddenEl.value = '';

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

        document.addEventListener('click', function(e) {
            if (!inputEl.contains(e.target) && !resultsContainer.contains(e.target)) {
                resultsContainer.style.display = 'none';
            }
        });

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

    setupAutocomplete('search_local_input', 'local_id', 'local_search_results', 'api/search_locais.php');
    setupAutocomplete('search_usuario_input', 'responsavel_id', 'usuario_search_results', 'api/search_usuarios.php');
});
</script>

<?php require_once 'includes/footer.php'; ?>