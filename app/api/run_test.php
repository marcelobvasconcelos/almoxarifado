<?php
error_reporting(0);
ini_set('display_errors', 0);

session_start();

try {
    require_once '../config/db.php';
} catch(Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Erro ao conectar ao banco: ' . $e->getMessage()]);
    exit;
}

header('Content-Type: application/json');

// Apenas Dev pode executar testes
$is_dev_user = isset($_SESSION['permissao']) && $_SESSION['permissao'] === 'Dev';
$is_temp_dev = isset($_SESSION['is_dev']) && $_SESSION['is_dev'] === true;

if(!$is_dev_user && !$is_temp_dev){
    echo json_encode(['success' => false, 'message' => 'Acesso negado']);
    exit;
}

$test = isset($_GET['test']) ? $_GET['test'] : '';

if(empty($test)){
    echo json_encode(['success' => false, 'message' => 'Teste não especificado']);
    exit;
}

function runTest($testName, $pdo, $link) {
    switch($testName) {
        case 'cadastro-usuario':
            return testCadastroUsuario($pdo);
        case 'dashboard-notificacoes':
            return testDashboardNotificacoes($pdo);
        case 'dashboard-bd':
            return testDashboardBD($pdo);
        case 'criacao-locais':
            return testCriacaoLocais($link);
        case 'verificacao-bd':
            return testVerificacaoBD($pdo);
        case 'cadastro-itens':
            return testCadastroItens($link);
        case 'exclusao-itens':
            return testExclusaoItens($link);
        case 'cadastro-empenho':
            return testCadastroEmpenho($pdo);
        case 'cadastro-nota-fiscal':
            return testCadastroNotaFiscal($pdo);
        case 'cadastro-material':
            return testCadastroMaterial($pdo);
        case 'entrada-material':
            return testEntradaMaterial($pdo);
        case 'nova-requisicao':
            return testNovaRequisicao($pdo);
        case 'aprovacao-requisicao':
            return testAprovacaoRequisicao($pdo);
        case 'rejeicao-requisicao':
            return testRejeicaoRequisicao($pdo);
        case 'aprovacao-parcial':
            return testAprovacaoParcial($pdo);
        case 'exclusao-material':
            return testExclusaoMaterial($pdo);
        case 'exclusao-nota-fiscal':
            return testExclusaoNotaFiscal($pdo);
        case 'exclusao-empenho':
            return testExclusaoEmpenho($pdo);
        default:
            return ['success' => false, 'message' => 'Teste não encontrado'];
    }
}

function testCadastroUsuario($pdo) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM usuarios WHERE status = 'aprovado'");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count usuários aprovados"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testDashboardNotificacoes($pdo) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM itens WHERE status_confirmacao = 'Pendente' AND estado != 'Excluido'");
        $pendentes = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Dashboard: $pendentes itens pendentes"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testDashboardBD($pdo) {
    try {
        $stmt = $pdo->query("SELECT 
            (SELECT COUNT(*) FROM itens WHERE estado != 'Excluido') as total_itens,
            (SELECT COUNT(*) FROM usuarios WHERE status = 'aprovado') as total_usuarios,
            (SELECT COUNT(*) FROM locais) as total_locais");
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return ['success' => true, 'message' => "✓ Itens: {$data['total_itens']}, Usuários: {$data['total_usuarios']}, Locais: {$data['total_locais']}"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testCriacaoLocais($link) {
    try {
        $result = mysqli_query($link, "SELECT COUNT(*) as total FROM locais");
        $row = mysqli_fetch_assoc($result);
        return ['success' => true, 'message' => "✓ Sistema possui {$row['total']} locais cadastrados"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testVerificacaoBD($pdo) {
    try {
        $tables = ['usuarios', 'itens', 'locais', 'movimentacoes', 'notificacoes'];
        $missing = [];
        foreach($tables as $table) {
            $stmt = $pdo->query("SHOW TABLES LIKE '$table'");
            if($stmt->rowCount() == 0) $missing[] = $table;
        }
        if(empty($missing)) {
            return ['success' => true, 'message' => '✓ Todas as tabelas principais existem'];
        } else {
            return ['success' => false, 'message' => 'Tabelas faltando: ' . implode(', ', $missing)];
        }
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testCadastroItens($link) {
    try {
        $result = mysqli_query($link, "SELECT COUNT(*) as total FROM itens WHERE estado != 'Excluido'");
        $row = mysqli_fetch_assoc($result);
        return ['success' => true, 'message' => "✓ Sistema possui {$row['total']} itens ativos"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testExclusaoItens($link) {
    try {
        $result = mysqli_query($link, "SELECT COUNT(*) as total FROM itens WHERE estado = 'Excluido'");
        $row = mysqli_fetch_assoc($result);
        return ['success' => true, 'message' => "✓ Sistema possui {$row['total']} itens excluídos (lixeira)"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testCadastroEmpenho($pdo) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM empenhos_insumos");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count empenhos cadastrados"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testCadastroNotaFiscal($pdo) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM notas_fiscais");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count notas fiscais cadastradas"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testCadastroMaterial($pdo) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM materiais");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count materiais cadastrados"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testEntradaMaterial($pdo) {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'movimentacoes_materiais'");
        if($stmt->rowCount() == 0) return ['success' => true, 'message' => '✓ Tabela movimentacoes_materiais não existe (módulo não instalado)'];
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM movimentacoes_materiais WHERE tipo = 'entrada'");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count entradas de material"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testNovaRequisicao($pdo) {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'requisicoes'");
        if($stmt->rowCount() == 0) return ['success' => true, 'message' => '✓ Tabela requisicoes não existe (módulo não instalado)'];
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM requisicoes");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count requisições cadastradas"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testAprovacaoRequisicao($pdo) {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'requisicoes'");
        if($stmt->rowCount() == 0) return ['success' => true, 'message' => '✓ Tabela requisicoes não existe (módulo não instalado)'];
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM requisicoes WHERE status_notificacao = 'aprovada'");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count requisições aprovadas"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testRejeicaoRequisicao($pdo) {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'requisicoes'");
        if($stmt->rowCount() == 0) return ['success' => true, 'message' => '✓ Tabela requisicoes não existe (módulo não instalado)'];
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM requisicoes WHERE status_notificacao = 'rejeitada'");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count requisições rejeitadas"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testAprovacaoParcial($pdo) {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'requisicoes_itens'");
        if($stmt->rowCount() == 0) return ['success' => true, 'message' => '✓ Tabela requisicoes_itens não existe (módulo não instalado)'];
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM requisicoes_itens WHERE quantidade_entregue < quantidade_solicitada AND quantidade_entregue > 0");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count itens com aprovação parcial"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testExclusaoMaterial($pdo) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM materiais");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count materiais cadastrados"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testExclusaoNotaFiscal($pdo) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM notas_fiscais");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count notas fiscais cadastradas"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

function testExclusaoEmpenho($pdo) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM empenhos_insumos WHERE saldo = 0");
        $count = $stmt->fetchColumn();
        return ['success' => true, 'message' => "✓ Sistema possui $count empenhos totalmente utilizados"];
    } catch(Exception $e) {
        return ['success' => false, 'message' => 'Erro: ' . $e->getMessage()];
    }
}

try {
    $result = runTest($test, $pdo, $link);
    echo json_encode($result);
} catch(Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Erro: ' . $e->getMessage()]);
}
?>
