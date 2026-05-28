# Configurar Rejeição Automática de Solicitações Ignoradas

## O que faz?

O script `rejeitar_automatico.php` rejeita automaticamente solicitações de empréstimo que estão com status "Pendente" e cuja data de devolução prevista já passou, indicando que o responsável ignorou a solicitação.

## Opções de Configuração

### Opção 1: Cron Job (Linux/Unix)

Adicione ao crontab para executar diariamente às 00:00:

```bash
crontab -e
```

Adicione a linha:
```
0 0 * * * /usr/bin/php /caminho/completo/inventario/emprestimo/rejeitar_automatico.php
```

### Opção 2: Agendador de Tarefas (Windows)

1. Abra o "Agendador de Tarefas"
2. Criar Tarefa Básica
3. Nome: "Rejeitar Empréstimos Ignorados"
4. Gatilho: Diariamente às 00:00
5. Ação: Iniciar um programa
6. Programa: `C:\xampp\php\php.exe`
7. Argumentos: `C:\xampp\htdocs\inventario\emprestimo\rejeitar_automatico.php`

### Opção 3: Executar Manualmente

Acesse via navegador:
```
http://localhost/inventario/emprestimo/rejeitar_automatico.php
```

Ou via linha de comando:
```bash
php rejeitar_automatico.php
```

### Opção 4: Webhook/Trigger Externo

Configure um serviço como:
- **cron-job.org** (gratuito)
- **EasyCron**
- **Zapier**

Para chamar a URL periodicamente.

## Recomendações

- Execute pelo menos 1x por dia
- Horário recomendado: 00:00 (meia-noite)
- Monitore os logs para verificar execução
- Considere notificar responsáveis antes da rejeição automática

## Melhorias Futuras

1. Enviar email de aviso ao responsável antes de rejeitar
2. Configurar período de tolerância (ex: 2 dias após data prevista)
3. Criar log de execuções
4. Dashboard com estatísticas de rejeições automáticas
