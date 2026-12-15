# Matriz de rastreabilidade — Sessões 10 e 11

Atualizada em 2026-12-15, no commit seguinte ao `3ce3c08`.

## Origem dos itens

Os 60 compromissos abaixo são a lista oficial que o dono colou na sessão de 2026-12-15 (planejamento feito no ChatGPT).

- A coluna "Requisito" reproduz essa lista. A pergunta e as opções originais de cada cartão não estão disponíveis; a escolha registrada é o próprio texto do item.
- As 4 decisões de `docs/cerebro/MISSAO_CENTRAL.md` §6 aparecem dentro dos itens S10-2, S10-5, S10-7 e S10-26.

## Estados

**IC** — Implementado e comprovado (teste automatizado passando) · **TL** — Testado localmente · **VP** — Validado em produção (com evidência citada) · **PUB** — Publicado em produção, mas não exercitado lá · **PARC** — Implementado parcialmente · **NI** — Existente, mas não integrado · **NT** — Existente, mas não testado · **BLQ** — Bloqueado por dependência externa · **NE** — Não encontrado

## Abreviações das evidências

- **Suítes:** U = `tests/unidade/*.php` · S = `tests/seguranca.cjs` · F = `tests/funcional.cjs`
- **Arquivos:** `inc/` = `gds/includes/` · `adm/` = `gds/admin/`
- **Resultado desta etapa (ambiente zerado):** U 88/88 · S 45/45 · F 63/63

---

## Sessão 10 — 30 decisões

| Nº | Requisito | Módulos e arquivos | Tabelas | Antes → agora | Evidência (implementação · integração · teste) | Produção | Pendência, risco e próxima ação |
|---|---|---|---|---|---|---|---|
| S10-1 | Claude Code é ferramenta de desenvolvimento, não API de produção | `inc/ia_helper.php` (Gemini, OpenAI-compatível, Anthropic); nenhum código chama o Claude Code | `configuracoes` | IC → IC | `grep` não acha chamada ao Claude Code em `gds/`; a produção usa só `chamar_ia()` | **VP**: produção com `ia_provider=gemini` e reserva no Groq (consulta de 2026-12-15) | — |
| S10-2 | Inteligência híbrida, sem IA paga por mensagem | `inc/prospeccao_piloto.php` (`prosp_ler_sem_ia`), `inc/jarvis_entende.php`, `inc/cerebro_aprendizado.php`, `inc/vendedor_kit.php` | `cerebro_eventos`, `cerebro_objecoes`, `ia_uso` | IC → IC | U "Jarvis sem IA"; F "comandos respondem sem IA"; leitura de resposta sem IA no piloto | **VP**: gasto de IA do mês R$ 0,00 com teto de R$ 15 | Groq e Gemini grátis têm cota. Quando esgota, o disjuntor e o modo sem IA assumem |
| S10-3 | Autonomia ampla dentro de pisos, orçamento, políticas, consentimento, horário e encaminhamento humano | `inc/comercial_pisos.php`, `inc/comercial_politica.php`, `inc/prospeccao_piloto.php` (janela 8–20h, opt-out, `prosp_humano_assumiu`) | `comercial_excecoes_preco`, `prospects.optout_em` | IC → IC | U pisos, janela, opt-out e pausa após resposta manual | **PUB** (piloto no perfil "cerebro") | "Orçamento de descontos" é coberto pelo piso + exceção autorizada; não há verba de desconto em R$ |
| S10-4 | Aprendizado controlado: fontes, histórico, confiança, escalonamento e aprovação | `inc/cerebro_aprendizado.php`, `inc/cerebro.php` (A/B com significância, mudanças com desfazer, perguntas pendentes) | `cerebro_prompts`, `cerebro_mudancas`, `cerebro_perguntas`, `cerebro_conhecimento` | IC → IC | U "A/B estatístico", "confiança"; só texto sem dinheiro muda sozinho, o resto vira pergunta | **PUB** | Precisa de volume de respostas para ter sinal |
| S10-5 | Aprovações por risco | `jarvis_acoes` (aguardando → executada), `cerebro_mudancas` "pendente", `CEREBRO_CONFIG_DO_DONO`, engenheiro só publica com OK | `jarvis_acoes`, `cerebro_mudancas` | IC → IC (**ampliado**) | Nesta etapa: subida da rampa virou pergunta pendente (U "rampa: só PROPÕE subir", "aprovar aplica") | **PUB** | — |
| S10-6 | Inteligência financeira: contratado, recebido, MRR, margem, lucro, CAC, tempo de fechamento, motivos de perda | `inc/jarvis_dinheiro.php` (`jd_funil`, CAC com cobertura, lucro, despesas), `inc/inteligencia.php` (MRR, previsão), `inc/cerebro_aprendizado.php` (objeções = motivos de perda) | `pagamentos_assinaturas`, `pagamentos_eventos`, `jarvis_despesas`, `cerebro_objecoes` | PARC → PARC | U "funil: cobrança emitida ≠ recebido; estorno sai" | **VP**: recebido registrado = R$ 0,00. As 7 cobranças vencidas não têm baixa | Dados reais faltam: nenhum pagamento foi baixado no sistema. **Ação do dono:** conciliar no Financeiro (quadro novo). Tempo médio de fechamento ainda não aparece num painel único |
| S10-7 | Brain recomenda, não gasta nem aumenta orçamento | `CEREBRO_CONFIG_DO_DONO` (inclui `ia_teto_mensal`), `cerebro_aplicar_config` com lista fechada | `configuracoes` | IC → IC | U garante que nenhuma rotina altera as configurações do dono | **VP**: teto em R$ 15, sem alteração automática | — |
| S10-8 | Prospecção contínua | `inc/prospeccao_cacada_auto.php`, `inc/prospeccao_piloto.php`, `cron.php` | `prospects`, `prospect_cacadas` | IC → IC | F "caçada automática", "piloto" | **PUB**; cron rodando (`cron_ultimo` sem erro, 2026-12-15) | **Risco:** conector do WhatsApp instável (77 quedas em 24 h, motivo registrado pela rampa) |
| S10-9 | Volume adaptativo, com limites e aumento sujeito a aprovação | `inc/prospeccao_piloto.php` (rampa 30/60/120/200, `prosp_rampa_propor`) + aprovação em Admin → Cérebro | `configuracoes`, `cerebro_mudancas` | **PARC → IC** | **Corrigido nesta etapa:** antes a rampa subia sozinha; agora subir é pergunta pendente e descer continua automático (proteção). U: 2 testes novos | **PUB** (após publicação). Produção no degrau 0 | — |
| S10-10 | WhatsApp autônomo: qualifica, apresenta, negocia autorizado, encaminha humano na compra | `inc/prospeccao_piloto.php` (`prosp_analisar_resposta`, intenções), `inc/prospeccao_vendedor.php` (fechamento com link), fila de fechamento | `prospects`, `whatsapp_mensagens`, `cerebro_eventos` | IC → IC | U pisos na resposta da IA; F fila de fechamento | **PUB** | Depende do conector estável (risco S10-8) |
| S10-11 | Follow-up persistente e limitado, sem assédio | cadência de 3 passos (o 3º diz que não vai mais incomodar), freios, pausa por resposta manual | `prospects.passo`, `whatsapp_mensagens` | IC → IC | U freios, higiene da fila, mensagens atrasadas não saem | **PUB** | — |
| S10-12 | Diferenciar silêncio, desinteresse e opt-out | `prosp_eh_optout` (opt-out), intenção `nao_quer` (recusa), passo sem resposta (silêncio); `PROSP_NUNCA_MSG` | `prospects.optout_em`, `ia_intencao`, `respondeu_em` | IC → IC | U opt-out; painel da fila mostra opt-out 7 d × recusas 7 d separados | **PUB** | — |
| S10-13 | Priorizar leads com sinal real de compra | score, "Quero este site", prévia aberta, `intel_acoes` com peso, fila de fechamento | `prospects`, `cerebro_eventos` | IC → IC | F fila de fechamento e ações | **PUB** | — |
| S10-14 | Investigar oportunidade, preparar demonstração e proposta, respeitando autorização | `inc/comercial.php` (analisador de site, pesquisa, proposta), prévia `/previa/TOKEN`, consentimento antes de mandar link (passo 1 sem link) | `comercial_propostas`, `prospects` | IC → IC | S token da proposta e da prévia; U primeira mensagem sem link | **PUB** | — |
| S10-15 | Painel central diário: leads, conversas, propostas, contratos, recebimentos, custos, margem | Admin → Cérebro (painel), Jarvis "rotina da manhã", Relatórios, Diagnóstico | várias | IC → IC | F "rotina da manhã", telas do admin sem erro | **PUB** | — |
| S10-16 | Autocorreção: detectar estratégia ruim, testar baixo risco, interromper prejudicial | A/B de textos com significância e desfazer; freios do piloto (recusas ⇒ pausa); rampa desce sozinha | `cerebro_mudancas`, `cerebro_prompts` | IC → IC | U A/B, freios, rampa desce | **PUB** | — |
| S10-17 | Ciclo de expansão, indicações, retenção e receita recorrente | indicações (S10-19), retenção (S10-20), ciclo de vida, régua de cobrança, sugestões de upsell (`intel_saude_empresas`) | `prospects`, `pagamentos_assinaturas` | PARC → IC | U ciclo de vida, régua e indicações | **PUB** | Expansão ainda é sugestão; não há venda automática de adicional |
| S10-18 | Autonomia adaptativa com limites claros | mesmo que S10-3, S10-5 e S10-9 | — | IC → IC | ver S10-5 e S10-9 | **PUB** | — |
| S10-19 | Sistema completo de indicações | `/indica/CODIGO` (`site/indica.php`), `inc/prospeccao_vendedor.php` (`prosp_indica_*`), link no painel da empresa | `prospects.indicado_por`, `indica_validacao`, `indica_premiado_em` (**migração 66**) | **PARC → IC** | **Nesta etapa:** antifraude e prêmio só no 1º pagamento. U: 5 testes | **PUB** (após publicação). Produção: 0 indicações até hoje | Ver S11-23 |
| S10-20 | Retenção e prevenção de cancelamento | `intel_saude_empresas`, Jarvis "clientes em risco", `jarvis_acoes` tipo risco, fila do ciclo | `empresas`, `usuarios`, `site_eventos` | IC → IC | U ciclo de vida; F Jarvis risco | **PUB** | — |
| S10-21 | Memória comercial integrada, sem dados identificáveis entre empresas | `cerebro_eventos` agregado por ramo (`cerebro_objecoes` por segmento), memórias do Jarvis só do admin; isolamento multiempresa | `cerebro_*` (RLS) | IC → IC | S varredura multiempresa (Empresa A × B) | **VP**: 0 tabelas sem RLS (`get_advisors`, 2026-12-15) | — |
| S10-22 | Inteligência completa de leads | score, intenção, prévia, analisador, histórico de conversa | `prospects`, `cerebro_eventos` | IC → IC | U/F leitura de resposta e fila | **PUB** | — |
| S10-23 | Consultoria baseada nos serviços reais do GDS | `inc/comercial_politica.php`, `inc/vendedor_kit.php` (argumentos por ramo), oferta `prosp_oferta` | `configuracoes` | IC → IC | U pisos; oferta corrigida | **VP**: oferta em produção com R$ 1.000 + R$ 149,90 (SQL de 2026-12-15) | — |
| S10-24 | Apresentação por WhatsApp, página personalizada, demonstração e proposta formal | prévia por empresa, `vendedor/apresentar.php`, `proposta.php?t=` | `comercial_propostas` | IC → IC | S token público; F telas do vendedor | **PUB** | — |
| S10-25 | Inteligência financeira completa | ver S10-6 e S11-25 | — | PARC → PARC | ver S10-6 | ver S10-6 | ver S10-6 |
| S10-26 | Autocorreção inteligente com aprovação humana para mudanças críticas | só texto sem dinheiro muda sozinho; preço, plano e volume viram pergunta | `cerebro_mudancas` | IC → IC | U lista fechada + rampa | **PUB** | — |
| S10-27 | Proteção inteligente e completa | CSRF, força bruta, sessão revalidada, CSP nos sites, RLS, freios do piloto, disjuntor da IA | todas | IC → IC | S 45/45 | **VP**: RLS em tudo; `.htaccess` nega `includes/` (403 conferido) | Aviso do Supabase "leaked password protection" não se aplica (Supabase Auth não é usado) |
| S10-28 | Gestão comercial completa | Prospecção, Comercial, Vendedores, Cérebro → Vendas, Jarvis | — | IC → IC | F telas e fluxos | **PUB** | — |
| S10-29 | Crescimento sem gastar nem expandir recursos sem aprovação | teto de IA do dono; rampa com aprovação (nesta etapa); caçadas dentro do teto | `configuracoes` | PARC → IC | U rampa e configurações do dono | **PUB** | — |
| S10-30 | Crescimento acelerado dentro das proteções e da condição financeira | mesma base de S10-9 e S10-29 + previsão de MRR | — | PARC → PARC | — | — | Sem receita registrada (S10-6) não há base para decidir acelerar. Depende da conciliação |

---

## Sessão 11 — 30 cartões

| Nº | Requisito | Módulos e arquivos | Tabelas | Antes → agora | Evidência | Produção | Pendência, risco e próxima ação |
|---|---|---|---|---|---|---|---|
| S11-1 | Revisão integrada do planejamento, sistema e decisões | esta matriz + `docs/cerebro/MISSAO_CENTRAL.md` + `docs/operacao/CONTINUIDADE.md` | — | PARC → IC | este documento | — | — |
| S11-2 | Auditoria 360° | `docs/auditoria/*` (auditoria 2026-12) | — | IC → IC | relatórios + S/F | — | UX não foi auditada com usuário real |
| S11-3 | Diagnóstico técnico, comercial, financeiro, operacional e de segurança | Admin → Diagnóstico (Servidor, Banco, Configurações, Operação, Dependências), Relatórios, Cérebro | — | IC → IC | F telas sem erro | **PUB** | — |
| S11-4 | Evidência para cada conclusão | coluna "Evidência" desta matriz; `HISTORICO_DE_CORRECOES.md` | — | IC → IC | — | — | — |
| S11-5 | Arquitetura integrada, módulos, prioridades, dependências e correções | `CLAUDE.md` parte 2, `docs/cerebro/MISSAO_CENTRAL.md` | — | IC → IC | — | — | — |
| S11-6 | Inventário funcional (implementado, parcial, não comprovado, inexistente) | esta matriz | — | PARC → IC | — | — | — |
| S11-7 | Testes ponta a ponta: lead→venda, cliente→site, pagamento→assinatura, aprovação→envio | F (virar cliente, site publicado, Mercado Pago simulado, Jarvis aprovar→fila do WhatsApp) | — | IC → IC | F 63/63; U Mercado Pago com simulador | — | Pagamento real nunca exercitado (BLQ: token do Mercado Pago) |
| S11-8 | Separação local / teste / simulação / produção | `tests/lib.cjs` recusa fora de 127.0.0.1; `semear.php` recusa banco que não seja `gds_teste`; `GDS_*_BASE_URL` | — | IC → IC | S/F | — | — |
| S11-9 | Causa-raiz, separando auditoria de implementação | `HISTORICO_DE_CORRECOES.md` (problema, causa, correção, teste) | — | IC → IC | — | — | — |
| S11-10 | Duplicidades, sobreposições e conflitos | nesta etapa: listas do ciclo de vida removidas do Relatório (já estavam na fila do Cérebro); a aprovação da rampa reaproveita as perguntas do Cérebro | — | IC → IC | `git diff` | — | — |
| S11-11 | Mapa arquitetural | `CLAUDE.md` parte 2 + `docs/auditoria/INVENTARIO_TECNICO.md` | — | PARC → PARC | — | — | Falta um diagrama único de filas, cron e dependências |
| S11-12 | Arquitetura híbrida e modular | `includes/*` por domínio, IA opcional em cada recurso | — | IC → IC | — | — | — |
| S11-13 | Comunicação por eventos, filas e idempotência | `whatsapp_mensagens` (fila), `cerebro_eventos`, `pagamentos_eventos` (chave única), `ja_sugerir` (ON CONFLICT) | idem | IC → IC | U Mercado Pago idempotente; F baixa manual em dobro (**novo**) | **PUB** | — |
| S11-14 | Preservar o banco, contratos de acesso, transações e isolamento | migrações aditivas (66 nesta etapa), `empresa_id_atual()` | — | IC → IC | S multiempresa; `subir.sh` chega à versão 66 | **VP** até a versão 65 | Conferir a 66 em produção depois de publicar |
| S11-15 | Brain coordena; módulos executam; Brain não é ponto único de falha | `cerebro_pausado` não para os módulos; cron com cada rotina isolada (`cron_interrompido`) | `cerebro_tarefas` | IC → IC | F cron e rotinas | **VP**: cron rodando sem erro | — |
| S11-16 | Proteção em camadas, monitoramento, auditoria e aprovação humana | S + Diagnóstico + `pagamentos_eventos` (agora inclui baixa manual) | — | IC → IC | F evento de baixa manual (**novo**) | **PUB** | — |
| S11-17 | Recuperação: tentativas seguras, sem duplicidade financeira e de mensagens | fila do WhatsApp com tentativas < 3, `mp_payment_id` único, **baixa manual idempotente (nesta etapa)** | `whatsapp_mensagens`, `pagamentos_assinaturas` | **PARC → IC** | F "baixa manual em dobro não empurra o vencimento" — antes não havia teste e o código não conferia | **PUB** (após publicação) | — |
| S11-18 | Observabilidade técnica, comercial, financeira, de segurança e de UX | Diagnóstico (Operação + Dependências), painel da fila, `ia_uso`, Relatórios | — | PARC → **IC** | F telas; F "saúde pública"; U `whatsapp_saude.php` | **PUB** (após publicação) | Missão mestra: `api/saude.php` para monitor externo grátis (cadastro do dono pendente) e saúde do WhatsApp com quedas reais × religações, disponibilidade e fila. UX sem métrica |
| S11-19 | Orquestração de cron, filas e dependências na hospedagem | `cron.php` (trava, backup primeiro, rotinas isoladas), `cron_vigia.php` | `configuracoes` | IC → IC | F cron/backup | **VP**: cron a cada ~5 min | — |
| S11-20 | Backups, retenção, integridade, restauração, RPO e RTO | `inc/backup_banco.php`, `adm/backup.php`, `ferramentas/restaurar_backup.php`, `docs/operacao/BACKUP_E_RECUPERACAO.md` | — | IC → IC | U 8 testes, com restauração num banco limpo | **VP**: cópia de 18.505 linhas conferida (2026-12-15) | RTO com dados reais não medido; cópia semanal fora do servidor é manual |
| S11-21 | Ciclo de vida completo do cliente | fila do ciclo (`cerebro_ciclo_fila`) + Relatórios → Ciclo de vida (`intel_ciclo_vida`) | `empresas`, `pagamentos_assinaturas` | IC → IC | U 3 testes; U `satisfacao.php` (6) | **PUB** | Pesquisa de satisfação pronta e **desligada** até o dono ligar (Relatórios) |
| S11-22 | Crescimento por uso, necessidade, satisfação, rentabilidade, cancelamento e expansão | `intel_saude_empresas` (uso, resultados), `jd_lucro_clientes`, ciclo de vida | — | PARC → **IC** | U; U `satisfacao.php` | **PUB** | Nota ≤ 6 na pesquisa vira risco alto de cancelamento; sem respostas enquanto a pesquisa estiver desligada |
| S11-23 | Indicações: atribuição, benefício autorizado, prevenção de fraude e duplicidade | `site/indica.php`, `prosp_indica_validar`, `prosp_indica_ao_pagar`, `mp_depois_da_baixa` | `prospects.indica_validacao`, `indica_premiado_em` | **PARC → IC** | Antes: prêmio ao virar cliente (sem pagamento), sem checar autoindicação, cliente ou prospect existente, e sem trava de prêmio único. Agora: U 5 testes (barra autoindicação, já cliente e já prospect; prêmio só na baixa; único; barrada não premia; cancelada não ganha) | **PUB** (após publicação) | A indicação de cada empresa para os próprios clientes (clube/cupons) é outro sistema e não foi alterado |
| S11-24 | Gestão adaptativa de vendedores | `adm/vendedores.php`, `vendedor/*`, comissões, metas, rota do dia, kit | `usuarios` (papel vendedor), `vendas_vendedor`, `prospects.vendedor_id` | IC → IC | S multivendedor; F telas | **PUB** | Previsão por vendedor é básica |
| S11-25 | Contratado × recebido, recorrência, despesas, comissões, impostos, margem, inadimplência, caixa, projeções | `jarvis_dinheiro.php`, Financeiro (conciliação nova), Relatórios | `pagamentos_*`, `jarvis_despesas` | PARC → PARC | U funil e régua; U `conciliacao.php` (8); F conciliação | **VP** do estado: 7 vencidas sem baixa, R$ 0 recebido | Missão mestra: 6 categorias de conciliação e "Onde está o dinheiro" (estado único, "dados insuficientes"). Imposto não é calculado. Conciliação depende do dono |
| S11-26 | Priorização por segurança, impacto, risco, urgência, dependência, custo e evidência | `CEREBRO_AREAS` (pesos), `intel_acoes` (peso em R$) | `cerebro_tarefas` | IC → IC | U núcleo | **PUB** | — |
| S11-27 | Dependências, bloqueios e paralelismo seguro | Diagnóstico → Dependências; trava do cron; trava por tarefa (`CEREBRO_TRAVA_MIN`) | — | IC → IC | F; U núcleo | **PUB** | — |
| S11-28 | Custos de infraestrutura, desenvolvimento, consumo e retorno, com aprovação antes de gastar | `ia_uso` + teto; despesas fixas (`jd_custos_fixos`); nada contrata serviço sozinho | `ia_uso`, `jarvis_despesas` | PARC → PARC | U teto | **VP**: teto R$ 15 | Custos de hospedagem e domínio só entram se o dono lançar como despesa |
| S11-29 | Implementação por fases, testes, reversibilidade e controle de produção | commits por etapa, migrações aditivas, `publicar-hostinger.sh` com conferência de tamanho, SQL de produção registrado | — | IC → IC | `HISTORICO_DE_CORRECOES.md` | **VP**: publicações conferidas | — |
| S11-30 | Conclusão integrada com evidências e aprovação administrativa | este documento + relatório da sessão | — | PARC | — | — | Depende da conciliação financeira e das credenciais do Mercado Pago |

## Bloqueios externos

1. **Token e segredo do webhook do Mercado Pago** (Admin → Configurações): sem eles não há cobrança automática nem baixa automática.
2. **Conciliação das 7 cobranças vencidas** (Financeiro → quadro "Conciliar"). Só o dono sabe o que foi pago por fora. Sem isso, receita, LTV e CAC ficam em zero.
3. **Conector do WhatsApp instável:** das 77 "quedas" em 24 h, 63 eram religações de segundos, 11 falhas do site e 8 quedas reais (6 sumiços do aparelho, ≈ 79 min). A rampa agora usa só as reais e o tempo fora; continua no degrau 1 por mérito (8 ≥ 6). Atualizar o conector para 1.6.0 e estabilizar o aparelho.
4. **Satisfação do cliente:** pesquisa 0–10 por WhatsApp pronta (migração 68), **desligada** até o dono ligar em Relatórios (demonstração disponível, não grava).
