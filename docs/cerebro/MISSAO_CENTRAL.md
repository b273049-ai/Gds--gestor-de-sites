# Cérebro + Jarvis: centro de inteligência do GDS — diagnóstico, arquitetura e plano

Status (2026-12-08): **Etapas 1, 2 e 3 concluídas** (fundação na migração 61). Próxima: Etapa 4 (aprendizado). Base: branch `claude/cerebro-topico1`, produção na versão de banco 60.

Tudo abaixo foi conferido no código, no banco de produção (só metadados e contagens) e na Hostinger, em 2026-12-08.

## 1. Estrutura atual (verificada)

| Camada | O que existe |
|---|---|
| Hospedagem | Hostinger compartilhada (Apache + CDN `hcdn`), PHP 8 puro, sem framework nem Composer |
| Banco | Supabase Postgres 17, 103 tabelas com RLS, migrações automáticas na 1ª visita (`includes/migracoes.php`, versão 60) |
| Segundo plano | **Cron real**: `*/5 * * * *` chama `cron.php` com chave (`hash_equals`), `set_time_limit(120)`. 16 rotinas encadeadas, cada uma em `try/catch`. Não existe worker permanente, fila nem processo longo |
| IA | `includes/ia_helper.php`: adaptadores para Gemini, Anthropic e qualquer API compatível com OpenAI (Groq, OpenRouter). Principal em produção: **Gemini** (`gemini-3.5-flash`), com chave. Chave do Groq também salva, **mas a IA reserva está vazia** (o fallback existe no código e está desligado). Sem chave da Anthropic. Teto mensal configurado: 15 |
| Jarvis | ~9,3 mil linhas (`includes/jarvis*.php`, `admin/jarvis*.php`), 64 poderes, roteador "sem IA primeiro", voz no navegador (Web Speech API, `assets/js/jarvis-voz.js`), áudio no WhatsApp, radar diário, roteiros, espião de concorrentes, relatório semanal, lembretes, ponte do notebook (`gdsos-ponte`) |
| Cérebro (publicado hoje) | Migração 59/60: `cerebro_eventos` (9 gatilhos), `ia_uso` com teto, `cerebro_prompts` (A/B decidido pela venda), `cerebro_objecoes`, `cerebro_mudancas` (com desfazer), tela Admin → Cérebro |
| Prospecção | 6.810 leads; piloto automático com freios (aquecimento, horário, opt-out, pausa sozinho); IA classifica a intenção da resposta |
| Comercial | 3 propostas, 8 pagamentos de assinatura, 12 empresas, 0 vendas de vendedor |

## 2. Funcionalidades: completas, parciais e só aparentes

| Item | Situação real |
|---|---|
| Chat por voz do Jarvis | **Funciona** no navegador (reconhecimento e voz do sistema, grátis). Fora do navegador, só áudio pelo WhatsApp |
| "Jarvis controla o GDS pelo Claude" | **Não existe.** "Abre o Claude" só abre `claude.ai` numa aba. O Jarvis controla o GDS pelos próprios 64 poderes em PHP, não pelo Claude |
| Pesquisa fora da plataforma | Parcial: radar com fontes gratuitas (Trends, YouTube, Notícias, HN). Busca web geral com IA está **desligada** (paga) |
| Aprendizado do Jarvis | Parcial: aprende com aprovações e recusas de marketing. `jarvis_memoria` tem **0 registros** em produção |
| Ações com aprovação | **Funciona**, mas está travado: **94 ações aguardando** sua aprovação (66 reativar, 22 leads…) e 8 executadas. O gargalo hoje é a fila de aprovação, não a falta de inteligência |
| Fallback de IA | Código pronto, **desligado** em produção (`ia_provider_reserva` vazio) |
| Memória de eventos do cérebro | Publicada hoje, ainda com 0 eventos (começa agora) |
| Trabalho 24 h | **Parcial e real**: o cron de 5 em 5 min roda mesmo com tudo fechado. Mas cada execução tem no máximo 120 s, então "trabalho contínuo" = blocos curtos a cada 5 min, não um processo pensando sem parar |

## 3. Limites técnicos que mudam o pedido (sem eles o sistema prometeria o que não faz)

1. **Claude Pro não é API.** A assinatura serve para o claude.ai e para o **Claude Code**. O PHP do site não pode usá-la:
   chamar o Claude pelo servidor exige uma chave de API paga, à parte. Contornar isso violaria os termos.
   O jeito oficial de usar o Pro no projeto é o **Claude Code** (este notebook, ou tarefas agendadas na nuvem pelo
   `/schedule`), sujeito aos limites de uso do plano.
2. **"Engenheiro autônomo" não roda dentro do site.** Um PHP em hospedagem compartilhada não pode editar e testar o
   próprio código com segurança. O desenho seguro: o Cérebro **registra** bugs e melhorias numa fila; uma sessão do
   Claude Code (agendada) pega a fila, trabalha numa branch, roda as duas suítes e devolve o resultado ao Cérebro.
3. **300 investigações por dia** cabem na infraestrutura atual: 288 execuções do cron por dia. A maioria das
   perguntas internas e comerciais se responde com **SQL sobre dados reais**, sem IA. As de "aprendizado geral"
   (tecnologia, mercado) precisam de busca na web, que hoje é paga ou limitada. Com orçamento de IA zero, a meta
   realista é: as perguntas internas e comerciais respondidas por dados, e as gerais limitadas às fontes gratuitas.
   **Nenhuma pergunta é inventada para bater a meta.**
4. **Contato comercial autônomo:** o piloto já envia a cadência com freios. Deixar a IA **negociar sozinha** com o
   lead (sem você aprovar cada resposta) é a parte de maior risco: banimento do número e mensagem errada em seu nome.
   Desconto 0% e preços só os cadastrados (R$ 1.000, promoção de R$ 500 até 31/12/2026, mensalidade R$ 99,90).

## 4. Arquitetura proposta (sobre o que existe, sem um segundo Jarvis)

```
                 ┌──────────────── CÉREBRO (decide, aprende) ────────────────┐
 eventos (59) ──►│ investigações → evidências → conhecimento (validado)      │
 ia_uso (59)  ──►│ objetivos/metas reais · prioridade (segurança > dados > $)│
                 └───────┬───────────────────────────────▲───────────────────┘
                         │ tarefa (id, tipo, estado)      │ resultado + evidência
                 ┌───────▼───────────────────────────────┴───────────────────┐
                 │        FILA ÚNICA: cerebro_tarefas (nova)                 │
                 │  estados: nova → em_andamento → aguardando_aprovacao →    │
                 │  concluida | falhou | cancelada ; tentativas, trava, prazo│
                 └───────┬──────────────────────┬────────────────────────────┘
                         │                      │
            ┌────────────▼─────────┐  ┌─────────▼──────────────────────────┐
            │ JARVIS (executa)     │  │ ENGENHEIRO (Claude Code agendado)  │
            │ 64 poderes existentes│  │ lê a fila por API com chave,       │
            │ voz, WhatsApp, painel│  │ branch + testes + relatório        │
            └──────────────────────┘  └────────────────────────────────────┘
            Aprovação humana: reaproveita jarvis_acoes (já tem tela, histórico e desfazer)
```

- **Memória compartilhada:** `cerebro_conhecimento` (categoria, afirmação, tipo fato|hipótese|conclusão, fontes,
  confiança, versão, status ativo|revisar|expirado, `valido_ate`), com histórico de versões. `jarvis_memoria`
  passa a ler e escrever nela (o Jarvis não ganha uma segunda memória).
- **Investigações:** `cerebro_perguntas` (área geral|comercial|interna, texto, chave única normalizada contra
  duplicata, prioridade, estado, resposta, evidência, confiança, tentativas com limite para não entrar em ciclo).
- **Provedores de IA:** o `ia_helper` já tem adaptadores; falta um **roteador por tarefa** (barato/rápido ×
  qualidade), registro de latência e erro por provedor em `ia_uso`, e ligar a reserva (Groq).
- **Segurança:** todas as tabelas com RLS; tudo só `exigir_login('admin')`; conteúdo externo (páginas, respostas de
  lead) entra como dado e nunca muda regra; o Cérebro não tem poder de mudar as próprias permissões (a tabela de
  limites só é alterada pela tela, por você); botão de **pausa de emergência** checado pelo cron antes de cada rotina.

## 5. Plano por etapas (cada uma com testes do zero, documentação e publicação pela regra 11)

| # | Etapa | Entrega | IA? |
|---|---|---|---|
| 3 | Fundação | `cerebro_tarefas`, `cerebro_conhecimento` (versionado), `cerebro_limites` + pausa de emergência; Jarvis lê e grava na memória única; reserva de IA ligada; latência e erro por provedor | Não |
| 4 | Aprendizado | `cerebro_perguntas` + gerador por regras sobre dados reais (funil, objeções, saúde das empresas, erros de log, lentidão) + validação com evidência; até 300/dia só se houver perguntas reais | Pouca |
| 5 | Comercial | Pontuação pela venda, ciclo do cliente (17 etapas mapeadas sobre tabelas existentes), risco de cancelamento, pós-venda, limpeza da fila de 94 aprovações (agrupar/expirar o que perdeu validade) | Pouca |
| 6 | Engenharia | Fila de engenharia + API com chave para o Claude Code agendado; relatório de testes volta ao Cérebro | Claude Code (Pro) |
| 7 | Painel | Admin → Cérebro com as abas A–I e relatório diário, só com dados reais | Não |
| 8 | Operação | Trava por rotina (sem execução duplicada), retentativas, alerta no WhatsApp quando o cron para | Não |
| 9–10 | Segurança e validação | Casos novos em `seguranca.cjs` e `funcional.cjs`, cenários de falha (IA fora, tarefa interrompida, duplicata, acesso indevido) | — |

## 6. Decisões do dono (2026-12-08)
1. **Engenharia autônoma:** o Claude Code agendado corrige numa branch e roda os testes, mas **só publica com OK do
   dono**. Para o agente autônomo, isso é uma exceção à regra 11.
2. **Negociação:** a IA responde sozinha "quem é", "quanto custa", "o que inclui" e manda o link da prévia.
   Proposta, fechamento e o que fugir do roteiro voltam para o dono. Desconto 0%. **O preço é dinâmico, definido pelo
   dono para cada cliente:** a IA só informa o valor que o dono definiu para aquele lead. Sem valor definido, a
   pergunta volta para o dono. Hoje não existe esse campo por lead; ele será criado na Etapa 5.
3. **Orçamento de IA: zero.** Gemini grátis como principal e Groq (chave já salva) como reserva.
4. **Fila de 94 ações:** expirar (sem apagar) as que têm mais de 14 dias ou já perderam o sentido, e agrupar o resto em lotes.

## 7. Etapa 3 — fundação (concluída em 2026-12-08)
- **Arquivos novos:** `gds/sql/adicional_61_cerebro_fundacao.sql`, `gds/includes/cerebro_nucleo.php`,
  `gds/includes/cerebro_central_ui.php`.
- **Arquivos alterados:** `includes/migracoes.php` (61), `includes/cerebro.php` (latência da IA), `includes/ia_helper.php`
  (tempo de cada chamada), `includes/jarvis.php` (memória compartilhada, comandos "o que o cérebro está fazendo?",
  "pausa o cérebro" e "parada de emergência"), `includes/jarvis_qualquer.php`, `includes/jarvis_poderes.php`,
  `admin/jarvis.php` (esquecer expira na memória compartilhada; status "Expirou"), `admin/cerebro.php` (abas Tarefas,
  Memória e Controles), `cron.php` (fila a cada 5 min; pausa respeitada), `LEIA-ME.md`, testes.
- **Fila de aprovações:** nenhuma das 94 ações tinha mais de 14 dias (o Jarvis começou em 02/12), então a regra de
  expiração vale daqui para frente. O volume vem de 66 sugestões de reativação, uma por cliente diferente. A aprovação
  em lote entra na Etapa 5.
- **Testes (do zero, no notebook):** `seguranca.cjs` 40/40, `funcional.cjs` 49/49. Os testes novos cobrem: duplicata,
  prioridade, execução dupla entre dois processos, retentativa, tarefa interrompida, tipo desconhecido, memória
  (duplicata, versões, restaurar, validade, vazamento de cliente), pausa, parada de emergência (painel e voz), IA reserva
  com a principal fora do ar, latência, telas, CSRF e papéis, e conteúdo externo escapado. Atualização 60 → 61 testada.
- **Pendências:** aprovação em lote (Etapa 5), campo de preço por lead definido pelo dono (Etapa 5), API e
  agendamento do engenheiro (Etapa 6), relatório diário e linha do tempo completa (Etapa 7).

## 8. Etapa 4 — aprendizado (concluída em 2026-12-08)
- Migração 62 (`cerebro_perguntas`, com RLS) e o módulo `includes/cerebro_aprendizado.php`, com 18 investigadores de uma lista fechada, todos feitos em SQL e sem IA.
- O gerador olha os dados reais antes de criar uma pergunta. Ele usa chave por assunto e período, então nada se repete, e respeita o teto de 300 por dia. Com pouca amostra, a pergunta fica "sem dados".
- A resposta guarda a evidência e vira conhecimento versionado (`inv:<assunto>`), separado em fato, hipótese ou conclusão. O conhecimento de um cliente tem `empresa_id` e fica fora do contexto da IA.
- Cada problema encontrado vira tarefa, sem repetir enquanto ela estiver aberta.
- O cron gera as perguntas de hora em hora e responde até 25 por execução, em até 10 s. Ele também grava `cron_ultimo`, usado para detectar se o cron parou.
- Os testes do ambiente agora apontam o Pollinations para um endereço morto, porque antes chamavam o serviço real e o teste da rotina da manhã estourava o tempo.
- Testes do zero: segurança 40/40 e funcional 50/50, incluindo o teste novo de aprendizado e as ações novas no teste de autorização.

## 9. Etapa 5 — comercial (concluída em 2026-12-08)
- **Decisões do dono:** preço = só o valor definido para o lead (a oferta geral não vale como padrão); modo automático só no roteiro; fechamento automático removido.
- **Migração 63:** `prospects.preco_criacao`, `preco_mensal`, `preco_obs` e `preco_definido_em`.
- **`includes/comercial_politica.php`:**
  - roteiro fechado (quem, preco, inclui, link, interessado) com modelos fixos;
  - identificação como assistente virtual na primeira resposta;
  - lead sem preço vira tarefa `definir_preco` para o dono.
- **`prosp_analisar_resposta`:** só responde o roteiro. O prompt da IA deixou de citar a oferta geral e proíbe desconto e valor diferente. Nova intenção `inclui`.
- **Aprovação em lote no Jarvis:** `jarvis_acoes_lote`, com limite diário respeitado; "fechar" fica fora do lote.
- **Ciclo de vida do cliente:**
  - risco de cancelamento por cliente: investigação `cliente_risco`, que vira tarefa;
  - cobranças vencidas: investigação `cobrancas`, que vira tarefa;
  - sites em rascunho: investigação `rascunho`.
  - Ainda faltam o pós-venda automatizado e a régua de onboarding: entram na Etapa 7 (relatório e linha do tempo).

## 10. Etapa 6 — engenheiro (concluída em 2026-12-08)
- **`api/engenheiro.php`:**
  - chave por hash com `hash_equals`, só POST;
  - 423 com pausa ou emergência;
  - lista fechada de ações;
  - só tarefas de destino `engenheiro`;
  - `publicado` exige o registro do OK do dono.
- **Controles:** gerar a chave (mostrada uma vez) e revogar.
- **Manual:** `docs/cerebro/ENGENHEIRO.md`, com as instruções do agendamento.
- **O agendamento em si (rotina na nuvem do Claude Code) ainda não foi criado:** depende do dono gerar a chave e escolher onde ela fica.

## 11. Etapa 7 — painel (concluída em 2026-12-08)
Admin → Cérebro tem as abas da missão, tudo por consulta ao banco (`includes/cerebro_painel.php`, tela em
`includes/cerebro_painel_ui.php`):
- **A Aprendizado / Investigações** (já existiam), **F Memória**, **G/I Tarefas e Controles** (já existiam).
- **B Comercial**: leads encontrados e qualificados, conversas, respostas, propostas, vendas, perdidas, conversão,
  motivos de recusa e receita recorrente; período de 7, 30 ou 90 dias.
- **C Jarvis**: estado, comandos, tarefas executadas e com falha, mensagens aprovadas, integrações (ligada ou não),
  última execução do cron e histórico.
- **D Engenharia**: fila do engenheiro, corrigidos, melhorias, tabelas sem RLS, testes e branches relatados.
- **E Objetivos**: vendas no mês contra a meta (a mesma do Jarvis), receita recorrente contra a meta nova
  `cerebro_meta_mrr`, clientes em risco, evolução de 6 meses e tarefas pendentes por área.
- **H Linha do tempo**: o que foi investigado, aprendido, executado e alterado no dia, com resultado e motivo, e o
  relatório diário (aprendizados validados, atividades, problemas, próximas ações) para qualquer data.
- Limite honesto: a data de cancelamento de cliente não é registrada; a tela mostra o total, não "cancelados no mês".

## 12. Etapa 8 — operação contínua (concluída em 2026-12-08)
- **Trava do cron** (`cron.php`): linha `cron_trava` com validade de 150 s em `configuracoes` (funciona com o pooler
  do Supabase). Execução que começa com outra em andamento sai com `pulou`; trava de execução que morreu vence sozinha.
- **Registro de interrupção:** se a execução morrer no meio (tempo esgotado, erro fatal), `cron_interrompido` guarda
  depois de qual rotina parou; aparece na aba Jarvis e na investigação do cron.
- **Vigia** (`includes/cron_vigia.php`): o cron não consegue avisar a própria parada. Quem confere é o Conector do
  WhatsApp (consulta o site a cada poucos segundos) e as telas Painel, Jarvis e Cérebro do admin. Com 20 min sem cron:
  aviso no WhatsApp do dono (no máximo 1 por hora, trava atômica), tarefa `cron_parado` e registro no histórico.
  Quando o cron volta, ele mesmo avisa e fecha a tarefa.
- **Limite honesto:** sem o Conector ligado e sem visita ao painel, ninguém percebe a parada. Não existe vigia
  independente 24 h; para isso seria preciso um monitor externo (ex.: serviço de "uptime" chamando uma URL).
