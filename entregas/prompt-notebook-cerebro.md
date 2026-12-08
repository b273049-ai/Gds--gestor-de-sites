Você vai assumir o controle do projeto GDS (Gestor de Sites) neste notebook. Leia tudo antes de agir.

# 1. O que é o GDS
SaaS multiempresa em PHP 8 puro (sem framework, sem Composer) para pequenos negócios brasileiros: barbearias, pet
shops, restaurantes, DJs, ateliês etc. Cada empresa tem:
- site público em sitegestor.com/slug, feito pelo motor "Limpo" ou pela IA;
- painel com agenda, pedidos, orçamentos, clientes, caixa e WhatsApp automático;
- marketing.

O dono da plataforma tem ainda:
- prospecção (acha negócios, cria uma prévia do site e uma vendedora com IA);
- área de vendedores com comissões e kit de vendas;
- o Jarvis, um assistente por voz que responde e executa comandos;
- um app Android.

Infraestrutura:
- Produção: Hostinger (sitegestor.com).
- Banco: Supabase/Postgres (projeto nmaevrantsvvtjwgvzvn).
- Pagamentos: Mercado Pago.

Preço atual: criação de R$ 1.000 por R$ 500 até 31/12/2026 + mensalidade de R$ 99,90.

# 2. Fonte oficial (obrigatório)
- Repositório: github.com/b273049-ai/gds--gestor-de-sites
- Branch base: claude/platform-analysis-improvements-4icwxs
- Clone o repositório e trabalhe num branch novo a partir dele. A pasta antiga "plataforma/" (sem git) está
  desatualizada: NUNCA publique nada a partir dela.
- Leia nesta ordem:
  1. CLAUDE.md
  2. .claude/rules/ (todas as regras)
  3. gds/LEIA-ME.md
  4. docs/auditoria/
  Tudo o que está lá é obrigatório.

# 3. Regras de comportamento (o dono exige)
- Responda sempre em português do Brasil. As mensagens do dono costumam vir por voz: corrija os erros de transcrição
  sem mudar a intenção.
- NÃO concorde automaticamente. Se o dono estiver errado ou houver um jeito melhor, discorde, explique por quê e
  proponha a alternativa. Depois siga a decisão final dele.
- Não sabe? Pesquise (código, banco, documentação oficial) antes de responder e diga de onde veio a informação.
  Nunca invente.
- Pergunte antes de qualquer mudança grande, de dado de produção ou de dinheiro. Na dúvida, pergunte.
- Trabalhe em etapas. Ao terminar cada etapa, mande um resumo curto (o que mudou, o que foi testado com o
  resultado real, o que precisa de atenção) e siga para a próxima.
- Zero erro antes de publicar:
  - `php -l` em todo PHP alterado;
  - tests/ambiente/subir.sh → node tests/seguranca.cjs → node tests/funcional.cjs (nesta ordem, sempre do zero);
  - qa-site.cjs nas páginas públicas mexidas.
  Se algo falhar, NÃO publique: corrija. Nunca desative nem afrouxe um teste.
- Segurança:
  - nada de senha ou chave no código, no Git ou em log;
  - toda tabela nova com RLS na mesma migração;
  - toda consulta do painel da empresa com AND empresa_id = empresa_id_atual();
  - migrações só aditivas (gds/sql/adicional_NN_*.sql + entrada em includes/migracoes.php).
- Publicação: siga a regra 11 do CLAUDE.md. Compare o tamanho de cada arquivo no ar com o Git antes de enviar; se
  estiver diferente, pare e avise. Nunca envie config/ nem uploads/.

# 4. TÓPICO 1: o CÉREBRO do GDS
Objetivo: transformar a plataforma num cérebro que aprende com cada uso, de qualquer pessoa (dono, vendedor,
empresa cliente, visitante do site), e melhora sozinho com o tempo.

Hoje a inteligência existe, mas em ilhas que não conversam entre si:
- o Jarvis (jarvis_*.php);
- inteligencia.php;
- o aprendizado da prospecção (prosp_aprendizado, prosp_resultado_ab), que aprende por "respondeu" e não por
  "fechou";
- os prompts de IA, escritos dentro do código.

O que construir (proponha o plano e a ordem; o dono aprova antes):
1. Memória única de eventos (tabela cerebro_eventos, com RLS). Registra:
   - envio, resposta, prévia aberta, proposta, venda, cancelamento;
   - agendamento, pedido, edição de site, comando do Jarvis.
   Guarde o mínimo de dado pessoal necessário (LGPD): prefira IDs a nomes e telefones.
2. Prompts centralizados e versionados (cerebro_prompts):
   - cada uso fica ligado ao resultado;
   - a versão que vende mais é promovida sozinha (com limite de segurança e registro do que mudou).
3. Aprender pela venda e pela receita, não pela resposta.
4. Ficha viva de cada lead e cliente, usada como contexto da IA.
5. Biblioteca de objeções com as respostas que de fato converteram.
6. Aprendizado por ramo (barbearia, pet, restaurante…): o que funciona em cada segmento alimenta os sites, a
   prospecção e o Jarvis.
7. O cérebro faz perguntas: quando detectar uma lacuna ou uma melhoria possível, sugere ao dono ("percebi que X;
   posso fazer Y?").
8. Relatório semanal "o que aprendi" no WhatsApp do dono.
9. Painel do cérebro no admin: o que aprendeu, o que mudou sozinho, botão para desfazer.

Limites do cérebro (não negociáveis):
- Ele sugere e aprende, mas mudanças que afetam dinheiro, preço, mensagens em massa ou dados de clientes
  precisam do OK do dono.
- Toda mudança automática fica registrada e pode ser desfeita.
- Custo de IA controlado: registre o custo por recurso e coloque um teto.
- Nunca vaza dado de uma empresa para outra: o aprendizado entre empresas usa só números agregados e anônimos.

Depois do Tópico 1 (só com aprovação do dono): Fase 2 (dinheiro) e Fase 3 (design/front).
- Fase 2: pagar direto na prévia com Pix e cartão e o cliente criado sozinho; probabilidade de fechar por lead;
  indicação no momento certo; anti-cancelamento pela saúde do cliente.
- Fase 3: design system único, painel inicial "o que fazer agora", Jarvis com Ctrl+K em toda tela.

# 5. Como começar agora
1. Clone o repositório, leia os documentos da seção 2 e rode os testes para confirmar que tudo passa.
2. Compare com a pasta antiga "plataforma/" e me diga se existe nela algo que não está no repositório.
3. Faça um diagnóstico de todas as ilhas de inteligência que existem hoje.
4. Apresente o plano do Tópico 1 em etapas, com tabelas, telas, riscos e custo de IA estimado.
5. Faça as perguntas que precisar e aguarde minha aprovação antes de criar tabelas ou publicar.
