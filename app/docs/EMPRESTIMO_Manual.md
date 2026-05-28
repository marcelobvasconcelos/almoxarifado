# [GESTOR] Manual do Módulo de Empréstimos

O módulo de empréstimos permite que usuários solicitem itens temporariamente de outros responsáveis, com aprovação e controle de devolução.

---

## **[VISUALIZADOR] Como Solicitar um Empréstimo**

1. Acesse **Empréstimos** no menu
2. Na seção "Itens Disponíveis para Empréstimo", busque o item desejado
3. Clique em **Solicitar Empréstimo**
4. Preencha os campos obrigatórios:
   - **Data de Devolução Prevista:** Quando você pretende devolver o item
   - **Local de Uso:** Onde o item será utilizado
   - **Justificativa:** Motivo da solicitação
5. Clique em **Enviar Solicitação**

**Observações:**
- Você não pode solicitar itens que já são de sua responsabilidade
- Você não pode solicitar um item que já possui solicitação pendente
- A data de devolução deve ser futura

---

## **[VISUALIZADOR] Acompanhar Pedidos Pendentes**

1. Acesse **Empréstimos > Pedidos Pendentes**
2. Visualize o status de cada solicitação:
   - **Pendente:** Aguardando aprovação do responsável
   - **Aprovado:** Aprovado, aguardando retirada
   - **Em Uso:** Item em sua posse
   - **Devolvido:** Empréstimo finalizado
   - **Cancelado:** Solicitação rejeitada

---

## **[GESTOR] Disponibilizar Itens para Empréstimo**

1. Acesse **Itens do Inventário**
2. Clique em **Editar** no item que você é responsável
3. Marque a opção **Disponível para Empréstimo**
4. Salve as alterações

**Importante:** Apenas o responsável pelo item ou administradores podem disponibilizar itens para empréstimo.

---

## **[GESTOR] Aprovar ou Rejeitar Solicitações**

1. Acesse **Empréstimos > Aprovar Meus Itens**
2. Visualize as solicitações pendentes dos seus itens
3. Clique em **Aprovar** ou **Rejeitar**
4. Para rejeitar, informe o motivo
5. Confirme a ação

**Após aprovação:**
- O solicitante recebe notificação
- O item passa para status "Aprovado"
- O responsável temporário é registrado no sistema

---

## **[ADMINISTRADOR] Dashboard de Empréstimos**

Acesse **Empréstimos > Dashboard** para visualizar:

**Indicadores:**
- Total de Empréstimos
- Empréstimos Pendentes
- Empréstimos Em Uso
- Empréstimos Atrasados
- Itens Disponíveis

**Gráficos:**
- Distribuição por Status
- Top 10 Itens Mais Solicitados
- Top 10 Usuários Solicitantes

---

## **[ADMINISTRADOR] Gerenciar Todos os Empréstimos**

1. Acesse **Empréstimos**
2. Visualize todos os empréstimos do sistema
3. Use os filtros para encontrar empréstimos específicos
4. Administradores podem aprovar/rejeitar qualquer solicitação

---

## **Estados do Empréstimo**

- **Pendente:** Aguardando aprovação do responsável
- **Aprovado:** Aprovado pelo responsável, aguardando retirada
- **Em Uso:** Item está com o solicitante
- **Devolvido:** Item foi devolvido ao responsável original
- **Cancelado:** Solicitação foi rejeitada

---

## **Regras Importantes**

- Itens movimentados para outro responsável perdem a disponibilidade para empréstimo
- Itens restaurados da lixeira não ficam disponíveis para empréstimo automaticamente
- Itens excluídos perdem a disponibilidade para empréstimo
- O responsável original do item não muda durante o empréstimo
- O campo "Responsável Temporário" indica quem está com o item emprestado
