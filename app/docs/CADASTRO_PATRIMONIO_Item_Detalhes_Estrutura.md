Módulo: Cadastro de Patrimônio | Estrutura da Página: Detalhes do Item
===============================================================================

**1. Visão Geral e Propósito:**

- Objetivo: Apresentar todas as informações detalhadas de um item de patrimônio, de forma organizada por seções (informações básicas, financeiras, fornecedor, documentação, patrimônio, localização/responsabilidade, datas e observações).
- Papel no módulo e no sistema: É a visão de consulta aprofundada de um ativo e ponto de partida para a ação de edição (quando permitido). No sistema "Controle de Patrimônio", fornece rastreabilidade e transparência, exibindo dados essenciais para auditoria e gestão de ativos.

**2. Componentes da Interface (Frontend):**

- Cabeçalho da página
  - O que é: Título com ícone "Detalhes do Item" e barra de ações.
  - Para que serve: Identifica a tela e exibe ações contextuais (Voltar, Editar quando permitido).

- Botão Voltar
  - O que é: Link com javascript:history.back().
  - Para que serve: Retorna à navegação anterior do usuário.

- Botão Editar (condicional)
  - O que é: Link para item_edit.php?id={id}, visível quando o usuário tem permissão (Administrador ou Gestor).
  - Para que serve: Acessar a tela de edição do item atual.

- Título do item e ID
  - O que é: Destaque com o nome do item e identificador (ID:#N).
  - Para que serve: Contextualizar o registro exibido.

- Seção: Informações Básicas
  - O que é: Bloco com Nome, Descrição detalhada, Número de Série, Estado.
  - Para que serve: Apresentar atributos principais; Estado é exibido como badge com cores conforme valor.

- Seção: Informações Financeiras
  - O que é: Bloco com Quantidade, Valor Unitário e Valor Total (calculado client-side na renderização PHP: valor * quantidade).
  - Para que serve: Exibir contexto econômico do ativo.

- Seção: Fornecedor
  - O que é: Bloco com Fornecedor (nome) e CNPJ/CPF.
  - Para que serve: Exibir origem e identificação do fornecedor.

- Seção: Documentação
  - O que é: Bloco com Processo/Documento e Nota Fiscal/Documento.
  - Para que serve: Exibir referências documentais relacionadas à aquisição/registro.

- Seção: Patrimônio
  - O que é: Bloco com Patrimônio Principal (patrimonio_novo) e Patrimônio Secundário.
  - Para que serve: Exibir codificações patrimoniais do item.

- Seção: Localização e Responsabilidade
  - O que é: Bloco com Local e Responsável (nome e email).
  - Para que serve: Identificar alocação e responsável atual do ativo.

- Seção: Datas
  - O que é: Bloco com Data de Entrada/Aceitação e Data de Cadastro.
  - Para que serve: Exibir marcos temporais relevantes, com formatação amigável.

- Seção: Observações (condicional)
  - O que é: Bloco destacado para observações, exibido apenas quando existe conteúdo.
  - Para que serve: Registrar informações adicionais relevantes ao item.

- Estilos e responsividade
  - O que é: CSS embutido para layout, grades responsivas e badges de estado.
  - Para que serve: Tornar a leitura clara em desktop e mobile.

**3. Ações e Funcionalidades do Usuário:**

- Ação: Voltar
  - Funcionalidade: Aciona javascript:history.back() retornando à página anterior.

- Ação: Editar Item (somente Admin/Gestor)
  - Funcionalidade: Abre item_edit.php?id={id} para alteração dos dados do item.

- Ação: Consultar Detalhes
  - Funcionalidade: Leitura de todas as seções do item. Campos vazios exibem "Não informado" e observações preservam quebras de linha.

- Ação: Leitura de Estado
  - Funcionalidade: Visualização do estado atual via badge colorido. Mapeamento visual conforme valor do campo.

**4. Funcionalidades do Backend e Regras de Negócio Associadas:**

- Carregamento de dados do item
  - Verificação de parâmetro: Exige querystring id numérico; caso inválido, exibe alerta e encerra.
  - Conexão: Usa PDO ($pdo) e prepared statement.
  - Consulta SQL principal:
    SELECT i.id, i.processo_documento, i.fornecedor, i.cnpj_cpf_fornecedor, i.nome, i.descricao_detalhada, i.numero_serie, i.quantidade, i.valor, i.nota_fiscal_documento, i.data_entrada_aceitacao, i.patrimonio_novo, i.patrimonio_secundario, i.data_cadastro, i.estado, i.observacao,
           l.nome AS local_nome,
           u.nome AS responsavel_nome, u.email AS responsavel_email
      FROM itens i
      LEFT JOIN locais l ON i.local_id = l.id
      LEFT JOIN usuarios u ON i.responsavel_id = u.id
     WHERE i.id = ?
  - Tratamento de erros: Em falha, loga erro e exibe mensagem genérica ao usuário; se não encontrar o item, mostra alerta "Item não encontrado".

- Regras de apresentação de dados
  - Campos vazios: Exibem "Não informado" em itálico.
  - Quantidade: number_format(0 casas decimais, separadores locale PT-BR).
  - Valores: Exibidos com prefixo "R$" e number_format(2 casas decimais, separadores PT-BR).
  - Valor Total: Calculado como valor * quantidade (quando ambos definidos), com formatação monetária.
  - Datas:
    - data_entrada_aceitacao: Exibida como dd/mm/aaaa quando possível (fallback: valor literal).
    - data_cadastro: Exibida como dd/mm/aaaa HH:ii quando possível (fallback: valor literal).
  - Observações: Saída com nl2br e htmlspecialchars para preservar quebras e segurança XSS.

- Estados e badges (observação importante)
  - Mapeamento visual: 'Bom' -> badge-success, 'Regular' -> badge-warning, demais -> badge-danger.
  - Observação de consistência: Em outras telas (ex.: listagem) existem estados como "Em uso", "Ocioso", "Recuperável", "Inservível". Esta divergência de domínio de valores deve ser alinhada para consistência do sistema.

- Endpoints da API utilizados
  - Nenhum endpoint AJAX/REST é invocado nesta página. Toda a informação é carregada via PHP no servidor na renderização da página.

**5. Permissões de Acesso:**

- Administrador
  - Acesso: Permitido.
  - Funcionalidades: Visualizar todos os dados; acessar botão Editar.

- Gestor
  - Acesso: Permitido.
  - Funcionalidades: Visualizar dados; acessar botão Editar.

- Visualizador
  - Acesso: Permitido (somente leitura).
  - Funcionalidades: Navegação e leitura de todas as seções. Botão Editar não é exibido.

- Almoxarife
  - Acesso: Preferencialmente somente leitura no módulo de Patrimônio, salvo regras específicas de negócio.

- Dev
  - Acesso total em ambiente de desenvolvimento para manutenção e depuração.

Notas de segurança e navegação:
- A página valida apenas o parâmetro id e a disponibilidade de conexão PDO; controle de autenticação/autorização deve ser garantido anteriormente (ex.: includes/header.php), visto que a página em si não implementa checagens granulares de acesso além da visibilidade do botão Editar.
