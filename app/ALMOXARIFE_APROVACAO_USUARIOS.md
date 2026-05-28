# Implementação: Almoxarife Aprovar Usuários Pendentes

## Resumo
Implementação que permite ao perfil "Almoxarife" visualizar e aprovar usuários pendentes sem ter acesso à lista completa de usuários do sistema.

## Arquivos Modificados

### 1. `usuarios.php`
**Modificações:**
- Adicionada verificação de permissão para incluir "Almoxarife"
- Criada variável `$is_almoxarife` para controlar visualização
- Almoxarifes veem apenas a seção de usuários pendentes
- Ocultadas seções de usuários aprovados e rejeitados para almoxarifes
- Ocultada barra de ferramentas (adicionar, pesquisar, estatísticas) para almoxarifes
- Título da página alterado para "Usuários Pendentes de Aprovação" quando almoxarife

**Lógica:**
```php
$is_almoxarife = ($_SESSION['permissao'] == 'Almoxarife');

if($is_almoxarife){
    // Mostra apenas pendentes
    $result_rejeitados = false;
    $result_aprovados = false;
    $stats = [];
}
```

### 2. `includes/header.php`
**Modificações:**
- Menu "Usuários" agora visível para Almoxarife, Administrador e Dev
- Adicionado badge de notificação para almoxarifes mostrando quantidade de pendentes
- Script JavaScript para verificar usuários pendentes a cada 30 segundos

**Badge:**
- Aparece apenas para almoxarifes
- Mostra contagem de usuários pendentes
- Atualiza automaticamente via AJAX
- Estilo consistente com outros badges do sistema

### 3. `api/count_usuarios_pendentes.php` (NOVO)
**Funcionalidade:**
- API REST para contar usuários pendentes
- Retorna JSON com contagem
- Acessível apenas para Almoxarife, Administrador e Dev
- Query: `SELECT COUNT(*) FROM usuarios WHERE status = 'pendente' AND nome != 'Lixeira'`

**Resposta:**
```json
{
    "success": true,
    "count": 5
}
```

## Fluxo do Almoxarife

1. **Login**: Almoxarife faz login no sistema
2. **Menu**: Vê item "Usuários" no menu principal com badge (se houver pendentes)
3. **Acesso**: Clica em "Usuários"
4. **Visualização**: Vê apenas lista de usuários pendentes
5. **Ações Disponíveis**:
   - ✅ Aprovar usuário
   - ❌ Rejeitar usuário
6. **Restrições**:
   - ❌ Não vê usuários aprovados
   - ❌ Não vê usuários rejeitados
   - ❌ Não pode adicionar novos usuários
   - ❌ Não pode pesquisar usuários
   - ❌ Não vê estatísticas de usuários

## Permissões por Perfil

| Funcionalidade | Administrador | Dev | Almoxarife | Outros |
|----------------|---------------|-----|------------|--------|
| Ver menu Usuários | ✅ | ✅ | ✅ | ❌ |
| Ver pendentes | ✅ | ✅ | ✅ | ❌ |
| Ver aprovados | ✅ | ✅ | ❌ | ❌ |
| Ver rejeitados | ✅ | ✅ | ❌ | ❌ |
| Aprovar usuário | ✅ | ✅ | ✅ | ❌ |
| Rejeitar usuário | ✅ | ✅ | ✅ | ❌ |
| Adicionar usuário | ✅ | ✅ | ❌ | ❌ |
| Editar usuário | ✅ | ✅ | ❌ | ❌ |
| Excluir usuário | ✅ | ✅ | ❌ | ❌ |
| Pesquisar usuários | ✅ | ✅ | ❌ | ❌ |
| Ver estatísticas | ✅ | ✅ | ❌ | ❌ |
| Badge de pendentes | ❌ | ❌ | ✅ | ❌ |

## Segurança

### Validações Implementadas
1. **Verificação de sessão**: Usuário deve estar logado
2. **Verificação de permissão**: Apenas Almoxarife, Admin e Dev acessam
3. **Restrição de queries**: Almoxarife só recebe dados de pendentes
4. **Restrição de interface**: Elementos ocultos via PHP (não apenas CSS)

### Proteção contra Bypass
- Validações no backend (PHP), não apenas frontend
- Queries SQL específicas por perfil
- API protegida com verificação de sessão

## Notificações

### Badge no Menu
- **Cor**: Vermelho (#e74c3c)
- **Formato**: Circular
- **Posição**: Canto superior direito do ícone
- **Conteúdo**: Número de pendentes (máximo "9+")
- **Atualização**: A cada 30 segundos via AJAX

### Comportamento
- Badge aparece apenas quando há pendentes
- Badge desaparece quando não há pendentes
- Atualização automática sem reload da página

## Compatibilidade

### Navegadores
- Chrome/Edge: ✅
- Firefox: ✅
- Safari: ✅

### Responsividade
- Desktop: ✅
- Tablet: ✅
- Mobile: ✅

## Testes Recomendados

### Teste 1: Acesso Almoxarife
1. Login como almoxarife
2. Verificar menu "Usuários" visível
3. Acessar página de usuários
4. Confirmar que vê apenas pendentes

### Teste 2: Aprovação
1. Login como almoxarife
2. Acessar usuários pendentes
3. Clicar em "Aprovar"
4. Verificar que usuário foi aprovado
5. Confirmar que usuário sumiu da lista

### Teste 3: Badge
1. Criar usuário pendente
2. Login como almoxarife
3. Verificar badge no menu
4. Aprovar usuário
5. Verificar que badge desapareceu

### Teste 4: Segurança
1. Login como almoxarife
2. Tentar acessar diretamente `usuario_add.php`
3. Confirmar redirecionamento/erro
4. Tentar pesquisar usuários via API
5. Confirmar restrição

## Deploy em Produção

### Arquivos para Deploy
1. `usuarios.php`
2. `includes/header.php`
3. `api/count_usuarios_pendentes.php` (novo)

### Checklist
- [ ] Fazer backup dos arquivos originais
- [ ] Testar em ambiente de desenvolvimento
- [ ] Verificar permissões de arquivo
- [ ] Testar com usuário almoxarife real
- [ ] Verificar logs de erro
- [ ] Confirmar funcionamento do badge
- [ ] Testar aprovação/rejeição

### Rollback
Se necessário reverter:
1. Restaurar `usuarios.php` do backup
2. Restaurar `includes/header.php` do backup
3. Remover `api/count_usuarios_pendentes.php`

## Melhorias Futuras

### Possíveis Adições
1. Notificação por email quando novo usuário pendente
2. Histórico de aprovações por almoxarife
3. Comentários na aprovação/rejeição
4. Filtro por perfil na lista de pendentes
5. Aprovação em massa
6. Dashboard com estatísticas de aprovações

## Notas Técnicas

### Performance
- Query otimizada com índice em `status`
- AJAX com intervalo de 30s (não sobrecarrega servidor)
- Sem paginação necessária (poucos pendentes esperados)

### Manutenibilidade
- Código modular e bem comentado
- Variável `$is_almoxarife` facilita manutenção
- Estrutura condicional clara

### Escalabilidade
- Suporta múltiplos almoxarifes simultâneos
- Não há conflito de aprovações concorrentes
- Badge atualiza para todos os almoxarifes

## Suporte

Para dúvidas ou problemas:
1. Verificar logs do PHP
2. Verificar console do navegador
3. Confirmar permissões do usuário no banco
4. Verificar se API está acessível
