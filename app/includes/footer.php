    </main>
    
    <script>
    // Função para atualizar o badge do sino de notificações
    function atualizarBadgeNotificacoes() {
        // Determina qual API usar baseado no caminho atual
        var apiUrl;
        if (window.location.pathname.includes('/emprestimo/')) {
            apiUrl = window.location.origin + '/emprestimo/api/get_notificacoes_pendentes.php';
        } else {
            apiUrl = window.location.origin + '/api/get_notificacoes_pendentes.php';
        }
        
        fetch(apiUrl)
            .then(response => {
                if (!response.ok) {
                    throw new Error('Erro na rede ou no servidor.');
                }
                return response.json();
            })
            .then(data => {
                const badge = document.querySelector('.notification-bell .notification-badge');
                if (data.count > 0) {
                    if (badge) {
                        badge.textContent = data.count;
                    } else {
                        const bell = document.querySelector('.notification-bell');
                        if (bell) {
                            const span = document.createElement('span');
                            span.className = 'notification-badge';
                            span.textContent = data.count;
                            bell.appendChild(span);
                        }
                    }
                } else {
                    if (badge) badge.remove();
                }
            })
            .catch(error => {
                console.error('Erro ao buscar notificações:', error);
            });
    }

    // Atualiza a cada 30 segundos
    setInterval(atualizarBadgeNotificacoes, 30000);
    // Atualiza ao carregar a página
    document.addEventListener('DOMContentLoaded', atualizarBadgeNotificacoes);

    // Expõe a função para ser chamada em outras partes do código
    window.atualizarBadgeNotificacoes = atualizarBadgeNotificacoes;
    
    // Padronização de comportamento dos botões btn-custom
    document.addEventListener('DOMContentLoaded', function() {
        const customButtons = document.querySelectorAll('.btn-custom');
        customButtons.forEach(function(button) {
            // Garante que botões <a> também tenham o comportamento de botão
            if (button.tagName === 'A') {
                button.addEventListener('click', function(e) {
                    // Adiciona efeito visual de clique
                    this.classList.add('btn-clicked');
                    setTimeout(() => {
                        this.classList.remove('btn-clicked');
                    }, 200);
                });
            }
        });
    });
    </script>
    
    <!-- Inclui o JavaScript do Bootstrap -->
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.5.1/dist/jquery.slim.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>

    <style>
        main {
            flex: 1;
            padding: 20px;
        }
        body:not(.almoxarifado) {
            background: linear-gradient(to bottom, var(--bg-patrimonio-claro, #e8f0fe) 0%, var(--bg-patrimonio-medio, #c8dafe) 50%, var(--bg-patrimonio-escuro, #a8caff) 100%);
            min-height: 100vh;
        }
        footer {
            background: radial-gradient(ellipse at center, var(--cor-primaria, #24375c) 1%, var(--cor-primaria-escura, #1B2D4F) 100%);
            text-align: center;
            padding: 25px 30px;
            color: #ecf0f1;
            border-top: 3px solid var(--cor-secundaria, #3498db);
            box-shadow: 0 -4px 12px rgba(0,0,0,0.15);
            margin-top: auto;
            position: relative;
        }
        footer::before {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: repeating-linear-gradient(
                90deg,
                var(--cor-secundaria, #3498db) 0px,
                var(--cor-secundaria, #3498db) 20px,
                var(--cor-destaque, #5dade2) 20px,
                var(--cor-destaque, #5dade2) 40px
            );
            animation: inventario-stripe 2s linear infinite;
        }
        body.almoxarifado footer {
            background: linear-gradient(135deg, var(--cor-primaria, #8e44ad) 0%, var(--cor-secundaria, #9b59b6) 100%);
            border-top: 3px solid var(--cor-destaque, #e67e22);
        }
        body.almoxarifado footer::before {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: repeating-linear-gradient(
                90deg,
                var(--cor-destaque, #e67e22) 0px,
                var(--cor-destaque, #e67e22) 20px,
                var(--cor-acento, #f39c12) 20px,
                var(--cor-acento, #f39c12) 40px
            );
            animation: almoxarifado-stripe 2s linear infinite;
        }
        .footer-content-wrapper {
            display: inline-flex;
            align-items: center;
            gap: 25px;
            max-width: 1200px;
            margin: 0 auto;
        }
        .footer-logo {
            max-height: 80px;
            filter: drop-shadow(0 2px 4px rgba(0,0,0,0.3));
            transition: transform 0.3s ease;
        }
        .footer-logo:hover {
            transform: scale(1.05);
        }
        .footer-info {
            text-align: left;
        }
        .footer-info p {
            margin: 5px 0;
            font-size: 0.95rem;
            line-height: 1.4;
        }
        .footer-info p:first-child {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--cor-secundaria, #3498db);
            text-shadow: 0 1px 2px rgba(0,0,0,0.2);
        }
        body.almoxarifado .footer-info p:first-child {
            color: var(--cor-acento, #f39c12);
        }
        body.almoxarifado .footer-info p:first-child::after {
            content: ' | MÓDULO ALMOXARIFADO';
            font-size: 0.85rem;
            color: var(--cor-destaque, #e67e22);
            background: var(--cor-destaque-transparente, rgba(230, 126, 34, 0.2));
            padding: 2px 8px;
            border-radius: 10px;
            margin-left: 10px;
            border: 1px solid var(--cor-destaque-transparente-border, rgba(230, 126, 34, 0.3));
        }
        .footer-info a {
            color: var(--cor-secundaria, #3498db);
            text-decoration: none;
            transition: all 0.3s ease;
            font-weight: 600;
        }
        .footer-info a:hover {
            color: var(--cor-destaque, #5dade2);
            text-shadow: 0 1px 4px var(--cor-secundaria-sombra, rgba(52, 152, 219, 0.3));
        }
        body.almoxarifado .footer-info a {
            color: var(--cor-acento, #f39c12);
        }
        body.almoxarifado .footer-info a:hover {
            color: var(--cor-acento-hover, #f1c40f);
            text-shadow: 0 1px 4px var(--cor-acento-sombra, rgba(243, 156, 18, 0.3));
        }
        @media (max-width: 768px) {
            .footer-content-wrapper {
                flex-direction: column;
                gap: 15px;
            }
            .footer-info {
                text-align: center;
            }
            .footer-logo {
                max-height: 60px;
            }
        }
    </style>
    <footer>
        <div class="footer-content-wrapper">
            <img src="/logo-devops.png" alt="Logo Devops" class="footer-logo">
            <div class="footer-info">
                <p>&copy; <?php echo date("Y"); ?> Controle de Patrimônio - UFRPE/UAST</p>
                <p>Sistema desenvolvido pela <a href="https://uast.ufrpe.br/sti" target="_blank">Seção de Tecnologia da Informação (STI-UAST)</a></p>
                <p style="font-size: 0.85rem; color: #95a5a6; margin-top: 8px;">Versão 1.1 | Suporte: adm.ti.uast@ufrpe.br</p>
            </div>
        </div>
    </footer>
        <script>
        // Intercept forms that quickly confirm recebimento to provide immediate UI feedback
        document.addEventListener('DOMContentLoaded', function(){
            console.log('Script de confirmação carregado, encontrados ' + document.querySelectorAll('form.fast-confirm-form').length + ' formulários');
            
            document.querySelectorAll('form.fast-confirm-form').forEach(function(form, index){
                console.log('Configurando formulário #' + index + ' com ID: ' + (form.getAttribute('data-emprestimo-id') || 'não definido'));
                
                form.addEventListener('submit', function(e){
                    console.log('Evento submit capturado para formulário com empréstimo ID: ' + 
                        form.getAttribute('data-emprestimo-id'));
                    
                    e.preventDefault();
                    var submitBtn = form.querySelector('button[type=submit]');
                    if(submitBtn) {
                        submitBtn.disabled = true;
                        submitBtn.innerText = 'Processando...';
                    }
                    
                    // Send via fetch so we can update UI without navigating
                    var formData = new FormData(form);
                    fetch(form.action, { 
                        method: 'POST', 
                        body: formData, 
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                        .then(function(resp){
                            console.log('Resposta recebida, status:', resp.status);
                            // Expect JSON when called via AJAX
                            var ct = resp.headers.get('Content-Type') || '';
                            if(ct.indexOf('application/json') !== -1){
                                console.log('Tipo de conteúdo é JSON, processando...');
                                return resp.json();
                            } else {
                                console.log('Tipo de conteúdo NÃO é JSON:', ct);
                                return resp.text();
                            }
                        })
                        .then(function(data){
                            console.log('Dados recebidos:', data);
                            // If server sent JSON success response
                            if(data && data.success){
                                console.log('Confirmação bem sucedida para empréstimo ID:', data.emprestimo_id);
                                if(submitBtn){
                                    submitBtn.innerText = 'Confirmado';
                                    submitBtn.classList.remove('btn-primary');
                                    submitBtn.classList.add('btn-secondary');
                                    submitBtn.disabled = true;
                                }
                                // Remove/disable the form to avoid the button reappearing after a reload
                                try { form.remove(); } catch(e){}
                            } else if(typeof data === 'object' && data.msg) {
                                console.log('Resposta do servidor:', data.msg);
                                if(data.msg === 'Permissão negada') {
                                    alert('Você não tem permissão para confirmar este recebimento.');
                                    if(submitBtn) {
                                        submitBtn.innerText = 'Recebi';
                                        submitBtn.disabled = false;
                                    }
                                } else {
                                    // Fallback: reload the page to let server-side redirect happen
                                    window.location.reload();
                                }
                            } else if(typeof data === 'string' && (data.indexOf('confirmado') !== -1 || data.indexOf('Devolvido') !== -1)){
                                if(submitBtn){
                                    submitBtn.innerText = 'Confirmado';
                                    submitBtn.classList.remove('btn-primary');
                                    submitBtn.classList.add('btn-secondary');
                                    submitBtn.disabled = true;
                                }
                                try { form.remove(); } catch(e){}
                            } else {
                                console.log('Resposta inesperada, recarregando página');
                                // Fallback: reload the page to let server-side redirect happen
                                window.location.reload();
                            }
                        })
                        .catch(function(error){
                            console.error('Erro na requisição:', error);
                            if(submitBtn) {
                                submitBtn.innerText = 'Recebi';
                                submitBtn.disabled = false;
                            }
                            // Fallback: reload the page
                            window.location.reload();
                        });
                });
            });
        });
        </script>
        <!-- Modal global para exibir justificativas -->
        <div class="modal fade" id="justificativaModal" tabindex="-1" role="dialog" aria-labelledby="justificativaModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="justificativaModalLabel">Justificativa</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Fechar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body" id="justificativaModalBody" style="white-space: pre-wrap;"></div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                    </div>
                </div>
            </div>
        </div>

        <script>
        // Função reutilizável para abrir o modal com a justificativa
        function showJustificativa(title, text) {
                try {
                        var label = document.getElementById('justificativaModalLabel');
                        var body = document.getElementById('justificativaModalBody');
                        label.textContent = title || 'Justificativa';
                        // text may contain newlines; set as textContent to avoid XSS then replace newlines with <br>
                        var safe = String(text || '');
                        // escape HTML then replace newlines
                        var esc = safe.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                        body.innerHTML = esc.replace(/\r?\n/g, '<br>');
                        $('#justificativaModal').modal('show');
                } catch (e) {
                        alert(text);
                }
        }
        </script>
        <style>
        /* Garantir que modais fiquem acima do header (header usa z-index alto) */
        #justificativaModal {
            z-index: 20000 !important;
        }
        #justificativaModal .modal-dialog {
            z-index: 20001 !important;
        }
        .modal-backdrop {
            z-index: 19990 !important;
        }
        </style>
    <!-- Global Loading Overlay -->
    <div id="global-loading-overlay" style="display: none;">
        <div class="spinner"></div>
        <div id="global-loading-message">Processando...</div>
        <div style="font-size: 0.9em; margin-top: 5px;">Por favor, aguarde.</div>
    </div>

    <style>
        #global-loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 99999;
            justify-content: center;
            align-items: center;
            flex-direction: column;
            color: white;
        }
        #global-loading-overlay .spinner {
            border: 5px solid #f3f3f3;
            border-top: 5px solid #3498db;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            animation: spin 1s linear infinite;
            margin-bottom: 15px;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>

    <script>
        function showGlobalLoading(message) {
            if(message) {
                document.getElementById('global-loading-message').innerText = message;
            }
            document.getElementById('global-loading-overlay').style.display = 'flex';
        }

        // Expose to window
        window.showGlobalLoading = showGlobalLoading;
    </script>
</body>
</html>
