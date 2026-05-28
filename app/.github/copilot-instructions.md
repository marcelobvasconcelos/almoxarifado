<!-- copilot-instructions.md for inventario project -->
# Guidance for AI coding agents working on this repository

This file contains concise, actionable knowledge for AI coding agents (Copilot-style) to be immediately productive in this PHP/MySQL codebase.

Keep instructions short and refer to concrete files and examples.

## Big picture
- PHP monolith (procedural) served from `C:\xampp\htdocs\inventario` (tested on XAMPP/Apache).
- MySQL database (schema files and SQL dumps live in `db/` and root `.sql` files). Main DB name used in docs: `inventario_db`.
- Vendor dependencies are managed by Composer (`composer.json`) and currently include `dompdf` and `parsedown`.
- Major modules: root PHP pages (e.g. `itens.php`, `locais.php`, `movimentacoes.php`), `almoxarifado/` module, `api/` endpoints for AJAX, and `includes/` shared helpers.

## Key files and patterns (dozens of pages follow the same conventions; use these as canonical examples)
- Session & auth: `header.php` — checks `$_SESSION["loggedin"]`, loads `config/db.php`, updates `last_activity_timestamp` and exposes `$_SESSION['permissao']` checks (values: `Administrador`, `Dev`, etc.). Use this file to understand navigation and permission gates.
- DB connection: `config/db.php` — creates a PDO `$pdo` (preferred) and also a legacy `mysqli` `$link`. New work should use `$pdo` where possible; preserve `mysqli` compatibility only when touching legacy files.
- Reusable helpers: `includes/functions.php` — contains helpers such as `is_online()` and `get_online_users($pdo)`. Read this for common utility approaches.
- Deployment & verification: `GUIA_DEPLOY_PRODUCAO.md` — authoritative steps for backup, file-level deploy, post-deploy verification queries and tests. Follow the SQL checks in that guide when touching notification/movement logic.
- Documentation: `DOCUMENTACAO_COMPLETA.md` — larger architecture decisions (notifications ordering, empenhos → notas → materiais hierarchy, history tables). Cite this when making changes that affect financial traceability.

## Conventions and gotchas (explicit, project-specific)
- Permission elevation: users with `permissao = 'Dev'` are temporarily promoted to `Administrador` in `config/db.php` (sets `$_SESSION['is_dev']`). When changing permission logic, update this file and test admin-only flows.
- Theme detection: `header.php` uses `$_SERVER['REQUEST_URI']` to set relative CSS/JS paths for subfolders (e.g., `almoxarifado/`). When adding assets, consider relative path logic.
- Notifications & Pending state: many flows rely on `status_confirmacao = 'Pendente'`. When writing migrations or fixes, ensure related notification tables are updated (see `GUIA_DEPLOY_PRODUCAO.md` SQL checks and `DOCUMENTACAO_COMPLETA.md`).
- Database API: prefer prepared statements with PDO (`$pdo->prepare(...)`), bind parameters, and set PDO fetch mode. Existing code mixes direct query strings and PDO; preserve existing behavior unless refactoring tests are in place.
- Dual DB clients: both `$pdo` and `$link` may be used across files. If you convert a file from `mysqli` to PDO, search the repo for other usages to avoid introducing bugs.

## Developer workflows (commands & quick checks)
- Local server (Windows/XAMPP): place project in `C:\xampp\htdocs\inventario`, start Apache+MySQL via XAMPP Control Panel.
- Database import (phpMyAdmin or CLI): import SQL dumps from `db/` or root `.sql` files. Example CLI on Windows (PowerShell):
```
mysqldump -u <user> -p <db> > backup.sql; # backup (use MySQL client shipped with XAMPP)
mysql -u <user> -p <db> < schema.sql;    # restore/import
```
- Composer: run `composer install` in project root to install `dompdf` and `parsedown` if vendor is missing.

## How to approach common tasks (short recipes)
- Fixing notification discrepancies: follow `GUIA_DEPLOY_PRODUCAO.md` — run the `corrigir_notificacoes_pendentes.php` script on a staging copy and execute the SQL verification queries in that guide.
- Adding a new admin-only page: require `header.php` at the top to enforce auth and session; check `$_SESSION['permissao']` for `'Administrador'` and use `$pdo` for DB access.
- Adding AJAX endpoints: put them in `api/` and return JSON with proper headers. See `api/movimentar_itens.php` as pattern (server-side validation, permission checks, updates to `itens` + `notificacoes_*` tables).

## Tests, checks and safety
- The repo contains a number of manual test pages (e.g., `test_dashboard_query.php`, `test_notification_logic.php`). Use these pages on a local dev DB to reproduce issues quickly.
- Before touching notification or financeiro logic, run the SQL sanity checks in `GUIA_DEPLOY_PRODUCAO.md` and `DOCUMENTACAO_COMPLETA.md`.
- Never leave one-off correction scripts (`corrigir_notificacoes_pendentes.php`) in production — the deploy guide explicitly requires deleting them after use.

## Examples to cite in PRs or suggestions
- Permission elevation: `config/db.php` lines where `Dev` becomes `Administrador`.
- Theme path logic: `header.php` block that sets `$css_path` and `$js_path` when `'/almoxarifado/'` is in `REQUEST_URI`.
- Notification count query: `header.php` uses `SELECT COUNT(id) FROM itens WHERE responsavel_id = ? AND status_confirmacao = 'Pendente'` to show the badge — keep this in mind when changing statuses.

## If you need to refactor
- Prefer small, contained refactors. Convert a single file to PDO, add unit-like manual test pages, and run the provided SQL verification queries. Update `DOCUMENTACAO_COMPLETA.md` if your changes affect documented invariants (e.g., how `empenhos` balances are updated).

## When to ask the maintainers
- When a change requires DB migrations that alter `empenhos` or notification table schemas.
- When you need to run the correction script on production or require live DB credentials.

---
Please review this guidance — I can iterate if you'd like more examples or a shorter/longer format. Which areas should I expand or clarify?
