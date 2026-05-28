<?php
// Script para corrigir parâmetros id= para emp_id= em arquivos de empréstimo

$files_to_fix = [
    'aprovar_meus_itens.php',
    'index.php',
    'meus_emprestimos.php',
    'minhas_solicitacoes.php',
    'detalhes.php',
    'relatorio_externos.php'
];

$replacements = [
    'aprovar.php?id=' => 'aprovar.php?emp_id=',
    'rejeitar.php?id=' => 'rejeitar.php?emp_id=',
    'devolver.php?id=' => 'devolver.php?emp_id=',
    'prorrogar.php?id=' => 'prorrogar.php?emp_id=',
    'cancelar.php?id=' => 'cancelar.php?emp_id=',
    'editar_emprestimo.php?id=' => 'editar_emprestimo.php?emp_id=',
    'confirmar_recebimento.php?id=' => 'confirmar_recebimento.php?emp_id=',
    'aprovar_prorrogacao.php?id=' => 'aprovar_prorrogacao.php?emp_id=',
    'rejeitar_prorrogacao.php?id=' => 'rejeitar_prorrogacao.php?emp_id=',
    'detalhes.php?id=' => 'detalhes.php?emp_id=',
];

echo "<h2>Corrigindo parâmetros ID para EMP_ID</h2>";

foreach($files_to_fix as $file) {
    if(!file_exists($file)) {
        echo "<p style='color: orange;'>⚠ Arquivo não encontrado: $file</p>";
        continue;
    }
    
    $content = file_get_contents($file);
    $original = $content;
    
    foreach($replacements as $old => $new) {
        $content = str_replace($old, $new, $content);
    }
    
    if($content !== $original) {
        file_put_contents($file, $content);
        echo "<p style='color: green;'>✓ Corrigido: $file</p>";
    } else {
        echo "<p style='color: gray;'>- Sem alterações: $file</p>";
    }
}

echo "<hr><p><strong>Concluído!</strong></p>";
?>
