Módulo: Cadastro de Patrimônio | Estrutura da Página: Adicionar Novo Item
===============================================================================

**1. Visão Geral e Propósito:**

- Objetivo: Permitir o cadastro de um novo item de patrimônio, garantindo validações de negócio, atribuição correta de local e responsável, e registro de notificação do evento.
- Papel no módulo e no sistema: É a principal entrada de dados para novos ativos no módulo “Cadastro de Patrimônio”. Integra-se com regras de permissão (Administrador/Gestor), controla status de confirmação do responsável e dispara notificações administrativas.

**2. Componentes da Interface (Frontend):**

- Título: "Adicionar Novo Item"
  - O que é: Cabeçalho da página de cadastro.
  - Para que serve: Contextualizar o usuário sobre a ação de inclusão.

- Alerta informativo (apenas Gestor sem itens cadastrados)
  - O que é: Mensagem orientando a escolher um local antes do primeiro cadastro.
  - Para que serve: Guiar o primeiro passo do Gestor que ainda não possui itens alocados.

- Formulário de seleção de local (etapa inicial – Gestor sem itens)
  - O que é: Campo de busca com autocomplete "Selecione um Local" (locais aprovados) + botão Continuar.
  - Para que serve: Definir o local inicial para possibilitar o cadastro completo. O sistema preenche o campo de busca com o nome do local selecionado.

- Formulário de cadastro do item
  - Campos:
    - Nome (texto, obrigatório)
      - Para que serve: Nome do ativo.
    - Patrimônio Novo (texto, obrigatório)
      - Para que serve: Código patrimonial principal; único no sistema.
    - Patrimônio Secundário (texto, opcional)
      - Para que serve: Código patrimonial adicional ou legado.
    - Local (campo de busca com autocomplete, obrigatório)
      - Para que serve: Unidade/setor onde o item ficará alocado. Para Gestor com local pré-selecionado, o campo é preenchido automaticamente.
    - Responsável
      - Para que serve: Usuário responsável pelo item.
      - Gestor: campo fixo com seu próprio usuário (hidden responsavel_id).
      - Administrador: campo de busca com autocomplete para usuários aprovados, filtrando fora "Lixeira" e, se o admin não for Dev, também oculta o perfil Dev.
    - Estado (select, obrigatório)
      - Para que serve: Situação do item. Opções: Em uso, Ocioso, Recuperável, Inservível.
    - Observação (textarea, opcional)
      - Para que serve: Informações adicionais.
  - Ações:
    - Adicionar (submit)
      - Para que serve: Enviar os dados para criação do item.
    - Cancelar (link para itens.php)
      - Para que serve: Abandonar o cadastro e voltar à listagem.
  - Mensagens de erro por campo
    - O que é: help-block exibindo mensagens de validação server-side.
    - Para que serve: Informar inconsistências/ausências de dados obrigatórios.

**3. Ações e Funcionalidades do Usuário:**

- Ação: Selecionar local inicial (Gestor sem itens)
  - Funcionalidade: Digitar e selecionar um local aprovado no campo de busca. O sistema redireciona para item_add.php?local_id={id}, exibindo o formulário completo com o local pré-selecionado no campo de busca.

- Ação: Preencher e enviar o formulário de cadastro
  - Funcionalidade: Submeter POST para a própria rota. Validações server-side são aplicadas:
    - Nome: obrigatório.
    - Patrimônio Novo: obrigatório; deve ser único.
    - Local: obrigatório; para Gestor com itens, deve ser um local onde já possua itens (restrição de domínio).
    - Responsável: obrigatório para Administrador; para Gestor é o próprio usuário logado.
    - Estado: obrigatório (uma das opções válidas).
  - Em sucesso: cria o item, define status_confirmacao conforme regras, cria notificações vinculadas ao item e redireciona para itens.php com status=item_adicionado e o nome do item na querystring.
  - Em erro: exibe mensagens em contexto. Se houver duplicidade de patrimônio, exibe mensagem específica com o valor duplicado.

**4. Funcionalidades do Backend e Regras de Negócio Associadas:**

- Regras de permissão e fluxo
  - Acesso permitido somente a Administrador e Gestor; outros perfis recebem alerta "Acesso negado" e a página encerra.
  - Gestor sem itens cadastrados: etapa prévia para seleção de local.
  - Gestor com itens: só pode cadastrar em locais onde já possui itens (SELECT de verificação por responsavel_id e local_id).

- Carregamento de dados auxiliares
  - Locais (para Administrador ou Gestor, conforme contexto):
    - SELECT id, nome FROM locais WHERE status='aprovado' ORDER BY nome ASC
    - Para Gestor com itens: locais distintos relacionados aos itens do gestor.
  - Responsáveis (apenas Administrador):
    - SELECT u.id, u.nome FROM usuarios u JOIN perfis p ON u.permissao_id = p.id WHERE u.status='aprovado' AND u.nome!='Lixeira' [AND p.nome!='Dev' se o Admin não for Dev] ORDER BY u.nome ASC

- Validações específicas de negócio
  - Patrimônio Novo é único: tentativa de inserir duplicado resulta em erro do MySQL (errno 1062) e mensagem específica com o valor do patrimônio duplicado.
  - Local permitido para Gestor: se não for o primeiro item, o local deve pertencer ao conjunto de locais onde o gestor já possui itens.

- Inserção do item
  - Rota: POST /item_add.php
  - Payload esperado (Request): application/x-www-form-urlencoded
    - nome: string
    - patrimonio_novo: string
    - patrimonio_secundario: string (opcional)
    - local_id: number
    - responsavel_id: number (Admin) | definido automaticamente (Gestor)
    - estado: enum { 'Em uso', 'Ocioso', 'Recuperável', 'Inservível' }
    - observacao: string (opcional)
  - Regras de Negócio (persistência):
    - status_confirmacao: 'Confirmado' se responsavel_id == usuário logado; senão 'Pendente'.
    - data_cadastro: NOW().
  - Resposta (Response): Redirect 302 para itens.php?status=item_adicionado&nome={nome_codificado} em sucesso; em erro, re-renderização com mensagens.

- Notificações associadas (após inserção bem-sucedida)
  - Inserção em notificacoes:
    - Campos: usuario_id (admin_id), administrador_id (admin_id), tipo='cadastro', mensagem, status='Pendente'.
    - Observação: O código utiliza o id do usuário logado (admin_id) tanto para usuario_id quanto para administrador_id.
  - Inserção em notificacoes_itens_detalhes:
    - Campos: notificacao_id (lastInsertId), item_id (novo_item_id), status_item (status_confirmacao).
  - Regra de negócio: registrar a criação do item e seu status, permitindo rastreabilidade.

- Estrutura de dados afetada (tabelas)
  - itens: INSERT (nome, patrimonio_novo, patrimonio_secundario, local_id, responsavel_id, estado, observacao, data_cadastro, status_confirmacao)
  - notificacoes: INSERT (usuario_id, administrador_id, tipo, mensagem, status)
  - notificacoes_itens_detalhes: INSERT (notificacao_id, item_id, status_item)

**5. Permissões de Acesso:**

- Administrador
  - Pode acessar a página e cadastrar itens.
  - Pode selecionar qualquer local aprovado e qualquer responsável aprovado (exceto 'Lixeira' e, se não for Dev, não visualiza perfil Dev na lista).
  - Dispara notificações ao cadastrar.

- Gestor
  - Pode acessar a página e cadastrar itens.
  - Primeiro cadastro: deve selecionar um local aprovado. Cadastros subsequentes: restrito a locais nos quais já possui itens.
  - Responsável é sempre o próprio gestor.
  - status_confirmacao definido como 'Confirmado' se ele mesmo for o responsável do item.

- Visualizador
  - Não possui acesso a esta ação (recebe "Acesso negado").

- Almoxarife
  - Perfil destinado ao módulo de Almoxarifado; não possui permissão para cadastrar itens de patrimônio nesta tela.

- Dev
  - Acesso total em ambiente de desenvolvimento para manutenção e depuração.

Considerações técnicas e de segurança:
- A página inicia sessão e exige controle de permissão antes de renderizar o formulário principal.
- Usa mysqli para inserção/consultas e PDO para inserções nas tabelas de notificações (mistura de drivers na mesma rota). Recomendável padronizar camada de acesso a dados.
- Tratamento explícito para erro de chave única em patrimonio_novo.
- Dados são escapados/validados no output e sanitizados no input para reduzir riscos de XSS/SQLi (com uso de prepared statements e htmlspecialchars no echo de campos).
