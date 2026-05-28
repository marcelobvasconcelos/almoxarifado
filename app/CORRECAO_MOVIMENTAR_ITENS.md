# Correção - Movimentar Itens Selecionados

## Problema Identificado

O arquivo `api/movimentar_itens.php` (usado quando se clica em "Movimentar Selecionados" na página de itens) estava criando apenas notificação em `notificacoes_movimentacao`, mas **NÃO** estava criando a notificação completa na tabela `notificacoes`.

## Arquivo Corrigido

### api/movimentar_itens.php

**Antes:**
```php
foreach ($item_ids as $item_id) {
    // Atualiza item
    // Cria movimentação
    // Cria notificação em notificacoes_movimentacao
}
// FIM - Sem notificação geral
```

**Depois:**
```php
$itens_movimentados = [];

foreach ($item_ids as $item_id) {
    // Atualiza item
    // Cria movimentação
    // Cria notificação em notificacoes_movimentacao
    
    // Busca informações do item
    $itens_movimentados[] = $item_info['nome'] . ' (' . $item_info['patrimonio_novo'] . ')';
}

// NOVO: Criar notificação geral
if (count($itens_movimentados) > 0) {
    $mensagem_notificacao = "{$quantidade_itens} itens transferidos para você...";
    
    // Insere em notificacoes
    INSERT INTO notificacoes (usuario_id, administrador_id, tipo, mensagem, status) 
    VALUES (?, ?, 'transferencia', ?, 'Pendente')
    
    // Vincula itens à notificação
    foreach ($item_ids as $item_id) {
        INSERT INTO notificacoes_itens_detalhes (notificacao_id, item_id, status_item) 
        VALUES (?, ?, 'Pendente')
    }
}
```

## Fluxo Completo Após Correção

### Quando o admin clica em "Movimentar Selecionados":

1. ✓ Valida se itens estão com status 'Confirmado'
2. ✓ Valida se não há movimentação pendente recente
3. ✓ Atualiza cada item:
   - `status_confirmacao = 'Pendente'`
   - `local_id = novo_local`
   - `responsavel_id = novo_responsavel`
   - `disponivel_emprestimo = FALSE`
4. ✓ Cria movimentação para cada item
5. ✓ Cria notificação em `notificacoes_movimentacao` para cada item
6. ✓ **NOVO:** Cria notificação geral em `notificacoes`
7. ✓ **NOVO:** Vincula todos os itens à notificação via `notificacoes_itens_detalhes`

## Comparação com Outros Arquivos

### Arquivos que já estavam corretos:
- ✓ `movimentacao_add.php` - Cria notificação completa
- ✓ `item_add.php` - Cria notificação completa
- ✓ `patrimonio_add.php` - Cria notificação completa

### Arquivo corrigido:
- ✓ `api/movimentar_itens.php` - Agora cria notificação completa

## Resultado

Agora **TODOS** os métodos de movimentação/criação de itens criam notificações completas:

1. Criar item individual → `item_add.php` ✓
2. Criar itens em lote → `patrimonio_add.php` ✓
3. Movimentar via formulário → `movimentacao_add.php` ✓
4. Movimentar selecionados → `api/movimentar_itens.php` ✓

## Teste

Para testar a correção:

1. Acesse a página de itens
2. Selecione um ou mais itens com status 'Confirmado'
3. Clique em "Movimentar Selecionados"
4. Escolha novo local e responsável
5. Confirme a movimentação

**Resultado esperado:**
- ✓ Itens ficam com status 'Pendente'
- ✓ Notificação aparece em `notificacoes_movimentacao`
- ✓ Notificação aparece em `notificacoes`
- ✓ Dashboard conta corretamente os itens pendentes
- ✓ Responsável recebe notificação clara sobre os itens transferidos
