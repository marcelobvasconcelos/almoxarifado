# Debug - Pesquisa Automática em Itens

## Problema Reportado
Pesquisa automática em `itens.php` não está funcionando em produção, mas funciona localmente.

## Logs de Debug Implementados

### Localização
Arquivo: `itens.php`
Seção: JavaScript dentro do `DOMContentLoaded`

### Logs Adicionados

#### 1. Início do Script
```
[ITENS DEBUG] DOMContentLoaded disparado - Script iniciado
[ITENS DEBUG] Timestamp: [data/hora]
```
**O que verifica:** Se o script JavaScript está sendo executado.

#### 2. Detecção do Campo de Pesquisa
```
[ITENS DEBUG] Campo de pesquisa encontrado: SIM/NÃO
```
**O que verifica:** Se o seletor `input[name="search_query"]` encontra o elemento.

#### 3. Configuração do Event Listener
```
[ITENS DEBUG] Event listener de pesquisa configurado
```
**O que verifica:** Se o listener foi anexado ao campo.

#### 4. Parâmetro na URL
```
[ITENS DEBUG] Parâmetro search_query encontrado na URL: [valor]
```
**O que verifica:** Se há busca ativa ao carregar a página.

#### 5. Input do Usuário
```
[ITENS DEBUG] Input detectado. Termo: [texto] | Tamanho: [número]
```
**O que verifica:** Se o evento `input` está sendo disparado ao digitar.

#### 6. Timeout Executado
```
[ITENS DEBUG] Timeout executado após 500ms
```
**O que verifica:** Se o debounce de 500ms está funcionando.

#### 7. Decisão de Submissão
```
[ITENS DEBUG] Termo >= 3 caracteres. Submetendo formulário...
[ITENS DEBUG] Campo vazio. Submetendo formulário para limpar...
[ITENS DEBUG] Termo com X caracteres. Aguardando mais caracteres...
```
**O que verifica:** Qual condição está sendo atendida.

#### 8. Verificação do Formulário
```
[ITENS DEBUG] Verificando formulário: ENCONTRADO/NÃO ENCONTRADO
[ITENS DEBUG] Action do formulário: [URL]
[ITENS DEBUG] Method do formulário: [GET/POST]
```
**O que verifica:** Se o formulário existe e está configurado corretamente.

#### 9. Erro Crítico
```
[ITENS DEBUG] ERRO: Campo de pesquisa não encontrado no DOM!
```
**O que verifica:** Se o campo não foi encontrado (erro crítico).

## Como Usar em Produção

### Passo 1: Acessar a Página
1. Acesse `itens.php` em produção
2. Abra o Console do Navegador (F12 → Console)

### Passo 2: Verificar Logs Iniciais
Ao carregar a página, você deve ver:
```
[ITENS DEBUG] DOMContentLoaded disparado - Script iniciado
[ITENS DEBUG] Timestamp: 2025-01-XX...
[ITENS DEBUG] Campo de pesquisa encontrado: SIM
[ITENS DEBUG] Event listener de pesquisa configurado
```

**Se não aparecer:** O script não está sendo carregado ou há erro de JavaScript anterior.

### Passo 3: Testar Digitação
1. Digite no campo de pesquisa
2. Observe os logs no console

**Comportamento esperado:**
```
[ITENS DEBUG] Input detectado. Termo: a | Tamanho: 1
[ITENS DEBUG] Timeout executado após 500ms
[ITENS DEBUG] Termo com 1 caracteres. Aguardando mais caracteres...

[ITENS DEBUG] Input detectado. Termo: ab | Tamanho: 2
[ITENS DEBUG] Timeout executado após 500ms
[ITENS DEBUG] Termo com 2 caracteres. Aguardando mais caracteres...

[ITENS DEBUG] Input detectado. Termo: abc | Tamanho: 3
[ITENS DEBUG] Timeout executado após 500ms
[ITENS DEBUG] Termo >= 3 caracteres. Submetendo formulário...
```

### Passo 4: Analisar Resultados

#### Cenário A: Nenhum log aparece
**Problema:** Script não está sendo executado
**Possíveis causas:**
- Erro de JavaScript anterior bloqueando execução
- Arquivo não foi enviado para produção
- Cache do navegador
- Minificação/compressão quebrando o código

**Solução:**
1. Verificar console por erros JavaScript
2. Limpar cache do navegador (Ctrl+Shift+Del)
3. Verificar se arquivo foi atualizado no servidor
4. Desabilitar temporariamente minificação

#### Cenário B: Log inicial aparece, mas "Campo não encontrado"
**Problema:** Seletor CSS não encontra o elemento
**Possíveis causas:**
- HTML diferente em produção
- Campo dentro de elemento com `display: none`
- Permissão do usuário não mostra o campo
- Estrutura do DOM diferente

**Solução:**
1. Inspecionar elemento (F12 → Elements)
2. Procurar por `<input name="search_query">`
3. Verificar se está visível
4. Verificar permissões PHP

#### Cenário C: Campo encontrado, mas input não detectado
**Problema:** Event listener não está funcionando
**Possíveis causas:**
- Outro script removendo/substituindo o elemento
- Conflito com outro event listener
- Campo desabilitado

**Solução:**
1. Verificar se campo está `disabled` ou `readonly`
2. Verificar outros scripts que manipulam o campo
3. Testar com `searchInput.addEventListener('keyup', ...)` também

#### Cenário D: Input detectado, mas formulário não submete
**Problema:** Submissão do formulário bloqueada
**Possíveis causas:**
- Outro event listener com `preventDefault()`
- Formulário sem `action` ou `method`
- Validação HTML5 bloqueando
- CSP (Content Security Policy) bloqueando

**Solução:**
1. Verificar logs do formulário
2. Verificar se `searchInput.form` existe
3. Tentar `searchInput.form.submit()` manualmente no console
4. Verificar headers de segurança

#### Cenário E: Tudo funciona, mas página não recarrega
**Problema:** Navegação bloqueada
**Possíveis causas:**
- SPA (Single Page Application) interceptando
- Service Worker bloqueando
- Extensão do navegador interferindo

**Solução:**
1. Testar em modo anônimo
2. Desabilitar extensões
3. Verificar Service Workers (F12 → Application → Service Workers)

## Diferenças Local vs Produção

### Checklist de Verificação

| Item | Local | Produção | Verificar |
|------|-------|----------|-----------|
| Versão PHP | ? | ? | `php -v` |
| Versão MySQL | ? | ? | `SELECT VERSION()` |
| Modo de erro PHP | ? | ? | `error_reporting` |
| Cache habilitado | ? | ? | Headers HTTP |
| Minificação JS | ? | ? | Código fonte |
| HTTPS | ? | ? | URL |
| CSP Headers | ? | ? | Network → Headers |
| Permissões usuário | ? | ? | Session |

## Comandos Úteis no Console

### Verificar se campo existe
```javascript
document.querySelector('input[name="search_query"]')
```

### Verificar formulário
```javascript
const input = document.querySelector('input[name="search_query"]');
console.log('Form:', input.form);
console.log('Action:', input.form.action);
console.log('Method:', input.form.method);
```

### Testar submissão manual
```javascript
const input = document.querySelector('input[name="search_query"]');
input.form.submit();
```

### Verificar event listeners
```javascript
const input = document.querySelector('input[name="search_query"]');
getEventListeners(input); // Chrome DevTools
```

### Simular digitação
```javascript
const input = document.querySelector('input[name="search_query"]');
input.value = 'teste';
input.dispatchEvent(new Event('input', { bubbles: true }));
```

## Remoção dos Logs

Após identificar e corrigir o problema, remover os logs:

### Buscar por
```
[ITENS DEBUG]
console.log('[ITENS DEBUG]
console.warn('[ITENS DEBUG]
```

### Substituir por
```
// (remover linha)
```

## Informações para Suporte

Ao reportar o problema, incluir:

1. **Logs do Console:** Screenshot ou cópia dos logs
2. **Navegador:** Nome e versão
3. **Sistema Operacional:** Windows/Linux/Mac
4. **Permissão do Usuário:** Admin/Gestor/Visualizador
5. **URL Completa:** Com parâmetros
6. **Comportamento Esperado:** O que deveria acontecer
7. **Comportamento Atual:** O que está acontecendo
8. **Passos para Reproduzir:** Como chegar no problema

## Arquivo Modificado

- `itens.php` - Adicionados logs de debug no JavaScript

## Rollback

Para reverter os logs de debug:
```bash
git diff itens.php
git checkout itens.php
```

Ou remover manualmente todas as linhas com `[ITENS DEBUG]`.
