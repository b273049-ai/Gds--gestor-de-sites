# Mapa da arquitetura, integrações, indicadores e testes do GDS

Atualizado em 2026-12-15 (Missão Mestra). Complementa o `CLAUDE.md` (Parte 2) e o `docs/auditoria/INVENTARIO_TECNICO.md`.

## 1. Camadas

```
Visitante ──► site/*.php (site da empresa, prévia, pedido, agendamento, satisfação)
Empresa   ──► empresa/*.php  ─┐
Admin     ──► admin/*.php    ─┼─► includes/*.php (regras) ──► Postgres (Supabase, RLS em todas as tabelas)
Vendedor  ──► vendedor/*.php ─┘            ▲
Cron (5 min) ─► cron.php ──────────────────┤  trava, rotinas isoladas, backup primeiro
Conector WhatsApp (aparelho) ─► api/whatsapp_ponte.php  (puxa a fila, devolve status e eventos; vigia o cron)
Mercado Pago ─► api/mercadopago*.php (assinatura HMAC + reconferência na API)
Monitor externo ─► api/saude.php (200/503, só ok/falha)
```

- Isolamento entre empresas: só na aplicação (`empresa_id_atual()` em toda consulta do painel da empresa).
- Toda mudança de banco: `sql/adicional_NN_*.sql` + `gds_migracoes()` + `GDS_SCHEMA_VERSAO` (68 em 2026-12-15).

## 2. Subsistemas e onde ficam

| Subsistema | Arquivos principais | Tabelas |
|---|---|---|
| Sites e prévias | `site_render.php`, `site_limpo.php`, `site_fragmentos.php`, `site/previa.php` | `sites`, `servicos`, `agendamentos`, `pedidos` |
| Prospecção e piloto | `prospeccao*.php`, `prospeccao_piloto.php` (rampa 30/60/120/200, janela 8–20 h) | `prospects`, `prosp_*` |
| WhatsApp | `whatsapp.php` (fila), `whatsapp_ponte.php` (ponte, eventos, saúde, lote de envio), `whatsapp-conector/server.js` 1.6.0 | `whatsapp_mensagens`, `wa_ponte_eventos` |
| Cobrança da plataforma | `mp_assinaturas.php`, `mercadopago_helper.php`, `financeiro_conciliacao.php`, `financeiro_rentabilidade.php` (imposto, lucro, comissão por recebimento, canais e vendedores) | `pagamentos_assinaturas`, `pagamentos_eventos`, `vendas_vendedor`, `jarvis_despesas` |
| Painel central | `painel_central.php` → `admin/index.php` | leitura de várias tabelas, cada bloco isolado |
| Cérebro e aprovações | `cerebro.php` (`cerebro_mudanca`, `cerebro_responder`, `gds_risco`), `jarvis_poderes.php` | `cerebro_mudancas` (risco, decidido_em/por, resultado) |
| Retenção | `inteligencia.php` (`intel_saude_empresas`, `intel_ciclo_vida`), `satisfacao.php` | `satisfacao_respostas` |
| Indicações | `prospeccao_vendedor.php` (`prosp_indica_*`), `fin_indicacao_apos_estorno` | `prospects.indica_validacao` |
| Backup | `backup_banco.php`, `admin/backup.php`, `ferramentas/restaurar_backup.php` | — (arquivos fora da área pública) |

## 3. Integrações externas

| Integração | Chave (Admin → Configurações) | Estado em 2026-12-15 | Como testar sem produção |
|---|---|---|---|
| Mercado Pago | `mercadopago_access_token`, `mp_webhook_secret` | **sem credencial** (preparado) | `GDS_MP_BASE_URL` → simulador (`tests/unidade/mercadopago.php`) |
| WhatsApp (conector GDS) | chave da ponte (Admin → WhatsApp) | ligado, instável (ver §5) | eventos simulados em `tests/unidade/whatsapp_saude.php` |
| IA (Gemini/Anthropic) | chaves de IA (Admin → Configurações) | teto mensal R$ 15 (`ia_uso`) | `GDS_GEMINI_BASE_URL` / `GDS_ANTHROPIC_BASE_URL` |
| Fotos (Pexels, Openverse…) | chaves dos bancos de fotos | ligado | `GDS_PEXELS_BASE_URL`, `GDS_OPENVERSE_BASE_URL` |
| Monitor externo (UptimeRobot ou similar) | — (cadastro do dono) | **não cadastrado** | `curl -sI https://sitegestor.com/api/saude.php` |

## 4. Indicadores centrais (onde ver)

| Indicador | Tela | Fonte |
|---|---|---|
| Disponibilidade do WhatsApp, quedas reais, religações, falhas do site, fila | Admin → WhatsApp; Prospecção → Piloto | `wa_ponte_saude()`, `wa_ponte_fila_saude()` |
| Cron, backup, conector num lugar só | Diagnóstico → Operação | `cron_ultimo`, `backup_*` |
| Onde está o dinheiro (proposto → recebido/estornado) | Financeiro | `fin_estados_resumo()` |
| Funil do dinheiro, MRR, margem | Jarvis → Dinheiro | `jarvis_dinheiro.php` |
| Saúde e risco de cancelamento por cliente | Empresas (`?saude=alto`), Relatórios | `intel_saude_empresas()` (inclui nota baixa da pesquisa) |
| NPS (com 3+ respostas) | Relatórios → Pesquisa de satisfação | `sat_resumo()` |
| Aprovações pendentes e histórico com risco | Cérebro | `cerebro_mudancas` |

Regra: indicador sem dado mostra **"dados insuficientes"**, nunca zero inventado.

## 5. Classificação das quedas do WhatsApp (`wa_ponte_classificar`)

- **Religação rápida:** `caiu`/`morto` seguido de `conectou` da mesma instância em até 90 s e com volta ≤ 60 s.
- **Falha do site:** `site_falhou` (a ponte não respondeu ao conector).
- **Queda real:** o resto (aparelho sumiu, volta lenta, deslogado). `reiniciou` não forçado é ignorado.
- **Rajada:** 8+ quedas em 15 min. **Padrão periódico:** mesmo código em intervalos regulares (≥ 5 min, 50% dentro de 10%).
- Diagnóstico de produção (24 h até 2026-12-15): 63 religações rápidas (code 428 "Connection Terminated", 43×, com
  rajada de ~25 entre 04:15 e 04:48; code 500 "Stream Errored (ack)" a cada ~50 min, 17×), 8 quedas reais
  (6 sumiços do aparelho ≈ 79 min + 2 voltas lentas), 11 falhas do site; disponibilidade ≈ 94,5%.

## 6. Testes

| Suíte | Comando | Resultado em 2026-12-15 (ambiente recém-criado) |
|---|---|---|
| Unidade | `php tests/unidade.php` | 117/117 |
| Segurança | `node tests/seguranca.cjs` (rodar antes da funcional) | 45/45 |
| Funcional | `node tests/funcional.cjs` (não é idempotente: banco novo) | 65/65 |

Novos nesta rodada: `tests/unidade/whatsapp_saude.php` (10), `conciliacao.php` (8), `aprovacoes.php` (5),
`satisfacao.php` (6); funcionais "saúde pública" e "pesquisa de satisfação".
