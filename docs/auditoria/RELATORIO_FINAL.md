# Relatório final — auditoria de segurança e QA do GDS (2026-12-02)

> Esta é uma auditoria **ampla, mas não exaustiva**. Ela cobriu o código `gds/`, os metadados do banco de produção e
> verificações de leitura em produção. Integrações pagas ou externas não foram testadas de ponta a ponta (veja
> "Limitações"). **O GDS não está 100% seguro**, e nenhum sistema está: as falhas encontradas foram corrigidas ou
> registradas com motivo.

## 1. Resumo executivo

- **1 falha CRÍTICA**, já corrigida em produção com autorização:
  - 61 tabelas do Supabase estavam sem RLS, e qualquer pessoa com a chave pública `anon` (que está no Git) podia ler e apagar leads, mensagens de WhatsApp, tokens de motoboy, a chave da ponte do WhatsApp e mais;
  - hoje são 87 de 87 tabelas protegidas, e o site continua no ar;
  - nos logs disponíveis (24 h) não há sinal de chamadas à API REST.
- **1 falha ALTA**, latente porque a opção que a habilita está desligada em produção:
  - o site de uma empresa roda na mesma origem do painel e podia agir com a sessão do admin;
  - corrigido no código com CSP por caminho, sandbox da prévia, `frame-ancestors` e COOP, e comprovado por teste (antes "VAZOU", depois "bloqueado");
  - **falta publicar.**
- **3 falhas MÉDIAS** (sessão após suspensão, sem limite por IP, alteração feita direto em produção fora do Git): 2 corrigidas e 1 parcial.
- **Bom estado geral:**
  - sem injeção de SQL;
  - CSRF em tudo;
  - isolamento entre empresas no painel sem falha (36 telas × 23 ataques);
  - uploads seguros;
  - webhooks com assinatura;
  - arquivos sensíveis bloqueados em produção.
- **Processo permanente criado:**
  - regras em `CLAUDE.md` e `.claude/rules/` (10 arquivos);
  - 5 skills;
  - **suíte de 40 testes automatizados** (o projeto não tinha nenhum), reproduzível do zero.

## 2. Arquitetura e tecnologias

PHP 8 puro, sem framework, na Hostinger (Apache e CDN `hcdn`), com PostgreSQL 17 no Supabase acessado por PDO como
`postgres`. O isolamento entre empresas é feito na aplicação. Integrações: IA (Gemini, Claude, OpenAI), Mercado Pago,
WhatsApp (conector próprio em Node), Meta e TikTok, Google Places. Detalhes em `INVENTARIO_TECNICO.md`.

## 3. Testes

40 automatizados: **40 aprovados, 0 reprovados, 0 bloqueados**, em duas rodadas seguidas a partir de um banco limpo.
Mais o `qa-site` dos sites, sem ❌. O código anterior à auditoria reprova em 6 desses testes. Os bloqueados ou não
executados estão listados em `RELATORIO_DE_TESTES.md`: pagamentos reais, WhatsApp real, IA real, OAuth e ZAP.

## 4. Vulnerabilidades e classificação

| | CRÍTICO | ALTO | MÉDIO | BAIXO | INFO |
|---|---|---|---|---|---|
| Encontradas | 1 | 1 | 3 | 7 | 3 |
| Corrigidas | 1 (produção) | 1 (código) | 2 + 1 parcial | 3 | — |

Lista completa, com causa, impacto e evidência: `RELATORIO_DE_VULNERABILIDADES.md`.

## 5. Arquivos modificados

**Código**
- `gds/includes/auth.php`
- `gds/includes/cache_pagina.php`
- `gds/includes/estudio_ui.php`
- `gds/includes/migracoes.php`
- `gds/includes/ui.php`
- `gds/login.php`
- `gds/esqueci_senha.php`
- `gds/site/index.php`
- `gds/site/previa.php`
- `gds/site/preview.php`
- `gds/admin/site_editor.php`
- `gds/admin/site_hub.php`
- `gds/admin/site_layout.php`
- `gds/admin/_sidebar.php`
- `gds/empresa/_sidebar.php`
- `gds/assets/css/style.css`

**Migrações novas**
- `gds/sql/adicional_47_atendimento.sql` (reconstruída)
- `gds/sql/adicional_49_rls_todas.sql`

**Testes:** `tests/` (ambiente, dados fictícios, `lib.cjs`, `seguranca.cjs`, `funcional.cjs`, `README.md`) e o ajuste em `.claude/skills/padrao-gds/qa-site.cjs`.

**Regras e documentação:** `CLAUDE.md`, `.claude/rules/*.md`, `.claude/skills/{security-audit,api-audit,multi-tenant-audit,qa-testing,regression-testing}/SKILL.md`, `docs/auditoria/*` e `.gitignore`.

**Produção:** só a migração 49 (RLS) no banco, com autorização. Nenhum arquivo foi enviado à Hostinger.

## 6. Evidências

`RELATORIO_DE_TESTES.md` (antes × depois), `HISTORICO_DE_CORRECOES.md` e os resultados em JSON em `tests/resultados/`,
gerados a cada rodada.

## 7. Pendências principais

Veja `PENDENCIAS.md`:
1. Publicar as correções e conferir os cabeçalhos atrás do CDN.
2. Separar as origens do painel e dos sites.
3. Trazer para o Git o PHP da função "Respostas do direct".
4. Conferir os logs antigos do Supabase.
5. Desligar o schema `public` na API do Supabase.
6. Revisar as 29 tabelas antigas.
7. Configurar `plataforma_url`.

## 8. Limitações da auditoria

- Sem acesso aos logs do Supabase com mais de 24 h, então não dá para afirmar que o V-01 nunca foi explorado.
- Dados de produção não foram lidos, por decisão de privacidade. Tabelas antigas e conteúdo do banco ficaram sem inspeção.
- Integrações externas testadas só até o limite do simulador; pagamentos e WhatsApp reais ficaram de fora.
- Sem DAST automatizado (ZAP). A análise de XSS foi dinâmica nos fluxos principais, não em todo campo de todas as 64 telas.
- O comportamento do CDN da Hostinger com o CSP só pode ser confirmado depois da publicação.
- O código que existe só no servidor ("Respostas do direct") não foi auditado.

## 9. Recomendações para produção

1. Publicar já as correções de código (V-02, V-03, V-04, V-06, V-08 e rolagem do painel) e conferir com `curl -sI` os cabeçalhos `frame-ancestors`, COOP, `connect-src` e `sandbox`.
2. **Só ligar "Estúdio IA para empresas"** depois do item 1.
3. Planejar a separação de origens: painel em subdomínio próprio.
4. Desligar a exposição do schema `public` na API do Supabase. O GDS não usa a API REST.
5. Configurar `plataforma_url`. Apagar o protótipo `src/` e as tabelas antigas, depois de revisá-las.
6. Rodar `node tests/seguranca.cjs` e `node tests/funcional.cjs` em toda mudança (já é regra no `CLAUDE.md`).
7. Ativar backups e o PITR do Supabase, se o plano permitir. Monitorar `get_advisors security` mensalmente.
