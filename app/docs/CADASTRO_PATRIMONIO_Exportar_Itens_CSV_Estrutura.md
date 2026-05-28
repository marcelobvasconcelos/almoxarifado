Módulo: Cadastro de Patrimônio | Estrutura da Página: Exportar Itens CSV
===============================================================================

**1. Visão Geral e Propósito:**

- Objetivo: Exportar para CSV os itens de patrimônio conforme filtros aplicados, permitindo uso dos dados em planilhas, BI ou integrações externas.
- Papel no módulo e no sistema: Função de Relatórios/Exportação do módulo “Cadastro de Patrimônio”, acionada a partir da listagem (itens.php). Facilita análises e compartilhamento de dados fora do sistema.

**2. Componentes da Interface (Frontend):**

- Não possui interface própria; é invocada por um formulário na listagem (itens.php) com target="_blank". O botão de exportação está documentado na estrutura da página de listagem.

**3. Ações e Funcionalidades do Usuário:**

- Ação: Exportar lista atual para CSV
  - Funcionalidade: Usuário (Administrador) aciona o botão de exportação. A rota aplica os filtros recebidos e envia um arquivo itens_inventario.csv para download com todas as linhas resultantes.

**4. Funcionalidades do Backend e Regras de Negócio Associadas:**

- Regras de permissão
  - Apenas Administrador pode acessar. Caso contrário, "Acesso negado." e execução encerrada.

- Entrada (Request)
  - Verbo HTTP e Rota: POST /exportar_itens_csv.php
  - Payload esperado (Request): application/x-www-form-urlencoded
    - search_by: string (opcional; um de { id, patrimonio_novo, patrimonio_secundario, local, responsavel } ou outro -> fallback para nome)
    - search_query: string (opcional)

- Consulta e filtros
  - SQL base:
    SELECT i.id, i.nome, i.patrimonio_novo, i.patrimonio_secundario, l.nome AS local, u.nome AS responsavel, i.estado
      FROM itens i
      JOIN locais l ON i.local_id = l.id
      JOIN usuarios u ON i.responsavel_id = u.id
  - Filtro por search_by/search_query:
    - Mapa de campos: { id->i.id, patrimonio_novo->i.patrimonio_novo, patrimonio_secundario->i.patrimonio_secundario, local->l.nome, responsavel->u.nome }
    - Se chave desconhecida, fallback para i.nome LIKE ?
  - Ordenação: ORDER BY i.id DESC
  - Observação: Diferente do PDF, não há filtro explícito para excluir estado='Excluido' no código atual; se desejar, alinhar com a geração de PDF.

- Saída (Response)
  - Headers: Content-Type: text/csv; charset=utf-8, Content-Disposition: attachment; filename=itens_inventario.csv
  - Estrutura do CSV: Cabeçalho [ID, Nome, Patrimônio, Patrimônio Secundário, Local, Responsável, Estado] seguido de linhas com os valores correspondentes.

**5. Permissões de Acesso:**

- Administrador
  - Acesso total: pode exportar conforme filtros vigentes.

- Gestor
  - Sem acesso (na implementação atual).

- Visualizador
  - Sem acesso.

- Almoxarife
  - Sem acesso (função pertence ao módulo de Patrimônio).

- Dev
  - Acesso total em ambiente de desenvolvimento para manutenção e depuração.

Notas técnicas:
- A rota utiliza PDO para consulta e usa fputcsv diretamente para saída em php://output.
- Recomenda-se uniformizar filtros de exclusão (Ex.: excluir "Excluido" como no relatório PDF) e validar tamanhos de respostas para grandes datasets.
