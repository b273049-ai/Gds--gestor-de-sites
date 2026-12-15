# Matriz de rastreabilidade — Sessões 10 e 11 (2026-12-15)

## Limitação de origem (leia primeiro)

O adendo pede para confrontar **as 30 decisões da Sessão 10 e os 30 cartões da Sessão 11**. O texto desses 60 itens
**não foi encontrado** em nenhuma fonte acessível:

- repositório: todos os branches, `git log --all` e `docs/`;
- as 22 sessões do Claude Code da conta, inclusive a transcrição completa de "Plano do Tópico 1 e fases";
- esta sessão.

O único registro de decisões do dono é `docs/cerebro/MISSAO_CENTRAL.md` §6, com 4 decisões. Provavelmente as Sessões
10 e 11 aconteceram fora do Claude Code (ChatGPT). **Os itens não foram inventados.** Esta matriz confronta os 22
temas obrigatórios listados no próprio adendo e as 4 decisões registradas. Quando o dono colar os 60 itens, cada um
entra aqui ligado à linha do tema correspondente.

## Legenda

- **PRÉ** — já existia antes do adendo
- **IMPL** — implementado nesta etapa
- **TL** — testado localmente
- **PROD** — validado em produção
- **PARCIAL** — falta parte, descrita na coluna "Falta"
- **AGUARDA** — preparado, aguardando credencial ou decisão

## Decisões registradas do dono (MISSAO_CENTRAL §6)

| # | Decisão | Onde está | Estado |
|---|---|---|---|
| D1 | Engenharia autônoma só publica com OK do dono | `engenheiro_conselheiro.php`, Jarvis → Aprovações (`jarvis_acoes` "aguardando") | PRÉ · TL · PROD |
| D2 | Limites de negociação da IA | `comercial_pisos.php` (pisos R$ 1.000 / R$ 100, exceção autorizada), `comercial_politica.php` | PRÉ · TL · PROD |
| D3 | Orçamento de IA zero: Gemini grátis + Groq de reserva | `ia_helper.php` (principal + `ia_provider_reserva`, disjuntor), `cerebro.php` (`ia_teto_mensal`) | PRÉ · TL · PROD (produção: principal gemini, reserva Groq via conexão compatível com OpenAI, teto R$ 15); reserva e teto agora aparecem no Diagnóstico (IMPL) |
| D4 | Ações com mais de 14 dias expiram | `jarvis_acoes` (rotina de expiração) | PRÉ · TL |

## Temas obrigatórios do adendo

| # | Tema | Onde já existe | Estado | Falta |
|---|---|---|---|---|
| 1 | Cérebro como inteligência coordenadora | `cerebro_nucleo.php`, `cerebro_painel.php`, `admin/cerebro.php`, `cerebro_tarefas` no cron | PRÉ · PROD | — |
| 2 | Autonomia adaptativa | `jarvis_acoes` (sugere → aprova → executa), piloto com freios e rampa | PRÉ · PROD | Autonomia aumenta só por decisão do dono (D1); não há aumento automático, de propósito |
| 3 | Aprendizado comercial controlado | `cerebro_aprendizado.php`, A/B de textos (`cerebro_prompts`, versão ativo/teste) | PRÉ · TL | Precisa de volume de respostas para gerar sinal |
| 4 | Memória comercial integrada e protegida | `cerebro_eventos`, memórias do Jarvis, RLS em todas as tabelas | PRÉ · PROD | — |
| 5 | Inteligência completa do lead | score, intenção (`ia_intencao`), prévia aberta, fila de fechamento | PRÉ · PROD | — |
| 6 | Consultoria e negociação | `comercial.php` (analisador, propostas), `prospeccao_vendedor.php`, pisos | PRÉ · PROD | — |
| 7 | Gestão de vendedores | `admin/vendedores.php`, área `vendedor/`, comissões, kit | PRÉ · PROD | — |
| 8 | Comunicação e apresentação personalizadas | `vendedor_kit`, `apresentar.php`, `proposta.php`, roteiros por ramo | PRÉ · PROD | — |
| 9 | Gestão financeira integral | `jarvis_dinheiro.php` (caixa, despesas, lucro), `mp_assinaturas.php`, funil cobrado/recebido, estornos (mig. 65) | PRÉ · PROD | Mercado Pago: **AGUARDA** token e segredo do webhook |
| 10 | Retenção e prevenção de cancelamento | `intel_saude_empresas()`, Jarvis "clientes em risco", fila do ciclo (risco) | PRÉ · PROD | — |
| 11 | Indicações entre clientes do GDS | `prosp_indica_*` (link `/indica/CODIGO`, +1 mês ao indicar quem fecha), selo "Indicação" na prospecção | PRÉ · PROD | — |
| 12 | Inteligência de crescimento | `intel_previsao()` (MRR 30/90 dias), funil em Relatórios, `jarvis_vendas.php` | PRÉ · PROD | — |
| 13 | Autocorreção | disjuntor da IA, reenvio da fila do WhatsApp, migrações repetidas a cada 10 min | PRÉ · PROD | — |
| 14 | Recuperação adaptativa | backup diário verificado + restauração testada, sessão tolerante a banco fora (Fase B) | IMPL (backup) · TL · PROD | RTO com dados reais não medido; cópia semanal fora do servidor é manual |
| 15 | Proteção adaptativa | força bruta por IP, CSRF, CSP nos sites, freios do piloto (opt-out, recusas) | PRÉ · TL (seguranca 45/45) | — |
| 16 | Gestão de dependências | Diagnóstico → grupo **Dependências** (IA de reserva, disjuntor, custo × teto, Mercado Pago, Google Places) | **IMPL · TL** | — |
| 17 | Orquestração de filas, eventos e cron | `cron.php` com trava, `cron_ultimo`/`cron_interrompido`, fila do WhatsApp, janela e rampa | PRÉ · PROD | — |
| 18 | Observabilidade completa | Diagnóstico (Operação + Dependências), painel da fila da prospecção, `ia_uso` | IMPL · TL · PROD (Operação) | Sem alerta externo (e-mail/push) quando o cron para: só alerta no painel e no WhatsApp do dono |
| 19 | Gestão de custos adaptativa | `ia_uso` por recurso, `ia_teto_mensal` (cai para "sem IA" no teto, aviso em 80%) | PRÉ · PROD (conferido em 2026-12-15: teto R$ 15, gasto estimado do mês R$ 0,00); visível no Diagnóstico (IMPL) | O custo só é estimado se o preço por token estiver configurado; os provedores grátis ficam em R$ 0 |
| 20 | Priorização inteligente | `intel_acoes()` (peso por valor), fila de fechamento, lista do dia | PRÉ · PROD | — |
| 21 | Ciclo de vida completo do cliente | fila do ciclo (`cerebro_ciclo_fila`: proposta → cobrança → implantação → risco) + **Relatórios → Ciclo de vida** (estágios, LTV, cancelamento) | **IMPL · TL** | — |
| 22 | Integração de todos os módulos | Cérebro lê prospecção, financeiro, sites, WhatsApp e IA; Jarvis comanda tudo | PRÉ · PROD | — |

## Testes desta etapa (ambiente zerado)

- Unidade: 81/81, incluindo 3 testes novos em `tests/unidade/ciclo_vida.php` (estágio, LTV sem estorno, cancelados).
- Segurança: 45/45.
- Funcional: 62/62.
- Relatórios e Diagnóstico em 390 px e 1366 px: sem rolagem lateral e sem erro de PHP ou de JS.
