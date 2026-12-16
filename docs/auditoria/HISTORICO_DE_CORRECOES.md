# Histórico de correções de segurança

O formato segue o procedimento da Fase 8. Antes e depois: `tests/resultados/seguranca_ANTES.json` (código do commit
`cbb4f49`) × `tests/resultados/seguranca.json` (código corrigido). Os dois ficam fora do Git e são regenerados pela suíte.

| Data | ID | Correção | Arquivos | Teste de reprodução | Antes | Depois |
|---|---|---|---|---|---|---|
| 2026-12-02 | V-01 | RLS em todas as tabelas do `public` (migração 49), aplicada em produção com autorização | `gds/sql/adicional_49_rls_todas.sql`, `gds/includes/migracoes.php` | Alertas do Supabase + `pg_class.relrowsecurity` | 61 tabelas sem RLS, `anon` lê e apaga | 87 de 87 com RLS; site no ar (login, `teste00`, sitemap, horários) |
| 2026-12-02 | V-02 | CSP `connect-src` por caminho nos sites; `frame-ancestors 'none'`, COOP e `no-store` no painel; prévia em sandbox; seletor do Estúdio por `postMessage` | `gds/includes/cache_pagina.php`, `gds/includes/auth.php`, `gds/site/index.php`, `gds/site/previa.php`, `gds/site/preview.php`, `gds/includes/estudio_ui.php`, `gds/admin/site_editor.php`, `gds/admin/site_hub.php`, `gds/admin/site_layout.php`, `gds/login.php` | `isolamento: admin abre o site…`, `isolamento: prévia…`, `cabecalhos: …` | fetch=VAZOU, iframe=VAZOU, parent=VAZOU | bloqueado / bloqueado / bloqueado |
| 2026-12-02 | V-03 | `gds_sessao_ainda_valida()` em toda tela do painel | `gds/includes/auth.php` | `auth: usuário desativado…`, `auth: empresa suspensa…` | reprovado (2) | aprovado (2) |
| 2026-12-02 | V-04 | Bloqueio por IP após 20 erros de login | `gds/login.php` | `auth: 20 senhas erradas em contas diferentes…` | reprovado | aprovado |
| 2026-12-02 | V-05 | Migração 47 reconstruída a partir da estrutura de produção | `gds/sql/adicional_47_atendimento.sql` | `tests/ambiente/subir.sh` chega à versão 49 | parava na 47 | versão 49, `schema_erro` vazio |
| 2026-12-02 | V-06 | Link de redefinição usa `SERVER_NAME`, não o `Host` | `gds/esqueci_senha.php` | revisão de código (depende do roteamento da hospedagem) | — | — |
| 2026-12-02 | V-08 | Menus respondem 404 se abertos direto | `gds/admin/_sidebar.php`, `gds/empresa/_sidebar.php` | GET direto | 500 com HTML parcial (produção) | 404 (local) |
| 2026-12-02 | (UI) | Rolagem lateral no painel em celulares: o texto `sr-only` escapava do `.tabela-wrap` | `gds/assets/css/style.css` (+ `?v=7` em `gds/includes/ui.php`) | `responsivo: painel da empresa…` | `/empresa/agenda.php` com rolagem lateral em 390px | sem rolagem lateral |

| 2026-12-02 | Publicação | V-02, V-03, V-04, V-06 e V-08 publicados na Hostinger (17 arquivos; tamanhos ao vivo conferidos contra o Git; `adicional_47_atendimento.sql` original do servidor **mantido**) | — | `curl -sI` em produção | — | `frame-ancestors`, COOP, `connect-src` e `no-store` chegando através do CDN `hcdn`; menus respondem 404 |
| 2026-12-02 | Regressão | O `connect-src` bloqueava o envio do Google Analytics para `analytics.google.com` (só os subdomínios estavam liberados). Achado nos 9 sites publicados, minutos depois da publicação | `gds/includes/cache_pagina.php` | Checagem nova em `cabecalhos` (`tests/seguranca.cjs`) + Chromium nos sites de produção | 5 violações de CSP por site | 0 violações, 0 erros de JS |
| 2026-12-03 | Defeito | Entre 23h e 5h, a apresentação falada do Jarvis perdia os números: o cumprimento noturno tinha duas frases e a fala corta em três. Corrigido para uma frase só (o mesmo na primeira apresentação) | `gds/includes/jarvis_conversa.php` | Teste existente "conversa por voz" (`tests/funcional.cjs`), que reprovava de madrugada | reprovado às 00h42 | aprovado |
| 2026-12-03 | Defeito | "Desfazer" a prorrogação de vencimento de quem não tinha vencimento deixava a data de hoje no lugar do vazio. Agora volta exatamente o valor de antes | `gds/includes/jarvis_poderes.php` | Novo teste "Jarvis Pro" (`tests/funcional.cjs`) | reprovado | aprovado |
| 2026-12-08 | Alerta Supabase | `function_search_path_mutable` nas funções do cérebro: `cerebro_evt()` e `cerebro_seg_empresa()` passam a ter `search_path = public, pg_temp` (migração 60, só `ALTER FUNCTION`) | `gds/sql/adicional_60_cerebro_search_path.sql`, `gds/includes/migracoes.php` | `get_advisors security` + `pg_proc.proconfig`; atualização 59→60 testada pelo site público | 2 alertas WARN novos depois da migração 59 | `proconfig` com `search_path`; seguranca 39/39, funcional 44/44 |

## Observação sobre um falso alarme do teste
Uma rodada da varredura multi-tenant acusou "dados da Empresa B mudaram". A investigação mostrou que, **tabela por
tabela, nada mudou**: a diferença vinha do método de comparação agregado (uma única concatenação SQL), não do app.
O teste passou a comparar tabela por tabela e a mostrar o que mudou. Rodado de novo duas vezes seguidas: aprovado.
Isto fica registrado para transparência; o teste não foi afrouxado.

## 2026-12-03 — Kit de vendas do vendedor (função nova)
- Telas novas `vendedor/kit.php`, `vendedor/apresentar.php`, `vendedor/proposta.php` e o conteúdo `includes/vendedor_kit.php`.
- Controles: `exigir_login('vendedor')`; o lead só é carregado com `vend_lead()`; a meta é gravada na chave da sessão (`vend_meta_<id da sessão>`), com CSRF; na proposta, o valor fica preso à taxa mínima e o plano à lista permitida; todo texto passa por `e()`.
- Testes novos:
  - `seguranca.cjs`: o V1 abre a apresentação, a proposta e as mensagens com IDs do V2 e não vê nada dele (inclusive o link da prévia, que não é gerado); uma meta sem CSRF não grava; o V1 não consegue gravar a meta do V2.
  - `funcional.cjs`: abas, mensagens preenchidas, mínimo da proposta, apresentação, meta, botões nos leads e objeção no Jarvis; sem rolagem lateral nem erro de JS em 390 e 1366.

## 2026-12-08 — Cérebro do GDS (função nova, migração 59) e teste instável do áudio do Jarvis
- **Teste instável:** "áudio sem IA deveria ser avisado" reprovou 1 vez em 2 rodadas no notebook. Causa: o Jarvis
  processa a mensagem depois de responder ao conector e o teste esperava 1,5 s fixos. Correção: `aguardar()` em
  `tests/lib.cjs` confere a condição a cada 250 ms até 10 s. O que é verificado não mudou (não foi afrouxado).
- **Cérebro:** tabelas `cerebro_eventos`, `ia_uso`, `cerebro_prompts`, `cerebro_objecoes`, `cerebro_mudancas` (todas
  com RLS) e coluna `prospects.msg_versao_id`; gatilhos que nunca derrubam a operação original (EXCEPTION → RETURN NEW);
  `includes/cerebro.php`; tela `admin/cerebro.php` (admin, CSRF, PRG, ação desconhecida = 400); medição e teto de custo
  em `chamar_ia()`, na comparação de IAs do Comercial e na transcrição de áudio do Jarvis.
- **`.htaccess`:** bloco de compressão e cache dos arquivos estáticos que existia só na pasta antiga do notebook
  (commit local 94f3b89, nunca enviado ao GitHub) entrou no Git.
- Testes novos:
  - `seguranca.cjs`: o cérebro sem sessão, como empresa e como vendedor não abre nem muda nada; admin sem CSRF não
    desfaz; ação desconhecida responde 400.
  - `funcional.cjs`: eventos por gatilho sem dado pessoal; A/B decidido pela venda, registrado e desfeito; sem venda
    não decide; custo contado por recurso e teto que bloqueia a chamada.

## 2026-12-15 — Missão definitiva (fases A a J)
- **A — Reconciliação Git × servidor:** `admin/atendimento_ia.php`, `includes/atendimento_respostas.php` e as edições
  de `includes/redes_sociais.php` que existiam só na Hostinger entraram no Git (tamanhos idênticos). Sementes da
  migração 47 reconstruídas da tabela de produção (o arquivo do servidor não pôde ser lido pela API).
- **B — Sessão com banco fora do ar:** antes a validação da sessão seguia em frente (fail-open). Agora há tolerância de
  10 min desde a última validação; depois disso responde 503. Teste: `tests/unidade.php` (sessão).
- **C — Pisos comerciais:** R$ 1.000 / R$ 100 centralizados, com exceção auditada (migração 64, RLS). 25 testes.
- **D — Mercado Pago:** reconferência na API, valor e moeda, idempotência por `mp_payment_id`, estorno, eventos
  (migração 65, RLS); chave unificada. 13 testes com simulador local (`tests/ambiente/mock_mp.php`).
- **E — Piloto WhatsApp:** janela 8h–20h global, Agressivo sem 24 h, rampa 30/60/120/200 por saúde, higiene da fila,
  `wa_processar_fila` respeitando `enviar_apos`, pausa de 24 h após resposta manual. 17 testes.
- **F/H — Fila do ciclo comercial e funil financeiro** com cobertura; `jd_resumo` deixou de contar estornos. 5 testes.
- **G — Jarvis:** matriz de risco e auditoria de toda ação executada; crítico nunca pelo WhatsApp. 3 testes.
- **J — Backup:** confirmado que o Supabase está no plano Free (sem backup/PITR); procedimento em
  `docs/operacao/BACKUP_E_RECUPERACAO.md`. Documentação corrigida: a Hostinger não puxa o branch `hostinger`.
- Testes funcionais antigos que fixavam preços abaixo do piso e a janela 7h–21h foram atualizados para a regra nova
  (o que é verificado continua o mesmo; não foram afrouxados).


## 2026-12-15 — Missão de conclusão (backup, oferta, fila do WhatsApp, saúde)
- **Backup do banco pela plataforma** (o Supabase Free não tem backup): `includes/backup_banco.php`, `admin/backup.php`,
  `cron.php` (às 3h), `ferramentas/restaurar_backup.php`. Teste: `tests/unidade/backup.php` gera, adultera (é recusado),
  restaura num banco novo e confere cada tabela, texto difícil e sequências. Segurança: download só do admin, só
  nomes do padrão (`../config/local.php` dá 404), POST sem CSRF não gera cópia.
- **Oferta abaixo dos pisos corrigida em produção** (autorizado pelo dono no adendo da missão). SQL executado numa
  transação:
  ```sql
  UPDATE configuracoes SET valor='Site profissional no ar com painel, agendamento ou pedidos online e botão de WhatsApp. Criação R$ 1.000 + R$ 149,90/mês com domínio e suporte.'
    WHERE chave='prosp_oferta' AND valor LIKE 'Criação de R$ 1.000 por R$ 500%';
  UPDATE configuracoes SET valor='1000.00' WHERE chave='prosp_oferta_valor' AND valor='500.00';
  UPDATE planos SET nome='Taxa de criação do site' WHERE id=8 AND nome LIKE 'taxa de criação com um pagamento de 1000 por 500%';
  ```
  Para reverter (só se o dono pedir): voltar `prosp_oferta` para "Criação de R$ 1.000 por R$ 500 até 31/12/2026.
  Depois R$ 99,90/mês: site no ar, agendamento online, domínio e suporte.", `prosp_oferta_valor` para `500.00` e o
  nome do plano 8 para "taxa de criação com um pagamento de 1000 por 500🔥". Os contratos existentes não foram
  tocados (os planos de R$ 69,90, R$ 89,90 e R$ 99,90 continuam nas empresas que os têm). Para cliente novo, eles
  aparecem desativados ("só contratos antigos").
- **Painel da fila e do conector** (`prosp_painel_fila()`), com conector, fila, enviadas, falhas, expiradas,
  respostas, opt-out e recusas. Mais a **saúde central no Diagnóstico** (backup, cron, conector, falhas).
- **Régua de cobrança** (D-3, D0, D+3, D+7, negociação): já existia (`jd_regua_gerar`, só sugere e o dono aprova).
  Ganhou testes que faltavam.
- **UI:** a lista do Diagnóstico causava rolagem lateral no celular (nomes longos de arquivo). Corrigido em
  `style.css` (`?v=13`).

## 2026-12-15 — Sessões 10 e 11: indicações, baixa manual e rampa

| Problema | Causa raiz | Risco | Correção | Teste (reprova antes / passa depois) |
|---|---|---|---|---|
| O prêmio da indicação saía quando o lead virava cliente, sem pagamento, e sem checar autoindicação ou número já conhecido | `prosp_indica_premiar()` era chamada em "virar cliente" e não guardava se já tinha premiado | Mês grátis por indicação falsa ou repetida | Migração 66 (`indica_validacao`, `indica_premiado_em`); `prosp_indica_validar()` na entrada; `prosp_indica_ao_pagar()` só depois da baixa (Mercado Pago ou manual), com UPDATE condicional | `tests/unidade/indicacoes.php` (5). O código antigo não tinha validação nem gatilho no pagamento |
| A baixa manual no Financeiro podia rodar duas vezes (duplo clique ou junto com o webhook) e empurrar o vencimento em dobro; não deixava registro | UPDATE sem `status <> 'pago'` e sem conferir as linhas afetadas | Duplicidade financeira (S11-17) | UPDATE condicional + `rowCount`; aviso "já estava paga"; evento `baixa_manual` em `pagamentos_eventos` | `tests/funcional.cjs` "baixa manual em dobro…" |
| A rampa do piloto subia o volume diário sozinha | `prosp_rampa_avaliar()` aplicava a subida direto | Contraria a decisão S10-9 (aumento depende de aprovação) | A subida vira pergunta pendente no Cérebro (`prosp_rampa_propor`); aprovar aplica via `cerebro_aplicar_config` (lista fechada, valor validado); a descida continua automática | `tests/unidade/piloto.php` (2 novos) |

SQL de produção: só a migração 66, aditiva (2 colunas, 1 índice e 2 UPDATEs que só tocam linhas com `indicado_por`; produção tinha 0 linhas assim em 2026-12-15). Reversão: as colunas podem ficar; o código antigo as ignora.

## 2026-12-15 — Missão mestra: WhatsApp, monitor externo, conciliação, aprovações e satisfação

| Problema | Causa raiz | Risco | Correção | Teste (reprova antes / passa depois) |
|---|---|---|---|---|
| "77 quedas em 24 h" no WhatsApp derrubavam a rampa e assustavam o dono, mas a maioria não tirava o conector do ar | `wa_ponte_saude()` contava todo evento `caiu`/`morto`/`site_falhou` como queda; não havia distinção entre religação de segundos e aparelho fora | Decisão errada da rampa; nenhum sinal do que de fato atrapalha | `wa_ponte_classificar()` (religação rápida × queda real × falha do site, tempo fora, disponibilidade, rajada, padrão periódico); rampa usa queda real, tempo fora e rajada | `tests/unidade/whatsapp_saude.php` (10). No código antigo o caso "religação de segundos" contava como queda |
| Conector religava sem parar e despejava a fila ao voltar | Sem disjuntor; tentativas zeravam no primeiro `open`; lote fixo de 20 | Bloqueio do número pelo WhatsApp | Conector 1.6.0 (disjuntor 6 quedas/10 min, estável só após 2 min, espera 8 s); site manda lotes de 3 nos 5 min após religar (`wa_ponte_lote_envio`) | `whatsapp_saude.php` "lote pequeno logo depois de religar" |
| Aviso de PHP "Undefined index n" no motivo de `site_falhou` e motivo `pareamento_falhou` sem gravidade | Índice lido sem `!empty`; entrada da tabela sem o 4º campo | Log poluído, tela com aviso em modo debug | `!empty()` e gravidade "aviso" | `whatsapp_saude.php` "todo motivo tem gravidade" |
| Não havia monitor externo: se o cron parasse, ninguém sabia | Só havia o vigia interno (ponte e visitas do admin) | Cobranças e fila paradas sem alerta | `api/saude.php` (200/503, só ok/falha, 405 a outros métodos) | `tests/funcional.cjs` "saúde pública" |
| Baixa manual sem categoria: não dava para registrar "pago por Pix", "em negociação" ou "não sei" | O Financeiro só tinha "Marcar pago" | Baixa por suposição; recebido inflado | `financeiro_conciliacao.php`: 6 categorias, baixa só com "Conferi o dinheiro" (Pix/transferência) ou reconferência no MP; registro em `pagamentos_eventos` | `tests/unidade/conciliacao.php` (8) |
| Totais do Financeiro somavam cobrança estornada | Filtro só por `status='pago'` sem excluir estorno | Receita inflada | Totais excluem estornado; quadro "Onde está o dinheiro" com estado único | `conciliacao.php` "estados financeiros: cada cobrança cai em um estado só" |
| Estorno não refletia na indicação | Ninguém olhava a indicação ao estornar | Prêmio mantido por pagamento devolvido | `fin_indicacao_apos_estorno()` marca "estornada" e avisa (não tira dias sozinho) | `conciliacao.php` "indicação: estorno do pagamento que validou…" |
| Aprovação do Cérebro perdia quem pediu e não guardava quem decidiu | `cerebro_responder()` gravava `origem='dono'` e não tinha colunas de decisão | Sem trilha de auditoria | Migração 67 (`risco`, `decidido_em`, `decidido_por`, `resultado`); `gds_risco()` único (desconhecido = alto, igual ao Jarvis); chave fora da lista não é marcada como aprovada | `tests/unidade/aprovacoes.php` (5) |
| Satisfação do cliente do GDS não era medida | Não existia coleta | Cancelamento sem aviso | Migração 68 (`satisfacao_respostas`, RLS), pesquisa **desligada** até o admin ligar, nota ≤ 6 vira risco alto | `tests/unidade/satisfacao.php` (6) + funcional "pesquisa de satisfação" |

SQL de produção: migrações 67 (4 colunas em `cerebro_mudancas`) e 68 (tabela nova com RLS), ambas aditivas. Nenhum dado foi alterado.

## 2026-12-15 — Ciclo 2 da missão mestra: lucro, comissão por recebimento, painel central, concorrência e RTO

| Problema | Causa raiz | Risco | Correção | Teste (reprova antes / passa depois) |
|---|---|---|---|---|
| O funil de dinheiro do Jarvis mostrava despesas R$ 0 e margem inflada, mesmo com despesas lançadas | `jd_funil` montava `jd_sql_despesa_mes("?::date")` com 1 parâmetro para 5 marcadores; o erro era engolido por `jd_q` | Decisão com lucro errado | Data literal já validada (`'AAAA-MM-01'::date`) e regex do mês com `\z` | `tests/unidade/rentabilidade.php` "funil despesa": reprovou no código antigo (funil 0 × resumo 37,5) e passa |
| A comissão do vendedor podia ser liberada ("pago") sem o cliente ter pagado | `admin/vendedores.php` e o Jarvis mudavam o status direto | Pagar comissão de venda que não entrou dinheiro | `fin_venda_mudar()` exige recebimento confirmado; a baixa (manual ou MP) libera sozinha; o estorno volta para "aguardando" | Unidade "cadeia da comissão" e funcional "vendedores" (antes liberava sem pagamento) |
| Não havia lucro nem imposto: só recebido | Sem alíquota registrada | Margem fictícia | `financeiro_rentabilidade.php`: alíquota registrada (auditada no Cérebro), lucro conhecido com "dados insuficientes" | Unidade rentabilidade (9 testes) |
| Não havia painel único da operação | Números espalhados em várias telas | Problema sem ninguém ver | `painel_central.php` no Dashboard do admin; WhatsApp sem sinal mostra "dados insuficientes" (antes mostraria "100% no ar") | Funcional "painel central" |

Testes novos de concorrência (sem defeito encontrado): 3 "Marcar pago" simultâneos geram 1 baixa, 1 próxima cobrança, 1 prêmio de indicação e 1 liberação de comissão; 2 crons simultâneos → 1 roda e 1 pula, trava solta. RTO: `tests/ambiente/ensaio_rto.sh`.
SQL de produção: nenhum (sem migração neste ciclo).

## 2026-12-16 — Sistema de fechamento da prospecção (migração 69)
- **Problema:** zero vendas pagas. Leitura das conversas: robô de atendimento contado como resposta (≈59 leads só com robô), 19 leads com áudio ignorado, nenhum dos 190 em negociação recebeu preço (sem preço por lead a IA não respondia valor), um "fechado" sem pagamento.
- **Causa raiz:** `prosp_receber` tratava toda mensagem recebida como resposta; `com_resposta_roteiro('preco')` devolvia nada sem preço por lead; `prosp_virar_cliente` marcava "fechado" antes do pagamento; o áudio só era baixado para o número do dono.
- **Correção:** `includes/prospeccao_fechamento.php` (tipo de mensagem, situação, mensagens por situação, oferta oficial com pisos, proposta rápida sem IA, teste de 7 dias, anti-robô, reativação, reclassificação reversível, funil verdadeiro, aprendizado por estratégia); "fechado" só em `mp_depois_da_baixa`; transcrição compartilhada em `ia_transcrever_audio()`.
- **Testes:** `tests/unidade/fechamento.php` (20 casos: robô × pessoa com frases reais, situações, pisos, proposta reaproveitada, robô não conta, reclassificação, aceite → teste → suspensão → pagamento → fechado, ativação sem duplicar, anti-robô sem mensagens seguidas, reativação única, aprendizado) e 3 casos novos/atualizados em `tests/funcional.cjs` (política da IA com o preço oficial, proposta rápida pela página, "fechado" recusado sem pagamento). O teste antigo "sem preço do lead a IA não responde valor" foi trocado pela regra nova decidida pelo dono (pergunta 2), não afrouxado.
