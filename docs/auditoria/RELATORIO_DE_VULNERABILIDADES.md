# Relatório de vulnerabilidades — auditoria GDS 2026-12-02

Este relatório não traz valores de credenciais. A classificação segue o pedido da auditoria (CRÍTICO, ALTO, MÉDIO,
BAIXO), mais INFO para observações sem risco direto. "Evidência" é sempre o resultado real de uma medição: teste
automatizado, consulta de metadados ou requisição HTTP.

## Resumo

| ID | Risco | Título | Situação |
|---|---|---|---|
| V-01 | **CRÍTICO** | 61 tabelas sem RLS no Supabase: o papel público `anon` podia ler e apagar, e a chave `anon` está no Git | ✅ Corrigido em produção (autorizado) e verificado |
| V-02 | **ALTO** | Site de uma empresa (script próprio) roda na mesma origem do painel e pode agir com a sessão de quem o abre (admin) | ✅ Corrigido no código; ⏳ falta publicar e verificar em produção |
| V-03 | MÉDIO | Desativar o usuário ou suspender a empresa não encerrava a sessão já aberta | ✅ Corrigido no código; ⏳ falta publicar |
| V-04 | MÉDIO | Sem limite de login por IP (pulverização de senha em muitas contas) | ✅ Corrigido no código; ⏳ falta publicar |
| V-05 | MÉDIO | Código e migração publicados direto em produção, fora do Git: instalação nova quebrava na migração 47 | 🟡 Parcial: SQL reconstruído; PHP ainda só no servidor |
| V-06 | BAIXO | Link de redefinição de senha montado com o cabeçalho `Host` (sem `plataforma_url` em produção) | ✅ Corrigido no código; recomendado configurar `plataforma_url` |
| V-07 | BAIXO | Telas do painel podiam ser postas em iframe pela mesma origem (clickjacking) e não tinham `no-store` | ✅ Corrigido junto com V-02 |
| V-08 | BAIXO | `admin/_sidebar.php` e `empresa/_sidebar.php` respondiam 500 com HTML parcial quando acessados direto | ✅ Corrigido |
| V-09 | BAIXO | Chave `anon` e URL do Supabase no protótipo React abandonado (`src/supabaseClient.ts`) | ⏳ Pendente (decisão do dono) |
| V-10 | BAIXO | Logout por GET (um site externo pode deslogar o usuário) | ⏳ Pendente |
| V-11 | BAIXO | Tokens de redefinição guardados em texto puro; trocar a senha não derruba outras sessões | ⏳ Pendente |
| V-12 | BAIXO | Bloqueio por e-mail permite que alguém tranque a conta de outra pessoa por 15 min (negação de serviço do login) | ⏳ Aceito/pendente |
| V-13 | INFO | 29 tabelas antigas em produção sem uso pelo PHP (algumas com nomes sensíveis) | ⏳ Revisar (agora fechadas por RLS) |
| V-14 | INFO | Sites não têm `script-src` restrito (os sites da IA usam scripts próprios) | Risco aceito, mitigado por V-02 |
| V-15 | INFO | "Proteção contra senhas vazadas" do Supabase Auth desligada | Não se aplica: o GDS não usa o Supabase Auth |

---

## V-01 — CRÍTICO: tabelas sem RLS expostas pela API pública do Supabase

- **Onde:**
  - banco de produção (projeto `nmaevrantsvvtjwgvzvn`);
  - `gds/sql/adicional_11_rls_seguranca.sql` liga o RLS só numa lista fixa de 25 tabelas;
  - a chave pública aparece em `src/supabaseClient.ts`.
- **Causa raiz:**
  - o Supabase expõe o schema `public` numa API REST que aceita a chave `anon`;
  - a migração 11 ligou o RLS só nas tabelas que existiam na época;
  - as 61 criadas depois (`prospects`, `whatsapp_mensagens`, `wa_ponte`, `entregadores`, `marketing_leads`, `comercial_propostas`, `reservas`, `imoveis`, `assinaturas`…) e as tabelas antigas (`configuracoes_admin`, `integracoes`, `equipe_admin`…) ficaram abertas;
  - nenhuma regra obrigava a ligar o RLS em tabela nova.
- **Evidência:**
  - o alerta de segurança do Supabase acusava `rls_disabled_in_public` com 61 tabelas, nível ERROR;
  - a consulta a `has_table_privilege('anon', …)` deu `SELECT=true` e `DELETE=true` nessas tabelas.
- **Impacto:** qualquer pessoa com a chave `anon` (que é pública por natureza e está no Git) podia **ler e apagar** pela API REST:
  - leads com telefone;
  - mensagens de WhatsApp;
  - tokens de acesso dos motoboys;
  - a chave da ponte do WhatsApp;
  - propostas e tokens;
  - dados de clientes das empresas.
- **Correção:**
  - `gds/sql/adicional_49_rls_todas.sql` liga o RLS em **todas** as tabelas de `public` que estiverem sem ele, sem `FORCE`;
  - está registrada como migração 49 em `includes/migracoes.php`, e a checagem dela reaplica se aparecer tabela nova sem RLS;
  - foi aplicada em produção com autorização do dono (2026-12-02).
  - Por que o site não quebra: o PHP conecta como `postgres`, dono das tabelas, que ignora o RLS. Isso foi confirmado em `pg_stat_activity`: as conexões da aplicação via Supavisor são do usuário `postgres`.
- **Validação:**
  - depois da correção: **87 de 87 tabelas com RLS, 0 sem**;
  - site em produção respondendo (login 200, `teste00` 200, sitemap 200, horários JSON ok);
  - a suíte de testes roda com a migração 49 aplicada.
- **Exploração:** nos logs disponíveis (últimas 24 h) **não há registros de `edge_logs`**, o que indica nenhuma chamada à API REST nesse período. A ferramenta não alcança mais de 24 h, então **não é possível afirmar que não houve acesso antes**.
- **Recomendações:**
  1. Ver no painel do Supabase (Logs → API) o histórico mais antigo de chamadas REST com a chave `anon`.
  2. Apagar ou isolar o protótipo `src/` (V-09).
  3. Avaliar desligar o schema `public` na API do Supabase (Settings → API → Exposed schemas), já que o GDS não usa a API REST.

## V-02 — ALTO: script do site da empresa na mesma origem do painel

- **Onde:**
  - `includes/estudio_api.php` (ação `salvar_codigo`: a empresa grava HTML completo com scripts);
  - `includes/site_render.php::site_render_ia`;
  - `site/preview.php`;
  - iframes de prévia em `admin/site_editor.php`, `admin/site_hub.php`, `admin/site_layout.php` e `includes/estudio_ui.php`.
- **Causa raiz:**
  - os sites ficam em `sitegestor.com/slug`, a **mesma origem** de `/admin` e `/empresa`;
  - um script do site consegue, com a sessão de quem o abre, fazer `fetch('/admin/...')`, ler o token CSRF e agir;
  - a prévia aparecia num iframe sem `sandbox` dentro do painel do admin, então o script acessava `window.parent`;
  - o painel aceitava ser posto em iframe pela mesma origem (`X-Frame-Options: SAMEORIGIN`).
- **Condição de exploração:**
  - a empresa precisa gravar o próprio HTML, o que só acontece com o Estúdio liberado (`ia_estudio_empresas=1` e plano com IA);
  - em produção essa opção está **desligada (0)**, então a falha estava **latente**;
  - também vale para scripts gerados pela IA (8 sites em produção têm script embutido) se a IA for induzida, por exemplo, por dados maliciosos do negócio.
- **Evidência (antes):** na suíte `tests/seguranca.cjs` contra o código antigo:
  - `{"fetch":"VAZOU","iframe":"VAZOU"}` quando o admin abre o site;
  - `{"parent":"VAZOU"}` na prévia dentro do painel.
- **Correção, em camadas:**
  1. Páginas dos sites (`site/index.php`, `site/previa.php`): `Content-Security-Policy: connect-src` limitado **por caminho** (`/site/`, `/api/rastreio.php`, `/uploads/`, `/assets/` e ViaCEP/Google Analytics), além de `object-src 'none'` e `base-uri 'self'`. Ficam em `gds_csp_site()`, em `includes/cache_pagina.php`.
  2. Painel (toda tela com `exigir_login` e o login): `frame-ancestors 'none'`, `Cross-Origin-Opener-Policy: same-origin` e `Cache-Control: no-store`. Ficam em `gds_cabecalhos_painel()`.
  3. Prévia (`site/preview.php`): `CSP sandbox` sem `allow-same-origin` (origem opaca), mais o atributo `sandbox` nos iframes do painel. O seletor de elementos do Estúdio passou a conversar com a prévia por `postMessage`, e o que chega é tratado como dado.
- **Validação (depois):**
  - `{"fetch":"bloqueado","iframe":"bloqueado"}` e `{"parent":"bloqueado"}`;
  - o seletor do Estúdio continua funcionando (`tests/funcional.cjs`);
  - os sites continuam abrindo, gravando contato e consultando horários.
- **Risco residual:**
  - continua sendo a mesma origem, e o isolamento depende do CSP;
  - o CSP depende de o CDN da Hostinger não descartar o cabeçalho, o que **precisa ser conferido depois da publicação**;
  - a solução definitiva é **separar as origens**: painel em `painel.sitegestor.com`, ou sites em subdomínio próprio;
  - antes de ligar `ia_estudio_empresas=1`, confirme os cabeçalhos em produção.

## V-03 — MÉDIO: sessão continuava válida após desativar o usuário ou suspender a empresa

- **Onde:** `includes/auth.php::exigir_login`.
- **Causa raiz:** o papel e a empresa ficavam só na sessão; o banco era consultado apenas no login.
- **Evidência:** contra o código antigo, as duas verificações reprovaram: "sessão de usuário desativado continuou valendo" e "sessão de empresa suspensa continuou valendo".
- **Correção:** `gds_sessao_ainda_valida()` confere a cada tela, por chave primária, se o usuário está ativo, se o papel e a empresa batem e se a empresa não está suspensa ou cancelada. Se o banco estiver instável, não derruba ninguém.
- **Validação:** os dois testes passaram.

## V-04 — MÉDIO: sem limite de login por IP

- **Onde:** `login.php`.
- **Causa raiz:** o bloqueio era só por e-mail (5 erros em 15 min), então dava para testar uma senha comum em milhares de e-mails.
- **Correção:** também bloqueia o IP por 15 min após 20 erros, usando a tabela `login_tentativas` com o identificador `ip-login:<sha256 do IP>`.
- **Validação:** o teste "20 senhas erradas em contas diferentes bloqueiam o IP" reprovava antes e passa depois.

## V-05 — MÉDIO: alterações feitas direto em produção, fora do Git

- **Evidência:**
  - `sql/adicional_47_atendimento.sql`, `admin/atendimento_ia.php` e `includes/atendimento_respostas.php` existiam só no servidor, e `includes/redes_sociais.php` estava diferente do Git;
  - uma instalação nova a partir do Git parava em "Falta o arquivo sql/adicional_47_atendimento.sql" e nunca aplicava as migrações 48 e 49.
- **Correção parcial:** o SQL foi reconstruído a partir da estrutura real de produção (colunas, tipos e índices lidos dos metadados). Agora o ambiente de testes sobe do zero até a versão 49.
- **Pendente:** trazer o PHP da função para o Git e revisá-lo. Pelo conector, a Hostinger recusa mostrar o SQL ("parece conter credenciais"), mas permite ler os PHP.

## V-06 — BAIXO: host do link de redefinição de senha

- **Onde:** `esqueci_senha.php`.
- **Situação:** `plataforma_url` não está configurada em produção, e o link usava `HTTP_HOST`. A exploração depende de o domínio forjado chegar ao mesmo site (na Hostinger, só os domínios configurados chegam), por isso o risco é baixo.
- **Correção:** usa `SERVER_NAME`, definido pela hospedagem.
- **Recomendação:** configurar `plataforma_url=https://sitegestor.com`.

## V-07 a V-15

- **V-07:** coberto por `frame-ancestors 'none'` e COOP. **V-08:** trava `if (!function_exists('menu_item'))` com resposta 404.
- **V-09:** a chave `anon` foi feita para ser pública. Com o V-01 corrigido o risco caiu, mas o protótipo não serve para nada e deve sair do repositório.
- **V-10:** trocar o logout para POST com CSRF (vários links a ajustar).
- **V-11:** guardar o `hash` do token e invalidar sessões na troca de senha, com um campo `sessao_versao` em `usuarios`.
- **V-12:** troca de usabilidade; mitigado em parte pelo limite por IP.
- **V-13:** revisar e apagar as tabelas antigas (exige autorização, porque é DELETE/DROP em produção).
- **V-14:** restringir `script-src` quebraria os sites da IA; o isolamento do V-02 compensa.

## O que foi verificado e está correto

Itens testados em que não houve falha:

- **SQL:** sem injeção de SQL; consultas parametrizadas e valores interpolados todos inteiros ou de lista de permitidos.
- **CSRF:** valida todo POST e todo link de ação.
- **Isolamento entre empresas no painel:** 36 telas × 23 requisições manipuladas não alteraram nem mostraram dados da outra empresa.
- **Mass assignment:** não há (papel, plano, status e vencimento não mudam pelo painel da empresa).
- **XSS armazenado:** dados do Google e formulários públicos não executam no painel.
- **Uploads:** extensão definida pelo servidor e PHP negado na pasta.
- **Webhooks:** Mercado Pago e Instagram com HMAC; o pagamento é reconferido na API com o valor.
- **Pontes e cron:** usam `hash_equals`.
- **Arquivos sensíveis:** `config/`, `includes/`, `sql/`, `.git`, `.env` e `.md` respondem 403 em produção.
- **Instalador:** desativado (404).
- **HTTPS:** HTTP redireciona para HTTPS e há HSTS.
- **Cookie:** `Secure`, `HttpOnly` e `SameSite=Lax`.
- **Senhas e configurações:** hash de senha e chaves mascaradas na tela de configurações.
