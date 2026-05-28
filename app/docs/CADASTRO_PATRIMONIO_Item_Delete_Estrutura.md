Módulo: Cadastro de Patrimônio | Estrutura da Página: Excluir Item
===============================================================================

**1. Visão Geral e Propósito:**

- Objetivo: Executar a exclusão lógica (soft-delete) de um item de patrimônio, preservando histórico e integridade referencial, movendo o item para um estado especial de "Excluido" e atribuindo-o ao usuário "Lixeira".
- Papel no módulo e no sistema: Fornece mecanismo controlado de remoção de itens no módulo “Cadastro de Patrimônio”, evitando perda de histórico (movimentações não são apagadas). No sistema, estabelece uma prática segura de descarte com possibilidade de auditoria/restauração via gestão de excluídos.

**2. Componentes da Interface (Frontend):**

- Não há um formulário dedicado nesta rota; a ação é disparada tipicamente a partir de ícones/links em outras telas (ex.: listagem de itens), que solicitam confirmação via diálogo do navegador antes de redirecionar para esta rota.

**3. Ações e Funcionalidades do Usuário:**

- Ação: Confirmar exclusão
  - Funcionalidade: Na listagem (itens.php), ao clicar no ícone "Excluir" e confirmar no diálogo, a navegação redireciona para item_delete.php?id={id}. Se o usuário possuir permissão (Administrador), o item é marcado como "Excluido" e atribuído ao usuário "Lixeira".
  - Resultado: Redireciona para itens.php em sucesso. Em erro, mensagem textual é exibida.

**4. Funcionalidades do Backend e Regras de Negócio Associadas:**

- Regras de permissão
  - Apenas Administrador pode executar esta ação; verificado no início da rota.

- Exclusão Lógica (Soft-Delete)
  - Estratégia: Não remove movimentações (histórico preservado). Atualiza o item para estado='Excluido' e troca o responsavel_id para o usuário especial "Lixeira".
  - Pré-condição: Existir um usuário com nome 'Lixeira' na tabela usuarios (há scripts auxiliares no repositório para criar/atualizar esse usuário).

- Fluxo transacional
  - Inicia transação MySQL.
  - Busca o id do usuário 'Lixeira': SELECT id FROM usuarios WHERE nome='Lixeira'.
  - Atualiza item: UPDATE itens SET estado='Excluido', responsavel_id=? WHERE id=?.
  - Em sucesso: commit e redirect para itens.php.
  - Em falha: rollback e exibe mensagem de erro.

- Endpoint/Rota
  - GET /item_delete.php?id={id}
  - Payload esperado (Request): querystring id=number.
  - Resposta (Response): Redirect 302 para itens.php em sucesso; em falha exibe erro descritivo.

- Regras de Negócio adicionais
  - O histórico de movimentações não é alterado/apagado.
  - Este processo viabiliza a futura restauração via rotas específicas (não cobertas nesta página).

**5. Permissões de Acesso:**

- Administrador
  - Pode executar exclusão lógica.

- Gestor
  - Não possui permissão para exclusão nesta rota.

- Visualizador
  - Sem permissão.

- Almoxarife
  - Sem permissão (foco no módulo Almoxarifado).

- Dev
  - Acesso total em ambiente de desenvolvimento para manutenção e depuração.

Observações e boas práticas:
- Requer sessão ativa para leitura de permissões.
- Implementa transação para garantir atomicidade.
- Recomenda-se manter páginas de "Itens Excluídos" e "Restaurar Itens" para gestão do ciclo de vida.
