# Cérebro do GDS — Diagnóstico e plano do Tópico 1

Status (2026-12-08): **aprovado ("comece tudo") e implementado na branch `claude/cerebro-topico1`; aguardando o OK
final para publicar.** Implementado numa migração só (59) em vez de quatro. Diferenças em relação à proposta:
as perguntas do cérebro ficam em `cerebro_mudancas` (status `pendente`), e não em `jarvis_acoes`, porque
`jarvis_acoes` é feito para enviar mensagem a terceiros; e a "promoção automática" se aplica ao teste A/B da 1ª
mensagem, decidido pela venda. Gerar versões novas de prompt com IA fica para depois, com aprovação.
Base: branch `claude/platform-analysis-improvements-4icwxs` (commit cb82c3c). Branch de trabalho: `claude/cerebro-topico1`.

## 0. Ponto de partida (verificado em 2026-12-08)
- Testes do zero no notebook: `seguranca.cjs` 38/38 aprovados; `funcional.cjs` 41/41 aprovados.
  - Na 1ª rodada, 1 teste reprovou de forma intermitente ("áudio sem IA deveria ser avisado"). A causa é de tempo:
    o teste espera 1,5 s fixos pelo processamento que roda depois da resposta. A função está correta (chamada direta
    grava o aviso em 0,07 s) e na rodada seguinte, do zero, passou. Proposta: trocar a espera fixa por uma checagem
    repetida com prazo, sem afrouxar o que é verificado.
- Pasta antiga `plataforma/`: tudo está no repositório, em versão igual ou mais nova, **exceto um bloco do
  `.htaccess`** (compressão `mod_deflate` + `mod_expires`/cache de 30 dias para CSS/JS/imagens e 1 ano para fontes),
  do commit local 94f3b89, que nunca foi para o GitHub. Hoje a produção devolve `cache-control: max-age=604800`
  (7 dias) no `style.css`. Decisão pendente: trazer o bloco para o Git (recomendado, depois de conferir o `.htaccess`
  ao vivo pela regra 11).

## 1. Diagnóstico: as ilhas de inteligência que existem hoje

| Ilha | Onde | O que aprende / guarda | Limite atual |
|---|---|---|---|
| Aprendizado da prospecção | `includes/prospeccao.php` (`prosp_aprendizado`, `prosp_resultado_ab`) | Taxa de **resposta** por segmento, hora e dia; A/B da 1ª mensagem | Otimiza "respondeu", não "fechou" nem receita |
| Pontuação do lead | `prosp_avaliar` | Regras fixas (sem site, celular, avaliações, nicho) | Não aprende com quem comprou |
| Piloto automático | `includes/prospeccao_piloto.php` | IA lê a resposta e classifica a intenção (`PROSP_INTENCOES`) | Classificação não vira base de objeções |
| Jarvis — aprendizado | `includes/jarvis_resultados.php` (`jarvis_aprendizado`, `_bonus`) | Nichos e formatos aprovados/recusados pelo dono (marketing) | Só marketing; não conversa com a prospecção |
| Jarvis — memória | tabela `jarvis_memoria` | Fatos, preferências e regras ditas pelo dono | Texto livre, usado só pelo Jarvis |
| Jarvis — histórico/ações | `jarvis_historico`, `jarvis_acoes` | Tudo o que o Jarvis fez; ações com aprovação | É um log, não alimenta aprendizado |
| Central de Inteligência | `includes/inteligencia.php` | Saúde das empresas, ações por dinheiro, previsão, briefing | Calculada na hora, sem histórico nem resultado |
| Eventos do site | tabela `site_eventos` | Visitas e cliques (WhatsApp, agendar, pedido) por empresa, anônimo | Só sites; não liga com receita |
| Prompts de IA | ~32 chamadas `chamar_ia`/`chamar_ia_json` em 19 arquivos | Texto do prompt escrito dentro do código | Sem versão, sem resultado, sem troca sem deploy |
| Biblioteca comercial | tabela `comercial_prompts` | Prompts salvos pelo dono para copiar (contador de usos) | Biblioteca manual; não mede resultado |
| Custo de IA | `jarvis_uso_ia` (chamadas/dia do Jarvis), `ia_limite_diario_empresa` (Estúdio) | Contagem parcial | Sem custo por recurso, sem tokens, sem teto global |

Arquivos com mais prompts: `ia_site_engine.php` (5), `comercial.php` (4), `prospeccao_piloto.php`,
`prospeccao_ligacoes.php`, `marketing_ia.php`, `admin/prospeccao.php`, `admin/marketing.php` (2 cada).

**Conclusão:** já existe matéria-prima suficiente. O cérebro **não recria** nada disso: liga as ilhas por uma memória
única de eventos, mede tudo pela venda e reaproveita o sistema de aprovação do Jarvis (`jarvis_acoes`) e o relatório
semanal que já existe.

## 2. Princípios (limites não negociáveis)
1. Sugere e aprende; **dinheiro, preço, mensagem em massa e dado de cliente só com OK do dono** (via `jarvis_acoes`).
2. Toda mudança automática vai para `cerebro_mudancas` com o antes e o depois, e tem **desfazer**.
3. Custo de IA medido por recurso, com **teto mensal**. Ao bater o teto, o recurso cai para o modo sem IA.
4. Entre empresas, só **números agregados e anônimos**, com mínimo de 5 empresas por grupo (senão não mostra).
5. LGPD: eventos guardam IDs e tipos, não nome nem telefone. Retenção proposta de 18 meses, com limpeza pelo cron.
6. Toda tabela nova com RLS na mesma migração; migrações só aditivas; código tolera tabela ainda não criada.

## 3. Etapas (cada uma: testes do zero → resumo → aprovação para publicar)

| # | Etapa | Entrega | Migração |
|---|---|---|---|
| E1 | Memória de eventos | Tabela `cerebro_eventos` + `cerebro_registrar()` ligada a: envio, resposta, prévia aberta, proposta enviada/aceita, venda, cancelamento, agendamento, pedido, edição de site, comando do Jarvis | 59 |
| E2 | Custo de IA | `ia_uso` (dia, recurso, provedor, chamadas, tokens, custo estimado) + parâmetro `recurso` em `chamar_ia` + teto mensal por recurso | 60 |
| E3 | Prompts versionados | `cerebro_prompts` + `cerebro_prompt_usos`; migrar primeiro os da prospecção, depois comercial e sites; promoção automática com limites | 61 |
| E4 | Aprender pela venda | `prosp_aprendizado`/A-B/pontuação passam a ordenar por fechamento e receita (resposta fica como sinal secundário) | — |
| E5 | Ficha viva | `cerebro_ficha(tipo, id)` monta o contexto do lead/cliente a partir de eventos, conversa e dados já existentes, para a IA | — |
| E6 | Objeções | `cerebro_objecoes` (segmento, objeção, resposta, usos, conversões) alimentada pelo piloto e pelas respostas marcadas | 62 |
| E7 | Aprendizado por ramo | Agregados por segmento (com mínimo de 5 empresas) usados no site por IA, na prospecção e no Jarvis | — |
| E8 | O cérebro pergunta | Lacunas e melhorias viram sugestões em `jarvis_acoes` ("percebi X; posso fazer Y?") + `cerebro_mudancas` com desfazer | 63 |
| E9 | Painel e relatório | `admin/cerebro.php` (o que aprendeu, o que mudou sozinho, desfazer, custo de IA) + bloco "o que aprendi" no relatório semanal do Jarvis | — |

### Tabelas propostas (resumo)
- `cerebro_eventos(id BIGSERIAL, criado_em, tipo VARCHAR(30), ator VARCHAR(12) [dono|vendedor|empresa|visitante|sistema],
  empresa_id INT NULL, prospect_id INT NULL, vendedor_id INT NULL, segmento_slug, valor NUMERIC(10,2) NULL,
  ref_tipo/ref_id (ex.: prompt usado), meta JSONB pequeno com chaves de lista fixa)`; índices por (tipo, criado_em),
  (prospect_id), (empresa_id, criado_em). RLS ligado.
- `ia_uso(dia, recurso, provedor, chamadas, tokens_entrada, tokens_saida, custo_estimado)`, com chave única
  (dia, recurso, provedor). RLS ligado.
- `cerebro_prompts(id, chave, versao, texto, status [ativo|teste|arquivado], origem [codigo|dono|cerebro], criado_em)`
  e `cerebro_prompt_usos(prompt_id, evento_id, resultado)`. O texto do código continua como reserva (se a tabela
  falhar, nada quebra). RLS ligado.
- `cerebro_objecoes(id, segmento_slug, chave, exemplo_anon, resposta, usos, conversoes)`. RLS ligado.
- `cerebro_mudancas(id, criado_em, origem, o_que, antes JSONB, depois JSONB, status [aplicada|desfeita], desfeita_em)`. RLS ligado.

### Promoção automática de prompt (E3) — regras de segurança
- Só para textos **sem dinheiro**: 1ª mensagem da prospecção, respostas prontas e prompts de geração de site.
  Nunca para preço, condição comercial ou envio em massa.
- Duas versões em teste ao mesmo tempo, no máximo. Mínimo de 30 usos por versão e 14 dias antes de decidir.
- Promove se a nova tiver taxa de fechamento maior com diferença relevante. Se piorar, volta sozinha.
- Toda promoção vai para `cerebro_mudancas` (com desfazer) e aparece no relatório semanal.

### Telas
- `admin/cerebro.php`: abas **Aprendi** (o que funciona por ramo, horário, mensagem e objeção), **Mudei sozinho**
  (lista com desfazer), **Perguntas** (sugestões pendentes, que são as `jarvis_acoes` do cérebro) e **Custo de IA**
  (por recurso, mês atual × teto).
- Aba Funil da Prospecção: passa a mostrar fechamento e receita ao lado de resposta.

## 4. Riscos e como cada um é tratado

| Risco | Tratamento |
|---|---|
| Vazar dado entre empresas | Agregados só com 5 ou mais empresas; painel da empresa nunca lê `cerebro_*` de outra; caso novo em `seguranca.cjs` |
| Tabela aberta na API do Supabase | RLS na mesma migração + `get_advisors security` depois de publicar |
| Hospedagem lenta por gravar evento | Um INSERT simples por evento; agregações no cron; falha ao gravar evento nunca derruba a página (try/catch) |
| Promoção automática piorar vendas | Mínimo de amostra, só textos sem dinheiro, reversão automática e desfazer manual |
| Custo de IA disparar | `ia_uso` com teto por recurso; o cérebro roda quase tudo **sem IA** (SQL e regras) |
| Duplicar o que o Jarvis já tem | Reusar `jarvis_acoes` (aprovação), relatório semanal e `jarvis_memoria`; nada de sistema paralelo |
| LGPD | IDs em vez de nome e telefone; objeções guardadas sem dado pessoal; retenção de 18 meses |
| Migração em produção na 1ª visita | Aditiva e idempotente; código tolera a tabela ausente; testado do zero antes |

## 5. Custo de IA estimado
- E1, E4, E5, E7, E8 e E9 **não usam IA** (SQL e regras). O "o que aprendi" pode ser escrito por regras.
- Usos novos de IA, todos opcionais e com teto:
  - redação do relatório semanal: cerca de 4 chamadas por mês;
  - agrupar objeções novas: 1 chamada por dia, em lote (cerca de 30 por mês);
  - propor variação de prompt para teste: sob demanda, com aprovação (cerca de 4 por mês).
- Total: cerca de **40 chamadas por mês**, de alguns milhares de tokens cada. Com o Gemini no plano grátis o custo é
  zero dentro da cota. Com provedor pago, o custo real vai aparecer em `ia_uso` já na E2. Não informo valor em reais
  sem medir, porque depende do provedor e do modelo configurados em produção.
- Ganho esperado: o teto também passa a valer para as ~32 chamadas que já existem, que hoje não têm controle global.

## 6. Perguntas para o dono
1. Trago para o Git o bloco de compressão e cache do `.htaccess` que só existe na pasta antiga?
2. A promoção automática pode mexer só nos textos listados acima (sem dinheiro)? Ou você quer aprovar cada promoção?
3. Qual o teto mensal de custo de IA (em R$) e qual provedor está ligado em produção?
4. Retenção dos eventos: 18 meses está bom?
5. Depois que cada etapa passar nos testes, posso publicar na Hostinger (regra 11) ou você quer aprovar cada publicação?
6. Posso corrigir o teste instável (espera fixa → checagem com prazo, sem afrouxar)?
