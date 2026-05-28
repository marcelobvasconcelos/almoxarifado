Módulo: Cadastro de Patrimônio | Estrutura da Página: Importar Novos Itens via CSV
===============================================================================

**1. Visão Geral e Propósito:**

- Objetivo: Permitir a inclusão em massa de itens de patrimônio a partir de um arquivo CSV padronizado, atribuindo local e responsável e, quando necessário, gerando notificações de confirmação ao responsável.
- Papel no módulo e no sistema: Ferramenta de carga massiva do módulo “Cadastro de Patrimônio”, acelerando o cadastro inicial ou atualizações periódicas. Mantém regras de permissão, integridade e trilhas de movimentações/pendências quando o responsável precisa confirmar.

**2. Componentes da Interface (Frontend):**

- Título da página: "Importar Novos Itens via CSV"
  - O que é: Cabeçalho informativo da tela de importação.
  - Para que serve: Contextualiza a ação de upload e cadastro massivo.

- Alertas de feedback
  - O que é: Mensagens dinâmicas (success, danger, warning) exibidas após a tentativa de importação.
  - Para que serve: Informar resultado, erros de validação, itens ignorados (duplicados), etc.

- Instruções de uso
  - O que é: Bloco explicativo com passos e formato requerido do CSV, incluindo exemplo prático.
  - Para que serve: Garantir que o usuário prepare corretamente o arquivo.

- Formulário de Importação
  - Campos:
    - Local (campo de busca com autocomplete, obrigatório)
      - O que é: Campo de texto com autocomplete e um campo hidden para armazenar o ID do local selecionado.
      - Para que serve: Definir a localização dos itens importados.
    - Responsável (busca dinâmica + hidden obrigatório)
      - O que é: Campo de texto com autocomplete e um campo hidden para armazenar o ID do usuário selecionado.
      - Para que serve: Selecionar o responsável dos itens; a busca é feita na API de usuários.
    - Arquivo CSV (file obrigatório)
      - O que é: Input de upload (accept .csv,text/csv).
      - Para que serve: Enviar o arquivo contendo os dados dos itens.
    - Ações: Importar Itens (submit) e Cancelar (link para itens.php)

- Autocomplete de Responsável
  - O que é: Busca assíncrona conforme digitação (>= 2 caracteres), exibe lista de correspondências clicáveis.
  - Para que serve: Ajudar a encontrar e selecionar um usuário válido de forma rápida e precisa.

**3. Ações e Funcionalidades do Usuário:**

- Ação: Preencher Local e Responsável e enviar CSV
  - Funcionalidade: Submete o formulário para processamento server-side. O sistema valida campos obrigatórios, tipo MIME do arquivo, estrutura de cabeçalhos e conteúdo.

- Ação: Buscar e selecionar Responsável
  - Funcionalidade: Ao digitar, a tela consulta a API de usuários e permite escolher um. O ID do usuário selecionado é armazenado em um campo hidden para submissão.

- Ação: Cancelar
  - Funcionalidade: Retorna para a listagem de itens (itens.php) sem realizar importação.

**4. Funcionalidades do Backend e Regras de Negócio Associadas:**

- Permissão de acesso
  - Apenas Administrador pode acessar a rota. Caso contrário, exibe mensagem de "Acesso negado" e encerra.

- Entrada (Request)
  - Verbo HTTP e Rota: POST /importar_novos_itens_csv.php
  - Payload esperado (Request): multipart/form-data
    - local_id: number (obrigatório)
    - responsavel_id: number (obrigatório)
    - csv_file: arquivo CSV (obrigatório)

- Validações do arquivo e cabeçalhos
  - Tipos MIME aceitos: text/plain, text/csv, application/csv, application/vnd.ms-excel.
  - Leitura do cabeçalho e normalização de encoding; verificação das colunas:
    - "PATRIMÔNIO NOVO" (obrigatória)
    - "DESCRIÇÃO" (obrigatória) — aceita "DESCRIÇÃO" ou "DESCRICAO"
    - "PATRIMÔNIO ANTIGO" (opcional) — mapeado para patrimônio secundário
  - Linhas com campos obrigatórios vazios são ignoradas com aviso. Itens com patrimônio_novo já existente são ignorados com aviso específico.

- Processamento e inserção
  - Transação MySQL: inicia antes de inserir, com commit/rollback conforme sucesso/erro.
  - Para cada linha válida (novo item):
    - Item: INSERT INTO itens (nome=descricao, patrimonio_novo, patrimonio_secundario, local_id, responsavel_id, estado='Em uso', observacao='', data_cadastro=NOW(), status_confirmacao)
      - Regra de status_confirmacao: 'Confirmado' se responsavel_id == usuário logado (admin), senão 'Pendente'.
    - Se status_confirmacao = 'Pendente':
      - Insere movimentação inicial (cadastro): INSERT INTO movimentacoes (item_id, local_origem_id=local_id, local_destino_id=local_id, usuario_id=admin_id, usuario_anterior_id=NULL, usuario_destino_id=responsavel_id)
      - Cria notificação de movimentação pendente: INSERT INTO notificacoes_movimentacao (movimentacao_id, item_id, usuario_notificado_id=responsavel_id, status_confirmacao='Pendente')

- Resposta (Response)
  - Em sucesso: Mensagem "Importação realizada com sucesso! X itens foram cadastrados." (success)
  - Em avisos: Mensagens agregadas de itens ignorados (duplicados, campos vazios) em warning
  - Em erro: Mensagens de erro (danger) indicando problemas de validação, leitura de arquivo, cabeçalhos ou exceções na transação

- Endpoints auxiliares utilizados
  - GET /api/search_locais.php
    - Payload esperado (Request): querystring term=string
    - Resposta (Response): 200 OK JSON array [{ id:number, nome:string }, ...]
    - Regra: utilizado para autocomplete do local; a escolha persiste no hidden local_id
  - GET /api/search_usuarios.php
    - Payload esperado (Request): querystring term=string
    - Resposta (Response): 200 OK JSON array [{ id:number, nome:string }, ...]
    - Regra: utilizado para autocomplete do responsável; a escolha persiste no hidden responsavel_id

**5. Permissões de Acesso:**

- Administrador
  - Acesso total: pode executar importação em massa, definir local e responsável, e dispara notificações/pendências conforme regras.

- Gestor
  - Não possui acesso a esta funcionalidade nesta rota.

- Visualizador
  - Sem acesso.

- Almoxarife
  - Sem acesso (função pertence ao módulo de Patrimônio).

- Dev
  - Acesso total em ambiente de desenvolvimento para manutenção e depuração.

Notas técnicas e recomendações:
- Mistura de mysqli (operações de inserção/consulta) e PDO (dependências do sistema) em diferentes páginas; sugere-se padronizar a camada de acesso a dados.
- Tratamento de encoding dos cabeçalhos e campos com mb_* para robustez.
- Validação do tamanho e conteúdo do CSV para evitar timeouts e inconsistências em grandes importações.
- Caso de uso avançado: permitir mapeamento de colunas com nomes variados e/ou planilhas sem separador vírgula (outros delimitadores).
