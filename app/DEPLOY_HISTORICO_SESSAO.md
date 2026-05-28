# Deploy do Histórico de Entrada e Saída

## Arquivos Modificados:

### 1. **login.php** (OBRIGATÓRIO)
- Adicionado registro de entrada na sessão
- **Ação:** Substituir arquivo completo

### 2. **logout.php** (OBRIGATÓRIO) 
- Adicionado registro de saída na sessão
- **Ação:** Substituir arquivo completo

### 3. **dev_tools.php** (OBRIGATÓRIO)
- Adicionada seção de histórico de entrada/saída
- **Ação:** Substituir arquivo completo

## Script SQL para Produção:

### 4. **historico_entrada_saida.sql**
```sql
CREATE TABLE IF NOT EXISTS `usuarios_historico_sessao` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `data_entrada` timestamp NOT NULL DEFAULT current_timestamp(),
  `data_saida` timestamp NULL DEFAULT NULL,
  `duracao_sessao` int(11) NULL DEFAULT NULL COMMENT 'Duração em minutos',
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `data_entrada` (`data_entrada`),
  CONSTRAINT `usuarios_historico_sessao_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
```

## Funcionalidades Implementadas:

- ✅ **Registro de Entrada:** Automaticamente registrado no login
- ✅ **Registro de Saída:** Automaticamente registrado no logout
- ✅ **Cálculo de Duração:** Duração da sessão em minutos
- ✅ **Histórico Diário:** Visualização das sessões do dia atual
- ✅ **Status em Tempo Real:** Mostra se usuário está online/offline

## Como Funciona:

1. **Login:** Cria registro com `data_entrada`
2. **Logout:** Atualiza registro com `data_saida` e calcula `duracao_sessao`
3. **Visualização:** Mostra histórico do dia no `dev_tools.php`

## Checklist de Deploy:

- [ ] Executar `historico_entrada_saida.sql` no banco
- [ ] Substituir `login.php`
- [ ] Substituir `logout.php` 
- [ ] Substituir `dev_tools.php`
- [ ] Testar login/logout
- [ ] Verificar histórico no dev_tools.php