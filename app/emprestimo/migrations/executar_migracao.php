<?php
require_once '../../config/db.php';

// Verificar permissão de administrador
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    die("Acesso negado. Faça login.");
}

if($_SESSION['permissao'] != 'Administrador' && $_SESSION['permissao'] != 'Dev'){
    die("Acesso negado. Apenas administradores podem executar migrações.");
}

echo "<h2>Executando Migração: Uso Externo e Termos de Responsabilidade</h2>";

try {
    
    // 1. Verificar e adicionar campos
    echo "<p>Verificando campos na tabela emprestimos...</p>";
    $stmt = $pdo->query("SHOW COLUMNS FROM emprestimos LIKE 'uso_externo'");
    if($stmt->rowCount() == 0) {
        echo "<p>Adicionando campos à tabela emprestimos...</p>";
        $pdo->exec("ALTER TABLE `emprestimos` 
            ADD COLUMN `uso_externo` TINYINT(1) DEFAULT 0,
            ADD COLUMN `local_uso_externo` VARCHAR(255) DEFAULT NULL,
            ADD COLUMN `finalidade_uso_externo` TEXT DEFAULT NULL,
            ADD COLUMN `termo_aceito_tipo` ENUM('interno', 'externo') DEFAULT NULL,
            ADD COLUMN `termo_aceito_data` DATETIME DEFAULT NULL,
            ADD COLUMN `termo_aceito_id` INT DEFAULT NULL");
    } else {
        echo "<p>Campos já existem na tabela emprestimos.</p>";
    }
    
    // 2. Criar tabela de termos
    echo "<p>Criando tabela configuracoes_termos_responsabilidade...</p>";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `configuracoes_termos_responsabilidade` (
        `id` INT NOT NULL AUTO_INCREMENT,
        `tipo_termo` ENUM('interno', 'externo') NOT NULL,
        `texto` TEXT NOT NULL,
        `data_atualizacao` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        `atualizado_por` INT DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `tipo_termo` (`tipo_termo`),
        KEY `fk_termo_atualizado_por` (`atualizado_por`),
        CONSTRAINT `fk_termo_atualizado_por` FOREIGN KEY (`atualizado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    // 3. Inserir termos
    echo "<p>Verificando termos padrão...</p>";
    $check = $pdo->query("SELECT COUNT(*) FROM configuracoes_termos_responsabilidade")->fetchColumn();
    if($check == 0) {
        echo "<p>Inserindo termos padrão...</p>";
        $stmt = $pdo->prepare("INSERT INTO `configuracoes_termos_responsabilidade` (`tipo_termo`, `texto`) VALUES (?, ?)");
        $stmt->execute(['interno', "TERMO DE RESPONSABILIDADE - USO INTERNO\n\nDeclaro que estou ciente de que:\n\n1. O item será utilizado exclusivamente nas dependências da instituição;\n2. Sou responsável pela guarda e conservação do item durante o período de empréstimo;\n3. Devo devolver o item nas mesmas condições em que o recebi;\n4. Em caso de dano ou perda, assumo a responsabilidade pela reparação ou reposição;\n5. O não cumprimento dos prazos pode resultar em sanções administrativas.\n\nAo aceitar este termo, concordo com todas as condições acima."]);
        $stmt->execute(['externo', "TERMO DE RESPONSABILIDADE - USO EXTERNO\n\nDeclaro que estou ciente de que:\n\n1. O item será retirado das dependências da instituição para uso externo;\n2. Sou integralmente responsável pela guarda, conservação e segurança do item;\n3. Devo devolver o item nas mesmas condições em que o recebi;\n4. Em caso de dano, perda ou roubo, assumo total responsabilidade pela reparação ou reposição;\n5. O item não poderá ser emprestado a terceiros sem autorização prévia;\n6. Devo informar imediatamente qualquer incidente envolvendo o item;\n7. O não cumprimento dos prazos pode resultar em sanções administrativas e legais.\n\nAo aceitar este termo, concordo com todas as condições acima e assumo total responsabilidade pelo item."]);
    } else {
        echo "<p>Termos já existem.</p>";
    }
    
    // 4. Criar tabela de auditoria
    echo "<p>Criando tabela emprestimos_auditoria...</p>";
    $pdo->exec("CREATE TABLE IF NOT EXISTS `emprestimos_auditoria` (
        `id` INT NOT NULL AUTO_INCREMENT,
        `emprestimo_id` INT NOT NULL,
        `campo_alterado` VARCHAR(100) NOT NULL,
        `valor_anterior` TEXT,
        `valor_novo` TEXT,
        `alterado_por` INT NOT NULL,
        `data_alteracao` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `observacao` TEXT,
        PRIMARY KEY (`id`),
        KEY `emprestimo_id` (`emprestimo_id`),
        KEY `alterado_por` (`alterado_por`),
        KEY `data_alteracao` (`data_alteracao`),
        CONSTRAINT `fk_auditoria_emprestimo` FOREIGN KEY (`emprestimo_id`) REFERENCES `emprestimos` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_auditoria_usuario` FOREIGN KEY (`alterado_por`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "<div style='color: green; font-weight: bold; margin-top: 20px;'>";
    echo "✓ Migração executada com sucesso!<br>";
    echo "✓ Campos adicionados à tabela emprestimos<br>";
    echo "✓ Tabela configuracoes_termos_responsabilidade criada<br>";
    echo "✓ Tabela emprestimos_auditoria criada<br>";
    echo "✓ Termos padrão inseridos<br>";
    echo "</div>";
    
    echo "<p><a href='../dashboard.php'>Voltar ao Dashboard</a></p>";
    
} catch(PDOException $e) {
    echo "<div style='color: red; font-weight: bold;'>";
    echo "✗ Erro ao executar migração: " . $e->getMessage();
    echo "</div>";
}
?>
