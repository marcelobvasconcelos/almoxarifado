# Guia de Configuração de Email

## Estratégia de Implementação

### 1. Funcionalidades Implementadas

- ✅ Email de boas-vindas ao criar usuário
- ✅ Email de recuperação de senha com token
- ✅ Email de confirmação de alteração de senha

### 2. Configuração SMTP

#### Opção 1: Gmail (Desenvolvimento)

1. Acesse: https://myaccount.google.com/apppasswords
2. Crie uma senha de app
3. Configure em `config/email_config.php`:

```php
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'seu-email@gmail.com');
define('SMTP_PASSWORD', 'senha-app-gerada');
define('SMTP_SECURE', 'tls');
```

#### Opção 2: Servidor Próprio (Produção)

```php
define('SMTP_HOST', 'mail.seudominio.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'noreply@seudominio.com');
define('SMTP_PASSWORD', 'sua-senha');
define('SMTP_SECURE', 'tls');
```

### 3. Banco de Dados

Execute o script SQL:

```bash
mysql -u root inventario < bd/adicionar_tokens_recuperacao.sql
```

### 4. Configuração do PHP

Edite `php.ini`:

```ini
[mail function]
SMTP = smtp.gmail.com
smtp_port = 587
sendmail_from = seu-email@gmail.com
```

Reinicie o Apache.

### 5. Fluxo de Uso

#### Cadastro de Usuário
1. Admin cria usuário em `usuario_add.php`
2. Sistema gera senha temporária
3. Email automático enviado com credenciais
4. Usuário recebe email e faz primeiro login

#### Recuperação de Senha
1. Usuário acessa `esqueceu_senha.php`
2. Informa nome e email
3. Sistema gera token válido por 1 hora
4. Email enviado com link de redefinição
5. Usuário clica no link e define nova senha
6. Email de confirmação enviado

### 6. Segurança

- Tokens expiram em 1 hora
- Senhas com hash bcrypt
- Tokens únicos e aleatórios (64 caracteres)
- Validação de email e nome
- Limpeza automática de tokens após uso

### 7. Testes

```php
// Testar envio de email
require_once 'includes/email_helper.php';
$teste = EmailHelper::enviarEmail(
    'seu-email@teste.com',
    'Teste',
    'Assunto Teste',
    '<p>Corpo do email</p>'
);
echo $teste ? 'Sucesso' : 'Falha';
```

### 8. Troubleshooting

**Erro: "Could not authenticate"**
- Verifique senha de app do Gmail
- Confirme que 2FA está ativo

**Erro: "Connection refused"**
- Verifique firewall
- Confirme porta SMTP (587 ou 465)

**Email não chega**
- Verifique spam
- Valide configuração SMTP
- Teste com outro provedor

### 9. Próximas Melhorias

- [ ] Notificações de transferência de itens
- [ ] Alertas de itens pendentes
- [ ] Relatórios periódicos por email
- [ ] Confirmação de empréstimos
- [ ] Lembretes de devolução
