# Regras de backend do GDS

- PHP 8 puro com `require_once` e helpers de `includes/`. Sem framework nem Composer (exige aprovação do dono).
- Página nova do painel: `require_once includes/auth.php`, depois `exigir_login(papel)`, depois (empresa) `exigir_modulo()` se for de módulo, e só então a lógica. Ações JSON vêm antes do HTML, com `responder_json()`.
- Empresa logada: use **sempre** `empresa_id_atual()` (da sessão). Nunca confie em `$_POST['empresa_id']` ou `$_GET['empresa_id']` no painel da empresa.
- Admin escolhendo empresa: `(int)$_GET['empresa_id']` e confira que existe.
- POST no padrão PRG (redireciona com 303 ou `header('Location')`) e `flash()` para mensagens.
- Antes de mudar uma função, procure quem a usa (`grep -rn "nome_funcao(" gds`) e a regra duplicada (ex.: `site_template.php` × `site_limpo.php`).
- Código que lê coluna nova tolera ela ainda não existir (`try/catch PDOException` ou consulta de reserva), porque a migração roda na primeira visita.
- `php -l` em todo arquivo alterado. Sem warning de PHP com `GDS_DEBUG=1` (`tests/funcional.cjs` verifica todas as telas).
