# Instruções para Ativar Funcionalidade de Usuários Online

## Problema Identificado
A funcionalidade de usuários online no `dev_tools.php` não estava funcionando porque:
1. Faltava o include do arquivo `functions.php`
2. A estrutura do banco de dados não tinha as tabelas/colunas necessárias

## Correções Aplicadas

### 1. Correção do arquivo dev_tools.php
✅ **CORRIGIDO** - Adicionado `require_once __DIR__ . '/includes/functions.php';`

### 2. Correção do arquivo header.php
✅ **CORRIGIDO** - Adicionado código para atualizar `last_activity_timestamp` a cada carregamento de página

## Próximos Passos Necessários

### 1. Executar Script SQL
Execute o arquivo `update_online_users.sql` no seu banco de dados para:
- Adicionar coluna `last_activity_timestamp` na tabela `usuarios`
- Criar tabela `login_logs` para histórico de logins

### 2. Testar a Funcionalidade
1. Acesse: `http://localhost/inventario/test_online_users.php`
2. Verifique se as tabelas foram criadas corretamente
3. Faça login com diferentes usuários para testar

### 3. Verificar no dev_tools.php
1. Faça login com um usuário Dev
2. Acesse: `http://localhost/inventario/dev_tools.php`
3. Verifique se a seção "Usuários Online" está funcionando
4. Teste o botão "Atualizar" para ver se a API funciona

## Arquivos Modificados
- ✅ `dev_tools.php` - Adicionado include do functions.php
- ✅ `includes/header.php` - Adicionado update do timestamp de atividade
- ✅ `update_online_users.sql` - Script para atualizar banco de dados
- ✅ `test_online_users.php` - Arquivo de teste

## Como Funciona
1. A cada carregamento de página, o `header.php` atualiza o `last_activity_timestamp` do usuário
2. A função `get_online_users()` busca usuários com atividade nos últimos 5 minutos
3. O `dev_tools.php` exibe a lista de usuários online
4. A API `get_online_users.php` permite atualizar a lista via AJAX

## Verificação Final
Após executar o SQL, acesse o arquivo de teste para confirmar que tudo está funcionando corretamente.