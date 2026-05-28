# Histórico de Alterações - Módulo de Itens (Patrimônio)

## 📅 Data: 27 de fevereiro de 2026

### 📝 Resumo da Alteração
Adição de 12 campos adicionais opcionais nos formulários de **cadastro** (`item_add.php`) e **edição** (`item_edit.php`) de itens do patrimônio.

---

## 🔧 Arquivos Modificados

| Arquivo | Tipo de Alteração |
|---------|-------------------|
| `item_edit.php` | Formulário de edição + processamento POST |
| `item_add.php` | Formulário de cadastro + processamento POST + email |

---

## 📋 Campos Adicionados (Opcionais)

Todos os campos abaixo foram adicionados como **opcionais** (não obrigatórios):

| # | Campo | Tipo | Descrição |
|---|-------|------|-----------|
| 1 | `descricao_detalhada` | TEXT | Descrição detalhada do item |
| 2 | `numero_serie` | VARCHAR | Número de série do equipamento |
| 3 | `quantidade` | INT | Quantidade de itens (para lote) |
| 4 | `valor` | DECIMAL | Valor monetário do item |
| 5 | `nota_fiscal_documento` | VARCHAR | Número da nota fiscal |
| 6 | `data_entrada_aceitacao` | DATE | Data de entrada/aceitação do item |
| 7 | `processo_documento` | VARCHAR | Número do processo documental |
| 8 | `categoria` | VARCHAR | Categoria do item |
| 9 | `empenho` | VARCHAR | Número do empenho vinculado |
| 10 | `data_emissao_empenho` | DATE | Data de emissão do empenho |
| 11 | `fornecedor` | VARCHAR | Nome do fornecedor |
| 12 | `cnpj_fornecedor` | VARCHAR | CNPJ do fornecedor |

---

## 🎨 UI/UX - Seção Recolhível

Para manter o formulário visualmente limpo, os campos adicionais foram organizados em uma **seção recolhível**:

- **Estado inicial**: Seção fechada (oculta)
- **Botão**: "📋 Informações Adicionais" com seta indicativa (▼/▲)
- **Comportamento**: Toggle (expandir/recolher) via JavaScript
- **Localização**: Abaixo do campo "Observação"

### Código JavaScript Implementado
```javascript
function toggleInfoAdicionais() {
    var content = document.getElementById('infoAdicionaisContent');
    var arrow = document.getElementById('infoAdicionaisArrow');
    if (content.style.display === 'none') {
        content.style.display = 'block';
        arrow.innerHTML = '▲';
    } else {
        content.style.display = 'none';
        arrow.innerHTML = '▼';
    }
}
```

---

## 🐛 Correção de Bug - Erro de Decimal

### Problema Encontrado
```
SQLSTATE[HY000]: General error: 1366 Incorrect decimal value: '' for column 'valor'
```

### Causa
Strings vazias (`''`) estavam sendo passadas para colunas do tipo `DECIMAL` e `INT`, o que MySQL não aceita.

### Solução Aplicada

#### No processamento POST (ambos os arquivos):
```php
// Campos numéricos - converter vazio para NULL
$quantidade = trim($_POST['quantidade'] ?? '');
$quantidade = $quantidade === '' ? null : (int)$quantidade;

$valor = trim($_POST['valor'] ?? '');
$valor = $valor === '' ? null : (float)str_replace(',', '.', $valor);

// Campos de data - converter vazio para NULL
$data_entrada_aceitacao = trim($_POST['data_entrada_aceitacao'] ?? '');
$data_entrada_aceitacao = $data_entrada_aceitacao === '' ? null : $data_entrada_aceitacao;

$data_emissao_empenho = trim($_POST['data_emissao_empenho'] ?? '');
$data_emissao_empenho = $data_emissao_empenho === '' ? null : $data_emissao_empenho;
```

#### No item_add.php - bind_param atualizado:
```php
// Tipos: s=string, i=integer, d=double (float)
$bind_types = "sssiissssisdsssssssss";
mysqli_stmt_bind_param($stmt, $bind_types, ...);
```

---

## 📧 Email de Notificação (item_add.php)

O email enviado ao responsável foi atualizado para incluir:
- Descrição
- Número de Série
- Fornecedor
- Nota Fiscal

---

## 🗄️ Estrutura do Banco de Dados

### Colunas necessárias na tabela `itens`:
```sql
-- Verificar se as colunas existem:
DESCRIBE itens;

-- Se necessário, adicionar colunas:
ALTER TABLE itens ADD COLUMN IF NOT EXISTS descricao_detalhada TEXT NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS numero_serie VARCHAR(100) NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS quantidade INT NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS valor DECIMAL(10,2) NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS nota_fiscal_documento VARCHAR(100) NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS data_entrada_aceitacao DATE NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS processo_documento VARCHAR(100) NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS categoria VARCHAR(100) NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS empenho VARCHAR(100) NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS data_emissao_empenho DATE NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS fornecedor VARCHAR(255) NULL;
ALTER TABLE itens ADD COLUMN IF NOT EXISTS cnpj_fornecedor VARCHAR(20) NULL;
```

---

## ✅ Campos Obrigatórios (Inalterados)

Estes campos permanecem **obrigatórios**:
- ✅ `nome`
- ✅ `patrimonio_novo`
- ✅ `local_id`
- ✅ `estado`
- ✅ `responsavel_id` (preenchido automaticamente para Gestor)

---

## 🚀 Deploy em Produção

### Checklist:
- [ ] Executar migration para adicionar colunas na tabela `itens` (se necessário)
- [ ] Fazer backup do banco de dados
- [ ] Subir arquivos `item_edit.php` e `item_add.php`
- [ ] Testar cadastro de novo item com campos adicionais
- [ ] Testar edição de item existente com campos adicionais
- [ ] Testar cadastro/edição sem preencher campos adicionais (devem aceitar NULL)
- [ ] Verificar email de notificação

---

## 📌 Notas para Desenvolvedores Futuros

1. **Validação de campos**: Atualmente os campos adicionais são todos opcionais. Se algum se tornar obrigatório no futuro, adicionar validação no início do POST.

2. **Máscaras de input**: Campos como `cnpj_fornecedor` e `valor` podem se beneficiar de máscaras JavaScript para melhor UX.

3. **Histórico de alterações**: Se necessário rastrear mudanças nestes campos, considerar criação de tabela de log/histórico.

4. **Performance**: A seção recolhível melhora a percepção de simplicidade do formulário. Padrão pode ser replicado em outros formulários.

5. **Tipo decimal**: Sempre converter string vazia para `NULL` antes de passar para o banco. MySQL não aceita `''` para colunas `DECIMAL`.

---

## 🔗 Arquivos Relacionados

- `item_details.php` - Visualização detalhada do item (já exibia alguns destes campos)
- `patrimonio_add.php` - Cadastro em lote (já utilizava alguns destes campos)
- `itens.php` - Listagem de itens
- `config/db.php` - Conexão com banco de dados

---

*Documento criado para fins de documentação e contexto para IAs e desenvolvedores futuros.*
