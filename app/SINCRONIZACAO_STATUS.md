# Sincronização de Status - Sistema de Inventário

## Visão Geral
O sistema mantém sincronização automática entre os status de itens e notificações em todas as operações.

## Tabelas Envolvidas

### 1. itens
- Campo: `status_confirmacao`
- Valores: 'Pendente', 'Confirmado', 'Nao Confirmado'

### 2. notificacoes_movimentacao
- Campo: `status_confirmacao`
- Valores: 'Pendente', 'Confirmado', 'Nao Confirmado'

### 3. notificacoes
- Campo: `status`
- Valores: 'Pendente', 'Confirmado'

## Arquivos que Alteram Status

### 1. notificacoes_usuario.php ✓
**Ações do Usuário:**

#### Confirmar Item (Individual)
```php
// Linha 107
UPDATE itens SET status_confirmacao = 'Confirmado' WHERE id = ?
UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado' WHERE id = ?
```

#### Não Confirmar Item (Individual)
```php
// Linha 119
UPDATE itens SET status_confirmacao = 'Nao Confirmado' WHERE id = ?
UPDATE notificacoes_movimentacao SET status_confirmacao = 'Nao Confirmado' WHERE id = ?
```

#### Confirmar em Massa
```php
// Linha 33
UPDATE itens SET status_confirmacao = 'Confirmado' WHERE id = ? AND responsavel_id = ?
UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado' WHERE item_id = ?
```

#### Rejeitar em Massa
```php
// Linha 48
UPDATE itens SET status_confirmacao = 'Nao Confirmado' WHERE id = ? AND responsavel_id = ?
UPDATE notificacoes_movimentacao SET status_confirmacao = 'Nao Confirmado' WHERE item_id = ?
```

### 2. notificacoes_admin.php ✓
**Ações do Administrador:**

#### Responder ao Usuário (Individual)
```php
// Linha 29
UPDATE itens SET status_confirmacao = 'Pendente' WHERE id = ?
UPDATE notificacoes_movimentacao SET status_confirmacao = 'Pendente' WHERE id = ?
```

#### Desfazer Movimentação (Individual)
```php
// Linha 58
UPDATE itens SET status_confirmacao = 'Confirmado' WHERE id = ?
UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado' WHERE id = ?
```

#### Desfazer em Massa
```php
// Linha 244
UPDATE itens SET status_confirmacao = 'Confirmado' WHERE id = ?
UPDATE notificacoes_movimentacao SET status_confirmacao = 'Confirmado' WHERE id = ?
```

#### Responder em Massa
```php
// Linha 260
UPDATE itens SET status_confirmacao = 'Pendente' WHERE id = ?
UPDATE notificacoes_movimentacao SET status_confirmacao = 'Pendente' WHERE id = ?
```

#### Reatribuir Item
```php
// Linha 280
UPDATE itens SET status_confirmacao = 'Pendente' WHERE id = ?
// Cria nova notificação com status 'Pendente'
```

### 3. item_add.php ✓
**Criação de Item:**
```php
// Linha 147
$status_confirmacao = ($responsavel_id == $_SESSION['id']) ? 'Confirmado' : 'Pendente';

// Linha 149 - Insere item com status
INSERT INTO itens (..., status_confirmacao) VALUES (..., ?)

// Linha 158 - Cria movimentação com mesmo status
INSERT INTO movimentacoes (..., status_confirmacao) VALUES (..., ?)

// Linha 163 - Cria notificação de movimentação
INSERT INTO notificacoes_movimentacao (..., status_confirmacao) VALUES (..., ?)

// Linha 168 - Cria notificação geral
INSERT INTO notificacoes (..., status) VALUES (..., 'Pendente')
```

### 4. patrimonio_add.php ✓
**Criação em Lote:**
```php
// Linha 289
$status_confirmacao = ($responsavel_id === $usuario_logado_id) ? 'Confirmado' : 'Pendente';

// Linha 293 - Insere itens com status
INSERT INTO itens (..., status_confirmacao) VALUES (..., ?)

// Linha 310 - Cria movimentações
INSERT INTO movimentacoes (..., status_confirmacao) VALUES (..., ?)

// Linha 318 - Cria notificações de movimentação
INSERT INTO notificacoes_movimentacao (..., status_confirmacao) VALUES (..., 'Pendente')

// Linha 345 - Cria notificação geral
INSERT INTO notificacoes (..., status) VALUES (..., 'Pendente')
```

### 5. movimentacao_add.php ✓
**Transferência de Itens:**
```php
// Linha 109
UPDATE itens SET status_confirmacao = 'Pendente' WHERE id = ?

// Linha 127 - Cria notificação de movimentação
INSERT INTO notificacoes_movimentacao (..., status_confirmacao) VALUES (..., 'Pendente')

// Linha 145 - Cria notificação geral
INSERT INTO notificacoes (..., status) VALUES (..., 'Pendente')
```

### 6. api/movimentar_itens.php ✓
**Movimentar Selecionados (Bulk):**
```php
// Linha 93
UPDATE itens SET status_confirmacao = 'Pendente' WHERE id = ?

// Linha 103 - Cria notificação de movimentação
INSERT INTO notificacoes_movimentacao (..., status_confirmacao) VALUES (..., 'Pendente')

// Linha 117 - Cria notificação geral
INSERT INTO notificacoes (..., status) VALUES (..., 'Pendente')

// Linha 124 - Vincula itens à notificação
INSERT INTO notificacoes_itens_detalhes (notificacao_id, item_id, status_item) VALUES (?, ?, 'Pendente')
```

## Regras de Sincronização

### Regra 1: Criação de Item
- Se responsável = criador → Status: 'Confirmado'
- Se responsável ≠ criador → Status: 'Pendente'
- Notificação só é criada se status = 'Pendente'

### Regra 2: Transferência de Item
- Item sempre fica 'Pendente' após transferência
- Notificação de movimentação é criada com status 'Pendente'
- Notificação geral é criada para o novo responsável

### Regra 3: Confirmação pelo Usuário
- Item: 'Pendente' → 'Confirmado'
- Notificação de movimentação: 'Pendente' → 'Confirmado'
- Notificação geral: 'Pendente' → 'Confirmado'

### Regra 4: Rejeição pelo Usuário
- Item: 'Pendente' → 'Nao Confirmado'
- Notificação de movimentação: 'Pendente' → 'Nao Confirmado'
- Justificativa é registrada no histórico

### Regra 5: Resposta do Admin
- Item: 'Nao Confirmado' → 'Pendente'
- Notificação de movimentação: 'Nao Confirmado' → 'Pendente'
- Resposta é registrada no histórico

### Regra 6: Desfazer Movimentação
- Item: qualquer status → 'Confirmado'
- Notificação de movimentação: qualquer status → 'Confirmado'
- Item retorna ao responsável anterior

## Dashboard

### Contagem de Notificações Pendentes
```php
// Para não-administradores
SELECT COUNT(*) FROM itens 
WHERE responsavel_id = ? 
AND status_confirmacao = 'Pendente'

// Para administradores
SELECT COUNT(*) FROM itens 
WHERE status_confirmacao = 'Pendente'
```

## Verificação de Sincronização

Para verificar se todos os itens estão sincronizados:

```sql
-- Itens com status diferente da notificação
SELECT i.id, i.nome, i.status_confirmacao as item_status, 
       nm.status_confirmacao as notif_status
FROM itens i
JOIN notificacoes_movimentacao nm ON i.id = nm.item_id
WHERE i.status_confirmacao != nm.status_confirmacao;

-- Itens pendentes sem notificação geral
SELECT i.id, i.nome, i.patrimonio_novo
FROM itens i
WHERE i.status_confirmacao = 'Pendente'
AND NOT EXISTS (
    SELECT 1 FROM notificacoes_itens_detalhes nid
    JOIN notificacoes n ON nid.notificacao_id = n.id
    WHERE nid.item_id = i.id AND n.status = 'Pendente'
);
```

## Métodos de Movimentação/Criação

### Todos os métodos criam notificações completas:

1. ✓ **Criar item individual** → `item_add.php`
2. ✓ **Criar itens em lote** → `patrimonio_add.php`
3. ✓ **Movimentar via formulário** → `movimentacao_add.php`
4. ✓ **Movimentar selecionados** → `api/movimentar_itens.php`

## Conclusão

✓ Todos os arquivos que alteram status de itens também atualizam as notificações correspondentes
✓ A sincronização é mantida em todas as operações (criar, transferir, confirmar, rejeitar)
✓ O dashboard conta corretamente os itens pendentes
✓ Todos os métodos de movimentação criam notificações completas
✓ O sistema está completamente sincronizado
