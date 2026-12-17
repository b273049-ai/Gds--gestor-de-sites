# Regras para APIs, webhooks e pontes do GDS

- **APIs do painel** (JSON no mesmo arquivo da tela, padrão `admin/ligacoes.php` e `admin/comercial.php`):
  - `exigir_login` antes de qualquer `$_POST`; ação desconhecida responde 400;
  - erro interno responde 500 com mensagem genérica e grava `error_log` sem dados sensíveis;
  - todo ID recebido é conferido como **pertencente à empresa da sessão** (`WHERE id=? AND empresa_id=?`) antes de ler ou mudar. Nunca aceite `empresa_id` vindo do formulário no painel da empresa.
- **Métodos:** quem muda dado só aceita POST (a exceção são os links de `GDS_ACOES_GET`, com CSRF). Webhook e ponte respondem 405 a métodos errados.
- **Webhooks:**
  - Mercado Pago: valida `x-signature` (`mp_assinatura_valida`) e **reconfere o pagamento na API do MP**, inclusive o valor;
  - Instagram e Facebook: `X-Hub-Signature-256` com `hash_equals`;
  - WhatsApp: token na URL comparado com `hash_equals`;
  - webhook novo segue o mesmo padrão: segredo configurável, comparação em tempo constante e ação idempotente.
- **Pontes e cron:** chave com `hash_equals` (`api/whatsapp_ponte.php`, `cron.php`). Sem chave configurada, recusa.
- **Links públicos com token** (`/previa/`, `/r/`, `/m/`, `proposta.php?t=`): token de `random_bytes` com 12 bytes ou mais, validado por regex de hexadecimal antes da consulta.
- **Respostas:** nunca devolva colunas que a tela não usa (hash de senha, tokens, chaves). Monte a resposta campo a campo.
- **Limites:** formulário público passa por `site_eh_spam()` (honeypot, tempo e limite por sessão e por IP). Ação cara de IA tem `set_time_limit` e mensagem amigável quando a cota acaba.
- **CORS:** nenhuma API do GDS manda `Access-Control-Allow-Origin`. Não acrescente sem análise.
- **Teste obrigatório:** toda API nova ou alterada ganha caso em `tests/seguranca.cjs`: sem sessão (302/401), papel errado (403), ID de outra empresa (não altera e não mostra) e sem CSRF (419).
