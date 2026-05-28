<?php
// Teste simples para verificar a funcionalidade de usuários online
session_start();
require_once 'config/db.php';
require_once 'includes/functions.php';

echo "<h2>Teste de Usuários Online</h2>";

// Atualizar timestamp do usuário atual para teste
if (isset($_SESSION['id'])) {
    try {
        $stmt = $pdo->prepare("UPDATE usuarios SET last_activity_timestamp = NOW() WHERE id = ?");
        $stmt->execute([$_SESSION['id']]);
        echo "<p>✅ Timestamp atualizado para o usuário atual (ID: " . $_SESSION['id'] . ")</p>";
    } catch (Exception $e) {
        echo "<p>❌ Erro ao atualizar timestamp: " . $e->getMessage() . "</p>";
    }
} else {
    echo "<p>⚠️ Usuário não está logado - faça login primeiro</p>";
}

// Verificar se as tabelas existem
try {
    $stmt = $pdo->query("SHOW TABLES LIKE 'login_logs'");
    if ($stmt->rowCount() > 0) {
        echo "<p>✅ Tabela 'login_logs' existe</p>";
    } else {
        echo "<p>❌ Tabela 'login_logs' não existe</p>";
    }
    
    $stmt = $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'last_activity_timestamp'");
    if ($stmt->rowCount() > 0) {
        echo "<p>✅ Coluna 'last_activity_timestamp' existe na tabela usuarios</p>";
    } else {
        echo "<p>❌ Coluna 'last_activity_timestamp' não existe na tabela usuarios</p>";
    }
} catch (Exception $e) {
    echo "<p>❌ Erro ao verificar estrutura: " . $e->getMessage() . "</p>";
}

// Debug da consulta SQL
try {
    // Primeiro, vamos ver todos os usuários com timestamp não nulo
    $sql_all = "SELECT nome, last_activity_timestamp, 
                TIMESTAMPDIFF(MINUTE, last_activity_timestamp, NOW()) as minutos_atras
                FROM usuarios 
                WHERE last_activity_timestamp IS NOT NULL 
                ORDER BY last_activity_timestamp DESC";
    echo "<h3>Todos os usuários com timestamp:</h3>";
    $stmt_all = $pdo->query($sql_all);
    $all_users = $stmt_all->fetchAll(PDO::FETCH_ASSOC);
    
    if (!empty($all_users)) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>Nome</th><th>Última Atividade</th><th>Minutos Atrás</th></tr>";
        foreach ($all_users as $user) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($user['nome']) . "</td>";
            echo "<td>" . $user['last_activity_timestamp'] . "</td>";
            echo "<td>" . $user['minutos_atras'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>Nenhum usuário com timestamp encontrado</p>";
    }
    
    // Agora a consulta original
    $sql = "SELECT nome, last_activity_timestamp
            FROM usuarios 
            WHERE last_activity_timestamp > NOW() - INTERVAL " . ONLINE_TIMEOUT_MINUTES . " MINUTE 
            ORDER BY nome ASC";
    echo "<h3>Debug da consulta SQL (últimos " . ONLINE_TIMEOUT_MINUTES . " minutos):</h3>";
    echo "<pre>" . htmlspecialchars($sql) . "</pre>";
    
    $stmt = $pdo->query($sql);
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "<p>Resultados da consulta: " . count($result) . " usuários</p>";
    
    if (!empty($result)) {
        echo "<ul>";
        foreach ($result as $user) {
            echo "<li>" . htmlspecialchars($user['nome']) . " - " . $user['last_activity_timestamp'] . "</li>";
        }
        echo "</ul>";
    }
} catch (Exception $e) {
    echo "<p>❌ Erro na consulta SQL: " . $e->getMessage() . "</p>";
}

// Testar a função get_online_users
try {
    $online_users_data = get_online_users($pdo);
    echo "<h3>Resultado da função get_online_users():</h3>";
    echo "<p>Usuários online: " . $online_users_data['count'] . "</p>";
    echo "<p>Nomes: " . implode(', ', $online_users_data['names']) . "</p>";
} catch (Exception $e) {
    echo "<p>❌ Erro ao executar get_online_users(): " . $e->getMessage() . "</p>";
}

// Mostrar usuários na tabela
try {
    $stmt = $pdo->query("SELECT nome, last_activity_timestamp FROM usuarios WHERE status = 'aprovado' ORDER BY last_activity_timestamp DESC");
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<h3>Todos os usuários aprovados:</h3>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Nome</th><th>Última Atividade</th><th>Status</th></tr>";
    
    foreach ($usuarios as $usuario) {
        $isOnline = is_online($usuario['last_activity_timestamp']);
        $status = $isOnline ? "🟢 Online" : "🔴 Offline";
        echo "<tr>";
        echo "<td>" . htmlspecialchars($usuario['nome']) . "</td>";
        echo "<td>" . ($usuario['last_activity_timestamp'] ? $usuario['last_activity_timestamp'] : 'Nunca') . "</td>";
        echo "<td>" . $status . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} catch (Exception $e) {
    echo "<p>❌ Erro ao buscar usuários: " . $e->getMessage() . "</p>";
}
?>