Módulo: Cadastro de Patrimônio | Estrutura da Página: Gerar PDF de Itens
===============================================================================

**1. Visão Geral e Propósito:**

- Objetivo: Gerar um relatório PDF dos itens de patrimônio aplicando filtros e/ou seleção explícita de itens, com possibilidade de incluir um cabeçalho textual personalizado e o logotipo institucional.
- Papel no módulo e no sistema: Funcionalidade de Relatórios dentro do módulo “Cadastro de Patrimônio”, permitindo emissão de listagens oficiais para auditoria, conferência e comunicação formal. Integra-se à listagem de itens (itens.php), de onde é acionada.

**2. Componentes da Interface (Frontend):**

- Esta rota não possui interface própria. É invocada por um formulário na listagem (itens.php) que envia os parâmetros via POST e abre o resultado em uma nova aba (target="_blank"). Componentes visíveis e interativos estão documentados em CADASTRO_PATRIMONIO_Itens_Estrutura.md (seção Gerar Relatório).

**3. Ações e Funcionalidades do Usuário:**

- Ação: Gerar PDF de itens
  - Funcionalidade: Usuário (Administrador) preenche opcionalmente o texto do cabeçalho e submete o formulário com os filtros ativos e/ou seleção de itens. A rota compõe o HTML do relatório, aplica estilos básicos, insere a logo (se configurada) e faz o stream do PDF para o navegador em orientação paisagem.

**4. Funcionalidades do Backend e Regras de Negócio Associadas:**

- Regras de permissão
  - Apenas usuários com permissão 'Administrador' podem acessar. Caso contrário, a execução é interrompida com "Acesso negado.".

- Configurações
  - Busca logo_path na tabela configuracoes: SELECT chave, valor FROM configuracoes WHERE chave IN ('logo_path')
  - Se logo_path existir e o arquivo for encontrado, a imagem é embutida via Base64 no HTML.

- Entrada (Request)
  - Verbo HTTP e Rota: POST /gerar_pdf_itens.php
  - Payload esperado (Request): application/x-www-form-urlencoded
    - search_by: string (opcional; um de { id, patrimonio_novo, patrimonio_secundario, local, responsavel } ou outro -> fallback para nome)
    - search_query: string (opcional)
    - cabecalho_pdf: string (opcional; padrão "Relatório de Inventário")
    - selected_item_ids[]: number[] (opcional; IDs de itens selecionados na listagem)

- Consulta e filtros
  - SQL base:
    SELECT i.id, i.nome, i.patrimonio_novo, i.patrimonio_secundario, l.nome AS local, u.nome AS responsavel, i.estado
      FROM itens i
      JOIN locais l ON i.local_id = l.id
      JOIN usuarios u ON i.responsavel_id = u.id
     WHERE i.estado != 'Excluido'
  - Filtragem por seleção explícita: se selected_item_ids[] presente, aplica WHERE i.id IN (?,...)
  - Caso contrário, aplica filtro por search_by/search_query:
    - Mapa de campos: { id->i.id, patrimonio_novo->i.patrimonio_novo, patrimonio_secundario->i.patrimonio_secundario, local->l.nome, responsavel->u.nome }
    - Se chave desconhecida, fallback para i.nome LIKE ?
  - Ordenação: ORDER BY i.id DESC

- Saída (Response)
  - Composição de HTML: inclui cabeçalho com logo (se houver), texto do cabeçalho com nl2br e htmlentities(UTF-8), e tabela com colunas: ID, Nome, Patrimônio, Pat. Secundário, Local, Responsável, Estado.
  - Geração de PDF: Usa Dompdf (Options isRemoteEnabled=true), papel A4, orientação landscape.
  - Resposta: stream("relatorio_inventario.pdf", Attachment=0) — abre o PDF no navegador.

- Regras de Negócio
  - Itens marcados como 'Excluido' são sempre excluídos do relatório.
  - Quando selecionados explicitamente, os filtros gerais não são aplicados.
  - O cabeçalho textual permite contextualização de propósito e período do relatório.

**5. Permissões de Acesso:**

- Administrador
  - Acesso total: Pode gerar PDFs com ou sem seleção explícita de itens, aplicando filtros disponíveis.

- Gestor
  - Não possui acesso a esta rota (implementação atual restringe a Administrador).

- Visualizador
  - Sem acesso.

- Almoxarife
  - Sem acesso (função pertence ao módulo de Patrimônio).

- Dev
  - Acesso total em ambiente de desenvolvimento para manutenção e depuração.

Notas técnicas:
- Dependência de biblioteca: dompdf/dompdf via Composer (vendor/autoload.php).
- Segurança: Sessão obrigatória; recomendável validar/normalizar entradas adicionais e tratar grandes volumes (pode demandar otimização de memória/tempo ao gerar PDFs muito extensos).
