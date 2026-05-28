# Guia de Deploy para Produção

## 📋 Checklist Pré-Deploy

- [ ] Backup completo do banco de dados
- [ ] Backup dos arquivos atuais
- [ ] Ambiente de produção acessível
- [ ] Acesso de administrador ao sistema

## 📦 Arquivos para Deploy

### Arquivos Modificados (5 arquivos):

```
1. inventario/item_add.php
2. inventario/patrimonio_add.php
3. inventario/movimentacao_add.php
4. inventario/api/movimentar_itens.php
5. inventario/dashboard.php
```

### Arquivo de Correção (1 arquivo - temporário):

```
6. inventario/corrigir_notificacoes_pendentes.php
```

## 🚀 Procedimento de Deploy

### Passo 1: Backup
```bash
# Backup do banco de dados
mysqldump -u usuario -p nome_banco > backup_antes_deploy_$(date +%Y%m%d_%H%M%S).sql

# Backup dos arquivos
cp item_add.php item_add.php.backup
cp patrimonio_add.php patrimonio_add.php.backup
cp movimentacao_add.php movimentacao_add.php.backup
cp api/movimentar_itens.php api/movimentar_itens.php.backup
cp dashboard.php dashboard.php.backup
```

### Passo 2: Upload dos Arquivos

Envie os 6 arquivos para o servidor de produção:

```bash
# Via FTP/SFTP ou Git
scp item_add.php usuario@servidor:/caminho/inventario/
scp patrimonio_add.php usuario@servidor:/caminho/inventario/
scp movimentacao_add.php usuario@servidor:/caminho/inventario/
scp api/movimentar_itens.php usuario@servidor:/caminho/inventario/api/
scp dashboard.php usuario@servidor:/caminho/inventario/
scp corrigir_notificacoes_pendentes.php usuario@servidor:/caminho/inventario/
```

### Passo 3: Executar Script de Correção

1. Acesse: `https://seu-dominio.com/inventario/corrigir_notificacoes_pendentes.php`
2. Revise o resumo de itens que serão corrigidos
3. Clique em "Sim, Criar Notificações"
4. Aguarde a conclusão
5. **IMPORTANTE:** Delete o arquivo após a execução:
   ```bash
   rm corrigir_notificacoes_pendentes.php
   ```

### Passo 4: Testes Pós-Deploy

Execute os seguintes testes:

#### Teste 1: Criar Item Individual
- [ ] Acesse `item_add.php`
- [ ] Crie um item com responsável diferente de você
- [ ] Verifique se o item fica com status "Pendente"
- [ ] Verifique se o responsável recebeu notificação

#### Teste 2: Criar Itens em Lote
- [ ] Acesse `patrimonio_add.php`
- [ ] Crie 2-3 itens em lote com responsável diferente
- [ ] Verifique se todos ficam "Pendente"
- [ ] Verifique se o responsável recebeu notificação

#### Teste 3: Movimentar via Formulário
- [ ] Acesse `movimentacao_add.php`
- [ ] Transfira um item confirmado para outro responsável
- [ ] Verifique se fica "Pendente"
- [ ] Verifique se o novo responsável recebeu notificação

#### Teste 4: Movimentar Selecionados
- [ ] Acesse `itens.php`
- [ ] Selecione 2-3 itens confirmados
- [ ] Clique em "Movimentar Selecionados"
- [ ] Escolha novo local e responsável
- [ ] Verifique se ficam "Pendente"
- [ ] Verifique se o responsável recebeu notificação

#### Teste 5: Dashboard
- [ ] Acesse `dashboard.php`
- [ ] Verifique se a contagem de "Notificações Pendentes" está correta
- [ ] Compare com a query:
  ```sql
  SELECT COUNT(*) FROM itens WHERE status_confirmacao = 'Pendente' AND estado != 'Excluido';
  ```

### Passo 5: Verificação Final

Execute estas queries para confirmar que está tudo sincronizado:

```sql
-- 1. Verificar itens com status diferente da notificação
SELECT COUNT(*) as total_dessincronizados
FROM itens i
JOIN notificacoes_movimentacao nm ON i.id = nm.item_id
WHERE i.status_confirmacao != nm.status_confirmacao;
-- Resultado esperado: 0

-- 2. Verificar itens pendentes sem notificação (após correção)
SELECT COUNT(*) as total_sem_notificacao
FROM itens i
WHERE i.status_confirmacao = 'Pendente'
AND i.estado != 'Excluido'
AND NOT EXISTS (
    SELECT 1 FROM notificacoes_itens_detalhes nid
    JOIN notificacoes n ON nid.notificacao_id = n.id
    WHERE nid.item_id = i.id AND n.status = 'Pendente'
);
-- Resultado esperado: 0 (após executar o script de correção)

-- 3. Verificar total de itens pendentes
SELECT COUNT(*) as total_pendentes
FROM itens
WHERE status_confirmacao = 'Pendente'
AND estado != 'Excluido';
-- Este número deve aparecer no dashboard
```

## ⚠️ Problemas Comuns

### Problema 1: "Milhares de resultados" na query de verificação
**Causa:** Itens antigos criados antes da implementação das notificações
**Solução:** Execute o script `corrigir_notificacoes_pendentes.php`

### Problema 2: Dashboard não atualiza a contagem
**Causa:** Cache do navegador
**Solução:** Limpe o cache (Ctrl+F5) ou teste em aba anônima

### Problema 3: Notificações não aparecem
**Causa:** Arquivo não foi enviado corretamente
**Solução:** Verifique se todos os 5 arquivos foram enviados

## 🔄 Rollback (Se Necessário)

Se algo der errado, restaure os backups:

```bash
# Restaurar arquivos
cp item_add.php.backup item_add.php
cp patrimonio_add.php.backup patrimonio_add.php
cp movimentacao_add.php.backup movimentacao_add.php
cp api/movimentar_itens.php.backup api/movimentar_itens.php
cp dashboard.php.backup dashboard.php

# Restaurar banco de dados
mysql -u usuario -p nome_banco < backup_antes_deploy_YYYYMMDD_HHMMSS.sql
```

## ✅ Checklist Pós-Deploy

- [ ] Todos os 5 arquivos foram enviados
- [ ] Script de correção foi executado
- [ ] Script de correção foi deletado
- [ ] Todos os 5 testes foram realizados com sucesso
- [ ] Queries de verificação retornaram 0
- [ ] Dashboard mostra contagem correta
- [ ] Backups foram mantidos em local seguro

## 📞 Suporte

Se encontrar problemas:
1. Verifique os logs de erro do PHP
2. Execute as queries de verificação
3. Revise o checklist pós-deploy
4. Se necessário, faça rollback e investigue

## 📝 Notas Importantes

- ✓ O script de correção deve ser executado **apenas UMA VEZ**
- ✓ Delete o script após a execução
- ✓ Mantenha os backups por pelo menos 30 dias
- ✓ Monitore o sistema nas primeiras 24h após o deploy
- ✓ Itens antigos com status "Confirmado" não serão afetados
- ✓ Apenas itens com status "Pendente" receberão notificações
