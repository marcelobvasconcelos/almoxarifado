<?php
require_once __DIR__ . '/../config/email_config.php';

class EmailHelper {
    
    public static function enviarEmail($para, $nome, $assunto, $corpo, $cor_tema = '#667eea') {
        require_once __DIR__ . '/smtp_class.php';
        
        $smtp = new SimpleSMTP(
            SMTP_HOST,
            SMTP_PORT,
            SMTP_USERNAME,
            SMTP_PASSWORD,
            SMTP_SECURE
        );
        
        $corpo_completo = self::getTemplate($corpo, $cor_tema);
        
        // Tenta enviar via SMTP
        if ($smtp->send($para, $assunto, $corpo_completo, SMTP_FROM_EMAIL, SMTP_FROM_NAME)) {
            @file_put_contents(__DIR__ . '/../debug_email.log', date('Y-m-d H:i:s') . " - Email enviado com sucesso para: $para\n", FILE_APPEND);
            return true;
        } else {
            @file_put_contents(__DIR__ . '/../debug_email.log', date('Y-m-d H:i:s') . " - Falha ao enviar email para $para. Erro: " . $smtp->error . "\n", FILE_APPEND);
            return false;
        }
    }
    
    private static function getTemplate($conteudo, $cor_tema = '#667eea') {
        $ano_atual = date("Y");
        $base_url = defined('BASE_URL') ? BASE_URL : 'http://localhost/inventario'; // Fallback se BASE_URL não estiver definida
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; }
                .container { max-width: 600px; margin: 0 auto; padding: 0; background-color: #ffffff; }
                .header { background: {$cor_tema}; color: white; padding: 20px; text-align: center; }
                .content { background: #f9f9f9; padding: 30px; }
                .button { display: inline-block; padding: 12px 30px; background: {$cor_tema}; color: white; text-decoration: none; border-radius: 5px; margin: 20px 0; }
                .footer { background-color: #24375c; color: #ecf0f1; padding: 20px; text-align: center; border-top: 3px solid #3498db; }
                .footer p { margin: 5px 0; }
                .footer a { color: #3498db; text-decoration: none; font-weight: bold; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>SIGAP-UAST</h1>
                    <p style='margin: 0; font-size: 14px;'>Sistema de Gestão de Almoxarifado e Patrimônio da UAST</p>
                </div>
                <div class='content'>
                    {$conteudo}
                </div>
                <div class='footer'>
                    <div style='margin-bottom: 15px;'>
                        <img src='{$base_url}/logo-devops.png' alt='Logo Devops' style='max-height: 50px;'>
                    </div>
                    <div style='font-size: 14px; line-height: 1.5;'>
                        <p style='color: #3498db; font-weight: bold;'>&copy; {$ano_atual} Controle de Patrimônio - UFRPE/UAST</p>
                        <p>Sistema desenvolvido pela <a href='https://uast.ufrpe.br/sti' target='_blank'>Seção de Tecnologia da Informação (STI-UAST)</a></p>
                        <p style='font-size: 12px; color: #bdc3c7;'>Versão 1.1 | Suporte: adm.ti.uast@ufrpe.br</p>
                    </div>
                    <div style='margin-top: 20px; font-size: 11px; color: #95a5a6; border-top: 1px solid #34495e; padding-top: 10px;'>
                        <p>Este é um email automático. Não responda.</p>
                    </div>
                </div>
            </div>
        </body>
        </html>
        ";
    }
    
    public static function emailBoasVindas($email, $nome, $senha_temporaria) {
        $assunto = "Bem-vindo ao SIGAP-UAST Sistema de Gestão de Almoxarifado e Patrimônio da UAST";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>Sua conta foi criada com sucesso no SIGAP-UAST Sistema de Gestão de Almoxarifado e Patrimônio da UAST.</p>
            <p><strong>Seus dados de acesso:</strong></p>
            <ul>
                <li><strong>Email:</strong> {$email}</li>
                <li><strong>Senha temporaria:</strong> {$senha_temporaria}</li>
            </ul>
            <p><strong>IMPORTANTE:</strong> Por seguranca, altere sua senha no primeiro acesso.</p>
            <a href='" . BASE_URL . "/login.php' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo);
    }
    
    public static function emailRecuperarSenha($email, $nome, $token) {
        $assunto = "Recuperacao de Senha - SIGAP-UAST Sistema de Gestão de Almoxarifado e Patrimônio da UAST";
        $link = BASE_URL . "/redefinir_senha.php?token=" . $token;
        
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>Recebemos uma solicitacao para redefinir sua senha.</p>
            <p>Clique no botao abaixo para criar uma nova senha:</p>
            <a href='{$link}' class='button'>Redefinir Senha</a>
            <p><strong>Este link expira em 1 hora.</strong></p>
            <p>Se voce nao solicitou esta alteracao, ignore este email.</p>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo);
    }
    
    public static function emailSenhaAlterada($email, $nome) {
        $assunto = "Senha Alterada com Sucesso";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>Sua senha foi alterada com sucesso.</p>
            <p>Se voce nao realizou esta alteracao, entre em contato com o administrador imediatamente.</p>
            <a href='" . BASE_URL . "/' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo);
    }

    public static function emailNotificacaoPatrimonio($email, $nome, $mensagem) {
        $assunto = "Nova Notificacao - Gestao de Patrimonio";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>Voce tem uma nova notificacao no modulo de Gestao de Patrimonio:</p>
            <div style='background-color: #f0f8ff; padding: 15px; border-left: 4px solid #007bff; margin: 20px 0;'>
                {$mensagem}
            </div>
            <p>Acesse o sistema para mais detalhes.</p>
            <a href='" . BASE_URL . "/' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo, '#007bff');
    }

    public static function emailNotificacaoAlmoxarifado($email, $nome, $mensagem) {
        $assunto = "Nova Solicitacao - Almoxarifado";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>Uma nova requisicao foi registrada no Almoxarifado:</p>
            <div style='background-color: #e8f5e9; padding: 15px; border-left: 4px solid #28a745; margin: 20px 0;'>
                {$mensagem}
            </div>
            <p>Por favor, verifique a solicitacao no sistema.</p>
            <a href='" . BASE_URL . "/' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo, '#28a745');
    }

    public static function emailNotificacaoEmprestimo($email, $nome, $mensagem) {
        $assunto = "Atualizacao - Emprestimos";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>Houve uma atualizacao em seus emprestimos:</p>
            <div style='background-color: #fff3e0; padding: 15px; border-left: 4px solid #ff9800; margin: 20px 0;'>
                {$mensagem}
            </div>
            <p>Verifique o status no sistema.</p>
            <a href='" . BASE_URL . "/' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo, '#ff9800');
    }

    public static function emailMovimentacaoDetalhada($email, $nome, $detalhes_html) {
        $assunto = "Movimentacao de Itens - Detalhes";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>Os seguintes itens foram movimentados para sua responsabilidade:</p>
            <div style='margin: 20px 0;'>
                {$detalhes_html}
            </div>
            <p>Por favor, acesse o sistema para confirmar o recebimento.</p>
            <a href='" . BASE_URL . "/' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo, '#007bff');
    }

    public static function emailRequisicaoAlmoxarifado($email, $nome, $tipo, $dados_requisicao) {
        $assunto = "";
        $corpo_mensagem = "";
        $cor_borda = "";
        $cor_fundo = "";

        switch ($tipo) {
            case 'criada':
                $assunto = "Requisicao Criada - Almoxarifado";
                $cor_borda = "#007bff";
                $cor_fundo = "#cce5ff";
                $corpo_mensagem = "<p>Sua requisicao #{$dados_requisicao['id']} foi <strong>CRIADA</strong> com sucesso.</p>";
                $corpo_mensagem .= "<p>Aguarde a analise do almoxarife.</p>";
                if (!empty($dados_requisicao['data_retirada'])) {
                    $data_fmt = date('d/m/Y', strtotime($dados_requisicao['data_retirada']));
                    $corpo_mensagem .= "<p><strong>Data de Retirada Solicitada:</strong> {$data_fmt}</p>";
                }

                if (!empty($dados_requisicao['itens_html'])) {
                    $corpo_mensagem .= "<div style='margin-top: 20px;'>{$dados_requisicao['itens_html']}</div>";
                }
                break;

            case 'aprovada':
                $assunto = "Requisicao Aprovada - Almoxarifado";
                $cor_borda = "#28a745";
                $cor_fundo = "#e8f5e9";
                $corpo_mensagem = "<p>Sua requisicao #{$dados_requisicao['id']} foi <strong>APROVADA</strong>.</p>";
                
                if (!empty($dados_requisicao['data_retirada'])) {
                    $data_fmt = date('d/m/Y', strtotime($dados_requisicao['data_retirada']));
                    $corpo_mensagem .= "<p><strong>Data de Retirada:</strong> {$data_fmt}</p>";
                }

                if (!empty($dados_requisicao['itens_html'])) {
                    $corpo_mensagem .= "<div style='margin-top: 20px;'>{$dados_requisicao['itens_html']}</div>";
                }
                
                $corpo_mensagem .= "<p>Voce ja pode buscar seus itens no almoxarifado na data agendada.</p>";
                break;

            case 'rejeitada':
                $assunto = "Requisicao Rejeitada - Almoxarifado";
                $cor_borda = "#dc3545";
                $cor_fundo = "#f8d7da";
                $corpo_mensagem = "<p>Sua requisicao #{$dados_requisicao['id']} foi <strong>REJEITADA</strong>.</p>";
                $corpo_mensagem .= "<p>Por favor, acesse o sistema para verificar o motivo ou entre em contato com o almoxarife.</p>";
                break;

            case 'concluida':
                $assunto = "Requisicao Concluida - Almoxarifado";
                $cor_borda = "#17a2b8";
                $cor_fundo = "#d1ecf1";
                $corpo_mensagem = "<p>Sua requisicao #{$dados_requisicao['id']} foi marcada como <strong>CONCLUIDA</strong>.</p>";
                $corpo_mensagem .= "<p>Isso significa que o processo de retirada foi finalizado.</p>";
                break;

            case 'agendada':
                $assunto = "Agendamento Atualizado - Almoxarifado";
                $cor_borda = "#007bff";
                $cor_fundo = "#cce5ff";
                $corpo_mensagem = "<p>O agendamento da sua requisicao #{$dados_requisicao['id']} foi atualizado pelo administrador.</p>";
                if (!empty($dados_requisicao['mensagem'])) {
                    $corpo_mensagem .= "<p><strong>Detalhes:</strong><br>" . nl2br($dados_requisicao['mensagem']) . "</p>";
                }
                break;

            case 'estornada':
                $assunto = "Requisicao Estornada - Almoxarifado";
                $cor_borda = "#343a40";
                $cor_fundo = "#d6d8d9";
                $corpo_mensagem = "<p>Sua requisicao #{$dados_requisicao['id']} foi <strong>ESTORNADA</strong>.</p>";
                if (!empty($dados_requisicao['mensagem'])) {
                    $corpo_mensagem .= "<div style='margin-top: 15px; padding: 10px; background-color: #fff; border: 1px solid #dee2e6; border-radius: 4px;'>" . nl2br($dados_requisicao['mensagem']) . "</div>";
                }
                break;
        }

        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <div style='background-color: {$cor_fundo}; padding: 15px; border-left: 4px solid {$cor_borda}; margin: 20px 0;'>
                {$corpo_mensagem}
            </div>
            <p>Acesse o sistema para mais detalhes.</p>
            <a href='" . BASE_URL . "/' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo, '#28a745');
    }

    public static function emailRespostaDisputa($email, $nome, $mensagem_admin, $item_nome) {
        $assunto = "Atualizacao de Disputa - Gestao de Patrimonio";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>O administrador respondeu a sua justificativa sobre o item <strong>{$item_nome}</strong>.</p>
            <p><strong>Mensagem do Administrador:</strong></p>
            <div style='background-color: #fff3cd; padding: 15px; border-left: 4px solid #ffc107; margin: 20px 0;'>
                {$mensagem_admin}
            </div>
            <p>O status do item foi alterado para <strong>Pendente</strong>. Por favor, acesse o sistema para confirmar ou rejeitar novamente.</p>
            <a href='" . BASE_URL . "/' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo, '#007bff');
    }

    public static function emailSolicitacaoInformacaoRequisicao($email, $nome, $requisicao_id, $mensagem_admin) {
        $assunto = "Solicitacao de Informacoes - Requisicao #{$requisicao_id}";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>O administrador solicitou mais informacoes sobre sua requisicao <strong>#{$requisicao_id}</strong>.</p>
            <p><strong>Mensagem do Administrador:</strong></p>
            <div style='background-color: #e3f2fd; padding: 15px; border-left: 4px solid #2196f3; margin: 20px 0;'>
                {$mensagem_admin}
            </div>
            <p>Por favor, acesse o sistema para responder.</p>
            <a href='" . BASE_URL . "/' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo, '#28a745');
    }
    public static function emailSenhaTemporariaAdmin($email, $nome, $senha_temporaria) {
        $assunto = "Nova Senha Temporaria - SIGAP-UAST";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>O administrador do sistema gerou uma nova senha temporaria para voce.</p>
            <p><strong>Sua nova senha de acesso:</strong></p>
            <div style='background-color: #f8f9fa; padding: 15px; border: 1px solid #dee2e6; font-size: 18px; font-weight: bold; text-align: center; margin: 20px 0;'>
                {$senha_temporaria}
            </div>
            <p><strong>IMPORTANTE:</strong> Por seguranca, altere sua senha imediatamente apos o login.</p>
            <a href='" . BASE_URL . "/login.php' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo);
    }
    public static function emailRegistroPendente($email, $nome) {
        $assunto = "Cadastro Realizado - Aguardando Aprovacao";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>Seu cadastro no SIGAP-UAST foi realizado com sucesso.</p>
            <p>Sua conta esta atualmente <strong>AGUARDANDO APROVACAO</strong> de um administrador.</p>
            <p>Voce recebera um novo email assim que seu acesso for liberado.</p>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo);
    }

    public static function emailCadastroAprovado($email, $nome) {
        $assunto = "Cadastro Aprovado - Bem-vindo ao SIGAP-UAST";
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>Parabens! Seu cadastro no SIGAP-UAST foi <strong>APROVADO</strong>.</p>
            <p>Agora voce ja pode acessar o sistema utilizando seu email e senha cadastrados.</p>
            <a href='" . BASE_URL . "/login.php' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo);
    }
    public static function emailDefinirSenha($email, $nome, $token) {
        $assunto = "Finalizar Cadastro - Definir Senha";
        $link = BASE_URL . "/definir_senha.php?token=" . $token;
        
        $corpo = "
            <h2>Ola, {$nome}!</h2>
            <p>Recebemos seu cadastro no SIGAP-UAST.</p>
            <p>Para concluir o processo e enviar sua conta para aprovacao, voce precisa definir sua senha.</p>
            <p>Clique no botao abaixo para criar sua senha:</p>
            <a href='{$link}' class='button'>Definir Senha</a>
            <p><strong>Este link expira em 24 horas.</strong></p>
            <p>Se voce nao realizou este cadastro, ignore este email.</p>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo);
    }

    public static function emailNovoUsuarioPendente($email_admin, $nome_admin, $nome_usuario, $email_usuario) {
        $assunto = "Novo Usuario Pendente de Aprovacao";
        $corpo = "
            <h2>Ola, {$nome_admin}!</h2>
            <p>Um novo usuario concluiu o cadastro e esta aguardando aprovacao.</p>
            <p><strong>Dados do Usuario:</strong></p>
            <ul>
                <li><strong>Nome:</strong> {$nome_usuario}</li>
                <li><strong>Email:</strong> {$email_usuario}</li>
            </ul>
            <p>Acesse o sistema para aprovar ou rejeitar este usuario.</p>
            <a href='" . BASE_URL . "/usuarios.php' class='button'>Gerenciar Usuarios</a>
        ";
        
        return self::enviarEmail($email_admin, $nome_admin, $assunto, $corpo);
    }
    public static function emailAvisoEstorno($email, $nome, $requisicao_id, $data_limite, $dias_entrega_texto) {
        $assunto = "Aviso de Devolução de Material - Requisição #{$requisicao_id}";
        $data_fmt = date('d/m/Y', strtotime($data_limite));
        
        $corpo = "
            <h2>Olá, {$nome}!</h2>
            <p>Informamos que sua requisição <strong>#{$requisicao_id}</strong> foi aprovada há 15 dias e ainda não foi retirada.</p>
            
            <div style='background-color: #fff3cd; padding: 15px; border-left: 4px solid #ffc107; margin: 20px 0;'>
                <p><strong>ATENÇÃO:</strong> Se os materiais não forem retirados até <strong>{$data_fmt}</strong>, eles serão devolvidos automaticamente ao estoque.</p>
                <p>Lembramos que o almoxarifado realiza entregas apenas nos seguintes dias: <strong>{$dias_entrega_texto}</strong>.</p>
            </div>
            
            <p>Por favor, agende sua retirada ou entre em contato com o almoxarifado o mais breve possível.</p>
            <a href='" . BASE_URL . "/' class='button'>Acessar Sistema</a>
        ";
        
        return self::enviarEmail($email, $nome, $assunto, $corpo, '#ffc107');
    }
}
?>
