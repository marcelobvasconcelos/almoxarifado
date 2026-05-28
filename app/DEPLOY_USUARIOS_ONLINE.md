# Deploy da Funcionalidade de Usuários Online

## Arquivos que devem ser copiados para produção:

### 1. **includes/functions.php** (OBRIGATÓRIO)
- Contém as funções `get_online_users()` e `is_online()`
- **Ação:** Copiar o arquivo completo para produção

### 2. **includes/header.php** (OBRIGATÓRIO)
- Contém o código para atualizar `last_activity_timestamp`
- **Ação:** Copiar o arquivo completo para produção

### 3. **api/get_online_users.php** (OBRIGATÓRIO)
- API para atualização AJAX dos usuários online
- **Ação:** Copiar o arquivo completo para produção

### 4. **dev_tools.php** (OBRIGATÓRIO)
- Página principal com a funcionalidade
- **Ação:** Copiar o arquivo completo para produção

## Scripts SQL para executar em produção:

### 5. **update_online_users.sql**
```sql
-- Adicionar coluna last_activity_timestamp na tabela usuarios
ALTER TABLE `usuarios` 
ADD COLUMN `last_activity_timestamp` TIMESTAMP NULL DEFAULT NULL;

-- Criar tabela login_logs para histórico de logins
CREATE TABLE IF NOT EXISTS `login_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `login_timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `login_timestamp` (`login_timestamp`),
  CONSTRAINT `login_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Atualizar last_activity_timestamp para usuários existentes (opcional)
UPDATE `usuarios` SET `last_activity_timestamp` = NOW() WHERE `status` = 'aprovado';
```

## Checklist de Deploy:

- [ ] Copiar `includes/functions.php`
- [ ] Copiar `includes/header.php` 
- [ ] Copiar `api/get_online_users.php`
- [ ] Copiar `dev_tools.php`
- [ ] Executar script SQL no banco de produção
- [ ] Testar funcionalidade com usuário Dev
- [ ] Verificar se usuários aparecem online após navegar no sistema

## Verificação Pós-Deploy:

1. Faça login com usuário Dev
2. Acesse `/dev_tools.php`
3. Verifique se a seção "Usuários Online" aparece
4. Navegue por algumas páginas do sistema
5. Clique no botão "Atualizar" para ver se aparece seu nome