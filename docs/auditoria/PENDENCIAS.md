# Pendências da auditoria

| Prioridade | Item | Por que não foi feito | O que é preciso |
|---|---|---|---|
| ~~Alta~~ ✅ | ~~Publicar as correções~~: publicadas em 2026-12-02 e conferidas no ar (o CDN mantém o CSP do PHP) | — | — |
| **Alta** | Separar as origens do painel e dos sites (ex.: `painel.sitegestor.com`) | Mudança de arquitetura e DNS (fora do escopo de correção controlada) | Decisão do dono. Hoje o isolamento depende de cabeçalhos CSP e COOP |
| **Alta** | Antes de ligar `ia_estudio_empresas=1` (empresas editando o próprio HTML) | Depende da publicação acima | Confirmar os cabeçalhos em produção e rodar `tests/seguranca.cjs` |
| Média | Trazer para o Git o PHP da função "Respostas do direct" (`admin/atendimento_ia.php`, `includes/atendimento_respostas.php`, `includes/redes_sociais.php` do servidor) e revisar a segurança | Código existe só no servidor | Ler pelo conector da Hostinger (os PHP podem ser lidos), comparar e fazer o commit |
| Média | Conferir o histórico de chamadas da API REST do Supabase anterior a 24 h (exploração do V-01) | A ferramenta de logs só alcança 24 h | Painel do Supabase → Logs → API (filtrar pela chave `anon`) |
| Média | Desligar o schema `public` na API REST do Supabase (o GDS não usa a API) | Mudança de configuração do projeto | Supabase → Settings → API → Exposed schemas (autorização do dono) |
| Média | Revisar e apagar as 29 tabelas antigas de produção (`configuracoes_admin`, `integracoes`, `equipe_admin`, `gds_*`…) | DROP ou DELETE em produção exige autorização; o conteúdo não foi lido | Autorização. Agora estão fechadas por RLS |
| Média | Configurar `plataforma_url=https://sitegestor.com` em Admin → Configurações | Mudança de dado de produção | O dono configura (1 campo) |
| Baixa | Apagar o protótipo React `src/` (com a chave `anon`) | Remoção de pasta do repositório: decisão do dono | Autorização |
| Baixa | Logout por POST com CSRF (V-10) | Exige mudar todos os links de "Sair" | Próxima rodada |
| Baixa | Guardar o hash do token de redefinição e derrubar as outras sessões ao trocar a senha (V-11) | Exige migração e coluna `sessao_versao` | Próxima rodada |
| Baixa | `ws` (via Baileys) com alerta HIGH de negação de serviço no `whatsapp-conector` | O conector é cliente (conecta no WhatsApp); a correção depende de nova versão do Baileys | Atualizar o Baileys quando sair versão com `ws` corrigido |
| Baixa | Rodar OWASP ZAP contra o ambiente local | Não instalado nesta rodada (custo e benefício) | `docker run zaproxy` contra `127.0.0.1:8090` |
| Baixa | Testes de ponta a ponta de pagamento (Mercado Pago) e WhatsApp | Exigem credenciais de teste do MP e um número de WhatsApp | Usuários de teste do MP (skill `mercadopago:mp-test-setup`) |
| Baixa | `tests/seguranca.cjs` reprova o controle do XSS no contato público quando roda logo depois de `tests/funcional.cjs` no mesmo ambiente | O limite anti-spam por IP/sessão (`site_eh_spam`) já foi gasto pela suíte funcional; acontece também no código anterior ao redesign (conferido em 2026-12-09) | Rodar `tests/ambiente/subir.sh` antes de cada suíte, ou zerar o limite no início da `seguranca.cjs` |
| **Alta** | Backup do banco: Supabase no plano Free, **sem backup automático nem PITR** (2026-12-15) | Mudança de plano/custo ou rotina manual é decisão do dono | Plano Pro (backup diário, 7 dias) ou `pg_dump` semanal — `docs/operacao/BACKUP_E_RECUPERACAO.md` |
| **Alta** | Configurar `mercadopago_access_token` e `mp_webhook_secret` (Admin → Configurações) | Credencial do dono; nunca pedida no chat | Colar no painel; depois conferir o webhook com a skill `mercadopago:mp-webhooks` |
| **Alta** | Reescrever a oferta do piloto (`prosp_oferta` / `prosp_oferta_valor = 500`) para ficar dentro do piso | Dado de produção: não foi alterado sem autorização | Prospecção → Piloto → oferta com criação ≥ R$ 1.000 e mensalidade ≥ R$ 100 (até lá a oferta não é usada e a 1ª cobrança automática fica bloqueada) |
| Média | Branch `claude/mercado-pago-integration-08t7od` (marketplace MP) **não mesclado** | Mexe só no protótipo React (`src/`, sem uso) e em Edge Functions do Supabase; a plataforma PHP já tem o ciclo de pagamento | Se o marketplace (cada empresa recebendo na própria conta) for desejado, reimplementar em PHP sobre `mercadopago_helper.php` |
| Média | 1ª mensagem da cadência escrita pela IA se apresenta pelo nome do vendedor (`prosp_vendedor`), não como "assistente virtual" | Muda a voz da abordagem (impacto em conversão): decisão do dono | As respostas automáticas da Vendedora IA já se identificam como assistente virtual |
| Média | Arquivo `sql/adicional_47_atendimento.sql` do servidor (1682 bytes) difere do Git e não pôde ser lido pela API | A Hostinger recusa o conteúdo como sensível | Não reenviar a 47 (já aplicada); comparar manualmente pelo Gerenciador de Arquivos se necessário |
| Baixa | Arquivos `bak47_*` na pasta `includes/` do servidor | Apagar arquivo no servidor exige autorização (estão bloqueados pelo `.htaccess`) | Apagar pelo Gerenciador de Arquivos |


## Atualização 2026-12-15 (missão de conclusão)
- **Backup do banco:** resolvido com o backup diário feito pela plataforma (Admin → Backup do banco). **Continua
  pendente:** cópia fora da hospedagem. O dono baixa uma por semana e guarda no Drive ou num HD. Também falta medir o
  RTO real com o volume de produção, restaurando uma cópia baixada num Postgres local.
- **Oferta abaixo do piso (`prosp_oferta`):** resolvido em produção. A mensalidade da oferta passou a ser a do plano
  ativo que respeita o piso (Premium, R$ 149,90). **Decisão do dono:** se quiser vender entre R$ 100 e R$ 149,90, crie
  em Admin → Planos um plano novo nessa faixa e ajuste a oferta. O sistema aceita qualquer valor de R$ 100 para cima.
- **Mercado Pago:** continua **preparado, aguardando credencial**. Cole `mercadopago_access_token` e
  `mp_webhook_secret` em Admin → Configurações → Mercado Pago. Validação em produção só com uma cobrança legítima.
- **Indicações entre clientes do GDS** (indique e ganhe para a plataforma): não implementado nesta rodada. Existe só
  a indicação dos clientes de cada empresa (`site/indica.php`).

## Atualização 2026-12-15 (missão mestra)
| Prioridade | Pendência | Motivo | Próximo passo |
|---|---|---|---|
| **Alta** | Atualizar o conector do WhatsApp para 1.6.0 no aparelho | Roda no aparelho do dono; não dá para publicar pela Hostinger | Zip em `entregas/`; passo a passo no `whatsapp-conector/LEIA-ME.md` |
| **Alta** | Aparelho do conector some (6 vezes, ≈ 79 min em 24 h) | Energia, Wi-Fi ou economia de bateria do aparelho | Deixar na tomada, tirar da economia de bateria, Wi-Fi fixo. A rampa só sobe com estabilidade |
| Média | Causa do code 500 "Stream Errored (ack)" a cada ~50 min | Pesquisa não confirmou a causa; volta em ~4 s e não tira do ar | Acompanhar no `dados/eventos.log` do conector 1.6.0; agora aparece como "padrão repetido" |
| **Alta** | Cadastrar monitor externo grátis em `https://sitegestor.com/api/saude.php` | Exige conta do dono (UptimeRobot ou similar) | Monitor HTTP a cada 5 min, alerta por e-mail |
| **Alta** | Conciliar as 7 cobranças vencidas (R$ 419,60 de 4 ativas; R$ 219,80 de 2 pendentes; R$ 69,90 de 1 cancelada) | Só o dono sabe o que foi pago por fora | Financeiro → classificar cada uma (Pix, transferência, em aberto, negociação, informação insuficiente) |
| **Alta** | Token do Mercado Pago | Credencial do dono | Admin → Configurações |
| Média | Estorno manual (fora do MP) não é registrável no painel | Exige fluxo novo de devolução; não foi pedido | Por ora, registrar como nota na conciliação |
| Média | Ligar a pesquisa de satisfação | Decisão do dono (contato com clientes) | Relatórios → "ver a demonstração" → "Ligar a pesquisa" |
| Média | Cópia do backup fora da hospedagem | Manual (Supabase Free) | Baixar 1 por semana em Admin → Backup do banco |

## Atualização 2026-12-15 (ciclo 2 da missão mestra)
| Prioridade | Pendência | Motivo | Próximo passo |
|---|---|---|---|
| **Alta** | Informar a alíquota de imposto | Só o contador do dono sabe a faixa do Simples | Financeiro → Lucro e rentabilidade → "Alíquota de imposto" |
| **Alta** | Lançar as despesas do mês | Sem despesas o lucro fica como "dados insuficientes" (de propósito) | Jarvis → Dinheiro → lançar despesa (ou dizer "gastei R$ X com Y") |
| Média | Rentabilidade por canal ainda sem base | Menos de 3 pagamentos confirmados no período; a tela avisa | Cresce sozinha com as baixas |
| Média | Ensaio de RTO com cópia **real** de produção | Ler dados pessoais de produção não está autorizado; o ensaio foi com volume sintético (6,3 s técnicos, local) | Dono baixa a cópia no painel e roda o roteiro de `BACKUP_E_RECUPERACAO.md` num Postgres local |
| Baixa | Comissão já marcada como "comissão paga" não é desfeita no estorno | Dinheiro já saiu para o vendedor; desfazer sozinho seria cobrar o vendedor por suposição | O GDS só avisa o dono (alerta); o acerto é humano |

## Atualização 2026-12-16 (sistema de fechamento)
| Prioridade | Pendência | Motivo | Próximo passo |
|---|---|---|---|
| **Alta** | Primeiro pagamento real | Ainda não houve venda paga; a rampa do WhatsApp só sobe depois dela (decisão do dono) | Acompanhar o resumo das 19h e a lista do dono no Cérebro |
| Média | Troca automática da estratégia vencedora | Cada situação tem hoje uma mensagem só; trocar sozinho exige 2+ versões por situação e amostra mínima | Com dados (ranking semanal), escrever a 2ª versão das 3 situações mais frequentes e ligar o teste A/B |
| Média | Estudo semanal com Instagram, TikTok, Google e concorrentes | Sem orçamento para APIs pagas (teto de IA R$ 15/mês) | Fazer em sessão com o dono, por pesquisa pública, e transformar o que funcionar em mensagem |
| Média | Canal e-mail | Os leads quase nunca têm e-mail cadastrado | Quando houver, entra como mais um caminho do anti-robô |
| Baixa | Direct no Instagram é manual | A Meta não permite mensagem fria automática no Instagram | Fica como tarefa na lista do dono, com o perfil e o roteiro |
