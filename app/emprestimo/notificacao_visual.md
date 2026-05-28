# Documentação da Implementação de Notificação Visual no Menu de Empréstimos

## Contexto
Este documento descreve as alterações realizadas no sistema para implementar uma notificação visual (pontinho vermelho) no menu principal do sistema para alertar o usuário sobre atualizações em suas solicitações de empréstimo.

## Data e Hora da Implementação
**Data:** quinta-feira, 16 de outubro de 2025  
**Hora:** 16:30 (aproximada, conforme contexto fornecido)

## Requisito Solicitado
O usuário solicitou que fosse implementado um sistema de notificação visual semelhante ao do almoxarifado para o módulo de empréstimos, de forma que o usuário receba notificação visual quando houver atualizações em suas solicitações de empréstimo, sem alterar o sistema existente.

## Modificações Realizadas

### 1. Arquivo API para Consulta de Notificações de Empréstimos

**Descrição:** Criação de um endpoint API específico para consultar notificações de empréstimos.

**Data e Hora:** Cerca de 16:30 - 16 de outubro de 2025

**Implementação:**
- **Arquivo:** `C:\xampp\htdocs\inventario\emprestimo\api\check_notificacoes.php`
- **Lógica:** Consulta as solicitações de empréstimo do usuário com status atualizados (Pendente, Aprovado, Em Uso)
- **Exclusão:** Status 'Devolvido' e 'Cancelado' não contam para o indicador de notificação
- **Retorno:** JSON com contagem de notificações específicas de empréstimos

### 2. Atualização do Script JavaScript no Header

**Descrição:** Atualização do script no header para verificar notificações de empréstimos também.

**Data e Hora:** Cerca de 16:30 - 16 de outubro de 2025

**Implementação:**
- **Local:** Final do arquivo `C:\xampp\htdocs\inventario\includes\header.php`
- **Função:** Busca notificações de empréstimos via API a cada 30 segundos
- **Exibição:** Adiciona ou remove o indicador visual no link de empréstimos
- **Independência:** Funciona separadamente do sistema de notificações do almoxarifado

## Lógica de Funcionamento

1. **Contagem de Notificações:** O sistema conta as solicitações de empréstimo do usuário com status que indicam atualizações (Pendente, Aprovado, Em Uso)

2. **Exclusão de Status Finais:** Solicitações com status 'Devolvido' e 'Cancelado' não são contabilizadas, pois representam status finais

3. **Exibição Visual:** Quando o contador é maior que zero, um pontinho vermelho aparece sobreposto ao ícone de empréstimos no menu principal

4. **Persistência:** O indicador permanece até que o usuário acesse o módulo de empréstimos e visualize as solicitações

## Resultado Final

Após todas as modificações:
- Usuários recebem uma notificação visual (pontinho vermelho) no menu de empréstimos quando suas solicitações recebem atualizações
- O indicador é exibido independentemente do módulo em que o usuário esteja
- A funcionalidade é automaticamente ativada e desativada conforme o status das solicitações mudam
- O sistema de notificações original do almoxarifado permanece inalterado
- O sistema de notificações geral do patrimônio permanece inalterado
- A funcionalidade é atualizada a cada 30 segundos automaticamente

## Status Considerados para Notificação

- **Pendente:** Solicitação aguardando aprovação
- **Aprovado:** Solicitação aprovada e pronta para retirada
- **Em Uso:** Item emprestado, podendo estar aguardando devolução

## Status Excluídos da Notificação

- **Devolvido:** Item já devolvido
- **Cancelado:** Solicitação cancelada/rejeitada