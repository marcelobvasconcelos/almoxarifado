Módulo: Cadastro de Patrimônio | Estrutura da Página: Editar Item
===============================================================================

**1. Visão Geral e Propósito:**

- Objetivo: Permitir a alteração dos dados de um item de patrimônio existente, respeitando regras de permissão por perfil e atualizando os campos principais do registro.
- Papel no módulo e no sistema: Tela de manutenção de dados do ativo no módulo “Cadastro de Patrimônio”. No sistema, garante correção e atualização de informações, preservando controle de acesso (Administrador e Gestor responsável).

**2. Componentes da Interface (Frontend):**

- Título: "Editar Item"
  - O que é: Cabeçalho da página de edição.
  - Para que serve: Indicar o contexto de alteração de um item existente.

- Formulário de edição
  - O que é: Conjunto de campos editáveis do item.
  - Para que serve: Atualizar dados do ativo.
  - Campos e comportamentos:
    - Nome (texto)
      - Para que serve: Nome descritivo do ativo.
    - Patrimônio Novo (texto)
      - Para que serve: Código patrimonial principal; deve permanecer único no sistema.
    - Patrimônio Secundário (texto)
      - Para que serve: Identificador patrimonial complementar/legado.
    - Local (select)
      - Para que serve: Definir a alocação do ativo.
    - Responsável
      - Para que serve: Usuário responsável pelo ativo.
      - Comportamento: 
        - Administrador: select para alterar o responsável.
        - Gestor: campo somente leitura (texto desabilitado) com hidden para manter o valor atual.
    - Estado (select)
      - Para que serve: Situação do item. Opções: Em uso, Ocioso, Recuperável, Inservível.
    - Observação (textarea)
      - Para que serve: Anotações livres sobre o item.
    - Ações
      - Salvar Alterações (submit): aplica as mudanças.
      - Cancelar (link para itens.php): retorna à listagem sem salvar.

- Mensagens/Alertas
  - O que é: Exibições de erro genéricas ou de contexto (Item não encontrado, Erro ao buscar/atualizar item, Acesso negado).
  - Para que serve: Informar o usuário sobre falhas na carga, permissão ou persistência.

**3. Ações e Funcionalidades do Usuário:**

- Ação: Acessar a edição do item
  - Funcionalidade: Rota requer querystring id; carrega dados do item. Se não encontrar, exibe "Item não encontrado".

- Ação: Alterar campos e salvar
  - Funcionalidade: Submeter o formulário (POST) atualiza os campos. 
    - Administrador: pode alterar nome, patrimônios, local, responsável, estado e observação.
    - Gestor (se for o responsável pelo item): pode alterar nome, patrimônios, local, estado e observação (não altera responsável).
  - Resultado: Em sucesso, redireciona para itens.php?status=item_editado&nome={nome}; em erro, exibe mensagem.

- Ação: Cancelar
  - Funcionalidade: Link para itens.php sem enviar alterações.

**4. Funcionalidades do Backend e Regras de Negócio Associadas:**

- Carregamento do item
  - Verificação: Leitura do parâmetro id.
  - Consulta inicial:
    SELECT i.*, u.nome AS responsavel_nome
      FROM itens i
      JOIN usuarios u ON i.responsavel_id = u.id
     WHERE i.id = ?
  - Tratamento: Se não existir, renderiza página com alerta e encerra.

- Regras de autorização
  - Permissão para editar:
    - Administrador: sempre permitido.
    - Gestor: somente se for o responsável atual do item (item.responsavel_id == usuário logado).
    - Outros: acesso negado.

- Submissão e atualização
  - Rota: POST /item_edit.php?id={id}
  - Payload esperado (Request): application/x-www-form-urlencoded
    - nome: string
    - patrimonio_novo: string
    - patrimonio_secundario: string (opcional)
    - local_id: number
    - estado: enum { 'Em uso', 'Ocioso', 'Recuperável', 'Inservível' }
    - observacao: string (opcional)
    - responsavel_id: number (apenas quando Administrador)
  - Atualização no banco (conforme perfil):
    - Administrador: UPDATE itens SET nome=?, patrimonio_novo=?, patrimonio_secundario=?, local_id=?, responsavel_id=?, estado=?, observacao=? WHERE id=?
    - Gestor: UPDATE itens SET nome=?, patrimonio_novo=?, patrimonio_secundario=?, local_id=?, estado=?, observacao=? WHERE id=?
  - Resposta (Response): Redirect 302 para itens.php?status=item_editado&nome={nome} em sucesso; em erro, mensagem "Erro ao atualizar item".

- Dados auxiliares de formulário
  - Locais: SELECT id, nome FROM locais (sem filtro adicional nesta página).
  - Usuários: SELECT id, nome FROM usuarios (sem filtro adicional nesta página). Exibidos no select apenas para Administrador.

- Regras de Negócio e validações implícitas
  - Estados permitidos: Em uso, Ocioso, Recuperável, Inservível.
  - Unicidade de patrimônio_novo: A página não trata explicitamente erro de duplicidade; supõe-se restrição única na base (erro do banco pode ocorrer se houver colisão).
  - Integridade de permissões: Gestor não pode alterar responsável.

- Endpoints externos (AJAX/REST)
  - Não há chamadas AJAX nesta página; toda a operação é via submissão tradicional do formulário.

**5. Permissões de Acesso:**

- Administrador
  - Acesso total. Pode editar todos os campos, inclusive trocar o responsável.

- Gestor
  - Pode editar apenas itens dos quais é o responsável. Não pode alterar o responsável do item.

- Visualizador
  - Não tem acesso à edição (recebe "Acesso negado").

- Almoxarife
  - Sem permissão nesta tela (foco no módulo Almoxarifado).

- Dev
  - Acesso total em ambiente de desenvolvimento para manutenção e depuração.

Observações técnicas:
- Mistura de responsabilidades de controle e renderização na mesma rota; o header/footer é incluído somente após validações e carregamento, evitando renderização parcial em casos de erro.
- Uso de PDO para consultas/atualizações e carregamento de listas; sem validações detalhadas campo a campo (p. ex. formatos), o que pode ser aprimorado.
- Não há tokens CSRF explícitos; recomenda-se implementar.
