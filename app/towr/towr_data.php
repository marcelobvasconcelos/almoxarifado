<?php
/**
 * Script para gerar dados do ToWR (Tutor de Operações e Requisitos)
 * Este script fornece as informações para o sistema ToWR
 */

session_start();
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Verificar se o usuário está logado
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("location: ../login.php");
    exit;
}

require_once '../config/db.php';

// Obter permissão do usuário para personalizar as explicações
$permissao_usuario = $_SESSION['permissao'];

// Definir informações ToWR para diferentes elementos do dashboard
$towr_data = [
    // Elementos de estatísticas
    'stat-card-itens' => [
        'title' => 'Itens Totais',
        'content' => 'Mostra o número total de itens ativos no sistema de inventário. Disponível para: todos os perfis de usuário.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    'stat-card-locais' => [
        'title' => 'Locais',
        'content' => 'Exibe a quantidade total de locais de armazenamento cadastrados no sistema. Disponível para: todos os perfis de usuário.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    'stat-card-usuarios' => [
        'title' => 'Usuários',
        'content' => 'Contabiliza todos os usuários do sistema, exceto a conta especial "Lixeira". Disponível para: todos os perfis de usuário.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    'stat-card-movimentacoes' => [
        'title' => 'Movimentações',
        'content' => 'Exibe o número total de movimentações registradas no sistema. Disponível para: todos os perfis de usuário.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    'stat-card-notificacoes' => [
        'title' => 'Notificações Pendentes',
        'content' => 'Mostra as notificações que requerem ação do usuário. O cálculo varia conforme permissão: administradores contam notificações de movimentação pendentes que precisam de aprovação, usuários comuns veem notificações de itens atribuídos a eles que estão aguardando confirmação. Disponível para: todos os perfis de usuário.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    
    // Gráficos
    'itensPorEstadoChart' => [
        'title' => 'Gráfico de Itens por Estado',
        'content' => 'Mostra a distribuição dos itens ativos conforme seus estados (Ex: Disponível, Em manutenção, Baixado). Disponível para: todos os perfis de usuário.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    'topLocaisChart' => [
        'title' => 'Gráfico Top 5 Locais com Mais Itens',
        'content' => 'Exibe os 5 locais com maior quantidade de itens armazenados. Disponível para: todos os perfis de usuário.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    
    // Atalhos
    'atalho-itens' => [
        'title' => 'Itens',
        'content' => 'Acesso direto à página de gerenciamento de itens do inventário. Permissão necessária: todos os perfis têm acesso.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    'atalho-lixeira' => [
        'title' => 'Lixeira',
        'content' => 'Acesso à página de itens excluídos, onde é possível restaurar itens deletados. Permissão necessária: Administrador.',
        'available_for' => ['Administrador']
    ],
    'atalho-locais' => [
        'title' => 'Locais',
        'content' => 'Acesso direto à página de gerenciamento de locais de armazenamento. Permissão necessária: todos os perfis têm acesso.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    'atalho-movimentacoes' => [
        'title' => 'Movimentações',
        'content' => 'Acesso à página de histórico de movimentações de itens. Permissão necessária: todos os perfis têm acesso limitado ao seu escopo.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    'atalho-usuarios' => [
        'title' => 'Usuários',
        'content' => 'Acesso direto à página de gerenciamento de usuários do sistema. Permissão necessária: Administrador.',
        'available_for' => ['Administrador']
    ],
    'atalho-minhas-notificacoes' => [
        'title' => 'Minhas Notificações',
        'content' => 'Acesso à página onde o usuário pode visualizar e gerenciar suas notificações pendentes. Permissão necessária: usuário deve estar logado.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    'atalho-gerenciar-notificacoes' => [
        'title' => 'Gerenciar Notificações',
        'content' => 'Acesso à página onde administradores podem visualizar e gerenciar todas as notificações do sistema. Permissão necessária: Administrador.',
        'available_for' => ['Administrador']
    ],
    'atalho-adicionar-item' => [
        'title' => 'Adicionar Item',
        'content' => 'Acesso direto ao formulário de cadastro de novos itens. Permissão necessária: Administrador ou Gestor.',
        'available_for' => ['Administrador', 'Gestor']
    ],
    'atalho-movimentar-itens' => [
        'title' => 'Movimentar Itens',
        'content' => 'Acesso ao formulário para registrar movimentações de itens entre locais e responsáveis. Permissão necessária: Administrador.',
        'available_for' => ['Administrador']
    ],
    'atalho-meu-perfil' => [
        'title' => 'Meu Perfil',
        'content' => 'Acesso à página de edição do perfil do usuário logado. Permissão necessária: usuário deve estar logado.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ],
    'atalho-config-pdf' => [
        'title' => 'Configurações PDF',
        'content' => 'Acesso à página de configurações para personalizar os relatórios em PDF gerados pelo sistema. Permissão necessária: Administrador.',
        'available_for' => ['Administrador']
    ],
    'atalho-ajuda' => [
        'title' => 'Ajuda',
        'content' => 'Acesso ao manual do usuário com informações sobre as funcionalidades do sistema. Disponível para: todos os perfis de usuário.',
        'available_for' => ['Administrador', 'Gestor', 'Visualizador']
    ]
];

// Filtrar os dados de acordo com as permissões do usuário
$filtered_data = [];
foreach ($towr_data as $key => $info) {
    if (in_array($permissao_usuario, $info['available_for'])) {
        $filtered_data[$key] = $info;
    }
}

header('Content-Type: application/json');
echo json_encode($filtered_data);
?>