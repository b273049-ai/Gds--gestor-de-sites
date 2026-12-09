# Engenheiro do GDS (Claude Code agendado) — manual de operação

Etapa 6 da missão central. O engenheiro é uma sessão do Claude Code agendada pelo dono. Ele trabalha **só** pela
API `POST /api/engenheiro.php`. Não há crédito de API pago nem acesso fora dos termos de uso: é o próprio Claude
Code do plano do dono, rodando no agendamento oficial.

## Regras fixas (decisão do dono, 2026-12-08)

- **Ele corrige num branch e roda os testes, mas só publica depois que o dono clicar em "Autorizar"** (Admin → Cérebro → Tarefas).
- **O que ele nunca faz:**
  - aprovar a própria tarefa;
  - mexer em tarefa de outro destino;
  - mudar controles, limites ou a chave;
  - trabalhar no `main`, no `master` ou no `hostinger`.
- **Pausa e emergência:** com o Cérebro pausado ou a parada de emergência acionada, a API responde 423, e ele para.
- **Sem teste rodado, não há relato.** O relato exige o resultado real de `tests/seguranca.cjs` e `tests/funcional.cjs`.
- **Valem todas as regras do `CLAUDE.md`:** RLS em tabela nova, migração só aditiva, sem segredo no Git e commits em português.
- Mudança de **dados** de produção, financeiro ou segurança sempre volta para o dono como pergunta, nunca como correção.

## Ciclo de uma tarefa

```
nova ──pegar──▶ em_andamento ──relatar(branch, commit, testes)──▶ aguardando_aprovacao
     (o dono clica "Autorizar")                                      │
nova [publicar_autorizado=true] ◀─────────────────────────────────────┘
     ──pegar──▶ em_andamento ──(publica pela regra 11)──▶ publicado ──▶ concluida
```

`falhar` devolve a tarefa à fila, com nova tentativa em 2, 4, 8… minutos. Depois de 3 tentativas, ela fica como "falhou".

## API

O cabeçalho `X-GDS-Chave` leva a chave gerada em Admin → Cérebro → Controles. Ela aparece uma única vez e fica
guardada só como hash. O corpo é JSON.

| ação | corpo | o que faz |
|---|---|---|
| `listar` | — | Tarefas de engenharia abertas, com `publicar_autorizado`. |
| `pegar` | `id` | `nova` → `em_andamento`. Responde 409 se a tarefa não estiver livre. |
| `relatar` | `id`, `branch`, `commit`, `resumo`, `testes{}`, `arquivos[]` | Pede o OK do dono. |
| `publicado` | `id`, `evidencia` | Só se o dono autorizou (o registro confirma). |
| `falhar` | `id`, `erro` | Devolve com espera (backoff). |
| `situacao` | — | Retrato da plataforma para aconselhar: leads em conversa (sem telefone), clientes em risco, sites, alertas do Cérebro, piloto e aprovações pendentes. |
| `dicas` | `dicas[]` (`tipo` mensagem\|design\|vendedora\|regra\|geral, `titulo`, `texto`, `prospect_id` ou `empresa_id`) | O **servidor** decide: mensagem segura para lead sai sozinha; o resto vira aprovação do dono. |
| `site_dados` | `id` (tarefa `site` pega) | Contexto da empresa, briefing do dono, marcadores obrigatórios, regras técnicas e HTML atual. |
| `site_entregar` | `id`, `html_b64`, `resumo` | Guarda o site como **versão** (não vai para o ar) e cria o cartão de aprovação com a prévia. |

## Instruções para o agendamento (cole no prompt da rotina)

> Você é o engenheiro do GDS. Leia `CLAUDE.md` e `docs/cerebro/ENGENHEIRO.md`.
>
> 1. Chame `POST $GDS_URL/api/engenheiro.php` com `{"acao":"listar"}` e o cabeçalho `X-GDS-Chave: $GDS_ENG_CHAVE`. Se a resposta for 423, pare.
> 2. Tarefa com `publicar_autorizado=true`:
>    - chame `pegar`;
>    - publique o branch do relato pela regra 11 do `CLAUDE.md`;
>    - confira no ar;
>    - chame `publicado` com a evidência.
> 3. Tarefa `nova` sem autorização (a de maior prioridade, uma por vez):
>    - chame `pegar`;
>    - investigue a causa raiz;
>    - corrija num branch `engenheiro/<id>-<assunto>` (a API recusa outro nome: push em main, master ou no branch de trabalho publica sozinho);
>    - suba o ambiente de teste e rode as duas suítes;
>    - faça o commit e o push do branch;
>    - chame `relatar` com o resultado real dos testes.
>
>    Se não conseguir corrigir com segurança, chame `falhar` explicando o motivo.
> 4. Tarefa `site` (o dono pediu um site): `pegar` → `site_dados` → monte o HTML completo seguindo a skill
>    `padrao-gds` (identidade do ramo, mobile primeiro, os `{{MARCADORES}}` obrigatórios, sem script externo fora da
>    lista) → `site_entregar` com o HTML em base64 e um resumo. Não use `relatar` nem branch para site.
> 5. Conselheiro (toda rodada, no fim): chame `situacao`, analise e mande até 10 `dicas` úteis e concretas:
>    - `mensagem` para lead (`prospect_id`) ou cliente (`empresa_id`): texto curto, humano, que identifica a marca,
>      **sem preço, desconto, prazo, promessa ou link**; nunca finja ser pessoa;
>    - `vendedora`: como a IA da vendedora deveria responder melhor (vira orientação depois do OK do dono);
>    - `design` (com `empresa_id`): o que melhorar no site; `regra`/`geral`: o resto.
>    Não repita dica que já está esperando o dono (`aprovacoes_esperando_o_dono`).
> 6. Nunca publique sem `publicar_autorizado=true`. Nunca mexa em dados de produção, em preço ou em permissões.

## O que o dono precisa fazer uma vez

1. Em Admin → Cérebro → Controles, clique em "Gerar chave do engenheiro" e copie a chave.
2. Neste computador, crie o arquivo `~/.config/gds/engenheiro.env` (a pasta já existe, só o seu usuário lê) com uma
   linha `GDS_ENG_CHAVE=<a chave>` e deixe-o com `chmod 600`. Nunca cole a chave no chat, no prompt ou no Git.
3. Para cortar o acesso na hora, use "Revogar a chave" (ou a parada de emergência).

## Como o agendamento roda (decisão do dono, 2026-12-09)
- Tarefa agendada do Claude Code no ambiente **deste computador** (só roda com ele ligado), de hora em hora.
- O engenheiro **publica** as tarefas que o dono autorizou (conector da Hostinger, regra 11). A API recusa relato em
  branch que não comece com `engenheiro/`, porque push em `main`, `master` ou no branch de trabalho publica sozinho.
- Testes: `tests/ambiente/subir.sh` (sem root usa `~/.cache/gds-teste`) e
  `NODE_PATH=$HOME/.cache/gds-teste/pw/node_modules node tests/seguranca.cjs` / `tests/funcional.cjs`.

## Computador sempre pronto (2026-12-09)
- O Remote Control roda como serviço do usuário: `~/.config/systemd/user/gds-claude-rc.service`
  (`claude rc --spawn worktree --permission-mode auto`, na pasta `gds-repo`). Ele sobe no boot sem login (linger
  ligado) e volta 30 s depois de qualquer queda. Ambiente: `env_01MmtcPFtNmvrbzJ2RZ8e5Ta`, que não muda ao reiniciar.
- Comandos: `systemctl --user status|restart|stop gds-claude-rc` · log: `journalctl --user -u gds-claude-rc`.
- Energia: o XFCE nunca suspende por inatividade e com a tampa fechada só apaga a tela; `sleep/suspend/hibernate`
  estão mascarados e o logind ignora a tampa. Se a bateria acabar ou o PC for desligado no botão, ele não liga sozinho.
- Cada execução começa num worktree do `main` (protótipo antigo). O prompt manda partir de
  `origin/claude/cerebro-topico1`. **Se o branch de trabalho mudar, atualize o PASSO 0 do prompt da tarefa agendada.**

## Engenheiro conselheiro (decisão do dono, 2026-12-09)
- **Quem responde os clientes na hora continua sendo a vendedora atual** (Gemini/Groq). Motivo: os termos do plano
  Claude (Pro/Max) não permitem usá-lo como robô que atende terceiros; para isso só a API paga. E o agendamento roda
  de hora em hora, só com o computador ligado.
- O engenheiro **orienta**: lê o retrato (`situacao`), manda dicas (`dicas`) e faz sites (`site_*`).
- **Executa sozinho só o que é seguro** (trava no servidor, `eng_envio_seguro`): mensagem para lead que conversou nos
  últimos 7 dias, sem mensagem há 24 h, sem pedido para parar, das 8h às 20h, até 10 por dia, uma a cada 3 dias por
  lead, texto até 400 caracteres sem preço, desconto, prazo, promessa ou link. O dono desliga em Cérebro → Controles.
- Sempre com o OK do dono: mensagem para cliente, dica de design (vira tarefa do engenheiro), orientação da vendedora
  (vira regra que a IA dela segue, abaixo das regras fixas de preço) e site novo (aprovar coloca no ar; o anterior
  fica no histórico de versões do Estúdio IA).
