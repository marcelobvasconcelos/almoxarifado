<?php
/**
 * Página para registrar a movimentação de um ou mais itens de inventário.
 * Permite que um administrador mova itens de um local de origem para um local de destino,
 * atribuindo-os a um novo responsável. Gera uma notificação para o novo responsável.
 */

// Bloco de inicialização: Garante que a sessão PHP esteja ativa.
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Inclusão da configuração do banco de dados.
require_once 'config/db.php';
require_once 'includes/email_helper.php';

// --- VERIFICAÇÃO DE PERMISSÃO ---
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: login.php");
    exit;
}

if($_SESSION["permissao"] != 'Administrador'){
    require_once 'includes/header.php';
    echo "<div class='alert alert-danger'>Acesso negado. Você não tem permissão para executar esta ação.</div>";
    require_once 'includes/footer.php';
    exit;
}

// --- PROCESSAMENTO DO FORMULÁRIO (quando enviado via POST) ---
if($_SERVER["REQUEST_METHOD"] == "POST"){
    // Coleta dos dados enviados pelo formulário.
    $selected_items = isset($_POST['selected_items']) ? $_POST['selected_items'] : []; // Array de IDs dos itens a serem movidos.
    $local_destino_id = $_POST['local_destino_id']; // ID do local de destino.
    $novo_responsavel_id = $_POST['novo_responsavel_id']; // ID do novo responsável pelos itens.
    $usuario_id = $_SESSION['id']; // ID do administrador que está realizando a operação.

    // Validação para garantir que todos os campos necessários foram preenchidos.
    if (empty($selected_items) || empty($local_destino_id) || empty($novo_responsavel_id)) {
        require_once 'includes/header.php';
        echo "<div class='alert alert-danger'>Por favor, selecione pelo menos um item, um local de destino e um novo responsável.</div>";
    } else {
        // --- VALIDAÇÃO: Local ou responsável devem ser diferentes ---
        // Busca dados do primeiro item para validar
        $sql_check_first = "SELECT local_id, responsavel_id FROM itens WHERE id = ?";
        $stmt_check_first = mysqli_prepare($link, $sql_check_first);
        mysqli_stmt_bind_param($stmt_check_first, "i", $selected_items[0]);
        mysqli_stmt_execute($stmt_check_first);
        $result_check_first = mysqli_stmt_get_result($stmt_check_first);
        $first_item = mysqli_fetch_assoc($result_check_first);
        mysqli_stmt_close($stmt_check_first);
        
        if ($first_item && $first_item['local_id'] == $local_destino_id && $first_item['responsavel_id'] == $novo_responsavel_id) {
            require_once 'includes/header.php';
            echo "<div class='alert alert-danger'>Não é possível movimentar: o local e o responsável são os mesmos. Altere pelo menos um deles.</div>";
            require_once 'includes/footer.php';
            exit;
        }
        
        // --- VERIFICAÇÕES DE SEGURANÇA ---
        // Verificar se os itens podem ser movimentados
        foreach ($selected_items as $item_id) {
            // 1. Verificar se o item está com status "Confirmado"
            $sql_check_status = "SELECT status_confirmacao FROM itens WHERE id = ?";
            $stmt_check_status = mysqli_prepare($link, $sql_check_status);
            mysqli_stmt_bind_param($stmt_check_status, "i", $item_id);
            mysqli_stmt_execute($stmt_check_status);
            $result_check_status = mysqli_stmt_get_result($stmt_check_status);
            $item_status = mysqli_fetch_assoc($result_check_status);
            mysqli_stmt_close($stmt_check_status);
            
            if (!$item_status) {
                require_once 'includes/header.php';
                echo "<div class='alert alert-danger'>Item com ID {$item_id} não encontrado.</div>";
                require_once 'includes/footer.php';
                exit;
            }
            
            if ($item_status['status_confirmacao'] !== 'Confirmado' && $item_status['status_confirmacao'] !== 'Nao Confirmado') {
                require_once 'includes/header.php';
                echo "<div class='alert alert-danger'>O item com ID {$item_id} não pode ser movimentado. Status atual: '{$item_status['status_confirmacao']}'. Apenas itens 'Confirmado' ou 'Nao Confirmado' podem ser movidos.</div>";
                require_once 'includes/footer.php';
                exit;
            }
            
            // 2. Verificar se o item já possui uma solicitação de movimentação pendente
            $sql_check_pending = "SELECT COUNT(*) FROM notificacoes_movimentacao WHERE item_id = ? AND status_confirmacao = 'Pendente'";
            $stmt_check_pending = mysqli_prepare($link, $sql_check_pending);
            mysqli_stmt_bind_param($stmt_check_pending, "i", $item_id);
            mysqli_stmt_execute($stmt_check_pending);
            $result_check_pending = mysqli_stmt_get_result($stmt_check_pending);
            $pending_count = mysqli_fetch_row($result_check_pending)[0];
            mysqli_stmt_close($stmt_check_pending);
            
            if ($pending_count > 0) {
                require_once 'includes/header.php';
                echo "<div class='alert alert-danger'>Este item não pode ser movimentado porque já se encontra pendente de confirmação de outro usuário.</div>";
                require_once 'includes/footer.php';
                exit;
            }
        }
        
        // --- TRANSAÇÃO DE BANCO DE DADOS ---
        mysqli_begin_transaction($link);
        try {
            foreach ($selected_items as $item_id) {
                // 1. Busca o local de origem e o responsável anterior do item.
                $sql_origem = "SELECT local_id, responsavel_id FROM itens WHERE id = ?";
                $stmt_origem = mysqli_prepare($link, $sql_origem);
                mysqli_stmt_bind_param($stmt_origem, "i", $item_id);
                mysqli_stmt_execute($stmt_origem);
                $result_origem = mysqli_stmt_get_result($stmt_origem);
                $item = mysqli_fetch_assoc($result_origem);
                $local_origem_id = $item['local_id'];
                $usuario_anterior_id = $item['responsavel_id'];
                mysqli_stmt_close($stmt_origem);

                // 2. Insere um registro na tabela `movimentacoes` para o histórico.
                $sql_mov = "INSERT INTO movimentacoes (item_id, local_origem_id, local_destino_id, usuario_id, usuario_anterior_id, usuario_destino_id) VALUES (?, ?, ?, ?, ?, ?)";
                $stmt_mov = mysqli_prepare($link, $sql_mov);
                mysqli_stmt_bind_param($stmt_mov, "iiiiii", $item_id, $local_origem_id, $local_destino_id, $usuario_id, $usuario_anterior_id, $novo_responsavel_id);
                mysqli_stmt_execute($stmt_mov);
                mysqli_stmt_close($stmt_mov);

                // 3. Atualiza o registro do item na tabela `itens` com o novo local e responsável.
                $sql_update = "UPDATE itens SET local_id = ?, responsavel_id = ?, status_confirmacao = 'Pendente' WHERE id = ?";
                $stmt_update = mysqli_prepare($link, $sql_update);
                mysqli_stmt_bind_param($stmt_update, "iii", $local_destino_id, $novo_responsavel_id, $item_id);
                mysqli_stmt_execute($stmt_update);
                mysqli_stmt_close($stmt_update);
            }

            // --- LÓGICA DE NOTIFICAÇÃO ---
            $itens_detalhes = [];
            foreach ($selected_items as $item_id) {
                // Buscar detalhes completos da movimentação (nomes de locais e usuário anterior)
                $sql_mov_details = "SELECT m.id, 
                                           lo.nome as nome_local_anterior, 
                                           ld.nome as nome_local_atual, 
                                           ua.nome as nome_responsavel_anterior
                                    FROM movimentacoes m
                                    LEFT JOIN locais lo ON m.local_origem_id = lo.id
                                    LEFT JOIN locais ld ON m.local_destino_id = ld.id
                                    LEFT JOIN usuarios ua ON m.usuario_anterior_id = ua.id
                                    WHERE m.item_id = ? 
                                    ORDER BY m.data_movimentacao DESC LIMIT 1";
                $stmt_mov_details = mysqli_prepare($link, $sql_mov_details);
                mysqli_stmt_bind_param($stmt_mov_details, "i", $item_id);
                mysqli_stmt_execute($stmt_mov_details);
                $result_mov_details = mysqli_stmt_get_result($stmt_mov_details);
                $mov_data = mysqli_fetch_assoc($result_mov_details);
                $movimentacao_id = $mov_data['id'] ?? null;
                mysqli_stmt_close($stmt_mov_details);

                if ($movimentacao_id) {
                    $sql_insert_notificacao_item = "INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id, status_confirmacao) VALUES (?, ?, ?, 'Pendente')";
                    $stmt_insert_notificacao_item = mysqli_prepare($link, $sql_insert_notificacao_item);
                    mysqli_stmt_bind_param($stmt_insert_notificacao_item, "iii", $movimentacao_id, $item_id, $novo_responsavel_id);
                    mysqli_stmt_execute($stmt_insert_notificacao_item);
                    mysqli_stmt_close($stmt_insert_notificacao_item);
                    
                    $sql_item_detalhes = "SELECT nome, patrimonio_novo, observacao FROM itens WHERE id = ?";
                    $stmt_item_detalhes = mysqli_prepare($link, $sql_item_detalhes);
                    mysqli_stmt_bind_param($stmt_item_detalhes, "i", $item_id);
                    mysqli_stmt_execute($stmt_item_detalhes);
                    $result_item_detalhes = mysqli_stmt_get_result($stmt_item_detalhes);
                    if ($item_data = mysqli_fetch_assoc($result_item_detalhes)) {
                        // Merge item data with movement data
                        $itens_detalhes[] = array_merge($item_data, [
                            'nome_responsavel_anterior' => $mov_data['nome_responsavel_anterior'] ?? 'N/A',
                            'nome_local_anterior' => $mov_data['nome_local_anterior'] ?? 'N/A',
                            'nome_local_atual' => $mov_data['nome_local_atual'] ?? 'N/A'
                        ]);
                    }
                    mysqli_stmt_close($stmt_item_detalhes);
                }
            }
            
            if (count($itens_detalhes) > 0) {
                $quantidade_itens = count($itens_detalhes);
                $mensagem_notificacao = "{$quantidade_itens} itens transferidos para você. Status: Pendente de confirmação.";
                
                $sql_notificacao = "INSERT INTO notificacoes (usuario_id, administrador_id, tipo, mensagem, status) VALUES (?, ?, 'transferencia', ?, 'Pendente')";
                if($stmt_notificacao = mysqli_prepare($link, $sql_notificacao)){
                    mysqli_stmt_bind_param($stmt_notificacao, "iis", $novo_responsavel_id, $usuario_id, $mensagem_notificacao);
                    mysqli_stmt_execute($stmt_notificacao);
                    $notificacao_id = mysqli_insert_id($link);
                    mysqli_stmt_close($stmt_notificacao);

                    $sql_insert_detalhes = "INSERT INTO notificacoes_itens_detalhes (notificacao_id, item_id, status_item) VALUES (?, ?, 'Pendente')";
                    if($stmt_insert_detalhes = mysqli_prepare($link, $sql_insert_detalhes)){
                        foreach ($selected_items as $item_id) {
                            mysqli_stmt_bind_param($stmt_insert_detalhes, "ii", $notificacao_id, $item_id);
                            mysqli_stmt_execute($stmt_insert_detalhes);
                        }
                        mysqli_stmt_close($stmt_insert_detalhes);
                    }
                }
            }

            mysqli_commit($link);

            $sql_email = "SELECT email, nome FROM usuarios WHERE id = ?";
            $stmt_email = mysqli_prepare($link, $sql_email);
            mysqli_stmt_bind_param($stmt_email, "i", $novo_responsavel_id);
            mysqli_stmt_execute($stmt_email);
            $result_email = mysqli_stmt_get_result($stmt_email);
            $user_data = mysqli_fetch_assoc($result_email);
            mysqli_stmt_close($stmt_email);

            if ($user_data && !empty($user_data['email'])) {
                $tabela_html = "<table style='width: 100%; border-collapse: collapse; margin-top: 10px;'>";
                $tabela_html .= "<thead><tr style='background-color: #f2f2f2;'>
                                    <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Item</th>
                                    <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Patrimônio</th>
                                    <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Resp. Anterior</th>
                                    <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Local Anterior</th>
                                    <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Local Atual</th>
                                    <th style='border: 1px solid #ddd; padding: 8px; text-align: left;'>Observação</th>
                                 </tr></thead>";
                $tabela_html .= "<tbody>";
                foreach ($itens_detalhes as $item) {
                    $tabela_html .= "<tr>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['nome']) . "</td>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['patrimonio_novo']) . "</td>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['nome_responsavel_anterior']) . "</td>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['nome_local_anterior']) . "</td>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['nome_local_atual']) . "</td>";
                    $tabela_html .= "<td style='border: 1px solid #ddd; padding: 8px;'>" . htmlspecialchars($item['observacao']) . "</td>";
                    $tabela_html .= "</tr>";
                }
                $tabela_html .= "</tbody></table>";

                EmailHelper::emailMovimentacaoDetalhada($user_data['email'], $user_data['nome'], $tabela_html);
            }

            header("location: movimentacoes.php");
            exit();
        } catch (Exception $e) {
            mysqli_rollback($link);
            require_once 'includes/header.php';
            echo "<div class='alert alert-danger'>Oops! Algo deu errado. " . $e->getMessage() . "</div>";
        }
    }
}
// Busca a lista de todos os locais para preencher os menus suspensos (dropdowns).
$locais = mysqli_query($link, "SELECT id, nome FROM locais ORDER BY nome ASC");
?>

<!-- Título da Página -->
<h2>Registrar Nova Movimentação</h2>

<!-- Formulário de Movimentação -->
<form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="post">
    <!-- Seleção do Local de Origem -->
    <div>
        <label for="search_local_origem_input">Local de Origem</label>
        <input type="text" id="search_local_origem_input" placeholder="Digite para buscar o local de origem..." autocomplete="off" required>
        <input type="hidden" name="local_origem_id" id="local_origem_id">
        <div id="local_origem_search_results" class="search-results"></div>
    </div>

    <!-- Container para os Itens do Local -->
    <!-- Este container será preenchido dinamicamente via JavaScript -->
    <div id="itens_do_local_container" style="margin-top: 20px;">
    </div>

    <!-- Seleção do Local de Destino -->
    <div>
        <label for="search_local_destino_input">Local de Destino</label>
        <input type="text" id="search_local_destino_input" placeholder="Digite para buscar o local de destino..." autocomplete="off" required>
        <input type="hidden" name="local_destino_id" id="local_destino_id">
        <div id="local_destino_search_results" class="search-results"></div>
    </div>

    <!-- Campo de Busca para o Novo Responsável -->
    <div>
        <label for="search_usuario_input">Novo Responsável</label>
        <input type="text" id="search_usuario_input" placeholder="Digite para buscar um responsável..." autocomplete="off" required>
        <input type="hidden" name="novo_responsavel_id" id="novo_responsavel_id"> <!-- Campo oculto para guardar o ID do usuário selecionado -->
        <div id="usuario_search_results" class="search-results"></div> <!-- Container para os resultados da busca de usuário -->
    </div>

    <!-- Botão de Submissão -->
    <div>
        <input type="submit" value="Registrar Movimentação">
    </div>
</form>

<!-- Bloco de JavaScript -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Seleciona os elementos do DOM necessários para a interatividade.
    const localOrigemInput = document.getElementById('search_local_origem_input');
    const localOrigemIdInput = document.getElementById('local_origem_id');
    const localOrigemSearchResults = document.getElementById('local_origem_search_results');
    
    const localDestinoInput = document.getElementById('search_local_destino_input');
    const localDestinoIdInput = document.getElementById('local_destino_id');
    const localDestinoSearchResults = document.getElementById('local_destino_search_results');
    
    const itensDoLocalContainer = document.getElementById('itens_do_local_container');
    const form = document.querySelector('form');
    
    let debounceLocalOrigemTimeout;
    let debounceLocalDestinoTimeout;

    /**
     * Função para buscar e exibir os itens de um determinado local.
     * @param {string} locationId - O ID do local selecionado.
     */
    function fetchItemsForLocation(locationId) {
        // Se nenhum local for selecionado, limpa o container de itens.
        if (!locationId) {
            itensDoLocalContainer.innerHTML = '';
            return;
        }
        // Faz uma chamada AJAX para a API que retorna os itens do local.
        fetch(`api/get_items_by_location.php?location_id=${locationId}`)
            .then(response => response.json())
            .then(data => {
                let html = '<h3>Itens neste Local:</h3>';
                if (data.length > 0) {
                    // Adiciona um checkbox "Selecionar Todos" para facilitar a seleção em massa.
                    html += '<div style="margin-bottom: 10px;"><input type="checkbox" id="select_all_items"> <label for="select_all_items">Selecionar Todos</label></div>';
                    html += '<div style="max-height: 200px; overflow-y: auto; border: 1px solid #ccc; padding: 10px;">';
                    // Cria um checkbox para cada item retornado.
                    data.forEach(item => {
                        html += `
                            <div style="margin-bottom: 5px;">
                                <input type="checkbox" name="selected_items[]" value="${item.id}" id="item_${item.id}">
                                <label for="item_${item.id}">${item.nome} (${item.patrimonio_novo})</label>
                            </div>
                        `;
                    });
                    html += '</div>';
                } else {
                    html += '<p>Nenhum item encontrado neste local.</p>';
                }
                // Insere o HTML gerado no container.
                itensDoLocalContainer.innerHTML = html;

                // Adiciona a funcionalidade ao checkbox "Selecionar Todos".
                const selectAllCheckbox = document.getElementById('select_all_items');
                if (selectAllCheckbox) {
                    selectAllCheckbox.addEventListener('change', function() {
                        const checkboxes = itensDoLocalContainer.querySelectorAll('input[type="checkbox"][name="selected_items[]"]');
                        checkboxes.forEach(checkbox => checkbox.checked = this.checked);
                    });
                }
            })
            .catch(error => {
                console.error('Erro ao buscar itens:', error);
                itensDoLocalContainer.innerHTML = '<p>Erro ao carregar itens.</p>';
            });
    }

    // --- LÓGICA PARA BUSCA DINÂMICA DE LOCAL DE ORIGEM ---
    localOrigemInput.addEventListener('input', function() {
        clearTimeout(debounceLocalOrigemTimeout);
        const searchTerm = this.value;
        localOrigemSearchResults.innerHTML = '';
        localOrigemIdInput.value = '';
        itensDoLocalContainer.innerHTML = ''; // Limpa itens quando muda o local

        if (searchTerm.length < 2) return;

        debounceLocalOrigemTimeout = setTimeout(() => {
            fetch(`api/search_locais.php?term=${searchTerm}`)
                .then(response => response.json())
                .then(data => {
                    if (data.length === 0) {
                        localOrigemSearchResults.innerHTML = '<div class="search-result-item">Nenhum local encontrado</div>';
                        return;
                    }
                    data.forEach(local => {
                        const div = document.createElement('div');
                        div.textContent = local.nome;
                        div.classList.add('search-result-item');
                        div.addEventListener('click', function() {
                            localOrigemInput.value = local.nome;
                            localOrigemIdInput.value = local.id;
                            localOrigemSearchResults.innerHTML = '';
                            fetchItemsForLocation(local.id);
                        });
                        localOrigemSearchResults.appendChild(div);
                    });
                })
                .catch(error => console.error('Erro ao buscar locais:', error));
        }, 300);
    });
    
    // --- LÓGICA PARA BUSCA DINÂMICA DE LOCAL DE DESTINO ---
    localDestinoInput.addEventListener('input', function() {
        clearTimeout(debounceLocalDestinoTimeout);
        const searchTerm = this.value;
        localDestinoSearchResults.innerHTML = '';
        localDestinoIdInput.value = '';

        if (searchTerm.length < 2) return;

        debounceLocalDestinoTimeout = setTimeout(() => {
            fetch(`api/search_locais.php?term=${searchTerm}`)
                .then(response => response.json())
                .then(data => {
                    if (data.length === 0) {
                        localDestinoSearchResults.innerHTML = '<div class="search-result-item">Nenhum local encontrado</div>';
                        return;
                    }
                    data.forEach(local => {
                        const div = document.createElement('div');
                        div.textContent = local.nome;
                        div.classList.add('search-result-item');
                        div.addEventListener('click', function() {
                            localDestinoInput.value = local.nome;
                            localDestinoIdInput.value = local.id;
                            localDestinoSearchResults.innerHTML = '';
                        });
                        localDestinoSearchResults.appendChild(div);
                    });
                })
                .catch(error => console.error('Erro ao buscar locais:', error));
        }, 300);
    });

    // --- LÓGICA PARA BUSCA DINÂMICA DE USUÁRIOS ---
    const searchUsuarioInput = document.getElementById('search_usuario_input');
    const usuarioSearchResults = document.getElementById('usuario_search_results');
    const novoResponsavelIdInput = document.getElementById('novo_responsavel_id');
    let debounceUserSearchTimeout; // Variável para controlar o debounce.

    // Listener para o evento 'input' no campo de busca de usuário.
    searchUsuarioInput.addEventListener('input', function() {
        clearTimeout(debounceUserSearchTimeout);
        const searchTerm = this.value;
        usuarioSearchResults.innerHTML = ''; // Limpa resultados anteriores.
        novoResponsavelIdInput.value = ''; // Limpa o ID do responsável oculto.

        // Não busca se o termo for muito curto.
        if (searchTerm.length < 2) return;

        // Debounce: Atraso de 300ms para evitar chamadas excessivas à API enquanto o usuário digita.
        debounceUserSearchTimeout = setTimeout(() => {
            fetch(`api/search_usuarios.php?term=${searchTerm}`)
                .then(response => response.json())
                .then(data => {
                    if (data.length === 0) {
                        usuarioSearchResults.innerHTML = '<div class="search-result-item">Nenhum usuário encontrado</div>';
                        return;
                    }
                    // Cria um elemento `div` para cada usuário encontrado.
                    data.forEach(user => {
                        const div = document.createElement('div');
                        div.textContent = user.nome;
                        div.classList.add('search-result-item');
                        // Adiciona um listener de clique para selecionar o usuário.
                        div.addEventListener('click', function() {
                            searchUsuarioInput.value = user.nome; // Preenche o campo de busca com o nome.
                            novoResponsavelIdInput.value = user.id; // Preenche o campo oculto com o ID.
                            usuarioSearchResults.innerHTML = ''; // Limpa os resultados.
                        });
                        usuarioSearchResults.appendChild(div);
                    });
                })
                .catch(error => console.error('Erro ao buscar usuários:', error));
        }, 300);
    });

    // --- VALIDAÇÃO ANTES DO ENVIO DO FORMULÁRIO ---
    form.addEventListener('submit', function(event) {
        // Verifica se um local de origem foi selecionado
        if (!localOrigemIdInput.value) {
            alert('Por favor, selecione um local de origem da lista de busca.');
            event.preventDefault();
            return;
        }
        // Verifica se pelo menos um item foi selecionado.
        const selectedItems = itensDoLocalContainer.querySelectorAll('input[type="checkbox"][name="selected_items[]"]:checked');
        if (selectedItems.length === 0) {
            alert('Por favor, selecione pelo menos um item para movimentar.');
            event.preventDefault();
            return;
        }
        // Verifica se um local de destino foi selecionado
        if (!localDestinoIdInput.value) {
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Seleciona os elementos do DOM necessários para a interatividade.
    const localOrigemInput = document.getElementById('search_local_origem_input');
    const localOrigemIdInput = document.getElementById('local_origem_id');
    const localOrigemSearchResults = document.getElementById('local_origem_search_results');
    
    const localDestinoInput = document.getElementById('search_local_destino_input');
    const localDestinoIdInput = document.getElementById('local_destino_id');
    const localDestinoSearchResults = document.getElementById('local_destino_search_results');
    
    const itensDoLocalContainer = document.getElementById('itens_do_local_container');
    const form = document.querySelector('form');
    
    let debounceLocalOrigemTimeout;
    let debounceLocalDestinoTimeout;

    /**
     * Função para buscar e exibir os itens de um determinado local.
     * @param {string} locationId - O ID do local selecionado.
     */
    function fetchItemsForLocation(locationId) {
        // Se nenhum local for selecionado, limpa o container de itens.
        if (!locationId) {
            itensDoLocalContainer.innerHTML = '';
            return;
        }
        // Faz uma chamada AJAX para a API que retorna os itens do local.
        fetch(`api/get_items_by_location.php?location_id=${locationId}`)
            .then(response => response.json())
            .then(data => {
                let html = '<h3>Itens neste Local:</h3>';
                if (data.length > 0) {
                    // Adiciona um checkbox "Selecionar Todos" para facilitar a seleção em massa.
                    html += '<div style="margin-bottom: 10px;"><input type="checkbox" id="select_all_items"> <label for="select_all_items">Selecionar Todos</label></div>';
                    html += '<div style="max-height: 200px; overflow-y: auto; border: 1px solid #ccc; padding: 10px;">';
                    // Cria um checkbox para cada item retornado.
                    data.forEach(item => {
                        html += `
                            <div style="margin-bottom: 5px;">
                                <input type="checkbox" name="selected_items[]" value="${item.id}" id="item_${item.id}">
                                <label for="item_${item.id}">${item.nome} (${item.patrimonio_novo})</label>
                            </div>
                        `;
                    });
                    html += '</div>';
                } else {
                    html += '<p>Nenhum item encontrado neste local.</p>';
                }
                // Insere o HTML gerado no container.
                itensDoLocalContainer.innerHTML = html;

                // Adiciona a funcionalidade ao checkbox "Selecionar Todos".
                const selectAllCheckbox = document.getElementById('select_all_items');
                if (selectAllCheckbox) {
                    selectAllCheckbox.addEventListener('change', function() {
                        const checkboxes = itensDoLocalContainer.querySelectorAll('input[type="checkbox"][name="selected_items[]"]');
                        checkboxes.forEach(checkbox => checkbox.checked = this.checked);
                    });
                }
            })
            .catch(error => {
                console.error('Erro ao buscar itens:', error);
                itensDoLocalContainer.innerHTML = '<p>Erro ao carregar itens.</p>';
            });
    }

    // --- LÓGICA PARA BUSCA DINÂMICA DE LOCAL DE ORIGEM ---
    localOrigemInput.addEventListener('input', function() {
        clearTimeout(debounceLocalOrigemTimeout);
        const searchTerm = this.value;
        localOrigemSearchResults.innerHTML = '';
        localOrigemIdInput.value = '';
        itensDoLocalContainer.innerHTML = ''; // Limpa itens quando muda o local

        if (searchTerm.length < 2) return;

        debounceLocalOrigemTimeout = setTimeout(() => {
            fetch(`api/search_locais.php?term=${searchTerm}`)
                .then(response => response.json())
                .then(data => {
                    if (data.length === 0) {
                        localOrigemSearchResults.innerHTML = '<div class="search-result-item">Nenhum local encontrado</div>';
                        return;
                    }
                    data.forEach(local => {
                        const div = document.createElement('div');
                        div.textContent = local.nome;
                        div.classList.add('search-result-item');
                        div.addEventListener('click', function() {
                            localOrigemInput.value = local.nome;
                            localOrigemIdInput.value = local.id;
                            localOrigemSearchResults.innerHTML = '';
                            fetchItemsForLocation(local.id);
                        });
                        localOrigemSearchResults.appendChild(div);
                    });
                })
                .catch(error => console.error('Erro ao buscar locais:', error));
        }, 300);
    });
    
    // --- LÓGICA PARA BUSCA DINÂMICA DE LOCAL DE DESTINO ---
    localDestinoInput.addEventListener('input', function() {
        clearTimeout(debounceLocalDestinoTimeout);
        const searchTerm = this.value;
        localDestinoSearchResults.innerHTML = '';
        localDestinoIdInput.value = '';

        if (searchTerm.length < 2) return;

        debounceLocalDestinoTimeout = setTimeout(() => {
            fetch(`api/search_locais.php?term=${searchTerm}`)
                .then(response => response.json())
                .then(data => {
                    if (data.length === 0) {
                        localDestinoSearchResults.innerHTML = '<div class="search-result-item">Nenhum local encontrado</div>';
                        return;
                    }
                    data.forEach(local => {
                        const div = document.createElement('div');
                        div.textContent = local.nome;
                        div.classList.add('search-result-item');
                        div.addEventListener('click', function() {
                            localDestinoInput.value = local.nome;
                            localDestinoIdInput.value = local.id;
                            localDestinoSearchResults.innerHTML = '';
                        });
                        localDestinoSearchResults.appendChild(div);
                    });
                })
                .catch(error => console.error('Erro ao buscar locais:', error));
        }, 300);
    });

    // --- LÓGICA PARA BUSCA DINÂMICA DE USUÁRIOS ---
    const searchUsuarioInput = document.getElementById('search_usuario_input');
    const usuarioSearchResults = document.getElementById('usuario_search_results');
    const novoResponsavelIdInput = document.getElementById('novo_responsavel_id');
    let debounceUserSearchTimeout; // Variável para controlar o debounce.

    // Listener para o evento 'input' no campo de busca de usuário.
    searchUsuarioInput.addEventListener('input', function() {
        clearTimeout(debounceUserSearchTimeout);
        const searchTerm = this.value;
        usuarioSearchResults.innerHTML = ''; // Limpa resultados anteriores.
        novoResponsavelIdInput.value = ''; // Limpa o ID do responsável oculto.

        // Não busca se o termo for muito curto.
        if (searchTerm.length < 2) return;

        // Debounce: Atraso de 300ms para evitar chamadas excessivas à API enquanto o usuário digita.
        debounceUserSearchTimeout = setTimeout(() => {
            fetch(`api/search_usuarios.php?term=${searchTerm}`)
                .then(response => response.json())
                .then(data => {
                    if (data.length === 0) {
                        usuarioSearchResults.innerHTML = '<div class="search-result-item">Nenhum usuário encontrado</div>';
                        return;
                    }
                    // Cria um elemento `div` para cada usuário encontrado.
                    data.forEach(user => {
                        const div = document.createElement('div');
                        div.textContent = user.nome;
                        div.classList.add('search-result-item');
                        // Adiciona um listener de clique para selecionar o usuário.
                        div.addEventListener('click', function() {
                            searchUsuarioInput.value = user.nome; // Preenche o campo de busca com o nome.
                            novoResponsavelIdInput.value = user.id; // Preenche o campo oculto com o ID.
                            usuarioSearchResults.innerHTML = ''; // Limpa os resultados.
                        });
                        usuarioSearchResults.appendChild(div);
                    });
                })
                .catch(error => console.error('Erro ao buscar usuários:', error));
        }, 300);
    });

    // --- VALIDAÇÃO ANTES DO ENVIO DO FORMULÁRIO ---
    form.addEventListener('submit', function(event) {
        // Verifica se um local de origem foi selecionado
        if (!localOrigemIdInput.value) {
            alert('Por favor, selecione um local de origem da lista de busca.');
            event.preventDefault();
            return;
        }
        // Verifica se pelo menos um item foi selecionado.
        const selectedItems = itensDoLocalContainer.querySelectorAll('input[type="checkbox"][name="selected_items[]"]:checked');
        if (selectedItems.length === 0) {
            alert('Por favor, selecione pelo menos um item para movimentar.');
            event.preventDefault();
            return;
        }
        // Verifica se um local de destino foi selecionado
        if (!localDestinoIdInput.value) {
            alert('Por favor, selecione um local de destino da lista de busca.');
            event.preventDefault();
            return;
        }
        // Verifica se um novo responsável foi selecionado da busca.
        if (!novoResponsavelIdInput.value) {
            alert('Por favor, selecione um novo responsável da lista de busca.');
            event.preventDefault();
            return;
        }
        
        // Show loading overlay if validation passes
        showGlobalLoading('Registrando movimentação e enviando notificações...');
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>