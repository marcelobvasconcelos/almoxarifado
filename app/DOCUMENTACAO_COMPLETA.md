
# Documentação Completa do Sistema de Inventário

## 1. Visão Geral e README

Este é um sistema de gerenciamento de inventário desenvolvido em PHP puro com MySQL. Ele permite o controle de itens, seus locais de armazenamento, responsáveis e o registro de movimentações. O sistema possui um sistema de autenticação de usuários com diferentes níveis de permissão (Administrador, Gestor, Visualizador).

### 1.1. Módulo de Almoxarifado

Este módulo é uma extensão responsável pela gestão de materiais em um almoxarifado, permitindo o cadastro de itens, controle de estoque, registro de entradas e saídas, e sistema de notificações para requisições.

#### Funcionalidades do Almoxarifado

*   **Gestão de Itens:** Cadastro, edição, exclusão e visualização de detalhes de materiais.
*   **Controle de Estoque:** Registro de entradas e saídas, com movimentações automáticas.
*   **Sistema de Notificações para Requisições:** Fluxo completo desde a criação da requisição pelo usuário até a aprovação/rejeição pelo administrador, com histórico de conversas e agendamento de entrega.

## 2. Configuração do Ambiente de Desenvolvimento

Para configurar e executar este projeto localmente, você precisará de um ambiente de servidor web que suporte PHP e MySQL, como o XAMPP.

### Requisitos

*   **PHP:** Versão 7.4 ou superior (testado com PHP 8.x)
*   **MySQL:** Versão 5.7 ou superior
*   **Servidor Web:** Apache (incluído no XAMPP)

### Instalação (Usando XAMPP)

1.  **Baixe e Instale o XAMPP:**
    *   Acesse o site oficial do XAMPP: [https://www.apachefriends.org/index.html](https://www.apachefriends.org/index.html)
    *   Baixe a versão compatível com seu sistema operacional e siga as instruções de instalação.

2.  **Clone ou Copie o Projeto:**
    *   Clone este repositório para o diretório `htdocs` do seu XAMPP (ex: `C:\xampp\htdocs\inventario`).

3.  **Inicie o Apache e MySQL:**
    *   Abra o "XAMPP Control Panel" e inicie os módulos "Apache" e "MySQL".

### Configuração do Banco de Dados

1.  **Acesse o phpMyAdmin:**
    *   No "XAMPP Control Panel", clique no botão "Admin" ao lado do módulo MySQL.

2.  **Crie o Banco de Dados:**
    *   Crie um novo banco de dados com o nome `inventario_db` e `Collation` para `utf8mb4_general_ci`.

3.  **Importe o Esquema do Banco de Dados:**
    *   Selecione o banco de dados `inventario_db`, clique na aba "Importar", escolha o arquivo `database.sql` da raiz do projeto e execute.

4.  **Configure as Credenciais:**
    *   Abra o arquivo `config/db.php` e atualize as constantes `DB_SERVER`, `DB_USERNAME`, `DB_PASSWORD` e `DB_NAME` com as credenciais do seu banco de dados.

## 3. Arquitetura e Decisões Técnicas

### 3.1. Visão Geral
O sistema de notificações e disputas foi implementado para criar um fluxo de comunicação robusto entre administradores e usuários para a resolução de disputas sobre a movimentação de itens.

### 3.2. Tecnologias e Padrões
*   **Backend:** PHP 8+ com PDO para interação com o banco de dados.
*   **Frontend:** JavaScript (ES6) com `fetch` para AJAX.
*   **Banco de Dados:** A lógica depende das tabelas `itens`, `notificacoes_movimentacao` e `notificacoes_respostas_historico`.

### 3.3. Decisões de Arquitetura
*   **Ordenação Dinâmica:** As listas de notificações são ordenadas por `data_atualizacao` para priorizar itens que necessitam de atenção. Qualquer alteração no estado de uma notificação **deve** atualizar este campo.
*   **Histórico de Conversa Centralizado:** A tabela `notificacoes_respostas_historico` é a única fonte para o diálogo, garantindo a ordem cronológica.
*   **Ações em Massa:** As ações em massa são processadas com base em uma lista de `notif_ids` (chaves primárias) para evitar ambiguidade.

### 3.4. Fluxo de Controle Financeiro do Almoxarifado
O sistema segue a hierarquia: **Empenhos -> Notas Fiscais -> Materiais**.
*   **Saldo do Empenho:** O saldo de um empenho é debitado sempre que uma nota fiscal vinculada a ele é registrada.
*   **Rastreabilidade:** Foi implementada a vinculação direta de materiais a notas fiscais e campos de auditoria (`data_criacao`, `usuario_criacao`) para melhorar a rastreabilidade.
*   **Histórico de Saldo:** A tabela `empenhos_saldo_historico` armazena todas as alterações de saldo dos empenhos para fins de auditoria.

## 4. Estrutura de Arquivos
*   `almoxarifado/`: Módulo de almoxarifado.
*   `api/`: Endpoints de API para requisições AJAX.
*   `config/`: Arquivos de configuração (ex: `db.php`).
*   `css/`: Arquivos de estilo.
*   `docs/`: Documentação do projeto.
*   `includes/`: Partes reutilizáveis de código (header, footer).
*   `uploads/`: Arquivos de upload.
*   `vendor/`: Bibliotecas de terceiros (via Composer).
*   `*.php`: Arquivos principais na raiz do projeto para cada funcionalidade (ex: `itens.php`, `login.php`, `movimentacoes.php`).

## 5. Manual de Uso

### 5.1. Perfis de Usuário
*   **Administrador:** Acesso total.
*   **Gestor:** Gerencia seus itens, solicita locais e participa do fluxo de notificações.
*   **Visualizador:** Apenas consulta de dados.

### 5.2. Funcionalidades de Gestor
*   **Adicionar e Editar Itens:** Cadastra e edita ativos sob sua responsabilidade.
*   **Notificações e Disputas:** Confirma ou recusa movimentações de itens, comunicando-se com o administrador através de um histórico de mensagens.

### 5.3. Funcionalidades de Administrador
*   **Gerenciamento Completo:** CRUD para Itens, Locais e Usuários.
*   **Gerenciamento de Movimentações:** Registra transferências e resolve disputas de movimentação.
*   **Lixeira:** Itens excluídos vão para um usuário especial "Lixeira" e podem ser restaurados.
*   **Dashboard (ToWR):** A dashboard inicial oferece um resumo visual do sistema com estatísticas, gráficos e atalhos rápidos, com explicações contextuais para cada elemento.

## 6. Plano de Testes Unificado

### 6.1. Autenticação e Usuários
*   [ ] Testar login/logout com credenciais válidas e inválidas.
*   [ ] Testar registro de usuário e fluxo de aprovação pelo administrador.
*   [ ] Verificar se cada perfil de usuário (Admin, Gestor, Visualizador, Almoxarife) tem acesso apenas às suas funcionalidades permitidas.

### 6.2. Gerenciamento de Itens (Inventário Legado)
*   [ ] Cadastrar, editar e excluir um item (verificar se vai para a lixeira).
*   [ ] Restaurar um item da lixeira.
*   [ ] Registrar uma movimentação de item e testar o fluxo de notificação (confirmação e recusa pelo Gestor).
*   [ ] Testar a resposta do Admin a uma recusa.

### 6.3. Módulo Almoxarifado
*   [ ] **Empenhos e Notas Fiscais:** Criar um empenho, registrar uma nota fiscal vinculada e verificar se o saldo do empenho é debitado corretamente.
*   [ ] **Materiais:** Cadastrar um novo material.
*   [ ] **Entrada de Estoque:** Registrar a entrada de um material, vinculando a uma nota fiscal, e verificar se o estoque do material e os saldos da nota e do empenho são atualizados.
*   [ ] **Requisições:** Como usuário, criar uma requisição. Como almoxarife/admin, aprovar ou rejeitar a requisição e verificar se o estoque é debitado na aprovação.
*   [ ] **Cálculos:** Verificar a precisão dos cálculos de estoque, saldos e alertas de estoque mínimo.

### 6.4. Segurança e Usabilidade
*   [ ] Tentar acessar URLs restritas diretamente com perfis sem permissão.
*   [ ] Testar a responsividade da interface em diferentes tamanhos de tela.
*   [ ] Verificar se as mensagens de sucesso e erro são claras.

## 7. Histórico de Alterações (Changelog)

### [1.6.0] - 16/09/2025
*   **Adicionado:**
    *   Vinculação direta de materiais do almoxarifado a notas fiscais.
    *   Campos de auditoria (data e usuário de criação) para materiais.
    *   Histórico de alterações de saldo dos empenhos.
*   **Melhorado:**
    *   Rastreabilidade financeira e de itens no módulo de almoxarifado.

### [1.5.0] - 12/09/2025
*   **Adicionado:**
    *   Implementação completa do módulo de almoxarifado com requisições e controle de estoque.
*   **Corrigido:**
    *   Falha de segurança que permitia a usuários verem notificações de outros.
*   **Segurança:**
    *   Restringido o acesso a notificações apenas ao usuário proprietário da requisição.

### [1.4.0] - 08/09/2025
*   **Adicionado:**
    *   Sistema de empenhos.
    *   Exportação de dados em CSV.
*   **Melhorado:**
    *   Design responsivo e performance de consultas.

### [1.3.0] - 01/09/2025
*   **Adicionado:**
    *   Módulo de lixeira para recuperação de itens.
    *   Sistema de notificações em tempo real.

### [1.2.0] - 25/08/2025
*   **Adicionado:**
    *   Gerenciamento de usuários e perfis de acesso.
    *   Recuperação de senha.

### [1.1.0] - 18/08/2025
*   **Adicionado:**
    *   Cadastro e gerenciamento de locais.
    *   Movimentação de itens entre locais.

### [1.0.0] - 10/08/2025
*   **Adicionado:**
    *   Sistema básico de inventário com cadastro de itens e categorias.
