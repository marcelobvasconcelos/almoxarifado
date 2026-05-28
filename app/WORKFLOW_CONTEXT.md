# Contexto do Projeto - Sistema de Inventário e Empréstimos

## Visão Geral do Projeto
- **Nome do Projeto**: Sistema de Inventário e Empréstimos da UFRPE-UAST
- **Linguagem Principal**: PHP (542 arquivos - 81%)
- **Total de Arquivos**: 669
- **Total de Commits**: 121
- **Branch Principal**: main
- **Data da Última Atualização**: segunda-feira, 20 de outubro de 2025

## Descrição do Sistema
Sistema web para gerenciamento de inventário e empréstimos de materiais e equipamentos da UFRPE-UAST. O sistema permite o cadastro de itens, locais, categorias, movimentações e empréstimos de materiais, além de funcionalidades de almoxarifado e notificações.

## Módulos Principais

### 1. Módulo de Inventário
- Cadastro de itens (item_add.php, item_edit.php, item_delete.php)
- Gerenciamento de categorias e locais (categoria_add.php, categoria_edit.php, local_add.php, local_edit.php)
- Movimentações de itens (movimentacao_add.php, movimentacoes.php, api/movimentar_itens.php)
- API para busca de itens (api/search_itens.php, api/get_items_by_location.php)
- Gerenciamento de itens excluídos e rascunhos
- Exportação e importação de dados (exportar_itens_csv.php, importar_novos_itens_csv.php)
- Geração de PDF de itens (gerar_pdf_itens.php)

### 2. Módulo de Empréstimos
- Solicitação de empréstimos (emprestimo/solicitar.php)
- Aprovação e rejeição de empréstimos (emprestimo/aprovar.php, emprestimo/rejeitar.php)
- Devoluções e prorrogações (emprestimo/devolver.php, emprestimo/prorrogar.php)
- Cancelamento de empréstimos (emprestimo/cancelar.php)
- Confirmação de recebimento (emprestimo/confirmar_recebimento.php)
- Histórico de empréstimos e itens (emprestimo/historico_item.php)
- Dashboard de empréstimos (emprestimo/dashboard.php)
- Notificações de empréstimos (emprestimo/api/check_notificacoes.php, emprestimo/criar_notificacao.php)
- Aprovação de meus itens (emprestimo/aprovar_meus_itens.php)
- Visualização de meus empréstimos e minhas solicitações
- Gerenciamento de empréstimos atrasados (emprestimo/corrigir_atrasados.php, emprestimo/rejeitar_atrasados.php)
- Rejeição automática de solicitações ignoradas (emprestimo/auto_rejeitar_ignorados.php)

### 3. Módulo de Almoxarifado
- Gerenciamento de requisições (almoxarifado/requisicao.php)
- Controle de estoque e ajuste de quantidades (almoxarifado/material_adjust_stock.php)
- Dashboard com estatísticas e gráficos (almoxarifado/dashboard.php)
- Gerenciamento de entradas e saídas (almoxarifado/entrada_add.php, almoxarifado/saida_add.php)
- Gerenciamento de materiais (almoxarifado/material_add.php, almoxarifado/material_edit.php)
- Gerenciamento de empenhos (almoxarifado/empenho_add.php, almoxarifado/empenhos_index.php)
- Gerenciamento de notas fiscais (almoxarifado/nota_fiscal_add.php, almoxarifado/nota_fiscal_edit.php)
- Agendamento de retiradas (almoxarifado/agendar_retirada.php)
- Histórico de saldos de empenhos (almoxarifado/historico_saldo_empenhos.php)
- Geração de relatórios em PDF (almoxarifado/gerar_pdf_relatorio.php)
- Sincronização de estoque (almoxarifado/sincronizar_estoque.php)
- Notificações de almoxarifado (almoxarifado/minhas_notificacoes.php, almoxarifado/api/check_notificacoes.php)

### 4. Módulo de Usuários
- Gerenciamento de usuários (usuario_add.php, usuario_edit.php, usuario_delete.php)
- Perfis e permissões de usuários (add_perfil_almoxarifado.php)
- Histórico de itens por usuário (usuario_itens.php)

### 5. Módulo de Relatórios e Análises
- Dashboard principal com estatísticas (dashboard.php)
- Relatórios avançados (relatorios_avancados.php)
- Relatórios do almoxarifado (almoxarifado/relatorios.php)
- Estatísticas do almoxarifado (almoxarifado/estatisticas.php)

### 6. Módulo de Notificações
- Notificações para administradores (notificacoes_admin.php)
- Notificações para usuários (notificacoes_usuario.php)
- Processamento de notificações pendentes (api/get_notificacoes_pendentes.php)
- Análise e correção de notificações (analisar_variavel_notificacao_unica.php, corrigir_item_sem_notificacao.php)
- APIs para gerenciamento de notificações

### 7. Módulo de APIs
- APIs para almoxarifado (api/almoxarifado_*.php)
- APIs para busca de itens, locais, usuários e categorias
- APIs para gerenciamento de requisições
- APIs para verificação de status online
- APIs para gerenciamento de estoque e materiais

## Estrutura de Pastas
- `/api` - APIs REST para operações do sistema
- `/almoxarifado` - Funcionalidades de almoxarifado
- `/emprestimo` - Funcionalidades de empréstimo
- `/docs` - Documentação e fluxos em Mermaid
- `/includes` - Arquivos de inclusão como headers e footers
- `/config` - Configurações do sistema

## Recursos e Funcionalidades
- Dashboard com estatísticas e gráficos
- Sistema de notificações visuais
- Relatórios de empréstimos e movimentações
- Autenticação e controle de acesso
- Importação e exportação de dados via CSV
- Geração de relatórios em PDF
- Sistema de almoxarifado com controle de estoque
- Gerenciamento de empréstimos com prorrogações e devoluções
- Configurações de e-mail para notificações
- Sistema de rascunhos para cadastro de itens
- Controle de itens excluídos com possibilidade de restauração
- Gestão de locais e categorias
- Sistema de busca avançada de itens
- Controle de acesso por perfis (usuário, almoxarife, administrador)
- Gerenciamento de empenhos e notas fiscais
- Agendamento de retiradas
- Sistema de feedback e testes
- Ferramentas de diagnóstico e correção
- APIs REST para integração
- Sistema de histórico de movimentações
- Controle de itens por local
- Sistema de busca de usuários
- Gerenciamento de estados de itens
- Sistema de backup e restauração de dados

## Tecnologias Utilizadas
- PHP (Backend)
- HTML/CSS/JavaScript (Frontend)
- MySQL (Banco de Dados)
  - **IMPORTANTE**: Servidor de produção usa `sql_mode=ONLY_FULL_GROUP_BY`
  - Todas as queries com GROUP BY devem usar funções agregadas (MAX, MIN, COUNT) em colunas não agrupadas
  - Exemplo: `SELECT i.id, MAX(nm.data) FROM itens i JOIN notif nm GROUP BY i.id`
- Bootstrap (UI Framework)
- Chart.js (Gráficos)
- DataTables (Tabelas interativas)

## Últimas Atualizações (Commits Recentes)
1. 3856d3b - Atualiza funcionalidades de movimentação de itens e interface de itens (4 arquivos, 96 inserções, 29 exclusões)
2. db2ac9a - Atualizações nas funcionalidades de empréstimo e notificações (74 arquivos)
3. fee6b0a - Atualizações diversas: implementações de funcionalidades, correções e melhorias no sistema de inventário
4. 63fd4a7 - Correção do CSS nos novos cards do dashboard de almoxarifado
5. de97029 - Correção da sintaxe no dashboard de almoxarifado - concatenação correta da variável PHP na string SQL

## Modificações Recentes (Sessão Atual)

### 1. Correção de Inconsistências em Movimentações
- **Problema**: Campo `usuario_destino_id` não estava sendo preenchido em todas as inserções na tabela `movimentacoes`
- **Solução**: Adicionado `usuario_destino_id` em 3 arquivos principais:
  - `item_add.php` - Cadastro inicial de itens
  - `movimentacao_add.php` - Movimentação em massa
  - `api/movimentar_itens.php` - API de movimentação
- **Arquivos modificados**: 3

### 2. Validação de Movimentações
- **Implementação**: Validação para garantir que local OU responsável sejam diferentes
- **Regras**: Permite transferências no mesmo local com responsável diferente e vice-versa
- **Bloqueio**: Apenas quando local E responsável são iguais aos atuais
- **Arquivos modificados**: `movimentacao_add.php`, `api/movimentar_itens.php`

### 3. Filtro de Visualização em Movimentações
- **Implementação**: Usuários não-administradores veem apenas movimentações onde são origem ou destino
- **Query**: `WHERE (m.usuario_anterior_id = ? OR m.usuario_destino_id = ?)`
- **Administradores**: Visualizam todas as movimentações
- **Correção**: JOIN corrigido para usar `m.usuario_destino_id` ao invés de `i.responsavel_id`
- **Arquivo modificado**: `movimentacoes.php`

### 4. Correção de Z-Index em Modais
- **Problema**: Modais ficavam atrás do cabeçalho e backdrop bloqueava interação
- **Solução CSS**: 
  - `.modal.show { z-index: 10000 !important; }`
  - `.modal-backdrop.show { z-index: 9999 !important; }`
- **Arquivos modificados**: `notificacoes_admin.php`, `notificacoes_usuario.php`

### 5. Contagem de Notificações
- **Correção**: Contagem de "Não Confirmados" usando `COUNT(DISTINCT nm.id)` ao invés de `COUNT(DISTINCT i.id)`
- **Arquivo modificado**: `notificacoes_admin.php`

### 6. Modal de Movimentação em Itens
- **Implementação**: Scroll na lista de itens selecionados (max-height: 300px)
- **Objetivo**: Evitar que modal fique muito grande com muitos itens
- **Arquivo modificado**: `itens.php`

### 7. Movimentações via Edição de Item
- **Implementação**: Registro automático de movimentação quando admin edita item e muda local/responsável
- **Validações**: Status Confirmado, local OU responsável diferentes
- **Notificações**: Criação automática em múltiplas tabelas
- **Remoção**: Validação de "24 horas" removida (não fazia sentido)
- **Arquivo modificado**: `item_edit.php`

### 8. Correção de Charset UTF8MB4
- **Problema**: Erro em produção com caracteres especiais na coluna `mensagem`
- **Solução SQL**: `ALTER TABLE notificacoes MODIFY COLUMN mensagem TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
- **Objetivo**: Suportar acentos e emojis corretamente

### 9. Visualização de Usuários
- **Implementação**: Toggle entre visualização em cards (4 por linha) e lista
- **Tecnologia**: CSS Grid para layout de cards, localStorage para persistência
- **Estatísticas**: Adicionadas na barra superior (Total, Admin, Gestor, Visualizador, Almoxarife)
- **Query**: `SELECT p.nome as perfil, COUNT(*) as total FROM usuarios u JOIN perfis p ON u.permissao_id = p.id WHERE u.status = 'aprovado' AND u.nome != 'Lixeira' GROUP BY p.nome`
- **Arquivo modificado**: `usuarios.php`

### Arquivos para Deploy em Produção
1. `item_add.php`
2. `movimentacao_add.php`
3. `api/movimentar_itens.php`
4. `movimentacoes.php`
5. `notificacoes_admin.php`
6. `notificacoes_usuario.php`
7. `itens.php`
8. `item_edit.php`
9. `usuarios.php`

**SQL para Produção**:
```sql
ALTER TABLE notificacoes MODIFY COLUMN mensagem TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### Insights Técnicos
- Sistema usa MySQLi (arquivos legados) e PDO (arquivos novos)
- Tabela `movimentacoes` registra histórico completo: local origem/destino, usuário anterior/destino, admin executor
- Sistema de notificações complexo com múltiplas tabelas relacionadas
- CSS Grid mais eficiente que Flexbox para layouts com número fixo de colunas
- localStorage permite persistir preferências sem banco de dados
- **MySQL Produção**: `ONLY_FULL_GROUP_BY` ativo - sempre usar MAX/MIN/COUNT em colunas não agrupadas
- **PHP Produção**: Evitar operadores `??` e `?.` - usar `isset()` e verificações explícitas para compatibilidade

## Documentação Adicional
- `/docs/EMPRESTIMO_Manual.md` - Manual do módulo de empréstimos
- `/docs/almoxarifado_fluxos.html` - Fluxos do módulo de almoxarifado
- `/emprestimo/CONFIGURAR_CRON.md` - Configuração do cron para notificações
- `/emprestimo/CORRECOES_APLICADAS.md` - Lista de correções aplicadas

## Documentação Principal
- `CORRECAO_MOVIMENTAR_ITENS.md` - # Correção - Movimentar Itens Selecionados
- `CORRECOES_NOTIFICACOES.md` - # Correções Realizadas - Sistema de Notificações
- `DEPLOY_HISTORICO_SESSAO.md` - # Deploy do Histórico de Entrada e Saída
- `DEPLOY_USUARIOS_ONLINE.md` - # Deploy da Funcionalidade de Usuários Online
- `DOCUMENTACAO_COMPLETA.md` - (Sem descrição na primeira linha)
- `GUIA_CONFIGURACAO_EMAIL.md` - # Guia de Configuração de Email
- `GUIA_DEPLOY_PRODUCAO.md` - # Guia de Deploy para Produção
- `INSTRUCOES_USUARIOS_ONLINE.md` - # Instruções para Ativar Funcionalidade de Usuários Online
- `SINCRONIZACAO_STATUS.md` - # Sincronização de Status - Sistema de Inventário
- `WORKFLOW_CONTEXT.md` - # Contexto do Projeto - Sistema de Inventário e Empréstimos (Arquivo atual, contendo contexto do projeto para agentes de IA)

## Documentação no diretório .github
- `.github/copilot-instructions.md` - <!-- copilot-instructions.md for inventario project -->

## Documentação do módulo Almoxarifado
- `almoxarifado/corrigir_detalhes_requisicao.md` - # Y" Correções Aplicadas em detalhes_requisicao.php
- `almoxarifado/gemini.md` - # Documentação das Modificações no Módulo Almoxarifado e Empréstimos
- `almoxarifado/INSTRUCOES_IMPLEMENTACAO.md` - # Instruções de Implementação - Sistema de Retirada com Dias Configuráveis
- `almoxarifado/LAZY_LOADING_IMPLEMENTADO.md` - # o. Lazy Loading Implementado - Almoxarifado Index
- `almoxarifado/notificacao_visual.md` - # Documentação da Implementação de Notificação Visual no Menu do Almoxarifado
- `almoxarifado/NOVO_FLUXO_RETIRADA.md` - # Y"" Novo Fluxo de Retirada - Sistema Atualizado
- `almoxarifado/ORDENACAO_IMPLEMENTADA.md` - # o. Ordenação Clicável Implementada
- `almoxarifado/RESUMO_IMPLEMENTACAO.md` - # o. Resumo da Implementação - Sistema de Retirada com Dias Configuráveis
- `almoxarifado/FLUXO_REQUISICAO_ATUALIZADO.md` - # 🔄 Fluxo de Requisição Atualizado - Almoxarifado

### Fluxo de Requisição de Materiais (Almoxarifado)

#### 1. Criação da Requisição (Usuário)
**Arquivo**: `almoxarifado/requisicao.php`

**Campos obrigatórios**:
- Local de destino
- Data de retirada (deve ser futura e em dia permitido)
- Período de retirada (manhã ou tarde)
- Pelo menos um material com quantidade
- Justificativa (obrigatória se quantidade > limite configurado)

**Validações**:
- Data deve ser futura
- Dia da semana deve estar nos dias permitidos (configurável)
- Quantidade pode exceder limite com justificativa
- Estoque não é validado na criação (apenas na aprovação)

**Processo**:
1. Insere registro em `almoxarifado_requisicoes` (status: `pendente`)
2. Insere itens em `almoxarifado_requisicoes_itens`
3. Cria notificações para Admin/Almoxarife em `almoxarifado_requisicoes_notificacoes`
4. Cria agendamento em `almoxarifado_agendamentos` (status: `agendado`)

#### 2. Aprovação/Rejeição (Admin/Almoxarife)
**Arquivo**: `api/almoxarifado_aprovar_requisicao.php`

**Aprovação**:
1. Valida se requisição está `pendente`
2. Verifica estoque disponível para cada item
3. Debita estoque em `almoxarifado_materiais`
4. Registra movimentação em `almoxarifado_movimentacoes` (tipo: `saida`)
5. Atualiza status para `aprovada`

**Rejeição**:
1. Atualiza status para `rejeitada`
2. Nenhuma movimentação de estoque

#### 3. Conclusão (Admin/Almoxarife)
**Arquivo**: `almoxarifado/detalhes_requisicao.php`

**Processo**:
1. Usuário retira materiais na data agendada
2. Admin/Almoxarife marca como `concluida`
3. Atualiza `quantidade_entregue` em `almoxarifado_requisicoes_itens`

#### Estados da Requisição
- `pendente`: Aguardando análise
- `em_discussao`: Admin solicitou mais informações
- `aprovada`: Aprovada, aguardando retirada
- `rejeitada`: Negada
- `concluida`: Materiais retirados

#### Notificações Visuais
**Pontinho vermelho aparece quando**: Status `em_discussao` ou `aprovada`
**Não aparece quando**: Status `concluida` ou `rejeitada`

#### Arquivos Relacionados
- `almoxarifado/requisicao.php` - Criação de requisição
- `almoxarifado/minhas_requisicoes.php` - Lista requisições do usuário
- `almoxarifado/requisicoes_local.php` - Lista por local
- `almoxarifado/requisicoes_usuario.php` - Lista por usuário
- `almoxarifado/detalhes_requisicao.php` - Detalhes e ações
- `api/almoxarifado_processar_requisicao.php` - API criação
- `api/almoxarifado_aprovar_requisicao.php` - API aprovação
- `api/almoxarifado_rejeitar_requisicao.php` - API rejeição
- `api/almoxarifado_listar_requisicoes.php` - API listagem
- `api/get_dias_permitidos.php` - API dias permitidos

## Documentação do módulo Cadastro de Patrimônio (docs/)
- `docs/ALMOXARIFADO_Index_Estrutura.md` - # [GESTOR] Manual do Estoque do Almoxarifado
- `docs/CADASTRO_PATRIMONIO_Exportar_Itens_CSV_Estrutura.md` - Módulo: Cadastro de Patrimônio | Estrutura da Página: Exportar Itens CSV
- `docs/CADASTRO_PATRIMONIO_Gerar_PDF_Itens_Estrutura.md` - Módulo: Cadastro de Patrimônio | Estrutura da Página: Gerar PDF de Itens
- `docs/CADASTRO_PATRIMONIO_Importar_Itens_CSV_Estrutura.md` - Módulo: Cadastro de Patrimônio | Estrutura da Página: Importar Novos Itens via CSV
- `docs/CADASTRO_PATRIMONIO_Item_Add_Estrutura.md` - Módulo: Cadastro de Patrimônio | Estrutura da Página: Adicionar Novo Item
- `docs/CADASTRO_PATRIMONIO_Item_Delete_Estrutura.md` - Módulo: Cadastro de Patrimônio | Estrutura da Página: Excluir Item
- `docs/CADASTRO_PATRIMONIO_Item_Detalhes_Estrutura.md` - Módulo: Cadastro de Patrimônio | Estrutura da Página: Detalhes do Item
- `docs/CADASTRO_PATRIMONIO_Item_Edit_Estrutura.md` - Módulo: Cadastro de Patrimônio | Estrutura da Página: Editar Item
- `docs/CADASTRO_PATRIMONIO_Itens_Estrutura.md` - # [GESTOR] Manual da Tela de Itens do Inventário
- `docs/EMPRESTIMO_Manual.md` - # [GESTOR] Manual do Módulo de Empréstimos
- `docs/ESTRUTURA_DIALOGO_USUARIO_ADMIN.md` - # [GESTOR] Manual de Notificações e Disputas
- `docs/relatorios_graficos.md` - # Relatórios e Gráficos do Sistema
- `docs/TRANSFERENCIAS_Movimentacao_Add_Estrutura.md` - # [ADMINISTRADOR] Manual para Registrar uma Nova Movimentação
- `docs/TRANSFERENCIAS_Movimentacoes_Estrutura.md` - # [GESTOR] Manual do Histórico de Movimentações

## Documentação do módulo Empréstimos
- `emprestimo/CONFIGURAR_CRON.md` - # Configurar Rejeição Automática de Solicitações Ignoradas
- `emprestimo/CORRECOES_APLICADAS.md` - # Correções Aplicadas no Módulo de Empréstimo
- `emprestimo/notificacao_visual.md` - # Documentação da Implementação de Notificação Visual no Menu de Empréstimos
- `emprestimo/emprestimo/notificacao_visual.md` - # Documentação da Implementação de Notificação Visual no Menu de Empréstimos

## Outros arquivos de documentação
- `towr/output/relatorio_final_1.md` - # Relatório Final 1 - Fluxo Itens (Automação)

## Arquivos de Sistema e Configuração
- `.github/copilot-instructions.md` - Instruções para o GitHub Copilot no projeto

## Extensões de Arquivos Mais Comuns
1. .php - 542 arquivos (81%)
2. .md - 37 arquivos (6%)
3. .sql - 35 arquivos (5%)
4. .map - 21 arquivos (3%)
5. .css - 16 arquivos (2%)

## Configurações Importantes
- Configurações de e-mail em `/config/email_config.php`
- Funções auxiliares em `/emprestimo/funcoes_auxiliares.php`
- Arquivos de cabeçalho e rodapé em `/includes/`

## Workflow de Desenvolvimento
1. Criação de funcionalidades nos módulos de empréstimo, almoxarifado e inventário
2. Implementação de melhorias na interface do usuário
3. Correções de bugs e ajustes nas funcionalidades existentes
4. Adição de sistema de notificações e melhorias no dashboard
5. Documentação das funcionalidades em arquivos Markdown e fluxos Mermaid
6. Implementação de APIs REST para integração
7. Desenvolvimento de ferramentas de diagnóstico e correção de dados
8. Criação de funcionalidades para geração de relatórios e estatísticas
9. Implementação de sistemas de busca avançada e filtros
10. Integração de funcionalidades de importação/exportação de dados

## Considerações para Desenvolvimento
- O sistema utiliza um sistema de autenticação baseado em perfis (almoxarife, administrador, usuário)
- As funcionalidades seguem um padrão de design consistente com header.php e footer.php
- O banco de dados é manipulado por meio de scripts SQL e chamadas PHP
- Notificações são realizadas através de APIs e cron jobs
- A interface é responsiva e utiliza Bootstrap para design
- O sistema suporta importação/exportação de dados via CSV e PDF
- O sistema inclui relatórios e gráficos para análise de dados
- O sistema tem recursos para gerenciamento de empréstimos, movimentações e almoxarifado