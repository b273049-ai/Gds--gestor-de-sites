# Inventário técnico do GDS (Gestor de Sites)

Levantamento feito no código real em 2026-12-02 (branch `claude/platform-analysis-improvements-4icwxs`,
a partir do commit `cbb4f49`). Os números foram medidos, não estimados. O que não foi possível confirmar está em
"Pontos que precisam de investigação".

## 1. Visão geral

SaaS multiempresa (multi-tenant) para pequenos negócios brasileiros. Cada empresa tem:

- um site público em `sitegestor.com/slug` ou num domínio próprio;
- um painel;
- agenda, pedidos e orçamentos;
- WhatsApp automático, criação de site com IA e marketing.

O administrador da plataforma (papel `admin`) gerencia empresas, planos, cobrança, prospecção e integrações.

| Item | Encontrado |
|---|---|
| Backend | PHP 8 puro (testado em 8.3), sem framework e sem Composer. Cada página é um script com `require_once` |
| Banco | PostgreSQL 17 no Supabase (projeto `nmaevrantsvvtjwgvzvn`, sa-east-1), acessado por PDO `pgsql` |
| Frontend | HTML renderizado no servidor, CSS próprio e JavaScript puro (sem bundler) |
| Hospedagem | Hostinger compartilhada (Apache + `.htaccess`, CDN `hcdn`), domínio sitegestor.com |
| Publicação | Workflow do GitHub copia `gds/` para o branch `hostinger` (`git subtree split`), e há envio direto por TUS (`.claude/scripts/publicar-hostinger.sh`) |
| Testes antes da auditoria | **Nenhum**: sem PHPUnit, sem linter e sem CI de testes. Só existia `qa-site.cjs` (qualidade visual e SEO dos sites) |
| Tamanho | 160 arquivos PHP com cerca de 30 mil linhas: admin 29 arquivos/5,8 mil linhas, empresa 37/5,6 mil, site 25/2 mil, api 5/240, includes 53/15,9 mil |

### Pastas

| Pasta | Papel | Situação |
|---|---|---|
| `gds/` | A plataforma, publicada na raiz do site | Ativa |
| `gds/admin/` | Painel do dono da plataforma (`exigir_login('admin')`) | Ativa |
| `gds/empresa/` | Painel de cada empresa (`exigir_login('empresa')`) | Ativa |
| `gds/site/` | Páginas públicas: site, prévia, pedido, horários (JSON), rastreio, proposta | Ativa |
| `gds/api/` | Webhooks e pontes (Mercado Pago, Instagram, WhatsApp, rastreio) | Ativa |
| `gds/includes/` | Regras de negócio e helpers. Bloqueada por `.htaccess` | Ativa |
| `gds/config/` | `db.php` (conexão e configuração) e `local.php` (segredos, fora do Git). Bloqueada | Ativa |
| `gds/sql/` | `schema_postgres.sql` mais 49 migrações `adicional_*.sql`. Bloqueada | Ativa |
| `whatsapp-conector/` | Ponte Node.js (Baileys) que roda no celular ou PC do dono e consulta `api/whatsapp_ponte.php` | Ativa (fora da Hostinger) |
| `src/`, `public/`, `package.json`, `vite.config.ts` | Protótipo antigo em React/Vite com cliente Supabase | **Abandonado** (não publicado; contém a chave `anon`) |
| `entregas/` | Zips entregues ao dono | Arquivo |

## 2. Autenticação e autorização (`gds/includes/auth.php`)

- **Sessão PHP:**
  - cookie `HttpOnly`, `SameSite=Lax`, `Secure` em HTTPS e duração "até fechar o navegador";
  - `session_regenerate_id(true)` no login.
- **Papéis:** `admin` e `empresa`. O papel e o `empresa_id` ficam na sessão (`$_SESSION`), definidos só no login.
- **`exigir_login($role)`**, chamado no topo de todas as 64 telas de painel (conferido por varredura):
  - exige sessão e papel;
  - desde a auditoria, também revalida no banco o usuário ativo, o papel, a empresa e a empresa não suspensa;
  - manda cabeçalhos anti-iframe e COOP;
  - valida o **CSRF de todo POST** e dos links de ação GET (`GDS_ACOES_GET`).
- **Isolamento entre empresas:** é feito **na aplicação**, porque cada consulta do painel filtra por `empresa_id_atual()`, que vem da sessão. O RLS do Postgres não participa, já que o PHP conecta como `postgres`, que ignora o RLS.
- **Senha:**
  - `password_hash` com o padrão do PHP;
  - bloqueio de 15 min após 5 erros por e-mail, e (auditoria) após 20 erros por IP;
  - recuperação por e-mail com token aleatório de 64 hexadecimais, válido por 1 h e de uso único;
  - recuperação de emergência do admin com chave em `config/local.php`, limitada a 5 tentativas a cada 15 min.
- **Instalador:** `install.php` responde 404 quando já existe um admin.

## 3. Banco de dados

- **Tabelas:** 58 criadas pelo código (`schema_postgres.sql` mais os adicionais). Produção tem **87 tabelas** em `public`: as outras 29 vêm do protótipo antigo ou de experimentos, como `equipe_admin`, `configuracoes_admin`, `integracoes`, `gds_*`, `prospeccoes` e `site_*`, e o código PHP não as usa.
- **Tabelas principais:**
  - de empresa: `empresas`, `usuarios`, `sites`, `servicos`, `profissionais`, `clientes`, `agendamentos`, `pedidos`, `leads`, `avaliacoes`, `cupons`, `imoveis`, `assinaturas`, `comandas`, `entregadores`;
  - da plataforma: `planos`, `segmentos`, `configuracoes` (chave-valor com as chaves de integração), `prospects`, `whatsapp_mensagens`, `wa_ponte`, `marketing_*`, `comercial_*`.
- **Integridade:** chaves estrangeiras com `ON DELETE CASCADE` a partir de `empresas` nas tabelas de empresa.
- **Migrações:** `includes/migracoes.php` aplica as que faltam ao carregar páginas, de forma idempotente. A versão atual é 49.
- **RLS:**
  - a migração 11 ligou o RLS em 25 tabelas;
  - **as criadas depois ficaram sem RLS** (61 em produção, com o papel `anon` podendo ler e apagar);
  - a auditoria corrigiu isso com a migração 49, aplicada em produção com autorização: hoje são 87 de 87 com RLS.
- **SQL:**
  - consultas parametrizadas (`prepare`/`execute`) em todo o código;
  - os poucos valores interpolados são inteiros (`(int)`) ou vêm de listas de permitidos (conferido um a um).

## 4. Endpoints

| Área | Quantidade | Autenticação |
|---|---|---|
| `admin/*.php` | 28 telas e APIs | Sessão `admin` + CSRF |
| `empresa/*.php` | 36 telas e APIs | Sessão `empresa` + CSRF + filtro `empresa_id` |
| `site/*.php` | 25 páginas públicas | Nenhuma. As que mudam dados por link usam token aleatório (`?t=`); formulários têm honeypot, tempo mínimo e limite por sessão e por IP |
| `site/preview.php` | Prévia no painel | Sessão: o admin vê qualquer empresa, a empresa só a própria |
| `api/mercadopago_webhook.php` | Webhook | HMAC `x-signature` quando o segredo está configurado; o pagamento é sempre reconferido na API do MP, com o valor |
| `api/instagram_webhook.php` | Webhook | HMAC `X-Hub-Signature-256` + verify token |
| `api/whatsapp_receber.php` | Webhook | Token na URL (`?t=`) comparado com `hash_equals` |
| `api/whatsapp_ponte.php` | Ponte do conector | Cabeçalho `X-GDS-Chave` com `hash_equals`, só POST |
| `api/rastreio.php` | App do motoboy, TV, cliente | Tokens de 32 hexadecimais por entrega, motoboy ou TV |
| `cron.php` | Rotinas a cada 5 min | `?chave=` com `hash_equals` (403 sem chave, conferido em produção) |
| `login.php`, `esqueci_senha.php`, `redefinir_senha.php`, `recuperar_acesso.php`, `logout.php` | Acesso | Públicos, com CSRF nos POST |

## 5. Integrações externas

As chaves ficam em `configuracoes` (Admin → Configurações, mascaradas na tela), fora do código.

| Integração | Uso | Onde |
|---|---|---|
| Google Gemini, Anthropic e OpenAI (e compatíveis) | Geração de sites, textos e marketing | `includes/ia_helper.php` |
| Imagens por IA (OpenAI, Pollinations, Cloudflare) e bancos de fotos (Pexels, Pixabay, Unsplash, Openverse) | Fotos dos sites | `imagens_ia.php`, `fotos.php` |
| Mercado Pago | Assinaturas da plataforma (Checkout Pro + webhook) e Pix dos clientes das empresas (token de cada empresa) | `mercadopago_helper.php`, `mp_assinaturas.php`, `pagamentos.php` |
| WhatsApp | Conector próprio (Baileys), UltraMsg, Meta Cloud API, Z-API ou instância própria da empresa | `whatsapp.php`, `whatsapp_ponte.php` |
| Instagram, Facebook e TikTok | OAuth, posts automáticos, comentário que vira lead | `redes_sociais.php` |
| Google Places, Overpass e Nominatim | Prospecção de negócios | `prospeccao*.php` |
| ViaCEP | CEP no pedido (navegador) | `assets/js/gds-site.js` |
| E-mail | Notificações e recuperação de senha | `includes/email.php` |

Todas as URLs externas podem ser trocadas por um simulador via variáveis `GDS_*_BASE_URL` (24 variáveis), o que os testes usam.

## 6. Fluxos de dados críticos

1. **Visitante → site da empresa → formulário** (contato, agendamento, pedido, avaliação):
   - `site_processar_post()` passa pelo anti-spam e grava com o `empresa_id` da empresa do site (nunca vindo do formulário);
   - o painel da empresa mostra os dados escapados com `e()`.
2. **Google → prospect → painel do admin:** nome, categoria e avaliações vêm de fora, portanto são dados não confiáveis exibidos no admin. O teste de XSS cobre esse caminho.
3. **Estúdio IA → `sites.html_gerado` → site público e prévia:**
   - é HTML completo com scripts, servido na **mesma origem** do painel;
   - é o principal risco de isolamento, e a auditoria acrescentou CSP, sandbox, frame-ancestors e COOP.
4. **Mercado Pago → webhook → baixa da assinatura:** a assinatura é validada, o status é reconferido na API e o valor pago comparado com o cobrado.
5. **Conector WhatsApp ↔ `api/whatsapp_ponte.php`:** a ponte busca as mensagens a enviar usando uma chave fixa.

## 7. Componentes críticos

`includes/auth.php` · `includes/migracoes.php` · `config/db.php` · `includes/site_render.php` · `includes/site_fragmentos.php` ·
`includes/ia_site_engine.php` · `includes/estudio_api.php` · `includes/cache_pagina.php` · `includes/mp_assinaturas.php` ·
`includes/whatsapp_ponte.php` · `gds/.htaccess` e os `.htaccess` de `config/`, `includes/`, `sql/` e `uploads/`.

## 8. Uploads

Logo (URL), fotos dos itens, recorte, tour 360°, modelo 3D `.glb`, vídeo e mídia de marketing:

- a extensão é **escolhida pelo servidor a partir do conteúdo real** (`getimagesize`, assinatura `glTF`, `ftyp`);
- o nome é aleatório;
- os arquivos vão para a pasta `uploads/empresas/<id>/`, cujo `.htaccess` nega PHP e scripts;
- há limite de tamanho.

## 9. Funcionalidades: existentes, incompletas e abandonadas

- **Existentes e testadas** (veja `RELATORIO_DE_TESTES.md`): login e sessão, telas do admin e da empresa, site público, contato e anti-spam, horários, sitemap e robots, suspensão e reativação, edição de empresa, prévia, Estúdio IA (seletor), Inteligência Comercial.
- **Existentes e não testadas de ponta a ponta nesta auditoria:**
  - pagamentos reais (Mercado Pago), porque exigem credenciais de teste do MP;
  - envio real de WhatsApp, redes sociais e geração real por IA, porque exigem chaves e serviços externos (nos testes elas apontam para um endereço inválido).
- **Incompleta:** "Respostas do direct" (migração 47) foi publicada direto em produção, fora do Git (`admin/atendimento_ia.php`, `includes/atendimento_respostas.php`, mudanças em `includes/redes_sociais.php`). A migração SQL foi reconstruída no Git pela auditoria; o código PHP continua **só no servidor**.
- **Abandonados:**
  - o protótipo React (`src/`, com a chave `anon` do Supabase no código);
  - 29 tabelas antigas em produção sem uso pelo PHP;
  - backups `bak47_*.php` em `includes/` no servidor (bloqueados por `.htaccess`).

## 10. Pontos que precisam de investigação adicional

1. O CDN da Hostinger (`hcdn`) injeta `content-security-policy: upgrade-insecure-requests`. Falta confirmar, depois da publicação, que ele **não substitui** o CSP enviado pelo PHP (as proteções de isolamento dependem disso).
2. O código PHP da função "Respostas do direct" está só no servidor: precisa ser trazido para o Git e revisado.
3. Há 29 tabelas antigas em produção, algumas com nomes sensíveis (`configuracoes_admin`, `integracoes`, `equipe_admin`). Agora estão fechadas por RLS, mas o conteúdo não foi lido (decisão: não ler dados de produção). Avaliar se podem ser apagadas.
4. Falta confirmar se a Hostinger puxa o branch `hostinger` automaticamente (Git do hPanel). As evidências indicam que não: um push não chegou ao ar sozinho.
5. Em produção, `plataforma_url` não está configurada, e vários links (proposta, WhatsApp, recuperação) usam o host da requisição como reserva.
