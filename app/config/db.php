<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Elevar permissões: perfil Dev tem privilégios equivalentes a Administrador
if (isset($_SESSION['permissao']) && $_SESSION['permissao'] === 'Dev') {
    if (!isset($_SESSION['permissao_original'])) {
        $_SESSION['permissao_original'] = 'Dev';
    }
    $_SESSION['is_dev'] = true;
    // Promove a permissão efetiva para passar nas checagens rígidas de 'Administrador'
    $_SESSION['permissao'] = 'Administrador';
}

// AJUSTADO PARA A REDE INTERNA DO DOCKER
define('DB_SERVER', 'db_almoxarifado');     // Conecta usando o nome do serviço do container
define('DB_USERNAME', 'user_almoxarifado');  // Usuário definido no docker-compose
define('DB_PASSWORD', 'password_seguro');   // Senha definida no docker-compose
define('DB_NAME', 'almoxarifado_db');        // Nome do banco de dados no Docker

/* Conexão MySQL com PDO */
try {
    $pdo = new PDO("mysql:host=" . DB_SERVER . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USERNAME, DB_PASSWORD);
    // Definir o modo de erro do PDO para exceção
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Definir o modo de fetch padrão
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("ERRO: Não foi possível conectar ao banco de dados. " . $e->getMessage());
}

// Manter a conexão mysqli para compatibilidade com arquivos antigos, se necessário
$link = mysqli_connect(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

if($link === false){
    die("ERRO: Não foi possível conectar com mysqli. " . mysqli_connect_error());
}

mysqli_set_charset($link, "utf8mb4");

?>