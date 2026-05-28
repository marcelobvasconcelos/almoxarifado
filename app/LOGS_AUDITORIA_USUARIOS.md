# Sistema de Logs de Auditoria de Usuários

## Visão Geral
Sistema de auditoria que registra todas as ações realizadas em usuários (aprovação, rejeição, edição). Visível apenas para o perfil **Dev**.

## Arquivos Criados/Modificados

### Novos Arquivos
1. `bd/criar_tabela_usuarios_logs.sql` - Script SQL para criar tabela
2. `usuario_logs.php` - Página de visualização de logs (apenas Dev)
3. `LOGS_AUDITORIA_USUARIOS.md` - Esta documentação

### Arquivos Modificados
1. `usuarios.php` - Registro de logs ao aprovar/rejeitar + botão de logs
2. `usuario_edit.php` - Registro de logs ao editar + campo motivo

## Estrutura da Tabela

```sql
usuarios_logs:
- id (PK)
- usuario_id (FK → usuarios.id)
- acao (aprovado, rejeitado, editado, pendente)
- campo_alterado (nome, email, permissao, status)
- valor_anterior
- valor_novo
- motivo
- executado_por (FK → usuarios.id)
- data_acao (timestamp)
```

## Ações Registradas

### 1. Aprovação de Usuário
- **Ação:** `aprovado`
- **Campo:** `status`
- **Valor Novo:** `aprovado`
- **Executado por:** Admin/Almoxarife/Dev

### 2. Rejeição de Usuário
- **Ação:** `rejeitado`
- **Campo:** `status`
- **Valor Novo:** `rejeitado`
- **Executado por:** Admin/Almoxarife/Dev

### 3. Marcar como Pendente
- **Ação:** `pendente`
- **Campo:** `status`
- **Valor Novo:** `pendente`
- **Executado por:** Admin/Dev

### 4. Edição de Nome
- **Ação:** `editado`
- **Campo:** `nome`
- **Valor Anterior:** Nome antigo
- **Valor Novo:** Nome novo
- **Motivo:** Opcional
- **Executado por:** Admin/Dev

### 5. Edição de Email
- **Ação:** `editado`
- **Campo:** `email`
- **Valor Anterior:** Email antigo
- **Valor Novo:** Email novo
- **Motivo:** Opcional
- **Executado por:** Admin/Dev

### 6. Alteração de Permissão
- **Ação:** `editado`
- **Campo:** `permissao`
- **Valor Anterior:** ID da permissão antiga
- **Valor Novo:** ID da permissão nova
- **Motivo:** Opcional
- **Executado por:** Admin/Dev

## Como Usar

### Para Dev

1. **Acessar Logs:**
   - Ir em "Usuários"
   - Clicar no botão roxo com ícone de relógio (📜) ao lado de qualquer usuário
   - Visualizar histórico completo de ações

2. **Informações Exibidas:**
   - Data e hora da ação
   - Tipo de ação (badge colorido)
   - Campo alterado
   - Valor anterior
   - Valor novo
   - Motivo (se informado)
   - Quem executou a ação

### Para Admin ao Editar Usuário

1. Acessar edição de usuário
2. Fazer alterações necessárias
3. **Opcional:** Preencher campo "Motivo da Edição"
4. Salvar

## Deploy em Produção

### Passo 1: Executar SQL
```bash
mysql -u root -p inventario_db < bd/criar_tabela_usuarios_logs.sql
```

### Passo 2: Enviar Arquivos
1. `usuarios.php`
2. `usuario_edit.php`
3. `usuario_logs.php`

### Passo 3: Testar
1. Login como Dev
2. Aprovar um usuário pendente
3. Editar um usuário
4. Clicar no botão de logs
5. Verificar se os logs aparecem

## Consultas SQL Úteis

### Ver todos os logs
```sql
SELECT l.*, u1.nome as usuario, u2.nome as executado_por
FROM usuarios_logs l
JOIN usuarios u1 ON l.usuario_id = u1.id
JOIN usuarios u2 ON l.executado_por = u2.id
ORDER BY l.data_acao DESC;
```

### Logs de um usuário específico
```sql
SELECT * FROM usuarios_logs 
WHERE usuario_id = 123 
ORDER BY data_acao DESC;
```

### Logs de aprovações/rejeições
```sql
SELECT l.*, u.nome as usuario
FROM usuarios_logs l
JOIN usuarios u ON l.usuario_id = u.id
WHERE l.acao IN ('aprovado', 'rejeitado')
ORDER BY l.data_acao DESC;
```

### Logs de edições com motivo
```sql
SELECT l.*, u.nome as usuario
FROM usuarios_logs l
JOIN usuarios u ON l.usuario_id = u.id
WHERE l.acao = 'editado' AND l.motivo IS NOT NULL
ORDER BY l.data_acao DESC;
```

## Segurança

- ✅ Apenas Dev pode visualizar logs
- ✅ Logs não podem ser editados ou excluídos via interface
- ✅ Cascade delete: se usuário for excluído, logs também são
- ✅ Registro automático de quem executou cada ação

## Melhorias Futuras

- [ ] Exportar logs em CSV/PDF
- [ ] Filtros por data, ação, executado por
- [ ] Dashboard com estatísticas de logs
- [ ] Notificação quando Dev é editado
- [ ] Logs de tentativas de login
- [ ] Logs de alteração de senha
