# Relatórios e Gráficos do Sistema

## Visão Geral

O sistema de inventário oferece dois níveis de visualização de dados através de gráficos e relatórios:

1. **Dashboard Principal** - Visão rápida com indicadores essenciais
2. **Relatórios Avançados** - Análises detalhadas e indicadores de desempenho

---

## Dashboard Principal

O Dashboard Principal apresenta uma visão geral do sistema com os seguintes indicadores:

### Cards de Estatísticas

- **Itens Totais**: Quantidade total de itens cadastrados no sistema
- **Locais**: Número de locais cadastrados
- **Usuários**: Quantidade de usuários ativos
- **Movimentações**: Total de movimentações registradas
- **Notificações Pendentes**: Itens aguardando confirmação

### Gráficos Interativos (Carrossel)

#### Gráfico de Pizza - Alterna entre:

**1. Itens por Estado**
- Mostra a distribuição dos itens por estado (Em uso, Ocioso, Recuperável, Inservível)
- **Utilidade**: Identifica rapidamente a proporção de itens em cada estado
- **Ação**: Ajuda a detectar excesso de itens ociosos ou inservíveis que precisam de atenção

**2. Itens por Status de Confirmação**
- Exibe quantos itens estão Confirmados, Pendentes ou Não Confirmados
- **Utilidade**: Monitora a eficiência do processo de confirmação de movimentações
- **Ação**: Identifica gargalos no fluxo de aprovação de itens

#### Gráfico de Barras - Alterna entre:

**1. Top 5 Locais com Mais Itens**
- Lista os 5 locais que concentram mais itens
- **Utilidade**: Identifica onde está concentrado o patrimônio
- **Ação**: Auxilia no planejamento de redistribuição e organização física

**2. Top 5 Usuários com Mais Itens**
- Mostra os 5 responsáveis com maior quantidade de itens sob sua guarda
- **Utilidade**: Identifica usuários com maior responsabilidade patrimonial
- **Ação**: Facilita auditorias e verificações de responsabilidade

---

## Relatórios Avançados

Acesse através do botão **"Relatórios Avançados"** no Dashboard Principal.

### 1. Taxa de Utilização do Patrimônio (Gauge)

**Tipo**: Velocímetro (Gauge)

**O que mostra**: Percentual de itens que estão "Em uso" em relação ao total

**Utilidade**:
- Mede a eficiência de uso do patrimônio institucional
- Identifica se há muitos itens parados (ociosos)
- Indicador de aproveitamento de recursos

**Como interpretar**:
- **Acima de 70%**: Boa utilização do patrimônio
- **Entre 50-70%**: Utilização moderada, verificar itens ociosos
- **Abaixo de 50%**: Muitos itens parados, necessita ação

**Ações recomendadas**:
- Taxa baixa: Redistribuir itens ociosos ou considerar descarte de inservíveis
- Taxa alta: Monitorar necessidade de novos itens

---

### 2. Evolução de Cadastros (Últimos 6 Meses)

**Tipo**: Gráfico de Linha

**O que mostra**: Quantidade de itens cadastrados mês a mês nos últimos 6 meses

**Utilidade**:
- Identifica tendências de crescimento ou redução do patrimônio
- Detecta períodos de maior atividade de cadastro
- Auxilia no planejamento de recursos

**Como interpretar**:
- **Linha ascendente**: Crescimento do patrimônio
- **Linha descendente**: Redução (pode indicar descartes ou transferências)
- **Picos**: Períodos de aquisição em massa (licitações, compras)

**Ações recomendadas**:
- Picos de cadastro: Verificar se todos os itens foram devidamente conferidos
- Períodos sem cadastro: Pode indicar necessidade de atualização do inventário

---

### 3. Locais com Mais Movimentações (Últimos 30 Dias)

**Tipo**: Gráfico de Barras Horizontais

**O que mostra**: Top 5 locais que receberam mais movimentações no último mês

**Utilidade**:
- Identifica locais com maior rotatividade de itens
- Detecta áreas com maior dinâmica operacional
- Auxilia no planejamento logístico

**Como interpretar**:
- **Muitas movimentações**: Local com alta atividade, pode necessitar mais atenção
- **Poucas movimentações**: Local estável ou subutilizado

**Ações recomendadas**:
- Locais com muita movimentação: Verificar se há necessidade de reorganização
- Locais sem movimentação: Avaliar se itens estão sendo utilizados

---

### 4. Histórico de Movimentações (Últimos 6 Meses)

**Tipo**: Gráfico de Linha

**O que mostra**: Quantidade total de movimentações realizadas mês a mês

**Utilidade**:
- Identifica sazonalidade nas movimentações
- Detecta períodos de maior atividade operacional
- Auxilia no planejamento de recursos humanos

**Como interpretar**:
- **Picos regulares**: Pode indicar processos periódicos (início de semestre, etc.)
- **Variação irregular**: Movimentações pontuais ou não planejadas
- **Tendência crescente**: Aumento da dinâmica operacional

**Ações recomendadas**:
- Identificar padrões para otimizar processos
- Planejar equipe para períodos de pico

---

### 5. Distribuição de Estados por Local (Top 5)

**Tipo**: Gráfico de Barras Empilhadas

**O que mostra**: Para cada um dos 5 principais locais, mostra quantos itens estão em cada estado (Em uso, Ocioso, Recuperável, Inservível)

**Utilidade**:
- Visão completa da situação de cada local
- Identifica locais com problemas específicos (muitos ociosos ou inservíveis)
- Facilita priorização de ações corretivas

**Como interpretar**:
- **Muito verde (Em uso)**: Local bem utilizado
- **Muito amarelo (Ocioso)**: Itens parados, avaliar redistribuição
- **Muito azul (Recuperável)**: Necessita manutenção
- **Muito vermelho (Inservível)**: Necessita descarte

**Ações recomendadas**:
- Locais com muitos ociosos: Redistribuir para áreas que necessitam
- Locais com muitos recuperáveis: Priorizar manutenção
- Locais com muitos inservíveis: Iniciar processo de descarte

---

## Dicas de Uso

### Frequência de Análise Recomendada

- **Dashboard Principal**: Consulta diária para monitoramento geral
- **Taxa de Utilização**: Análise mensal
- **Evolução de Cadastros**: Análise mensal ou trimestral
- **Movimentações**: Análise semanal ou mensal
- **Distribuição por Local**: Análise mensal ou quando planejar reorganizações

### Tomada de Decisão Baseada em Dados

1. **Identifique padrões** nos gráficos de linha (evolução e histórico)
2. **Compare períodos** para detectar mudanças significativas
3. **Priorize ações** baseado nos gráficos de distribuição
4. **Monitore indicadores** (taxa de utilização) regularmente
5. **Documente decisões** tomadas com base nos relatórios

### Exportação de Dados

Para análises mais detalhadas ou apresentações:
- Use a função de impressão do navegador (Ctrl+P) para salvar como PDF
- Capture telas dos gráficos para incluir em relatórios
- Os dados podem ser exportados através das funcionalidades de exportação do sistema

---

## Perguntas Frequentes

**P: Com que frequência os gráficos são atualizados?**
R: Os gráficos são atualizados em tempo real sempre que a página é carregada, refletindo os dados mais recentes do banco de dados.

**P: Posso personalizar os períodos de análise?**
R: Atualmente os períodos são fixos (6 meses para históricos, 30 dias para recentes). Personalizações podem ser solicitadas ao administrador do sistema.

**P: Os gráficos consideram itens excluídos?**
R: Não, itens com estado "Excluído" são automaticamente filtrados de todas as análises.

**P: Como interpretar uma taxa de utilização muito alta (acima de 90%)?**
R: Pode indicar que o patrimônio está sendo bem aproveitado, mas também pode significar falta de itens de reserva. Avalie a necessidade de aquisição de novos itens.

---

## Suporte

Para dúvidas sobre interpretação de gráficos ou sugestões de novos indicadores, entre em contato com o administrador do sistema.
