# Jarvis do GDS — briefing (respostas do dono, 2026-12-02)

## Decisões
| # | Tema | Resposta |
|---|---|---|
| 1 | Para quem | **Só o dono agora**, mas estruturado para virar recurso das empresas clientes depois |
| 2 | Personalidade | **Estilo Homem de Ferro**: formal, elegante, espirituoso, chama o dono pelo nome |
| 3 | Canais | **Chat no painel**, **áudio no WhatsApp** e **voz no navegador** |
| 4 | Resposta | **Texto sempre + áudio** quando o dono mandou áudio ou pediu |
| 5 | Fontes de tendência | Google Trends BR, YouTube em alta BR, Instagram/TikTok e **todas as fontes gratuitas possíveis hoje** |
| 6 | Nichos | Marketing e criadores, pequenos negócios, ramos dos clientes do GDS, IA e tecnologia |
| 7 | Frequência | **Radar todo dia de manhã** |
| 8 | Região | **Brasil + mundo** (Brasil para o agora, EUA/mundo para antecipar) |
| 9 | Formatos | Reels/TikTok, carrossel, stories e YouTube longo |
| 10 | Estilo dos vídeos | Misturado: o Jarvis escolhe o estilo conforme a trend |
| 11 | Duração | 30 a 60 s nos vídeos curtos |
| 12 | Pacote do roteiro | Gancho, falas e cenas + legenda e hashtags + capa e texto na tela + áudio em alta sugerido |
| 13 | Autonomia | **Prepara tudo e o dono aprova** antes de executar |
| 14 | Ações | Plano de marketing e posts, prospecção e vendas, responder leads e DMs, cuidar dos clientes |
| 15 | Funções de assistente | Resumo do negócio, alertas automáticos, espião de concorrentes |
| 16 | Aprendizado | Tudo junto: posts antigos e métricas, regras do dono e aprovações/recusas |
| 17 | Orçamento de IA | **Zero**: só o que for gratuito |
| 18 | Sem IA | Radar por regras, comandos fixos, roteiros por modelo, alertas e memória — **tudo funcionando sem token** |
| 19 | Qual IA | IA barata para triagem e rascunho, melhor modelo só no roteiro final, dentro do gratuito |
| 20 | Busca web com IA | Só se as fontes gratuitas não acharem |
| 21 | Resultados | Métricas reais, placar das trends, relatório semanal, vendas geradas |
| 22 | Visual | **Painel estilo Homem de Ferro** (HUD escuro, números ao vivo, anel animado que "fala", chat ao lado) |
| 23 | Segurança | Histórico de tudo (com desfazer quando der) |
| 24 | 1ª versão | **Tudo, entregue em etapas** |

## Consequências técnicas (análise)
- **Orçamento zero × busca web com IA:** a busca do Google pelo Gemini só existe no plano pago da API (5.000 grátis/mês, depois US$ 14 a cada 1.000). Com orçamento zero, ela fica **desligada** e pode ser ligada depois num botão.
- **IA dentro do gratuito:** o nível gratuito da API do Gemini tem limites diários (pedidos por minuto e por dia). O Jarvis conta o uso, respeita o limite e **cai para o modo sem IA** quando o limite acaba. Nada para de funcionar.
- **Fontes gratuitas confirmadas:**
  - Google Trends (RSS público por país);
  - YouTube Data API "mais populares" por região (1 unidade de cota por consulta, de 10.000/dia gratuitas; exige uma chave gratuita do Google Cloud);
  - Google Notícias (RSS);
  - Reddit (JSON público);
  - Hacker News e Product Hunt (IA e tecnologia);
  - métricas reais do Instagram e TikTok do próprio dono (já integradas no GDS).
- **Instagram/TikTok "em alta" de outras contas:** não há API oficial gratuita para tendências do TikTok ou do Instagram de terceiros. Raspar essas páginas é instável e pode violar os termos de uso. Proposta:
  - usar as métricas das contas do dono;
  - usar os perfis de referência que o dono indicar (comparando os posts públicos que a API permite);
  - ter um botão "colar link de um Reel/TikTok" para o Jarvis analisar a trend.
- **Voz gratuita:**
  - no navegador, a Web Speech API (reconhecimento de fala no Chrome e voz do sistema), sem custo;
  - áudio do WhatsApp exige transcrição: Gemini dentro do gratuito, ou um aviso "não consegui ouvir" quando o limite acabar.
- **Segurança essencial** (mesmo sem ter sido marcada, entra por regra do projeto):
  - no WhatsApp, o Jarvis **só obedece ao número do dono**;
  - toda ação passa por aprovação (resposta 13);
  - tudo fica no histórico (resposta 23);
  - a tela é só do admin (`exigir_login('admin')`) e as tabelas novas já nascem com RLS.

## Direção do produto (dono, 2026-12-02)
- A plataforma será vendida por assinatura. O **próximo assinante** é alguém como o dono: assina e passa a **vender
  sites** usando o painel de admin (revenda). Tudo deve ser pensado para ele, de forma ajustável e não amarrada ao dono atual.
- **Jarvis:** só para o dono por enquanto (sem estrutura de vários donos), mas tudo o que é pessoal fica configurável
  na tela (nome do assistente, como chama o dono, personalidade, voz, IA). O tratamento será decidido depois
  (ajustável em Ajustes ou dizendo "me chame de …").
- **Marca da plataforma** (nome GDS, logo e domínio fixos em cerca de 140 pontos do código): etapa própria, depois.
- O que hoje é só do dono, sem coluna de dono: prospects, marketing_*, comercial_*, prosp_ligacoes e cerca de 80
  chaves globais de configuração no admin. Vai precisar de separação por assinante quando a revenda começar.

## Roteiro de entrega (proposto)
1. ✅ **Núcleo e tela HUD** (entregue em 2026-12-02):
   - tabela de memória, histórico e tarefas;
   - roteador "sem IA primeiro";
   - comandos fixos do negócio;
   - chat no painel com voz do navegador.
2. ✅ **Radar diário gratuito** (entregue em 2026-12-02; o Reddit ficou de fora porque bloqueia servidores com 403/429):
   - coletores (Trends, YouTube, Notícias, Reddit, HN);
   - ranking por regras;
   - resumo da manhã no WhatsApp.
3. ✅ **Roteiros** (entregue em 2026-12-02; o "áudio em alta" é uma sugestão de tipo de áudio, porque não há API gratuita de áudios em alta do Instagram/TikTok):
   - modelos testados sem IA;
   - versão com IA (gratuita) e pacote completo;
   - envio para o plano de marketing com aprovação.
4. ✅ **Ações com aprovação** (entregue em 2026-12-02; responder DMs do Instagram continua em Admin → Respostas do direct, e o Jarvis não duplica isso): prospecção, leads e DMs, clientes e cobranças, alertas.
5. ✅ **Aprendizado e resultados** (entregue em 2026-12-02): estilo do dono, placar das trends, métricas, relatório semanal, vendas geradas.
6. ✅ **Áudio no WhatsApp e espião de concorrentes** (entregue em 2026-12-02; áudio exige o conector 1.4.0 e conta no limite de IA; Instagram de concorrentes fica só como link, porque não há API gratuita).
