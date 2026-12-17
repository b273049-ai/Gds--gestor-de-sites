# Relatório de testes — auditoria GDS 2026-12-02

Ambiente:
- `tests/ambiente/subir.sh`: Postgres 16 local com o banco `gds_teste` recriado do zero (esquema e migrações até a 49), PHP 8.3 embutido em `127.0.0.1:8090`, roteador que reproduz o `.htaccess` e dados fictícios.
- Navegador: Chromium (Playwright).

## Totais da rodada final

Duas rodadas seguidas, cada uma a partir de um banco limpo.

| Suíte | Testes | Aprovados | Reprovados | Bloqueados |
|---|---|---|---|---|
| `tests/seguranca.cjs` | 26 | **26** | 0 | 0 |
| `tests/funcional.cjs` | 14 | **14** | 0 | 0 |
| `qa-site.cjs` (sites A e B, 5 telas cada) | 2 sites | 2 sem ❌ | 0 | — (⚠️ da linha de base: botão mini com 36px, 1 imagem sem tamanho) |
| **Total automatizado** | **40 + 2 sites** | **40 + 2** | **0** | **0** |

Os testes cobrem, por dentro:
- 64 telas em sessão anônima;
- 28 telas do admin com sessão de empresa;
- 100 telas abertas por 3 perfis diferentes (28 do admin + 36 + 36 da empresa) procurando erro de PHP;
- 36 telas × 23 requisições manipuladas na varredura multi-tenant;
- 13 URLs diretas com IDs da outra empresa.

## Evidência antes e depois (código do commit `cbb4f49`, antes da auditoria)

| Teste | Antes | Depois |
|---|---|---|
| usuário desativado perde a sessão já aberta | ❌ | ✅ |
| empresa suspensa perde a sessão já aberta | ❌ | ✅ |
| admin abre o site da empresa: o script do site não lê o painel | ❌ `fetch: VAZOU, iframe: VAZOU` | ✅ `bloqueado` |
| prévia dentro do painel não acessa a página do admin | ❌ `parent: VAZOU` | ✅ `bloqueado` |
| cabeçalhos de isolamento (painel, site, prévia) | ❌ | ✅ |
| 20 senhas erradas em contas diferentes bloqueiam o IP | ❌ | ✅ |
| as outras 20 verificações de segurança | ✅ | ✅ |

## Lista de testes

### Segurança (`tests/seguranca.cjs`)

**Autenticação**
- Senha errada não cria sessão.
- Login certo abre o painel do papel certo.
- O ID de sessão muda no login.
- Cookie `HttpOnly` e `SameSite=Lax` (o `Secure` foi conferido em produção).
- 64 telas redirecionam sem sessão.
- A empresa não abre nenhuma tela do admin.
- As APIs JSON do admin respondem 403 à empresa.
- Logout encerra a sessão.
- Token de redefinição inválido ou adulterado é recusado (inclusive com aspas de SQL).
- Sessão encerrada ao desativar o usuário ou suspender a empresa.
- 5 erros bloqueiam a conta; 20 erros em contas diferentes bloqueiam o IP.

**CSRF:** POST sem token não grava; link de ação sem token não executa; com token, funciona (controle positivo).

**Multi-tenant (Empresa A contra Empresa B)**
- 13 URLs diretas não mostram nada da B.
- Varredura de todas as telas com GET de ação e POST manipulado: impressão digital por tabela da B igual antes e depois, e nada da B nas respostas.
- Mass assignment não muda papel, plano, status nem vencimento.
- O Estúdio IA da A não lê nem restaura versões da B.

**XSS armazenado**
- Nome, categoria e avaliação "do Google" não executam em 6 telas do admin.
- Contato público com HTML malicioso não executa em 3 telas da empresa.

**Isolamento:** o site com script não lê o painel por `fetch` nem por iframe; a prévia em sandbox não acessa `window.parent`.

**Cabeçalhos e arquivos:** `frame-ancestors`, COOP, `connect-src` por caminho, `sandbox`; `config/`, `includes/`, `sql/`, `.md`, `.git` e PHP em `uploads/` não são servidos.

### Funcional (`tests/funcional.cjs`)

**Telas:** todas as telas do admin (28), da empresa A (36) e da empresa B (36) sem erro ou warning de PHP; impressão do próprio pedido abre (controle do 404).

**Site público e fluxos**
- Sites abrem; um slug inexistente dá 404.
- O contato grava o lead na empresa certa (PRG 303).
- Anti-spam (honeypot) não grava.
- Horários livres em JSON.
- `robots.txt` e `sitemap.xml`.

**Administração:** suspender tira o site do ar e reativar volta; o admin edita a empresa e grava.

**Prévia, Estúdio e responsivo**
- O seletor do Estúdio funciona por `postMessage` com a prévia em sandbox.
- Site sem rolagem lateral em 390px e 1366px.
- Painel da empresa sem rolagem lateral em 390px.

## Verificações fora das suítes

- **Produção (GET de leitura):**
  - `config/local.php`, `config/db.php`, `includes/*`, `sql/*`, `LEIA-ME.md`, `.git/config`, `.env` e `uploads/` → 403;
  - `install.php` → 404; `cron.php` sem chave → 403;
  - HTTP → 301 para HTTPS; HSTS presente; cookie `Secure; HttpOnly; SameSite=Lax`;
  - `admin/_sidebar.php` → 500 com HTML parcial, corrigido no código (V-08).
- **Supabase (metadados):**
  - antes: alerta `rls_disabled_in_public` em 61 tabelas e o papel `anon` com SELECT e DELETE;
  - depois: 87 de 87 com RLS;
  - aplicação conectada como `postgres`;
  - nenhum `edge_logs` (chamada REST) nas últimas 24 h.
- **Dependências:** `npm audit` no conector: 1 HIGH (`ws`, via Baileys, negação de serviço do lado cliente); no protótipo abandonado: 1 moderate e 2 high (não publicado).
- **Estático:** varreduras de `exigir_login`, SQL interpolado, ID sem `empresa_id`, segredos no código e no histórico do Git, iframes e `contentDocument` (resultados em `RELATORIO_DE_VULNERABILIDADES.md`).

## Problemas encontrados pelos próprios testes durante a auditoria

1. Rolagem lateral em `/empresa/agenda.php` no celular (texto `sr-only` escapando do `.tabela-wrap`): **corrigido** no CSS global do painel.
2. Violação de CSP acusada pelo `qa-site.cjs`: a causa era o **axe-core** baixando CSS por XHR (0 violações antes do axe, 1 depois). A ferramenta foi ajustada (`preload: false`); o site não tinha problema.
3. Falso alarme da varredura multi-tenant (método de comparação agregado): investigado, nada mudou por tabela; o teste passou a comparar tabela por tabela.

## Não executado ou bloqueado

| Item | Motivo |
|---|---|
| Pagamento real ou de sandbox no Mercado Pago (checkout, webhook com assinatura real) | Exige credenciais e usuários de teste do MP |
| Envio real de WhatsApp (conector, Meta, Z-API) | Exige um número conectado; nos testes o WhatsApp fica desligado |
| Geração real de site por IA e Arena com IAs reais | Exige chaves; as URLs das IAs apontam para um endereço inválido nos testes |
| OAuth de Instagram e TikTok | Exige apps e contas reais |
| OWASP ZAP (DAST) | Não instalado nesta rodada (veja as pendências) |
| Cabeçalhos novos em produção | As correções ainda não foram publicadas (a missão pediu para não publicar) |
