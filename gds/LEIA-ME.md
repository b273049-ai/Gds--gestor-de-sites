# GDS - Gestor de Sites — Como instalar

## 1. Banco de dados (Supabase)
1. Entre no seu projeto em supabase.com → menu lateral **SQL Editor** → **New query**.
2. Cole todo o conteúdo do arquivo `sql/schema_postgres.sql` e clique em **Run**.
   (Ignore o arquivo `schema_mysql_NAO_USAR_COM_SUPABASE.sql` — é só referência antiga, não use com Supabase.)
3. Depois do schema principal, rode os incrementais **nesta ordem** (cada um só adiciona, não apaga nada):
   - `sql/adicional_criacao_site.sql`
   - `sql/adicional_2_funcionalidades.sql`
   - `sql/adicional_3_configuracoes.sql`
   - `sql/adicional_4_modularidade.sql`
   - `sql/adicional_5_seguranca.sql`
   - `sql/adicional_6_ia_total.sql`
   - `sql/adicional_7_pagamento_cliente.sql`
   - `sql/adicional_8_seguranca.sql`
   - `sql/adicional_9_dominio.sql`
   - `sql/adicional_10_estudio_ia.sql` ← **novo**: Estúdio IA (conversa + versões), avaliações pelo site, horário de atendimento e índices
   - `sql/adicional_12_conteudo_site.sql` ← **novo**: categorias/fotos de serviço, folgas, cupom e cancelamento pelo cliente (aplicado sozinho pelo sistema)
   - `sql/adicional_13_segmentos.sql` ← **novo**: segmentos inteligentes, forma de atendimento e pedidos de orçamento pelo site (aplicado sozinho pelo sistema)
   - `sql/adicional_14_mais_segmentos.sql` ← **novo**: 161 segmentos organizados em 18 grupos (aplicado sozinho pelo sistema)
   - `sql/adicional_15_whatsapp_delivery_dominio.sql` ← **novo**: WhatsApp automático, pedidos de delivery e verificação de domínio (aplicado sozinho pelo sistema)
   - `sql/adicional_16_modulos_design.sql` ← **novo**: painel modular, estilos de site e posts de marketing (aplicado sozinho pelo sistema)
   Se algo der erro, abra **Admin → Diagnóstico**: mostra o que falta (arquivo, extensão do PHP, atualização do banco) e tem o botão "Atualizar banco agora".
   - `sql/adicional_11_rls_seguranca.sql` ← **novo e muito recomendado**: fecha as tabelas para a API pública do Supabase (veja "Segurança")
   Se algum já tiver sido rodado antes, rodar de novo não quebra nada (os comandos usam `IF NOT EXISTS`).
   O `adicional_10` também é aplicado sozinho pelo sistema no primeiro acesso ao painel, se tiver faltado.

## 2. Configurar conexão
No Supabase: **Project Settings → Database → Connection string** (aba "URI" ou "Connection parameters").
Como sua hospedagem PHP provavelmente não suporta IPv6, use o **Connection Pooling** (Session/Transaction pooler),
não a conexão direta.

**Jeito mais fácil:** copie `config/local.exemplo.php` para `config/local.php` e preencha. Esse arquivo não vai
para o GitHub, então a senha não fica exposta.

Ou abra `config/db.php` e troque:
- `DB_HOST` → o host do pooler, algo como `aws-0-sa-east-1.pooler.supabase.com`
- `DB_PORT` → `6543` (transaction pooler) — deixe como está se não souber qual usar
- `DB_USER` → formato `postgres.SEU_PROJECT_REF` (o Supabase mostra isso pronto na tela de conexão)
- `DB_PASS` → a senha do banco que você definiu ao criar o projeto (se esqueceu, dá pra resetar em Database → Settings)
- (opcional, depois) `IA_API_KEY`, `MERCADOPAGO_ACCESS_TOKEN`, `WHATSAPP_API_TOKEN` — o melhor é configurar tudo pela tela Admin → Configurações.

Também dá pra configurar por variáveis de ambiente (`GDS_DB_HOST`, `GDS_DB_PORT`, `GDS_DB_NAME`, `GDS_DB_USER`,
`GDS_DB_PASS`, `GDS_DB_SSLMODE`, `GDS_DEBUG=1` para ver erros na tela durante testes).

## 3. Subir os arquivos
Envie TODO o conteúdo desta pasta (menos este LEIA-ME) para a raiz do seu domínio
via FTP ou Gerenciador de Arquivos (geralmente a pasta `public_html`).

## 4. Criar o usuário admin
Acesse `https://seudominio.com/install.php` no navegador, preencha nome/e-mail/senha
e clique em criar. Depois disso, **apague o arquivo install.php do servidor**
(por segurança — ele não deve ficar acessível).

## 5. Login
Acesse `https://seudominio.com/login.php` com o e-mail/senha criados.
Você entra automaticamente no Painel Admin.

## 6. Criar uma empresa (tenant)
No Admin, vá em "Empresas" → cadastre a empresa, escolha segmento e plano, e
defina o e-mail/senha de login dela. Essa empresa poderá logar no mesmo
`login.php` e vai cair automaticamente no Painel Empresa (separado do admin).

## 7. Publicar o site da empresa
Dentro do Painel Empresa → "Meu Site", preencha título/sobre e marque "Publicar".
O site fica disponível em: `https://seudominio.com/site/index.php?slug=nome-da-empresa`

Com o `.htaccess` da raiz (já incluso) o endereço fica bonito: `https://seudominio.com/nome-da-empresa`.
Domínio próprio do cliente: preencha em Admin → Empresas → Editar e aponte o DNS do domínio para o servidor.

## Estúdio IA (criação de site no estilo Lovable)
Admin → Empresas → **Estúdio** (ou a própria empresa, se o plano tiver "Permite IA" e você ligar
"Estúdio IA para as empresas" em Configurações):
- **Novo site**: descreva o negócio (o botão "Melhorar descrição com IA" ajuda), escolha um estilo visual
  ou "Surpreenda-me" e gere. A IA usa os dados reais cadastrados — serviços e preços, equipe, fotos, endereço,
  horário — e cria as páginas com agendamento, avaliações e contato funcionando de verdade.
- **Conversa**: peça ajustes em português ("troque a cor para verde", "adicione uma seção de perguntas
  frequentes") — cada pedido vira uma nova versão.
- **Versões**: volte para qualquer versão anterior com um clique.
- **Pré-visualização** em computador, tablet e celular; editor de código; botão Publicar.
- Provedores: Google Gemini (plano gratuito), Groq / OpenRouter / Mistral (planos gratuitos, formato
  "compatível com OpenAI") ou Anthropic Claude (pago, modelo padrão `claude-opus-5-5`).
- **IA reserva**: se a principal estourar o limite grátis ou cair, a reserva assume sozinha. Com IAs grátis,
  configure duas (ex.: Gemini + Groq). No Gemini dá também para definir um "modelo reserva" (ex.: um Flash-Lite).
- Em Configurações, cada IA tem os botões **"Ver modelos disponíveis"** (lista os modelos que a SUA chave pode usar
  — evita erro de nome de modelo) e **"Testar"**. Os erros aparecem explicados em português, com o que fazer.

### Problemas comuns com a IA
| Mensagem | O que fazer |
|---|---|
| limite de uso do plano grátis atingido | Espere, troque para um modelo com mais cota (Flash-Lite) ou configure uma IA reserva |
| o modelo "..." não existe | Clique em "Ver modelos disponíveis" e escolha um da lista |
| a chave de API foi recusada | Copie a chave de novo, inteira, e confira se é do serviço certo |
| A hospedagem encerrou a requisição por tempo | Sua hospedagem corta requisições longas; use uma IA mais rápida (Groq) ou peça mais tempo ao suporte |

### Conversa no estilo Lovable (ajustes do site)
- **Primeiro entende, depois mexe**: a cada pedido a IA mostra no chat o que entendeu e o plano (o que muda e o que
  fica) e só então aplica. Referências como "modelo de SaaS", "estilo Apple", "igual ao Nubank" ou "igual a este site"
  mudam o **visual**, nunca o negócio; se o nome do negócio sumir sem você pedir, o sistema refaz sozinho.
- **Edição cirúrgica**: pedidos localizados (um texto, uma cor, um botão, uma seção) trocam só o trecho certo do código,
  sem reescrever o site; mudanças de visual do site inteiro redesenham mantendo textos, serviços e componentes.
- **Memória da conversa**: entende "volta como estava", "a cor de antes", "isso aí".
- **Pergunta quando é ambíguo**, com opções clicáveis, e responde perguntas ("o que você acha?") sem mexer no site.
- **🎯 Selecionar elemento**: clique em qualquer parte do preview e peça a mudança só para ela.
- **📎 Site de referência**: cole o código de um site (HTML ou React/Tailwind, como o que a Lovable entrega) no chat ou na
  aba Novo site; a IA copia o estilo (cores, fontes, espaçamentos, layout) com o conteúdo do seu negócio.
- Depois de cada ajuste aparecem sugestões do que pedir em seguida, e toda versão pode ser restaurada.
- **Acabamento automático** (vale para todo site da IA, novo ou antigo, na hora de exibir): menu sempre com destino e
  alcançável pelo teclado, um único título principal (os extras viram subtítulo com a mesma aparência), títulos em ordem
  para o leitor de tela, seção automática da agenda dentro da área principal, botão de WhatsApp sem número cadastrado
  levando à agenda/orçamento/telefone, tags de compartilhamento (título, texto, foto e endereço oficial) e endereço do
  Google Fonts corrigido. A IA também é orientada a fugir da combinação de cores mais batida de cada ramo.

## Segmentos e forma de atendimento
Cada negócio conquista cliente de um jeito, e o site segue isso:
| Forma | Para quem | Botão principal / dos serviços | Componente |
|---|---|---|---|
| **Agendamento** | barbearia, salão, clínica, pet shop… | "Agendar" (abre o agendamento com o serviço escolhido) | `{{AGENDAMENTO}}` |
| **Orçamento** | DJ, fotógrafo, eventos, obras, oficina, agência… | "Pedir orçamento" (abre o formulário com o serviço escolhido, data, local e detalhes) | `{{ORCAMENTO}}` |
| **Contato** | imobiliária, software, cursos, hotel… | WhatsApp / formulário | `{{CONTATO}}` |
| **Catálogo** | restaurante, loja, delivery | "Pedir" pelo WhatsApp com o item | `{{SERVICOS}}` |

- **Admin → Segmentos**: cada segmento tem forma de atendimento, texto do botão, orientação para a IA e serviços típicos.
  O botão **✨ Preencher com IA** preenche tudo a partir do nome. Já vêm **161 segmentos prontos em 18 grupos**
  (Alimentação — hamburgueria, pizzaria, fast food, delivery, açaí, marmitaria…; Beleza; Saúde; Esporte; Pets; Eventos;
  Casa e Construção; Automotivo; Serviços Profissionais; Tecnologia e Marketing — incluindo venda de sites; Educação;
  Turismo; Comércio e Lojas; Imóveis; Religião e ONGs; Agro e Indústria; Pessoal e Criativo) e o "Outro"
  (a empresa descreve o tipo de negócio). Nas listas eles aparecem separados por grupo; na tela de Segmentos dá para buscar e filtrar.
- A forma vale nesta ordem: escolha da empresa (Configurações → "Como seus clientes contratam", ou no admin/Estúdio) > segmento > agendamento.
- **No Estúdio IA a IA estuda o negócio antes de criar** (tipo, público, tom, forma de atendimento, serviços e perguntas frequentes).
  Se a empresa não tem serviços, ela pode cadastrar os sugeridos. Se a forma mudar depois, o site troca o componente sozinho.
- Os botões que a IA escreve usam `{{LINK_PRINCIPAL}}`, `{{TEXTO_PRINCIPAL}}` e `{{LINK_WHATSAPP}}` — o número real do WhatsApp
  é sempre o cadastrado (links de WhatsApp com número inventado são corrigidos), e o WhatsApp abre em nova aba.
- Pedidos de orçamento chegam em **Pedidos/Orçamentos** (com serviço, data do evento, local e "pelo site") e por e-mail.

## Painel modular (cada negócio vê só o que usa)
O menu e as telas da empresa mudam conforme a forma de atendimento: barbearia vê Agenda, Equipe e Cupons;
hamburgueria vê Pedidos e Cardápio; DJ/fotógrafo vê Orçamentos e "Serviços e pacotes". A empresa pode ligar módulos
extras em **Configurações → Módulos do painel** (ex.: barbearia que também vende produtos). Módulo desligado some do menu e do site.

## Design dos sites
- **Identidade por tipo de negócio** (`includes/site_nichos.php`): barbearia abre escura com dourado, letras altas
  (Bebas Neue), listras de barbearia e tabela de preços estilo cardápio; salão/estética claro e elegante; hamburgueria
  quente e vibrante; clínica calma; DJ/eventos com cara de festa. São 17 identidades com cores, fontes, textura, ícone
  e frase de impacto. A empresa pode trocar por um dos 5 estilos (Aurora, Elegante, Vibrante, Minimalista, Noite) em
  Configurações → Visual do meu site.
- **Primeira impressão que gera confiança**: barra no topo com "aberto agora", nota das avaliações, endereço e
  telefone; cartões flutuantes com a nota e um depoimento real e o **próximo horário livre** ("hoje às 15:30");
  "Por que a gente" montado só com dados reais; **perguntas frequentes** com horário, endereço, entrega e pagamento
  (também vão para o Google); chamada final com foto.
- **Celular**: barra fixa embaixo com **Agendar/Pedir + WhatsApp + Como chegar**.
- **Extensão de animações "Cinema"** (`assets/js/gds-cinema.js`, padrão): rolagem suave, topo que sai de cena,
  luz seguindo o mouse, faixa que entorta com a velocidade, passos que acendem e itens entrando em cascata.
  Usa GSAP 3.12.5 + Lenis 1.1.13 (versões fixas); se não carregarem, o site continua com o kit normal
  (`gds-motion.js`). Escolha **Cinema / Suave / Leve** em Configurações → Visual do meu site.
- **Fotos exclusivas por IA**: Admin → Configurações → "Fotos exclusivas geradas por IA" (Gemini, OpenAI ou
  Pollinations grátis). No Estúdio IA há o botão **Gerar fotos com IA**, e a rotina automática (cron) gera sozinha
  3 fotos para cada site publicado sem foto. Sem chave, o Pollinations libera 1 foto a cada 45s e coloca uma
  marquinha no canto; com chave do Gemini ou do Pollinations as fotos saem limpas.
- **Fotos profissionais (Pexels, grátis)**: cole a chave em Admin → Configurações.
- **Sites feitos pelo Estúdio IA** recebem a mesma direção de arte do ramo e podem usar as bibliotecas de animação
  liberadas (as demais são removidas por segurança).

## Desempenho do site (painel da empresa)
Menu **Desempenho**: visitas reais, pessoas, cliques no WhatsApp, pedidos/agendamentos feitos pelo site, taxa de
conversão, celular × computador e **de onde vieram** (Instagram, Google, WhatsApp… use `?utm_source=instagram` no
link da bio). Mais: faturamento, ticket médio, mais vendidos e **comissão por profissional** (defina o % em Equipe).

## Funções novas do painel
- **Agenda → Grade do dia**: uma coluna por profissional, linha do "agora" e clique no espaço vazio para marcar.
- **Clientes**: **cartão fidelidade** (a cada N atendimentos/pedidos ganha um prêmio, com botão para avisar no
  WhatsApp) e filtro **Sumidos** (não voltam há 45 dias) com mensagem pronta "sentimos sua falta".
- **Delivery estilo iFood**: botão **Loja aberta / pausar**, item **Esgotou** (some o botão de pedir),
  **taxa por bairro** (Configurações → Pedidos pelo site), **alerta sonoro** de pedido novo e **comanda para
  impressora térmica** (botão Imprimir em cada pedido).

## Cérebro — a plataforma aprende pela venda (Admin → Cérebro, migração 59)
O cérebro junta as "ilhas" de inteligência (prospecção, Jarvis, Central de inteligência, IA) numa memória só e
aprende com cada uso — medindo **quem fecha e quanto entra**, não só quem responde.
- **Memória de eventos:** gatilhos no banco registram sozinhos mensagem enviada, resposta, intenção lida pela IA,
  prévia aberta, pedido do site, proposta enviada/vista/aceita, venda (lead que virou empresa), pagamento,
  cancelamento, agendamento e pedido (do site ou do painel), edição de site, comando do Jarvis e venda de vendedor.
  Pega qualquer caminho do código. **LGPD:** só tipo, IDs e valores — nunca nome, telefone ou texto de mensagem.
  Guarda por 18 meses (ajustável) e apaga o que passou disso.
- **Aprender pela venda:** a aba Funil da Prospecção e a tela do Cérebro mostram, por ramo, horário e vendedor:
  mensagens → respostas → **vendas → receita**.
- **Teste A/B da 1ª mensagem decidido pela venda:** com 30 envios e 14 dias por versão, 5+ vendas na vencedora, 30%
  de vantagem **e 95% de confiança estatística** (teste de duas proporções: não pode ser sorte), o cérebro passa a usar
  só a vencedora para os leads novos. Fica registrado em "O que eu mudei", com
  **Desfazer**. Cada texto diferente da 1ª mensagem é uma versão (editar o modelo cria uma versão nova sozinha).
- **Objeções por ramo:** as intenções que a IA lê nas respostas ("quanto custa?", "já tenho site"…) e quantos fecharam
  mesmo assim.
- **Ficha viva:** a linha do tempo do lead e as objeções comuns do ramo entram como contexto nas respostas da IA
  (copiloto e piloto automático), marcadas como fatos, não instruções.
- **O que funciona em cada ramo (todas as empresas):** só números agregados e só com 5 empresas ou mais no ramo.
- **Perguntas ao dono:** quando o cérebro vê uma lacuna (preço não preenchido, ramo que responde e não fecha, IA sem
  teto) ele pergunta, no máximo uma vez por semana por assunto.
- **Custo de IA:** toda chamada de IA é contada por recurso (arquivo que chamou), com tokens estimados e custo pelo
  preço por 1 milhão de tokens que você informar. **Teto mensal** (0 = sem teto): aviso em 80%; passou do teto, as
  funções usam o modo sem IA até o mês virar.
- **Limites:** sozinho, o cérebro só mexe na versão da 1ª mensagem (texto sem dinheiro). Preço, plano, envio em massa
  e dado de cliente nunca mudam sem você.
- Rotina diária no `cron.php`; o resumo "🧠 O que aprendi" entra no relatório semanal do Jarvis (domingo).

### Fechar vendas e conversas de quando o WhatsApp esteve desligado (2026-12-13)
- **Admin → Cérebro → Fechar vendas:** todo lead cuja última mensagem é dele (está esperando você), em ordem de chance
  de venda: quer fechar > perguntou o preço > pediu link/o que inclui > interessado; sobe quem abriu a prévia; desce
  quem espera há mais de 3 dias. Cada um mostra a última mensagem, o que fazer e a **resposta sugerida pela IA**
  (botão Copiar) e abre a conversa na Prospecção. Avisa quem pediu preço sem preço definido.
- **Resumo diário (a partir das 8 h)** no WhatsApp de alertas com os 5 mais quentes; quem ficou só com a leitura por
  palavras volta para a IA ler (até 15 por dia, mensagens de até 3 dias).
- **WhatsApp desligado (conector 1.5):** ao religar, o WhatsApp entrega as mensagens que chegaram nesse tempo; antes o
  conector as descartava, agora elas entram **com o horário real**, na ordem certa. Muitas de uma vez = **um** aviso
  com o resumo, e a IA lê aos poucos (fila) sem travar os envios. Resposta automática de mensagem atrasada começa
  pedindo desculpas pela demora; mensagem de mais de 3 dias não recebe resposta automática (vai para Fechar vendas).
- **O que você digita no celular** para um lead entra na conversa como "você (celular)": zera as não lidas, cancela a
  resposta automática que ia sair e a IA não responde por cima. O eco do que a própria plataforma mandou é ignorado.
- **Disjuntor da IA:** a IA principal falhou 4 vezes seguidas por cota/sobrecarga → por 30 min tudo vai direto para a
  IA reserva (sem esperar a principal falhar de novo). Aparece em Cérebro → Aprendizado → Limites.
- **Confiança honesta:** conclusão sobre venda com menos de 5 vendas vira hipótese (confiança até 40%); notícias do
  radar não entram mais como conhecimento do negócio. Tarefas de rotina não se repetem a cada volta do cron e o mesmo
  aviso aberto não é recriado todo dia.

### Tela inicial "Agora" e o novo visual do Cérebro (2026-12)
- **Agora** (tela inicial do Cérebro): o anel mostra há quantos minutos o cron rodou pela última vez, contra o limite
  de 20 min do vigia (azul em dia, amarelo demorando, vermelho atrasado, cinza pausado). Ao lado: executando, na
  fila, esperando você e concluídas em 24 h. Abaixo, painéis com o que espera o seu OK (autorizar/cancelar ali
  mesmo), a atividade de hoje, a fila, as descobertas da memória, os números do dia, as metas do mês e a última
  conversa com o Jarvis. A tela se atualiza sozinha a cada 30 s enquanto está aberta (pausa em segundo plano).
- **Personalizar:** recolha qualquer painel pela seta; em "Personalizar" dá para reordenar e ocultar. A arrumação
  fica guardada no aparelho (celular e computador podem ter arrumações diferentes).
- **Perguntar ao Jarvis** (botão no topo, Ctrl+K, ou "Jarvis" na barra de baixo do celular): conversa com o mesmo
  Jarvis da página dele, e a conversa entra no histórico dele.
- No celular, a barra de baixo leva a Agora, Tarefas, Atividade, Jarvis e Seções (todas as outras).
- Em todos os painéis (admin, empresa, vendedor), a barra lateral pode ser recolhida no computador pelo botão ao
  lado do logo; a escolha fica guardada no aparelho.

### Central do Cérebro + Jarvis (migração 61)
O Cérebro decide e aprende; o Jarvis executa. Os dois usam a mesma fila de tarefas e a mesma memória.
- **Fila de tarefas (aba Tarefas):** cada tarefa tem destino (Jarvis, Cérebro, engenheiro ou você), área, prioridade
  e estado (na fila, executando, esperando você, pausada, concluída, falhou, cancelada). Segurança e dados sempre
  passam na frente de vendas. A mesma tarefa aberta nunca é criada duas vezes. Dois processos nunca executam a mesma
  tarefa. Quando uma tarefa falha, ela volta para a fila com espera crescente, até 3 tentativas. Tarefa interrompida
  (o cron caiu no meio) volta sozinha. Tipo de tarefa sem executor conhecido falha: nunca é "adivinhado". Cada passo
  fica no histórico da tarefa, com o resultado e a evidência.
- **O que roda hoje:** a cada hora o Cérebro agenda a **conferência de saúde** (banco, IA e IA reserva, falhas de
  IA em 48 h, fila de aprovações, tarefas com falha, piloto da prospecção). Cada problema vira uma tarefa para você.
  Uma vez por dia ele **expira as sugestões do Jarvis** com mais de 14 dias sem decisão, ou substituídas por uma
  mais nova do mesmo cliente. Elas não são apagadas: aparecem como "Expirou" em Jarvis → Aprovações.
- **Memória compartilhada (aba Memória):** fato, hipótese, conclusão, preferência, procedimento, limitação, decisão
  ou erro, com fonte, confiança, validade e versões. Só entra o que alguém guardou de propósito: o que você pede ao
  Jarvis ("lembre-se que…", confiança 100), o que você ensina pela tela e o que o Cérebro concluir com evidência.
  Conversa não vira conhecimento sozinha. Toda mudança guarda a versão anterior, com "Restaurar". O que passa da
  validade vai para "Para revisar". Esquecer no Jarvis expira o item aqui. Conhecimento de um cliente (empresa)
  nunca entra no contexto da IA nem é misturado com o de outro.
- **Controles (aba Controles):** pausar o Cérebro, pausar as rotinas automáticas do Jarvis (radar, sugestões,
  concorrentes, relatório e execução da fila; o chat e os lembretes continuam) e **parada de emergência** (para os
  dois e o piloto da prospecção). Pelo Jarvis: "parada de emergência", "pausa o cérebro" e "o que o cérebro está
  fazendo?". Retomar é só pela tela. Nenhuma tarefa, rotina ou IA consegue mudar os controles nem os limites.
- **IA:** cada chamada registra provedor, falha e tempo de resposta (coluna "Tempo médio" em Custo de IA). Se a IA
  principal cair ou bater o limite, a reserva (Configurações → IA reserva) responde no lugar.
- **Limite real da hospedagem:** não existe processo ligado o tempo todo. O cron roda a cada 5 minutos, com no máximo
  cerca de 2 minutos por execução, e a fila usa até 20 s de cada execução. "24 horas" quer dizer blocos curtos a cada
  5 minutos, mesmo com o navegador fechado.

## Central de inteligência (Admin)
Funciona sem chave de IA. Com a IA ligada, o briefing fica mais detalhado.
- **Dashboard**: *briefing do dia*, *próximas ações* em ordem do dinheiro em jogo (mensalidades atrasadas, quem
  clicou "Quero este site", quem abriu a prévia, quem respondeu, clientes em risco, sites em rascunho, falhas de
  WhatsApp), *previsão de receita* para 30/60/90 dias e *saúde dos clientes*.
- **Saúde do cliente (0–100)**: uso do painel, site no ar, visitas, agendamentos/pedidos/contatos pelo site,
  pagamento em dia e recursos ligados. Mostra o risco de cancelar, o motivo, uma venda extra sugerida (domínio,
  Pix, WhatsApp) e uma mensagem pronta para chamar o cliente. Filtro por saúde em Empresas.
- **Relatórios**: funil de vendas (empresas vistas → chamadas → abriram a prévia → responderam → clientes) e previsão.
- **Prospecção que aprende**: taxa de resposta por segmento, por horário e por dia ("seus leads respondem mais
  entre 10h e 12h"). A 2ª mensagem cita o que os clientes mais elogiam nas avaliações do Google.

## Marketing com IA (Admin)
Sem chave de IA, os posts saem de um **banco de posts prontos** (8 objetivos, com arte, legenda, hashtags e
roteiro) e do objetivo **"Dados reais da sua base"**, com números verdadeiros da prospecção (ex.: "80% das
empresas de Jundiaí não têm site"). Com a IA ligada, cada post é escrito sob medida.
A IA escreve o post (título, legenda, hashtags, roteiro) e já sugere a foto e o estilo. A tela:
- gera **foto exclusiva com IA**, busca no **banco de fotos** ou usa a sua;
- monta a arte em **9 modelos** (foto + título, foto + bloco, pergunta, número gigante, impacto, lista, antes × depois,
  depoimento, oferta), **6 estilos** (Neon, Editorial, Bold, Pop, Minimal, Luxo) e **8 paletas**, com o botão
  **Variar visual** para nenhum post sair igual ao outro;
- baixa o **carrossel** completo (capa + 1 slide por item + fechamento);
- grava o **vídeo MP4 9:16** com gancho em letras gigantes, fotos em movimento e oferta no final.
- (v18) **Modelos de copy**: AIDA, PAS, Antes → Depois → Ponte, 4U, história curta, mito × verdade e lista.
- (v18) **Versões A/B/C** do título em cada post (um clique troca a arte) e **texto adaptado** para Facebook,
  LinkedIn, Status do WhatsApp e Perfil da Empresa no Google (marque as redes nos botões).
- (v18) **Calendário do mês**: 4 semanas com 3, 5 ou 7 posts por semana, pilares alternados (educativo, prova,
  dor/objeção, oferta) e progressão atrair → educar → provar → converter. "Criar" em cada linha gera o post.


### Investigações do Cérebro (migração 62)
Em **Admin → Cérebro → Investigações**, o Cérebro faz perguntas sobre o próprio negócio e responde com consultas ao banco.
Isso não usa IA, então não tem custo e cada resposta pode ser conferida.
- **Só com dado real:** uma pergunta só nasce quando há dado para respondê-la. Exemplos: ramo, vendedor ou cidade com 20 envios ou mais em 90 dias; objeção com 5 casos ou mais; 3 propostas ou mais.
- **Sem repetir:** a mesma pergunta não volta no mesmo dia ou na mesma semana. O teto é de 300 perguntas por dia.
- **Assuntos:**
  - Comercial: funil por ramo, vendedor e cidade; melhor horário, dia e fonte; pedidos para parar; tempo de resposta; prévia aberta e fechamento; objeções; propostas.
  - Interna: tabelas sem RLS, versão do banco, erros do cron, falhas e lentidão da IA, cobranças vencidas, sites em rascunho, tarefas que falham, aprovações paradas e risco de cancelamento de cada cliente.
  - Geral: o que está em alta no radar do Jarvis e tem relação com o GDS.
- **Fato, hipótese ou conclusão:** a confiança depende da amostra. Abaixo de 10 casos, a pergunta fica "sem dados" e não vira conhecimento.
- **Vira conhecimento:** a resposta validada é guardada na memória do Cérebro, com fonte e validade. A resposta da semana seguinte cria uma nova versão do mesmo conhecimento.
- **Dado de cliente fica separado:** a saúde de cada empresa fica ligada a ela e nunca entra no que a IA vê em geral.
- **Problema vira tarefa:** cada problema encontrado vai para a aba Tarefas, para você ou para o engenheiro. Exemplos: ramo que responde mas não fecha, tabela sem RLS, cron com erro, cliente em risco.
- **Rotina e limites:** o cron gera as perguntas uma vez por hora e responde até 25 a cada 5 minutos. "Investigar agora" faz o mesmo na hora. Com o Cérebro pausado, nada disso roda. Uma pergunta que dá erro 3 vezes sai da fila.
- O cron agora registra cada execução (quando, quanto tempo levou e quais rotinas deram erro). Se ele parar por mais de 20 minutos, o Cérebro avisa você.

### Política comercial da IA e preço por lead (migração 63)
- **A IA responde sozinha só o roteiro:**
  - "quem é": ela se apresenta como **assistente virtual** e nunca finge ser pessoa;
  - "quanto custa": só o **preço que você definiu para aquele lead**;
  - "o que inclui": o texto que você cadastrou;
  - pediu o link ou mostrou interesse: ela manda a prévia.
- **O resto volta para você:** proposta, fechamento, negociação e qualquer outro assunto. A IA **nunca fecha sozinha e nunca dá desconto**. As respostas automáticas são modelos fixos, então não sai valor nem promessa inventada.
- **Preço por lead:** em Prospecção → Conversas → "💰 Preço deste lead", você define a criação, a mensalidade e uma observação. "Salvar e responder o preço" já manda a resposta. Lead sem preço que pergunta o valor gera um aviso e uma tarefa "Definir o preço" na fila do Cérebro.
- **O que está incluído:** fica em Prospecção → Piloto → Vendedora IA. A oferta geral virou só referência sua: a IA não a usa para responder preço.
- **Fechamento aprovado no Jarvis:** a cobrança usa o preço de criação do lead quando houver.

### Aprovação em lote (Jarvis → Aprovações)
- Marque por tipo (por exemplo, todas as de "reativar") ou uma a uma, e clique em "Aprovar marcadas" ou "Recusar marcadas".
- Os envios saem com a mensagem sugerida, até 50 por vez e dentro do limite de 30 por dia.
- "Fechar" nunca vai em lote: é sempre uma por uma.

### Painel do Cérebro (abas Comercial, Jarvis, Engenharia, Objetivos, Linha do tempo)
Admin → Cérebro reúne os números da plataforma, sempre tirados do banco:
- **Comercial:** leads, conversas, respostas, propostas, vendas, perdidas, conversão, motivos de recusa e receita
  recorrente (escolha 7, 30 ou 90 dias).
- **Jarvis:** se está ativo, pausado ou parado; comandos, tarefas, mensagens aprovadas, integrações e histórico.
- **Engenharia:** problemas na fila do engenheiro, o que foi corrigido, os testes relatados e tabelas sem RLS.
- **Objetivos:** meta de vendas do mês e meta de receita recorrente (salve as duas ali), clientes em risco e evolução.
- **Linha do tempo:** tudo o que o Cérebro e o Jarvis fizeram num dia, com o resultado e o porquê, e o relatório do
  dia. Use as setas para ver outros dias.

### Vigia do cron (aviso quando a rotina automática para)
- Se o cron (a rotina de 5 em 5 minutos) ficar 20 minutos sem rodar, o GDS avisa você no WhatsApp de alertas, no
  máximo uma vez por hora, e abre uma tarefa no Cérebro. Quando ele volta, chega um aviso de "voltou".
- Quem percebe a parada é o Conector do WhatsApp (ou a sua visita ao painel). Com o Conector desligado e sem
  ninguém no painel, a parada só é vista quando alguém entrar.
- Duas execuções do cron ao mesmo tempo não acontecem mais (a segunda pula), e uma execução que morre no meio fica
  registrada (aba Jarvis do Cérebro).

### Engenheiro (Claude Code agendado)
- **O que ele faz:** lê as tarefas de engenharia que o Cérebro abre (cron com erro, IA lenta, tarefa falhando, banco), corrige num branch, roda os testes e relata em Cérebro → Tarefas.
- **Publicar só depois do seu "Autorizar".** Ele não aprova nada, não muda controles nem a própria chave e para com a pausa ou a parada de emergência.
- **A chave:** é gerada em Cérebro → Controles, aparece uma única vez e pode ser revogada a qualquer momento.
- Manual e instruções do agendamento: `docs/cerebro/ENGENHEIRO.md`.
### Plano com os posts prontos (v19)
- **⚡ Gerar meu plano pronto** (Admin → Marketing): escolha semana ou mês, posts por semana (3, 5 ou todo dia) e
  stories por dia. A IA monta o calendário no **melhor horário de cada formato** (Reels à noite, carrossel no almoço,
  stories de manhã/almoço/noite — médias do Brasil; o Insights do seu perfil vale mais) e cria cada item: arte com
  foto feita por IA, legenda com gancho nas primeiras 125 letras, 3–5 hashtags, roteiro e **narração** do Reels,
  stories com o adesivo certo (enquete, pergunta, quiz, link) e o **prompt para animar a foto** no Kling/Dreamina.
- O plano continua sozinho com a tela fechada (cron ou carona do conector). Cada post tem os botões **Baixar arte /
  Carrossel / Stories**, **🎬 Vídeo narrado** (MP4 com a voz), **Legenda**, **Animar no Kling**, **Postei** e
  **Refazer**; e o **ZIP com tudo** (artes, slides, stories, legendas e roteiros em pastas por dia).
- **⏰ Lembrete na hora de postar**: 15 min antes chega no seu WhatsApp a legenda pronta e o link do post.
- **Voz dos Reels**: Azure Speech grátis (500 mil caracteres/mês, vozes pt-BR) em Configurações → Voz dos vídeos.
  Sem ela, usa a voz grátis do Puter no navegador.
- **Vídeo com IA de verdade**: não existe API grátis confiável hoje (Veo, Seedance etc. são pagos). O caminho grátis:
  baixe a capa, cole o prompt pronto em klingai.com → Image to Video (créditos grátis por dia).
- O quadro **⚡ IAs do marketing** mostra o que já está ligado e o passo a passo do que falta.

### Instagram e TikTok conectados: posta sozinho e comentário vira cliente (v20)
- **Conexão oficial e grátis** (Admin → Marketing → 🔗 Instagram e TikTok), sem senha e sem robô:
  - **Instagram**: "Instagram API com login do Instagram" da Meta. Precisa de conta **profissional**; não precisa de
    Página do Facebook. Cadastre a sua conta como **Testadora do Instagram** no seu app: assim ela publica sem a
    análise da Meta. A tela mostra o endereço de retorno, o webhook e o token para copiar.
    **Apps novos da Meta (2026)** não têm mais o "login do Instagram" (dá "Invalid platform app"): use o
    **API setup with Unified login** (pede um portfólio empresarial grátis) e cole o ID do app, a chave secreta
    (Configurações → Básico) e a **Identificação da configuração**. Aí o login passa pelo facebook.com e tudo usa o
    graph.facebook.com; se a conta tiver Página ligada, o direct sai pela Página.
  - **TikTok**: "Content Posting API". Sem a auditoria do TikTok, post direto sai **privado**; por isso o padrão é
    **rascunho no app** (chega com a legenda; você põe uma música em alta e publica com 1 toque). Depois de auditado,
    troque para "Postar direto".
- **🤖 Postar sozinho**: o navegador desenha as artes em JPEG e grava o vídeo do Reels, sobe tudo para
  `uploads/mkt/` e o cron (ou a carona do conector, ou a rotina do painel) publica na hora do plano:
  Post, Carrossel (até 10), Reels (MP4) e Stories no Instagram; Reels e Carrossel (modo foto) no TikTok.
  Stories com enquete/pergunta/quiz/link não existem na API: esses continuam no lembrete do WhatsApp.
  Se algo não puder sair sozinho (ex.: vídeo WebM no Instagram), chega o aviso para postar à mão. Trava no banco
  impede postar o mesmo post duas vezes. **🚀 Postar agora** publica na hora (e refaz o que deu erro).
- **Cada post tem uma meta**: 🔥 **Viralizar** (feito para ser MANDADO para outro dono de negócio e salvo — envios
  e tempo assistido são o que o Instagram mais usa para mostrar a quem não te segue) ou 🎯 **Trazer cliente**
  (termina com "Comente QUERO que eu te mando…"). Nota de 0 a 100 antes de postar, com o que falta para chegar a 100
  (gancho curto, 1ª linha até 125 letras, sem link na legenda, 3–5 hashtags, termos de busca, chamada certa).
- **🎯 Comentário vira cliente** (webhook `api/instagram_webhook.php`, assinado pela Meta): quem comenta a palavra-chave
  (ou "quanto custa", "preço", "tenho interesse"…) recebe na hora a **resposta privada no direct** com a sua oferta e o
  link do seu WhatsApp, e uma resposta curta no comentário. Se a pessoa responder no direct, a IA continua a conversa
  (24 h, regra da Meta); se mandar o número, vira **prospect quente na Prospecção** e você recebe o aviso.
- **Métricas que ensinam a IA**: 1 dia depois de cada post o Insights traz alcance, envios, salvos e comentários; a
  "nota real" (por 100 contas alcançadas) monta o ranking **🏆 O que funcionou**, e a IA usa os melhores e os piores
  para planejar o próximo plano. O topo da tela mostra o placar dos últimos 30 dias (posts, alcance, envios+salvos, leads).
- Política de privacidade pública em `/privacidade.php` (a Meta pede para ativar o app).

### Fotos para os sites e para o marketing (v18)
- **O plano grátis do Google Gemini não gera mais imagem** (só com faturamento ativo) e o **Pexels pausou as chaves
  novas** (set/2026). Por isso:
- **Fotos com IA grátis: Cloudflare Workers AI** (FLUX, cerca de 200 fotos por dia, sem cartão). Em Configurações →
  Fotos exclusivas: crie a conta em dash.cloudflare.com → AI → Workers AI → Use REST API, copie o *Account ID* e crie
  o token. Reserva: **Pollinations** (chave `sk_` grátis em enter.pollinations.ai). No modo automático a plataforma
  tenta um por um até gerar — se acabar a cota do dia de um, o próximo assume — e recorta no formato do post.
- **Banco de fotos**: **Openverse sem chave** (domínio público), **Pixabay** e **Unsplash** com chave grátis. Quem já
  tem chave do Pexels continua usando. O botão "Testar" em Configurações mostra quem respondeu.
- Reserva no navegador: **Gerar no navegador (Puter)** no Marketing (pede um login grátis do Puter na 1ª vez).

## Mercado Pago: cobrança das assinaturas sem baixa manual
- **Configurar (uma vez):** Admin → Configurações → Pagamentos tem o passo a passo: criar a aplicação (Checkout Pro) em
  mercadopago.com.br/developers, ativar as credenciais de produção, colar o **Access Token** (`APP_USR-…`), cadastrar o
  webhook `https://SEU-DOMINIO/api/mercadopago_webhook.php` (evento Pagamentos) e colar a **Assinatura secreta**.
  O botão **Testar Mercado Pago** confere a conta.
- **Link de pagamento** (Pix, cartão ou boleto) em cada cobrança do Financeiro, com "Mandar link" no WhatsApp.
- **Vendedora IA:** com o "Valor da 1ª cobrança" preenchido no Piloto, a mensagem de fechamento já leva o link. O botão
  "Fechou! Virar cliente" também gera o link (valor do plano escolhido ou da oferta).
- **Pagou → ativa sozinho:** o webhook (assinatura HMAC conferida) avisa, a plataforma confere o pagamento na API, dá
  baixa, ativa a empresa, avança o vencimento e avisa você e o cliente no WhatsApp. Se o webhook falhar, a rotina
  (cron ou carona do conector, a cada 10 min) procura os pagamentos aprovados. Baixa nunca acontece 2 vezes.

## Central de prospecção (Admin → Prospecção de clientes)
- **🤖 Vendedora IA** (Piloto → "A IA vende sozinha"): conversa no WhatsApp até fechar — garante que o dono viu a
  prévia, pergunta o que achou, mostra 1 benefício do ramo, usa a **oferta de entrada** (campo no Piloto), trata as
  objeções e fecha. Quando ele aceita, **cria a empresa e o site sozinha** e manda o link, o login, **como pagar**
  (campo "Como o cliente paga") e o link de indicação. Teto de respostas por lead configurável (padrão 12).
- **🧪 Tom testado**: cada lead recebe um tom (vizinho que ajuda, consultor ou direto); depois de 8 leads por tom a IA
  usa mais o que mais fecha e segue testando 20% das vezes. O placar aparece no Piloto.
- **🎁 Indique e ganhe**: cada cliente tem um link (`/indica/CODIGO`) no painel dele, com botão para mandar no
  WhatsApp. O indicado preenche e vira lead quente na Prospecção ("🎁 Indicação de …"). Quando o indicado faz o
  **primeiro pagamento confirmado** (Mercado Pago ou "Marcar pago" no Financeiro), quem indicou ganha **+1 mês grátis**
  automático, uma vez só, e recebe o aviso no WhatsApp. Não contam para prêmio: o número da própria empresa, número que já
  é cliente e número com quem o GDS já tinha falado (aparece "sem prêmio: …" no lead). Quem indicou e foi cancelado ou
  suspenso não ganha.
- **Financeiro → Conciliar**: cobranças vencidas há mais de 3 dias aparecem num quadro. O GDS não presume pagamento:
  dê baixa no que foi pago por fora ou cancele o que não será cobrado. A baixa manual é à prova de clique duplo e fica
  registrada no histórico financeiro.
- **Rampa da prospecção com o seu OK**: o teto diário (30 → 60 → 120 → 200) só **sobe** quando você aprova a pergunta em
  Admin → Cérebro; **desce** sozinho quando há recusas, quedas do conector ou falhas.
- **🎉 Fechou! Virar cliente** (no cartão do lead e na conversa): em 1 clique cria a empresa com o que o Google trouxe
  (nome, ramo, WhatsApp, telefone, endereço, horário de funcionamento → agenda, logo/cor, fotos e avaliações reais), o
  acesso do dono (login e senha provisória para mandar no WhatsApp), os serviços do ramo e o site publicado com a mesma
  cara da prévia. O site mostra a nota do Google (ex.: 4,7 · 86 avaliações) até juntar avaliações próprias. O lead vira
  "Fechado" e as mensagens da cadência param.
- **Caçada em massa**: marque vários segmentos (ou o atalho "os que mais compram site", ou todos) e várias cidades/bairros
  (um por linha). Com o Google, cada região é dividida em quadrantes (grade 2×2, 3×3, 4×4) para passar do limite de 60
  resultados por busca. A tela mostra antes quantas buscas serão feitas, roda com barra de progresso e, se você fechar,
  continua sozinha pela rotina automática (cron). Empresas repetidas são juntadas.
- **Só oportunidades**: quem tem site próprio fica guardado apenas para comparar; quem só tem Instagram/Facebook/Linktree
  é lead. Cada lead tem pontuação de 0 a 100 (🔥 quente, 🌤 morno, ❄ frio).
- **Prévia do site pronta para cada empresa** (`/previa/CODIGO`): o site do negócio montado na hora, com a identidade do
  ramo, o nome, as fotos e as avaliações reais do Google e o horário. A mensagem leva o link. A página não aparece no Google.
- **Alertas**: quando o dono abre a prévia, você recebe um aviso no WhatsApp e o lead sobe para o topo da fila; se ele
  clicar em "Quero este site", vai para Negociando e abre uma conversa com você. Robôs e você mesmo não contam.
- **Raio-X da concorrência** na mensagem: "Das 20 empresas de barbearia que encontrei aqui em Moema, 8 já têm site
  próprio" (dados reais das caçadas).
- **Fila de hoje (modo sprint)**: primeiro quem abriu a prévia, depois os retornos do dia e os novos mais quentes. Um
  clique abre o WhatsApp com a mensagem pronta e passa para o próximo. Cadência de 3 toques (abertura, dia 2, dia 5) com
  meta diária (padrão 25) para não bloquear o seu número.
- **Copiloto de objeções**: cole a resposta do cliente ("quanto custa?", "já tenho Instagram") e a IA sugere 2 respostas.
- **Mapa** das oportunidades, **funil por segmento** (onde vale caçar mais) e exportação para planilha.
- Configure em **Mensagens e alertas**: as 3 mensagens, o seu WhatsApp para os alertas, o limite diário e se traz fotos e
  avaliações do Google (custa um pouco mais por busca na API do Google).
- Chave: **Places API (New)** no Google Cloud, em Admin → Configurações → Mapas. Sem chave, usa o OpenStreetMap (grátis).

### Abordagem que faz o dono responder (em vez de "não, obrigado")
- A **1ª mensagem não tem link**: se apresenta (seu nome em Prospecção → Mensagens), mostra que você olhou a
  empresa e pede permissão para mandar a demonstração, ou faz uma pergunta fácil. Nunca diz "vocês não têm site".
- Duas versões da abertura (**teste A/B**). A tela mostra qual recebe mais respostas.
- **Respostas prontas** em cada lead: "Pode mandar" (vai o link), "Já tenho site", "Quanto custa?", "Quem é você?",
  "Agora não" e "Não tenho interesse". Elas abrem o WhatsApp com o texto e já anotam que ele respondeu.
- **Verificação de site antes de chamar**: confere o perfil do WhatsApp da empresa (o número tem WhatsApp? tem
  site ou Linktree no perfil?) e domínios com o nome dela. Quem já tem site sai da fila sozinho. Para olhar
  no Google ou no Instagram, use os botões 🔎 e 📸. A conferência do WhatsApp usa o número da plataforma
  conectado (Admin → WhatsApp).
- A **prévia usa a cor e o logo da empresa** (foto do perfil do WhatsApp, cor no nome ou cor das fotos do Google).

### Piloto automático e conversas (v18)
- **🤖 Piloto automático**: a plataforma manda a cadência sozinha pelo WhatsApp dela (Admin → WhatsApp → número da
  plataforma), no horário e nos dias escolhidos nos botões, uma mensagem por vez com intervalo aleatório. A IA escreve
  uma mensagem diferente para cada empresa (ou usa os seus modelos). Tudo fica registrado na prospecção.
- **Proteção do número**: aquecimento (10/dia na 1ª semana, 18, 28, 40…), limite por hora, só números conferidos no
  WhatsApp, nunca 2 vezes no mesmo dia para a mesma pessoa, nunca para quem já é cliente, para na hora quando a pessoa
  responde e tira da lista (com um "combinado") quem pede para parar. **Pausa sozinho** se muita gente pedir para parar,
  recusar, ou se 3 envios seguidos falharem — e avisa no seu WhatsApp. O WhatsApp não tem limite "seguro" oficial para
  contato frio: os freios diminuem o risco, não zeram. Use um chip só para a prospecção.
- **Perfis de risco** (botões no topo do piloto): 🧭 **Automático** (começa no Seguro e passa para o Equilibrado
  sozinho quando o número está saudável; volta se piorar), 🛡 **Seguro** (dias úteis, comercial, 8–15 min, até 40/dia),
  ⚖ **Equilibrado** (seg–sáb 8h–19h, 4–10 min, até 70/dia), 🔥 **Agressivo** (todo dia das 8h às 20h, 2–5 min,
  pausa por recusas como os outros) e ✋ **Personalizado**. Desde 2026-12-15 **nenhum perfil roda de madrugada**: todo
  envio automático respeita a janela comercial (8h–20h) e o **teto da rampa de aquecimento** (30 → 60 → 120 → 200 por
  dia; sobe só com o número saudável, sem falhas e sem quedas do conector, depois de 3 dias no degrau, e desce com
  sinal de risco). O WhatsApp não publica um número "seguro" por minuto ou por hora para contato frio:
  o que derruba o número são bloqueios e denúncias, texto igual para muitos e número novo disparando. Quem pede
  para parar sempre sai da lista (LGPD), em qualquer perfil.
- **💬 Conversas**: as respostas que chegam no número da plataforma aparecem com a **leitura da IA** (interessado,
  pediu o link, preço, já tem site, não quer…), o funil se move sozinho e vêm 2 respostas sugeridas. Responda pela
  plataforma com um clique, ou ligue "A IA responde sozinha" (casos simples, até 2 vezes por lead, com atraso humano).
- As respostas chegam pelo **Conector GDS v18** (atualize a pasta `whatsapp-conector` no celular/computador). Com
  WhatsApp em servidor (Evolution API ou conector em servidor), configure o webhook mostrado na aba Piloto
  (`/api/whatsapp_receber.php`).
- Para volume grande e oficial: API da Meta (WhatsApp Cloud) com modelo aprovado — cerca de R$ 0,30 a R$ 0,40 por
  mensagem de marketing no Brasil.

### Mandar a 1ª mensagem para quem nunca recebeu
Na Prospecção → aba "⚡ Fila de hoje", o botão **"✉ Só quem nunca recebeu mensagem"** mostra (com o total) só os leads
com WhatsApp que ainda não receberam nenhuma mensagem — inclusive quem você só ligou —, sem os retornos do dia 2 e do
dia 5, até 300 por vez: quem clicou em "Quero este site" e quem abriu a prévia primeiro, depois os mais quentes. É o
mesmo "Enviar e próximo" de sempre (a 1ª mensagem sem link, com o teste A/B). Na aba Leads há o filtro
"Nunca recebeu mensagem". Para mandar sozinho, com intervalo e limite por dia, use o Piloto automático.

## Vendedores — equipe de vendas (Admin → Vendedores, migração 58)
Para quem contrata gente para vender sites. Cada vendedor tem **login próprio** (papel `vendedor`) e entra pelo
mesmo app GDS (ou pelo site); o login leva direto para a **Área do vendedor**.
- **Admin → Vendedores:** criar o acesso (a senha aparece uma vez para você enviar), ativar/desativar, gerar senha
  nova, comissão individual (vazio = padrão), "Liberar leads" (devolve à plataforma os leads que ele não está
  negociando) e as **Regras de venda**: taxa mínima de criação (piso **R$ 1.000**), plano mínimo (piso
  **R$ 100/mês**; o valor pode ser maior, nunca menor), comissão do vendedor (padrão **50% da criação**; a mensalidade fica com a plataforma) e buscas
  por dia.
- **Vendas:** cada venda nasce "Aguardando o cliente pagar". Quando o cliente pagar a criação, toque em
  **Cliente pagou** (a comissão é liberada para o vendedor); depois de pagar o vendedor, **Paguei a comissão**.
  Os cartões mostram a sua parte no mês, quanto os clientes devem de criação e quanto há de comissão a pagar.
- **Área do vendedor** (só os dados dele, nada do financeiro da plataforma):
  - **Início e ganhos:** comissão do mês, liberada, esperando o cliente pagar, já recebida; simulador "quanto você
    quer ganhar?" (sites × valor da criação); tabela de preços; para chamar hoje; minhas vendas.
  - **Meus leads:** busca negócios sem site por tipo e cidade (quem ele achar e ninguém chamou fica reservado só
    para ele); botão **Chamar no WhatsApp** com a mensagem pronta no nome dele; **Mandar a prévia**; situação,
    lembrete de retorno, anotações e **Fechei a venda** (valor ≥ taxa mínima e plano ≥ plano mínimo, conferidos no
    servidor) — cria o site e o acesso do cliente na hora e mostra o login para ele entregar.
  - **Jarvis do vendedor:** o mesmo Jarvis de voz, como copiloto de vendas: "como estou?", "quem eu chamo hoje?",
    "quanto já ganhei?", "quanto ganho se fechar 10 sites?", "qual a taxa mínima?", "o cliente achou caro"
    (respostas para objeções). Sem IA e sem custo.
- Lead de vendedor nunca é chamado pelo piloto automático nem entra nas listas/aprovações do seu Jarvis.

### Kit de vendas do vendedor (Área do vendedor → Kit de vendas e Modo apresentação)
Ferramentas para o vendedor vender e apresentar, sem precisar de IA:
- **Kit de vendas** (`vendedor/kit.php`), em abas:
  - **Roteiros:** passo a passo para WhatsApp, ligação e visita, perguntas para descobrir a dor, técnicas de fechamento, pós-venda e o que o site faz para cada tipo de negócio (agendamento, pedidos, orçamento).
  - **Objeções:** 18 respostas prontas ("está caro", "vou pensar", "já tenho Instagram", "preciso falar com o sócio"…). Cada uma traz a pergunta para seguir a conversa. Tem busca e botão de copiar.
  - **Mensagens:** 14 modelos (primeiro contato, prévia, retomadas, visita, proposta, última tentativa, boas-vindas, indicação…). Ao escolher um lead, os modelos já saem com o nome do negócio e o link da prévia, com botão para abrir no WhatsApp.
  - **Calculadora:** em quanto tempo o site se paga com os números do cliente, e quanto o vendedor ganha nessa venda.
  - **Checklist:** o que preparar antes da visita. Fica salvo no aparelho.
  - **Metas:** meta de vendas do mês e de contatos por dia, com o ritmo necessário. Mostra a posição no ranking do mês, sem nomes de outros vendedores.
- **Modo apresentação** (`vendedor/apresentar.php?id=LEAD`): slides em tela cheia para mostrar ao dono do negócio. Mostra a nota e as avaliações reais do Google, perguntas, a prévia, os benefícios do ramo, a conta do retorno, o preço, como funciona e o próximo passo. Passa com as setas ou deslizando o dedo. O botão "Objeções" abre as respostas sem sair da apresentação. Sem lead, abre a versão geral, em que se escolhe o tipo de negócio.
- **Proposta** (`vendedor/proposta.php?id=LEAD`): proposta pronta para imprimir, salvar em PDF, copiar ou mandar no WhatsApp. O servidor não aceita criação abaixo da taxa mínima, e o plano tem de ser um dos que o vendedor pode oferecer.
- **Em cada lead** há os botões Apresentar, Proposta e Mensagens prontas. Em "Meus leads", o botão **Rota de visitas de hoje** abre no Google Maps o trajeto pelos leads do dia (até 10 paradas).
- **No Início** aparecem a dica do dia e a barra da meta.
- **Jarvis do vendedor:** também responde às novas objeções do kit.
- **Segurança:** todas as telas usam `exigir_login('vendedor')`, e o lead é sempre conferido com `vend_lead()`. Os testes confirmam que o V1 não vê os leads do V2.

## Jarvis — assistente do dono (Admin → Jarvis, migração 50)

- **Jarvis Pro (sem IA, mais de 16 mil comandos):** a aba **Comandos** mostra tudo o que ele faz na hora, sem gastar IA.
  A conta soma cada combinação distinta que ele entende:
  - **Perguntas sobre os números:** 61 métricas × 26 períodos × valor, comparação com o período anterior, quebras
    (por plano, cidade, segmento, vendedor, cliente…) e evolução dia a dia/semana a semana/mês a mês. Ex.: "leads novos
    por cidade nos últimos 30 dias", "compare os pedidos desta semana com a passada", "top 5 cidades em leads".
  - **Mexer na plataforma (pede "sim" antes):** suspender/reativar cliente, publicar ou tirar o site do ar, limpar cache,
    trocar plano, prorrogar vencimento, mandar mensagem no WhatsApp, mudar situação/adiar/anotar/passar lead para
    vendedor, ativar vendedor, liberar leads, aprovar todas, ligar/desligar piloto, radar e IA, mudar metas e limites.
    **"Desfazer"** volta a última ação. A ação fica guardada no servidor: o navegador não consegue trocá-la.
  - **Nele mesmo:** "seu nome agora é Sexta-feira", "seja mais direto", "fala mais devagar", "voz mais grave", "troca a
    voz", "voz feminina", atalhos ("quando eu disser bom dia equipe, faça resumo") e lembretes ("me lembra amanhã às 9
    de ligar para o João" — chega no WhatsApp de alertas pelo cron; se a tela estiver aberta, ele também fala).
  - **Abrir telas** ("abrir o financeiro", "abre o cadastro da Pet Feliz") e **utilitários**: calculadora, %,
    descontos, parcelas com juros, margem/markup, conversões de unidade, feriados e datas comerciais, CPF/CNPJ, senha,
    sorteio, link de WhatsApp.
  - Só o dono (admin) e o WhatsApp do dono têm esses poderes; o Jarvis do vendedor nunca vê números da plataforma.
- **Entende a intenção, não a frase decorada:** cada pessoa fala de um jeito. Antes de desistir (ou de gastar IA), ele
  tira o que não muda o pedido ("você pode", "por favor", "aí"), troca sinônimos ("bloqueia" = suspender, "grana" =
  dinheiro, "coloca o site no ar" = publicar, "manda um zap" = mensagem), entende reclamações ("tá falando muito
  rápido" → mais devagar) e compara a frase por semelhança com tudo o que sabe fazer (mesmo radical, erro de digitação
  ou de voz). Se tiver certeza, faz; se ficar em dúvida, pergunta "Você quis dizer…?" e, no "sim", **aprende** a frase
  para as próximas vezes (aparece em "meus atalhos"). Ações continuam pedindo confirmação.
- **Voz melhor:** prefere as vozes naturais do aparelho, tom ajustável (Ajustes ou "voz mais grave"), entende o nome
  dele mesmo quando o reconhecimento erra ("jarbas", "javis"), escolhe a melhor entre 3 interpretações do que você
  falou e lê datas, horas, porcentagens e valores como uma pessoa ("3 de dezembro às 9 horas", "15 por cento").
Assistente pessoal com tela HUD (estilo Homem de Ferro), conversa por texto e **voz do navegador** (microfone e resposta
falada, sem custo; funciona no Chrome e no Android). Princípio: **sem IA primeiro**.
- **Conversa por voz (estilo Homem de Ferro):** a aba Conversa é um palco, não um chat. Ao tocar em "Ligar o Jarvis"
  ele se apresenta falando (saudação pela hora, como está a plataforma e o que precisa de atenção) e pergunta o
  próximo passo; responda "sim", "pode", "manda" ou "agora não" — por voz ou pelos botões. Núcleo animado que reage à
  fala, legenda ao vivo, cartões holográficos com os números, conversa contínua (ele volta a ouvir depois de
  perguntar), **Espaço** para falar e **Esc** para calar, palavra de ativação opcional ("Jarvis, …"), conversa social
  sem gastar IA (obrigado, quem é você, que horas são, tchau…). O histórico em texto fica em **Registro** (chat de
  apoio), onde também se escolhe a voz do aparelho. As vozes disponíveis variam por celular/computador.
- **Comandos que respondem na hora, sem gastar IA**, com os dados reais da plataforma:
  - "Como estamos?" (resumo do dia e prioridade);
  - "Quanto entrou este mês?" (recebido, recorrente, previsão);
  - "Quem cobrar?" (mensalidades atrasadas);
  - "Leads quentes";
  - "Clientes em risco";
  - "Sites em rascunho";
  - "Como está o WhatsApp?";
  - "Ajuda".
- **Memória:** "lembre-se que …" guarda o que você disser (aba Memória, onde também dá para apagar).
- **Histórico:** registra tudo o que ele fez.
- **Ajustes (tudo configurável):**
  - nome do assistente (aparece no menu);
  - como ele chama você (ou diga "me chame de …");
  - jeito de falar (Homem de Ferro, parceiro, consultor);
  - voz e velocidade;
  - IA "só quando precisar" ou "nunca", com limite de chamadas por dia.
- **IA:** só é usada no que os comandos não cobrem e dentro do limite. Quando o limite acaba, ele continua
  funcionando pelos comandos e avisa.
- **Radar de tendências VIRAIS (etapa 2, migração 51; virado para vídeo viral em 2026-12), sem IA e sem custo:**
  - Não é radar de notícia: procura assunto de tecnologia com chance de **viralizar em vídeo com o público geral**.
    Notícia de bastidor (empresa lançou modelo, investimento, mercado) cai para o fim e vem marcada "assunto de
    bastidor", porque só interessa a quem trabalha com tecnologia.
  - Fontes: YouTube em alta no Brasil, geral e Ciência e tecnologia (o que **já** está viralizando; opcional, com chave
    gratuita do Google Cloud em Jarvis → Ajustes), Google Trends (Brasil e EUA), Google Notícias (busca de virais por
    nicho) e 5 **formatos que costumam viralizar** por dia, em rodízio (ex.: "Funções escondidas do WhatsApp…"), para
    sempre haver o que gravar. O Hacker News saiu (público de programador). O Reddit bloqueia servidores.
  - Número de cada item = **potencial viral**: público amplo (WhatsApp, celular, Pix, Instagram…) + gatilhos (medo de
    golpe, segredo, utilidade na hora, surpresa, polêmica, teste/comparação, mudança que afeta todo mundo) + o que já
    está em alta, menos assunto de bastidor. Fora de tecnologia aparece só como contexto.
  - Cada item vem com **Ângulo** (o vídeo, já virado para o público geral), **Formato** e **Por que pode viralizar**.
    "Criar roteiro deste vídeo" usa o ângulo como tema.
  - Nichos padrão: Celular e apps, IA que impressiona, Golpes e segurança, Redes e trends, Gadgets e curiosidades,
    Dinheiro na internet. Quem tinha os nichos antigos (negócios/marketing) gravados passa para os novos sozinho.
  - Aba **Radar de tendências**: filtro por nicho e botão "Atualizar agora". Atualizar no mesmo dia não desliga mais os
    roteiros da tendência de origem.
  - Comando "radar" ou "o que está em alta?" na conversa.
  - **Resumo da manhã:** todo dia no horário escolhido (padrão 7h30), pelo `cron.php`: os 5 vídeos com mais chance de
    viralizar. Vai para a conversa e para o WhatsApp de alertas.
  - Os nichos são editáveis em Ajustes (nome + palavras em botões, até 6).
- **Roteiros (etapa 3, migração 52):**
  - Pacote completo por formato:
    - Reels/TikTok (15–30, 30–60 ou 60–90 s), com 3 ganchos e cenas com tempo, fala, texto na tela e o que mostrar;
    - Carrossel (7 slides);
    - Stories (5, com enquete, quiz e pergunta);
    - YouTube longo (capítulos).
    Todos vêm com legenda, hashtags, capa, áudio sugerido e chamada ("Comenta QUERO…").
  - Todo roteiro segue a **estrutura de vídeo viral**: gancho nos 2 primeiros segundos (sem "oi, gente"), promessa que
    segura até o fim, demonstração na tela, virada/surpresa e fechamento pedindo comentário e compartilhamento.
    Público padrão: quem usa celular e redes sociais todo dia (público geral, não especialista).
  - **Sem IA:** estrutura viral preenchida com o tema; os trechos entre [colchetes] são o que você vai mostrar.
  - **Com IA** (se permitida e dentro do limite): mesmo formato e mesmas regras do viral, no seu estilo (usa a memória);
    tema de bastidor vira o efeito no dia a dia ou um teste prático, sem inventar fatos.
  - Também há "Melhorar com IA".
  - Pedido pela aba **Roteiros**, pelo botão "Criar roteiro" de cada tendência do radar, ou na conversa:
    "roteiro de reels/carrossel/stories/youtube sobre …".
  - **Aprovar** coloca o roteiro **pronto** no plano de marketing "Roteiros do Jarvis" (próximo dia livre, 19h),
    sem gastar IA de novo. Recusar fica registrado para o aprendizado.
  - Público dos roteiros: Ajustes.
- **Ações com aprovação (etapa 4, migração 53):**
  - A cada hora (cron) o Jarvis prepara, pelos dados reais e sem IA:
    - cobrança de mensalidade atrasada (com o link de pagamento, quando existe);
    - chamar o lead quente (pediu o site ou abriu a prévia);
    - ajuda ao cliente em risco alto (a mensagem da Central de inteligência);
    - lembrete para quem paga e está com o site em rascunho.
  - Aba **Aprovações (N)**: você edita a mensagem e toca em "Aprovar e enviar" (WhatsApp da plataforma). Sem
    WhatsApp configurado, ele deixa o link pronto ("Abrir no WhatsApp").
  - Nada sai sem aprovação, no máximo 30 envios por dia, sem envio duplo.
  - Lead aprovado é marcado como contatado.
  - Na conversa: "o que tem para aprovar?". No resumo da manhã: quantas ações esperam você.
  - **Alertas automáticos** no seu WhatsApp (no máximo a cada 6 h): conector de WhatsApp desligado e erro de
    atualização do banco. Pagamento recebido e lead quente a plataforma já avisa.
- **Aprendizado e resultados (etapa 5):**
  - Aba **Resultados**:
    - relatório da semana;
    - **vendas que o Jarvis ajudou** (leads chamados que viraram cliente, cobranças pagas depois do lembrete e
      valor recuperado);
    - o que ele aprendeu;
    - **placar das trends** (tendência → roteiro → post → resultado real no Instagram).
  - Aprendizado sem IA: nichos com roteiros aprovados sobem até +15 pontos no radar; recusados descem até −15. O
    formato que você mais aprova vem marcado no formulário.
  - **Relatório semanal** aos domingos, no horário do radar (conversa + WhatsApp). Desliga em Ajustes.
  - Na conversa: "resultados" ou "o que funcionou?".
- **Jarvis no WhatsApp e concorrentes (etapa 6, migração 54):**
  - Ligue em Ajustes ("Responder pelo WhatsApp"). Ele só obedece aos seus números (os mesmos dos alertas:
    Marketing e Prospecção). Mensagens de outros números seguem para a prospecção, como antes.
  - Por **texto**: os mesmos comandos da conversa ("resumo", "o que tem para aprovar?", "radar"…).
  - Por **áudio**: precisa do conector do WhatsApp **1.4.0** (ele baixa só os áudios do dono, até 3 MB). A
    transcrição usa o Google Gemini e conta no limite diário de IA; sem chave ou sem cota, ele pede o texto.
  - Aba **Concorrentes** (até 20): todo dia, depois do horário do radar, abre o site de cada um (com a mesma
    proteção do Analisador de Sites) e procura notícias com o nome; avisa o que mudou: título, seções, preços,
    texto, site fora do ar, notícia nova. Sem IA, sem custo. Botão "Verificar agora". Instagram de terceiros fica
    só como atalho (não há leitura gratuita oficial). Na conversa: "concorrentes".
- **Jarvis Vendas (etapa 7, migração 56):** aba **Vendas** do Jarvis, sem IA e sem custo.
  - **Funil de 30 dias** (lead → chamado → abriu a prévia → respondeu → proposta → cliente), **previsão do mês**,
    **melhor dia e horário** para chamar (pelo histórico de respostas) e **conversão por nicho e por cidade**.
  - **Lista do dia**: os 10 leads com mais chance ainda não chamados; "Preparar" põe a 1ª mensagem (com a prévia)
    na fila de Aprovações. **Quem sumiu**: chamados há 7 dias sem resposta.
  - A cada hora o Jarvis põe em Aprovações: follow-up do passo 2 e 3 (quando o piloto automático da Prospecção está
    desligado), **reativação** de leads frios (30 dias, uma vez por mês) e **fechar** quem aceitou a proposta
    (cria a empresa, o site e o link do Mercado Pago). Nada sai sem você aprovar.
  - **Simulador de preço e desconto**, com o preço mínimo que você define, e **respostas prontas para objeções**.
  - Ajustes da aba: meta de vendas do mês, preço mínimo e **termos do serviço** (use {valor}, {plano}, {ciclo}).
  - Comandos: "como estão as vendas?", "lista do dia", "quem sumiu?", "cliente disse que tá caro",
    "roteiro de ligação para X", "caçar barbearias em Itu", "simular 99 com 10% de desconto".
  - **Proposta vira contrato**: a página da proposta mostra os termos e pede nome completo, CPF/CNPJ (opcional) e
    "li e concordo". Ficam gravados o nome, o documento, o IP, o aparelho, a data e uma cópia dos termos.
- **Jarvis Dinheiro (etapa 8, migração 57):** aba **Dinheiro** do Jarvis, sem IA.
  - Quanto **entrou na semana e no mês**, quanto falta receber, **comparação com o mesmo período do mês passado** e
    aviso no WhatsApp quando a receita cai mais que o limite (padrão 15%, no máximo 1 por semana).
  - **Despesas** pelo painel ou pela conversa ("gastei 50 de anúncio", "paguei 29,90 da Hostinger por mês"), com
    categoria descoberta sozinha (hospedagem, IA, anúncio, ferramentas, outros) e **custos fixos** que contam todo
    mês (desligar um custo fixo não muda os meses passados).
  - **Lucro do mês**, gráfico de 6 meses, **previsão de caixa de 3 meses**, **lucro por cliente** e **por plano**.
  - **Preço sugerido por nicho e por cidade**, **simulador de reajuste** ("e se eu subir 10%?") com quem pode sair,
    e **clientes pagando abaixo da tabela**.
  - **Régua de cobrança** na aba Aprovações: lembrete 3 dias antes, no dia, cobrança 3 e 7 dias depois e proposta
    de negociação (prazo ajustável), com o link do Mercado Pago quando configurado. **Segunda via** pela conversa:
    "manda a segunda via da Barbearia X". Nada é enviado sem aprovação.
- **Jarvis faz qualquer coisa** (`includes/jarvis_qualquer.php`): quando nenhuma regra reconhece o pedido, ele (1) responde de fontes abertas sem IA e sem chave: tempo e previsão (Open-Meteo; "minha cidade é…" grava a cidade), cotação de dólar, euro, libra, peso argentino, bitcoin e ethereum (AwesomeAPI) e "quem foi / o que é" (Wikipédia em português); (2) com IA ligada, a IA traduz o pedido em até 3 comandos que o Jarvis já sabe (passando pelo mesmo roteador, com as mesmas permissões e o "sim" para ações perigosas) ou responde falando; (3) sem IA, abre a pesquisa no Google no notebook. Endereços trocáveis nos testes por `GDS_WIKI_BASE_URL`, `GDS_METEO_BASE_URL`, `GDS_GEO_BASE_URL`, `GDS_COTACAO_BASE_URL`.
- **Jarvis no GDSOS (notebook), sem tabela nova** (`includes/jarvis_os.php`, tela `admin/jarvis_painel.php`):
  - **Agenda do dono**: "marca reunião com o João amanhã às 15h", "tenho dentista sexta às 10h30", "o que eu tenho
    amanhã?", "minha agenda da semana", "próximo compromisso", "desmarca a reunião" e "remarca… para…" (pedem
    confirmação). Aviso no WhatsApp de alertas 30 minutos antes e alerta de choque de horário.
  - **Metas do ano**: "crie a meta do ano" (ele pergunta o número; em dezembro cria para o ano seguinte). Clientes
    novos, faturamento, vendas, leads contatados, propostas aceitas, ligações e recorrente são medidos sozinhos pela
    plataforma; outras metas ("ler 12 livros") avançam por voz ("soma 1 na meta livros"). Mostra % e ritmo esperado.
  - **Painéis montados por voz**: "cria um painel agora com a minha agenda" monta do zero e abre. 11 quadros
    (relógio, agenda, metas, lembretes, caixa, cobranças, leads, clientes, vendas, anotações, notebook), atualizam a
    cada minuto, tela cheia e botões para pôr, tirar, mover, renomear e apagar.
  - **Horário ao chamar**: ao ouvir "Jarvis" ele diz a hora antes de responder ("para de falar o horário" desliga).
  - **Notebook**: com a ponte `gdsos-ponte/` instalada (veja o LEIA-ME dela), abre programas, sites e pastas, mexe
    em som, brilho, Wi-Fi, Bluetooth, modo noite, música, tira print, bloqueia, mostra o estado do aparelho, desliga e
    reinicia (com confirmação). A ponte escuta só em 127.0.0.1, exige pareamento e executa só uma lista fechada.
  - **Rotinas** (`includes/jarvis_rotinas.php`): uma frase faz até 8 coisas. Prontas: modo trabalho, foco, reunião,
    apresentação, descanso e fim do dia; o dono cria as dele por voz ("cria a rotina chegada: abre o whatsapp,
    volume em 40 e minha agenda"). Só entram comandos do notebook, timers, abrir painéis e consultas de leitura.
  - **Compromissos que se repetem**: "toda segunda às 9 reunião de equipe", "todo dia às 7h academia", "de segunda
    a sexta às 8h stand-up", "todo mês dia 5 pagar contador". **Timer**: "timer de 25 minutos", "me avisa em 10 minutos".
  - Notebook (ponte 1.1): qualquer programa instalado, janelas e abas, ditado ("digita…"), área de transferência,
    microfone, tema escuro/claro e perfis de energia.
- Detalhes do projeto e próximas ideias: `docs/jarvis/BRIEFING.md`.

## App de Android e celular (migração 55)
- **App GDS para Android** (`app-android/`): abre o painel em tela cheia, com ícone próprio, microfone e notificações.
  Instalação, Play Store e como gerar versão nova: `app-android/LEIA-ME.md`.
- **Painel instalável** pelo Chrome do celular ("Adicionar à tela inicial"): manifesto em `app/manifest.php`,
  ícones em `assets/img/app/`, service worker `/gds-sw.js` (só mostra o aviso de "sem internet"; não guarda páginas
  do painel no aparelho).
- **Manter conectado neste aparelho (30 dias)** no login (já vem marcado no app). O aparelho guarda um cookie
  protegido; o banco guarda só o hash (tabela `sessoes_lembradas`). Sair, trocar a senha, desativar o usuário ou
  suspender a empresa derruba o aparelho.
- `/.well-known/assetlinks.json` prova ao Android que o app é do dono do site (sem ele aparece a barra de endereço).

## Inteligência Comercial (Admin → Inteligência Comercial, migração 48)
Ferramentas de venda em cima dos mesmos leads da Prospecção. Nada de número inventado: tudo sai do banco, do Google
ou do próprio site analisado.
- **Painel:** presença digital no Google (quantas empresas têm e não têm site, com %), insight com os números reais,
  situação do funil, top oportunidades sem site (bem avaliadas e com movimento) e os ramos com mais empresas sem site.
- **Lead Score IA:** nota de 0 a 100 para a chance de fechar, com o motivo e o próximo passo. Um lead por vez ou
  "Dar nota aos 10 primeiros sem nota".
- **Analisador de sites:** abre o site do lead como um celular e confere cadeado (HTTPS), versão de celular,
  velocidade, botão de WhatsApp, agendar/pedir/orçar, título e descrição para o Google, endereço e telefone, dados
  estruturados e se parece abandonado; reconhece Linktree/iFood/Wix. Dá uma nota e a IA escreve o argumento de venda.
  Por segurança, recusa endereços internos (também quando o site redireciona para um).
- **Pesquisa profunda:** dossiê do lead a partir das avaliações reais do Google: o que elogiam e reclamam, onde o
  sistema ajuda, a primeira mensagem, respostas para objeções e o melhor horário para abordar.
- **Propostas:** a IA escreve a proposta com o diagnóstico do lead e o preço de um plano cadastrado. O link
  `/site/proposta.php?t=…` mostra quando o lead abriu (quantas vezes) e tem o botão "Aceitar a proposta": o aceite
  passa o lead para "Negociando" e avisa você no WhatsApp de alertas.
- **Prompts:** biblioteca com pedidos prontos (abordagem, objeções, ligação, marketing, pesquisa) e os seus; os campos
  {nome}, {categoria}, {cidade}, {bairro}, {nota} e {avaliacoes} são preenchidos com o lead escolhido.
- **Arena de IA (beta):** o mesmo pedido para cada IA com chave configurada (Gemini, Claude, OpenAI), lado a lado, com
  o tempo de resposta e votação. Botão para abrir o Google AI Studio.

## Ligações de prospecção (Admin → 📞 Ligações, migração 36)
Tela para ligar para os leads com o roteiro na frente (`admin/ligacoes.php`, regras em `includes/prospeccao_ligacoes.php`).
Também abre pelo botão "📞 Ligar com roteiro" em cada lead e na Fila de hoje da Prospecção.
- **Fila de quem ligar:** retorno combinado na hora → clicou em "Quero este site" → abriu a prévia → respondeu no WhatsApp →
  leads quentes (pontuação 45+) sem ligação → nova tentativa de quem não atendeu (no máximo 4 tentativas, com 20 h entre elas).
  Quem disse "sem interesse", número errado ou pediu para não receber mensagens não volta.
- **Ligar:** "Ligar pelo WhatsApp" abre a conversa dele (toque no 📞 do WhatsApp para chamar) e "Ligar" usa o telefone.
  O cronômetro começa sozinho. A tela mostra se é um bom horário para o ramo e o horário de funcionamento do dia (Google).
- **Roteiro pronto para cada lead:** abertura, gancho com dado real (nota, avaliações, bairro, o que os clientes elogiam),
  perguntas do ramo (agenda, pedido ou orçamento), apresentação da prévia, fechamento com pergunta de escolha fácil e o
  que falar se ele não puder agora. Muda se ele já recebeu mensagem, se abriu a prévia, se tem só Instagram, se já tem site
  ou se é um retorno combinado. Toque em cada etapa ao terminar. "Personalizar com IA" escreve um roteiro só daquele lead.
- **Se ele disser…:** respostas para 11 objeções (preço, já tenho site, tenho Instagram, agora não, manda no WhatsApp,
  vou pensar, sócio, cliente demais, como achou meu número, já tentei, não tenho interesse) e o **copiloto ao vivo**:
  escreva o que ele falou e a IA diz o que responder e o que perguntar.
- **Resultado em 1 toque:** não atendeu, ocupado, número errado, sem interesse, ligar depois (dia e hora por botões),
  interessado, negociando, fechou. Grava duração, canal e anotação, avança a situação do lead e já deixa pronta a
  mensagem do WhatsApp (com a prévia para quem se interessou; sem link para quem não atendeu). Fechou → atalho para
  "Virar cliente".
- **Retorno avisado:** o cron manda no seu WhatsApp "📞 Hora de ligar para…" na hora combinada e o lead volta ao topo da fila.
- **Números:** meta do dia por botões (10/20/30/50), quantos atenderam, interessados, fechados, tempo ao telefone e, com
  o tempo, o horário em que mais gente atende.
- Regras do roteiro: nunca dizer que o negócio não tem site e nunca inventar números ou resultados.
- **Para quem ligar: "Clientes novos" ou "Já clientes"** (botões no topo da tela; migração 37). A fila de quem já é
  cliente (`includes/clientes_ligacoes.php`) segue esta ordem: retorno combinado → mensalidade em atraso → mensalidade
  vencendo em até 5 dias → cliente novo (até 30 dias) que ainda não publicou o site ou não entra no painel → sumido do
  painel há 21+ dias → relacionamento (60 dias sem ligação). Quem já recebeu ligação hoje volta só amanhã.
  O roteiro muda por motivo (cobrança gentil com valor e data, renovação, boas-vindas para configurar junto, ajuda
  para quem sumiu, pedido de indicação) e usa os números reais do cliente: visitas, agendamentos, pedidos e contatos
  dos últimos 30 dias. Respostas para "sem dinheiro", "não estou usando", "não chegou cliente", "quero cancelar",
  "está caro", "esqueci a senha", "já paguei" e "agora não posso". Resultados: tudo certo, combinou o pagamento
  (a mensagem já sai com o link de pagamento), precisa de ajuda, indicou alguém, quer cancelar (você recebe um aviso
  no WhatsApp; o cancelamento é feito no Financeiro). Retorno com dia e hora e aviso igual ao dos leads.

## E-mail e senhas
- **Admin → Configurações → E-mail (SMTP)**: na Hostinger, crie um e-mail em "E-mails" e use `smtp.hostinger.com`,
  porta 465, o e-mail completo e a senha dele. Use **Enviar teste**. Sem isso, a recuperação de senha e os avisos por
  e-mail dependem da função mail() da hospedagem, que costuma não entregar.
- **Esqueci minha senha** manda o link por esse SMTP (válido por 1 hora).
- **Administrador sem acesso**: abra `/recuperar_acesso.php` e use a chave `GDS_CHAVE_RECUPERACAO` que está em
  `config/local.php` (no Gerenciador de Arquivos da Hostinger). Empresas: o admin troca a senha em Empresas → editar.

## WhatsApp automático (a plataforma manda as mensagens sozinha)
O cliente final recebe no WhatsApp: agendamento recebido, **confirmado**, **lembrete** antes do horário, cancelado,
pedido de avaliação; orçamento recebido, **orçamento com o valor**, aprovado; **pedido do delivery** recebido,
em preparo, **saiu para entrega** / pronto para retirada, entregue. A empresa também é avisada no WhatsApp dela
a cada agendamento, orçamento ou pedido novo.

0. **Mais simples e grátis: Conector GDS.** A pasta `whatsapp-conector` (ao lado da pasta `gds`) é um programa
   pequeno que liga os números por QR code. **Funciona em hospedagem compartilhada**: rode-o num celular Android
   (Termux) ou num computador sempre ligado e ele **busca** as mensagens no site. Em **Admin → WhatsApp**,
   escolha **Conector GDS no celular ou computador**, salve e copie o endereço e a chave para o `ponte.txt`.
   Também roda em servidor (app Node.js ou VPS). Passo a passo em `whatsapp-conector/LEIA-ME.md`.
1. **Admin → WhatsApp**: escolha o serviço — **Evolution API** ou **WPPConnect** (gratuitas; rodam num VPS à parte,
   ex.: Hostinger VPS), **WhatsApp Cloud API oficial da Meta** (sem risco de bloqueio; usa um modelo "Utilidade"
   quando o cliente não falou com o número nas últimas 24h), **Z-API** ou **UltraMsg** (pagas, sem servidor) ou
   **Webhook** (n8n/Make). Cole a URL e a chave, salve,
   clique em **Gerar QR code** e leia com o WhatsApp do número da plataforma. Use **Enviar teste**.
2. Cada empresa, em **WhatsApp automático**, escolhe: usar o número da plataforma (zero configuração),
   **conectar o próprio WhatsApp por QR code**, ou desligar. Lá ela liga/desliga e edita cada mensagem (com prévia).
3. Sem integração nenhuma, nada se perde: a mensagem fica pronta no painel com o botão **Enviar pelo WhatsApp**.
4. Lembretes: rodam sozinhos com o uso do painel; para ficar pontual crie um **Cron Job** a cada 5 minutos
   com a URL mostrada em Admin → WhatsApp (`cron.php?chave=...`).

### Conexão estável e "Saúde da conexão" (conector 1.3)
- **Fila que não trava:** mensagem que não saiu em 24 h (o WhatsApp estava desconectado) vira **"expirado"** sozinha
  (`wa_expirar_velhas()`, na rotina a cada 5 min) e não é mais reenviada — lembrete atrasado confunde o cliente. Antes ela
  ficava "pendente" para sempre e o **piloto da prospecção parava de mandar** (ele espera a fila esvaziar): no site real
  uma mensagem de 43 h travou o piloto quase 2 dias mostrando "Mandando". A tela agora mostra "Esperando a mensagem
  anterior sair pelo WhatsApp" quando é isso que está segurando. "Expirado" não conta como falha do número.
- **A ponte responde na hora** (`api/whatsapp_ponte.php`): a IA do piloto da prospecção, os lembretes e as outras
  rotinas rodam **depois** de responder ao conector. Antes, quando o piloto pedia texto à IA (até 40 s), a resposta
  passava dos 25 s que o conector espera: ele achava que o site tinha caído e as mensagens daquela volta ficavam
  presas 3 minutos. Medido: 28,4 s → instantâneo, com a mensagem da IA saindo na volta seguinte.
- O painel só mostra "Conector desligado" depois de **75 s** sem notícia (antes 45 s, que piscava à toa).
- **Admin → WhatsApp → Saúde da conexão:** situação do conector (versão, sistema, há quanto tempo está ligado) e do
  número da plataforma, quedas e tempo fora do ar nas últimas 24 h, **a causa que mais derrubou com o que fazer**, e o
  histórico das últimas quedas em português (internet oscilou, o Android fechou o Termux, outro conector abriu o mesmo
  número, o WhatsApp desconectou o aparelho, o site não respondeu…). O site registra sozinho quando o conector some
  (funciona até com o conector antigo); o conector 1.3 conta o resto. Guardado em `configuracoes`
  (`wa_ponte_eventos`, `wa_ponte_info`), 7 dias — sem tabela nova.
- **Conector 1.3** (`whatsapp-conector/`): confere duas vezes antes de apagar o login num aviso de "saiu" (evita ler o
  QR de novo à toa), religa em no máximo 30 s, não fica mais travado "achando que já tem outro rodando" depois que o
  Android o fecha à força, e mostra no Termux o ajuste certo para cada versão do Android. Para atualizar, troque só
  `server.js` e `package.json` (o login continua). O painel avisa quando o conector está numa versão antiga
  (`WA_CONECTOR_VERSAO` em `includes/whatsapp_ponte.php`).
- **Sempre ligado no celular (conector 1.3.1):** Admin → WhatsApp mostra **um comando pronto** (com o endereço e a
  chave) para colar no Termux. Ele baixa o conector do próprio site (`assets/conector/whatsapp-conector.zip`), instala e
  roda o `sempre-ligado.sh`: liga sozinho quando o celular reinicia (Termux:Boot), religa em 5 s se parar, vigia do
  Android a cada 15 min (Termux:API) e nunca deixa dois rodando. `desligar.sh` desliga de vez. O passo a passo antigo
  usava `npm start`, que rodava uma vez só e não voltava sozinho. O comando começa com `apt update && apt full-upgrade` (com `apt`, não `pkg`):
  em Termux com pacotes atualizados pela metade o `pkg` quebrava com "CANNOT LINK EXECUTABLE curl".
  **Ao mudar o conector, gere de novo o zip** (`cd whatsapp-conector && zip -r ../gds/assets/conector/whatsapp-conector.zip
  server.js package.json package-lock.json LEIA-ME.md *.sh ligar-windows.bat ponte.txt Dockerfile`) e publique-o.

## Pedidos de delivery pelo site
Em negócios com a forma **Catálogo / delivery** (hamburgueria, pizzaria, açaí, loja…), cada item tem o botão
**Adicionar** e aparece o carrinho: entrega ou retirada, endereço, taxa de entrega, pedido mínimo, forma de
pagamento (com troco) e observações. O pedido chega em **Pedidos/Orçamentos** com botões de próximo passo
(Confirmar → Saiu para entrega → Entregue) e o cliente acompanha numa página própria (`/site/pedido.php`).
Configure em **Configurações → Pedidos pelo site**.

## Funções por segmento (inspiradas nas melhores plataformas de cada nicho)
Tudo entra sozinho no banco (migração 20). Cada empresa liga o que quiser no painel.

**Pagamento Pix com confirmação automática** (Mercado Pago da própria empresa — Configurações → Pagamento online)
- Agenda: sinal para reservar (valor fixo, % ou total), cobrado de todos, só de clientes novos ou só de quem já faltou.
  A tela do cliente confirma sozinha quando o Pix cai; o horário só é confirmado depois do pagamento.
- Delivery: opção "Pix agora pelo site" no carrinho, com QR Code e copia e cola.
- Orçamento: o cliente aprova pelo link (fica registrado nome, data/hora e IP) e paga o sinal (% configurável).
- O cron confere os pagamentos pendentes; a agenda ganhou o status **Faltou**.

**Cardápio profissional (delivery)** — em Serviços/Itens, campo "Opções" com uma linha por grupo:
- `Ponto* (1): Mal passado, Ao ponto, Bem passado` (o `*` torna obrigatório, o número é o máximo)
- `Adicionais (até 3): Bacon +4, Cheddar +3`
- `Sabores* (2, maior preço): Calabresa 45, Portuguesa 52` (meio a meio cobrando o maior)
- "Peça também": itens marcados como sugestão aparecem no carrinho. Fora do horário o site avisa e aceita o pedido
  "para quando abrir" (ou esconde o carrinho, se você desligar).
- **QR Code por mesa**: Painel → **QR Code das mesas** gera e imprime um QR por mesa. O cliente aponta a câmera, o
  carrinho já vem "na mesa 7" (sem entrega nem taxa, WhatsApp opcional) e o pedido chega com o selo da mesa.

**Agenda (barbearia, salão, estética, academia, pilates…)**
- **Lista de espera**: dia lotado → o cliente entra na lista; quando alguém cancela, o primeiro é avisado no WhatsApp.
- **Lembrete de retorno**: em cada serviço, "lembrar o cliente depois de X dias" (ex.: corte a cada 21 dias).
- **Clube de assinatura e pacotes** (Painel → Clube e pacotes): plano mensal com N usos ou pacote de sessões. O cliente
  assina pelo site com Pix, o uso sai do plano ao agendar (volta se cancelar) e a renovação é avisada 3 dias antes.
- **Turmas**: serviço com "vagas" vira aula em grupo (o horário mostra quantas vagas restam).
- **Aula experimental grátis**: botão em destaque no topo do site, uma por cliente.

**Orçamento profissional (eventos, obras, oficinas, assistência técnica)**
- Perguntas por serviço (ex.: "Quantos convidados?") que aparecem quando o cliente escolhe o serviço.
- O cliente pode mandar até 3 fotos (re-gravadas como JPEG em `uploads/pedidos/`).
- **Data livre/ocupada**: em Configurações → Pagamento online, "Eventos por data". Com 1, o site avisa "data já
  reservada" assim que o cliente digita a data, e o painel alerta se você aprovar dois eventos no mesmo dia.
- **Atualizar o cliente** (pedido aprovado/em andamento): texto + foto da etapa ("peça chegou", "pintura pronta"). O cliente
  recebe no WhatsApp e vê a linha do tempo com fotos no link do pedido.

### Painel por segmento (v12, migração 23)
Cada ramo abre um painel com o que as plataformas famosas do ramo mostram, só que tudo junto e ligado ao site:
- **Delivery → Gestor de pedidos** (estilo iFood/Anota AI): quadro ao vivo Novos → Em preparo → Prontos/a caminho →
  Concluídos, com som, cronômetro (amarelo 20 min, vermelho 40), recusar com motivo, pausar a loja e impressão
  automática ao aceitar. Cada etapa avisa o cliente no WhatsApp e guarda a hora (tempo médio de preparo e total).
- **Dashboard por ramo**: delivery (hoje x ontem, pedidos por hora, mais vendidos, recorrência); agenda (ocupação do
  dia, previsto, faltas, caixa, aniversariantes); orçamento (funil do mês e taxa de aprovação).
- **Agenda → Caixa e comandas** (estilo AppBarber/Trinks): "Fechar comanda" em cada horário (serviço + produtos do
  catálogo + itens avulsos, desconto, forma de pagamento), comanda avulsa para quem chegou sem marcar, caixa do dia
  por forma de pagamento e por profissional com a comissão (só serviços, com o desconto descontado) e estorno.
- **Ficha do cliente** (clique no nome em Clientes): total gasto, visitas, ticket médio, "volta a cada X dias",
  faltas, próximo horário, histórico de atendimentos/pedidos/comandas, aniversário, anotações (alergias,
  preferências) e etiquetas (VIP, indica amigos…) com filtro. Sugere a próxima ação (parabéns, chamar de volta).
- **Orçamento item a item**: em "Responder orçamento", linhas de descrição × qtd × valor; o total soma sozinho e o
  cliente vê o orçamento detalhado no link.

### Delivery completo (v13, migração 24)
Estudo do segmento delivery comparando com iFood, Anota AI e Saipos; cada tela foi revista:
- **Cardápio** (Painel → Cardápio): itens agrupados por categoria, busca, preço editado direto na lista, chave
  "Disponível/Esgotado" por item e por categoria inteira, foto enviada do celular (ou criada com IA), duplicar item
  e quanto cada item vendeu nos últimos 30 dias.
- **Novo pedido (balcão/telefone/mesa)** — PDV: toca nos itens (com opções e observação), o telefone puxa o cliente e
  o último endereço, desconto, troco e "já pago". Entra no Gestor já em preparo e pode imprimir a comanda.
- **Gestor**: mostra a origem (site, telefone, balcão), muda o tempo de entrega que aparece no site com um clique e,
  em "Saiu para entrega", pergunta qual entregador vai levar e abre o WhatsApp dele com o endereço, a rota no Maps e
  quanto cobrar. Sem WhatsApp automático, aparece o botão para enviar a mensagem ao cliente na hora.
- **Entregas e fechamento**: cadastro dos entregadores (valor por entrega ou repasse da taxa) e o fechamento do dia
  por forma de pagamento e por canal, taxas, descontos, acerto de cada entregador (a pagar e dinheiro com ele) e
  cancelados com o motivo. Imprime.
- **Site**: cupom de desconto no carrinho (módulo Cupons passa a vir ligado no delivery), "Peça também" não sugere o
  que já está no pedido, "Pedir de novo" no acompanhamento remonta o carrinho e o "Pedido entregue" pede a avaliação.

### Todos os segmentos no nível das plataformas do ramo (v14, migração 25)
**Delivery (comparado com iFood, Anota AI, 99Food, Goomer, Saipos):**
- Endereço como nos apps: **CEP** (preenche rua, bairro e cidade sozinho), **rua**, **número** obrigatório (ou "Sem
  número" + **ponto de referência obrigatório**), **bairro** obrigatório (ligado à taxa), complemento e referência.
  O site lembra os dados no aparelho para o próximo pedido. O PDV usa os mesmos campos e puxa o último endereço do cliente.
- Mensagem do entregador com rota pelo endereço limpo e a referência destacada.
- CPF na nota (validado), frete grátis acima de um valor ("faltam R$ X"), pedido agendado para um horário,
  preço promocional riscado com % off, estoque com baixa automática e "Esgotado" ao zerar, bloquear cliente (trote).
**Lojas (catálogo):** estoque por item, aviso de estoque baixo, preço "de/por".
**Agenda (barbearia, salão, estética, clínicas, academias):** o cliente **confirma presença** e **remarca** pelo link
(só horários livres; o lembrete pede a confirmação), aviso na agenda de cliente que costuma faltar, **anotações de
cada atendimento** na ficha (evolução/prontuário).
**Orçamento (eventos, obras, oficinas, serviços):** **validade** (vencido não pode ser aprovado), painel "Precisam de
atenção" com cobrança pelo WhatsApp, **orçamento em documento/PDF** para o cliente e para a empresa.
**Contato e imobiliária:**
- **Contatos e negociações (funil/CRM)** para todos: etapas (Novo → Em conversa → Visita → Proposta → Fechado/Perdido),
  arrastar cartões, valor, próximo contato com aviso, anotações, contato anotado à mão.
- **Imóveis** (imobiliária, construtora, loteamento): cadastro como nos portais (finalidade, tipo, preço, condomínio,
  IPTU, quartos, suítes, banheiros, vagas, áreas, características, até 20 fotos, vídeo, proprietário), vitrine no site
  com filtros, ficha com galeria, link de cada imóvel, contagem de visualizações e **"Agendar visita"** que cai no funil.

### Skills de design, auditoria e paridade entre segmentos (v17, migração 27)
**Instalado no projeto** (carrega em toda sessão do Claude Code nesta pasta):
- `.claude/skills/web-design-guidelines` — Web Interface Guidelines da Vercel (regras em `regras.md`, MIT).
- `.claude/skills/frontend-design` — guia de design da Anthropic (Apache 2.0).
- `.mcp.json` — **Chrome DevTools MCP** (inspecionar o site num Chrome real), **shadcn-ui MCP** (biblioteca de
  componentes) e **Magic MCP da 21st.dev** (gera componentes; precisa da chave grátis em 21st.dev/mcp na variável
  de ambiente `API_KEY_21ST` — nunca escreva a chave no arquivo).

**Aplicado nos sites criados pela IA** (`ia_site_engine.php`): identidade tirada do mundo do negócio, sem os
"sinais de site feito por IA" (creme+terracota, preto+verde-limão, CAIXA ALTA espaçada, "→" em todo botão, efeito em
toda seção), e o checklist de interface (alt/width/height nas imagens, um h1, "Pular para o conteúdo", foco visível,
sem `transition: all`, toque e área segura no celular, theme-color, "…").

**Auditoria automática (axe-core, WCAG 2.1 AA)** no painel das 4 empresas de teste e nos sites: de 17 regras / 1.497
ocorrências para **0**. Na raiz:
- Painel: cada rótulo é ligado ao seu campo, botão só com ícone ganha nome ("Editar", "Excluir"…), títulos em ordem,
  cabeçalho de tabela vazio vira "Ações", quadros com rolagem acessíveis pelo teclado, "Pular para o conteúdo"
  (`acessibilidade()` em `gds-painel-editores.js`); botões com `--primary-btn` (4,95:1), legendas `--text-mute` 6:1.
- Site: `frag_cor_contraste` com o limite certo (0,179) e `frag_cor_legivel()` — versão do acento para TEXTO com
  4,5:1 garantido (`--accent-txt` / `--gds-accent-txt`); site da IA sem `<main>` ganha um (`site_garantir_main`).

**O que um segmento tinha e os outros não:**
- Agenda: **avaliar o atendimento** na página do cliente e **"Agendar de novo"** (mesmo serviço e profissional).
- Orçamento: **avaliar o serviço concluído** e **"Pedir novo orçamento"** já com o serviço.
- Selo **🔥 Mais procurado** e **busca de serviços** também na agenda e no orçamento (inclusive tabela de preços).
- Cardápio: **"Esgotou" por opção** (ex.: acabou o bacon) no editor; o site mostra "Esgotado" e o servidor recusa.
- Caixa da agenda: **recibo impresso** de cada comanda (`comanda_imprimir.php`), como a comanda do delivery.
- Imóveis: **simulador de financiamento** (entrada, prazo e juros → parcela) e **compartilhar** o imóvel.

### Site limpo e com a cara de cada empresa (v18, migração 34)
**Padrão novo de todo site e da prévia** (`includes/site_limpo.php` + `assets/css/site-limpo.css`), aplicando as
skills `frontend-design` e `web-design-guidelines`:
- **Menos informação de cara:** topo com nome, uma frase e um botão; sem selos, setas, "01/02/03", contadores e
  efeitos em toda seção. Uma linha de confiança só (nota do Google, avaliações ou anos de casa). A página caiu de
  ~10 mil px para ~4 mil px.
- **Ordem:** serviços/cardápio → agendar/pedir → sobre → equipe (se houver mais de 1) → fotos (se houver 3+) →
  clube/cupons → avaliações → "Onde estamos" (endereço, horário, botões WhatsApp/Como chegar e mapa). O formulário
  de contato só aparece se a empresa não tem WhatsApp ou é do modo contato.
- **Cada empresa fica diferente:** 8 personalidades (Acolhedor, Elegante, Firme, Claro, Editorial, Noturno, Sabor,
  Loja), cada uma com 2 pares de fontes; 4 jeitos de topo (Foto inteira, Foto ao lado, Moldura, Só o nome). A escolha
  vem do nicho (barbearia → Firme; pet → Acolhedor; restaurante → Sabor…) e do nome da empresa, e a cor é a da marca.
  Sem foto, o topo vira "Só o nome" com a cor da marca.
- **No painel** (Configurações → Visual do meu site): "Jeito do site" (Limpo recomendado / Completo = modelo antigo),
  "Topo do site" e "Personalidade" (Automático por padrão). Colunas `sites.visual`, `sites.composicao`, `sites.tom`.
- No celular aparece uma barra fixa com o botão principal depois do topo (o botão flutuante do WhatsApp some).
- Sites feitos 100% pela IA (`ia_modo_total`) e o layout "legado" continuam como estão.
- Auditoria axe-core (WCAG AA) do modelo novo: **0 problemas**.

**Limpo, mas com a tecnologia à mostra (v18.1)** — `assets/js/site-vivo.js` (sem bibliotecas):
- **Painel ao vivo** no topo, o elemento marcante da página: "Aberto agora" com ponto pulsando, os **próximos
  horários livres de verdade** (agenda), tempo e taxa de entrega (delivery), quantos imóveis disponíveis
  (imobiliária) e a nota contando até o valor. Vidro fosco, borda de luz girando e brilho que segue o mouse.
- **Luz da cor da marca** atrás do título que acompanha o mouse, com grade/pontos e textura variando por
  personalidade (Firme: feixes na diagonal; Noturno: neon; Elegante: luz suave sem grade…).
- **Entrada orquestrada** (título palavra por palavra → texto → botões → painel → horários um a um), linha de
  progresso da leitura, cabeçalho de vidro que encolhe, títulos revelados ao rolar, itens em sequência,
  botão principal "imã" com brilho e faixa final escura com luz.
- Topo só com o nome tem 2 variações (lado a lado ou centralizado), para empresas sem foto não ficarem iguais.
- Cores de marca "do meio" (ex.: vermelho #e23b2a) são escurecidas só o necessário nos botões para o texto
  branco ter 4,5:1. "Reduzir movimento" do sistema: tudo aparece pronto, sem animação; se o script não
  carregar, o conteúdo aparece sozinho em 2,5 s.

### Tudo com botões no painel (v16)
**Regra do projeto:** nenhuma configuração do painel exige digitar "fórmula" ou lista separada por vírgula.
Use os editores de `assets/js/gds-painel-editores.js` (carregado em todo o painel por `painel_head()`), que gravam
num `<input type="hidden">`:
- `data-editor-opcoes` — opções do item: modelos prontos (Ponto da carne, Adicionais, Retirar ingredientes, Molhos,
  Tamanho, Sabores meio a meio, Bebida do combo, Acompanhamento, grupo em branco), chaves **Obrigatório**,
  **Cliente escolhe a quantidade (2x)** e **Meio a meio**, botões − / + de mínimo e máximo, "+ Adicionar opção",
  subir/descer/remover grupo e o resumo "O cliente vê: …". O servidor valida com `opc_normalizar()`.
- `data-editor-bairros` — bairros e taxa ("+ Adicionar bairro", "Mesma taxa para todos").
- `data-editor-lista` — perguntas do orçamento (sugestões prontas + "Escrever pergunta").
- `data-editor-chips` — formas de pagamento, etiquetas do cliente, características do imóvel ("+ Outra").
- `data-preset-alvo` / `data-preset` — botões que preenchem um campo (tempo de entrega).

### Tela do produto como no iFood (v15, migração 26)
- Todo item do cardápio abre a **tela do produto**: foto grande, descrição, "Serve X pessoas", opções, campo
  **"Alguma observação?"** (ex.: tirar a cebola, maionese à parte) e quantidade antes de adicionar. No celular abre
  como gaveta de baixo para cima.
- **Adicionais com quantidade** (2x bacon), **mínimo** de escolhas e grupo para **retirar ingredientes**: tudo
  montado com os botões do editor de opções (v16).
- O pedido grava as escolhas com o nome do grupo ("Retirar: Cebola") e a **observação de cada item**, que aparece no
  carrinho (com **editar**), no Gestor (⚠ em amarelo, uma escolha por linha), na comanda impressa (*** OBS ***), no
  WhatsApp e no acompanhamento. "Pedir de novo" mantém a observação.
- Cardápio no site: **busca** (sem precisar de acento), **categorias presas no topo** ao rolar e selo
  **🔥 Mais pedido** nos 3 itens que mais saíram em 30 dias.
- Acompanhamento do pedido: **previsão de entrega** ("até 20:35"), **cancelar** enquanto a loja não aceitou (devolve o
  estoque e avisa a loja) e **avaliar o pedido** com estrelas depois de entregue (vai para Avaliações, para aprovar).

## Rastreamento de motoboys (segmento próprio, migração 35)
Para quem já tem o cardápio/pedidos em outro sistema e quer só **acompanhar as entregas** (não liga em nada de pedido do GDS).
Crie a empresa em Admin → Empresas com o segmento **"Rastreamento de motoboys"** (grupo "Entregas e logística").
O painel dessa empresa fica enxuto: **Mapa ao vivo · Motoboys · Histórico · Loja e TV**. Qualquer outra empresa (ex.: um
delivery) também pode ligar o módulo "Rastreamento de motoboys" em Configurações → Módulos.

- **Motoboys:** nome, WhatsApp, PIN (4 a 8 números), veículo e cor no mapa — tudo com botões. "Enviar o app" abre o
  WhatsApp do motoboy com o link pessoal dele (`/m/CÓDIGO`). "Link novo" desconecta o celular antigo; "Pausar" bloqueia.
- **App do motoboy** (o próprio site da empresa, `sitegestor.com/slug`): entra com WhatsApp + PIN (no próximo acesso abre
  direto), botões grandes **Saí para entregar → Entreguei → Voltei**, GPS ao vivo a cada ~8 s em rota, tela que não apaga
  em rota (Wake Lock), rota no Google Maps, WhatsApp do cliente com o link pronto, "+ Nova entrega" e "instalar na tela
  inicial" (PWA). O navegador só manda GPS com o app aberto na tela — é a limitação de qualquer app web.
- **Mapa ao vivo da loja:** todos os motoboys deslizando no mapa (direção, rastro dos últimos 40 min, sinal, bateria,
  velocidade, há quanto tempo está fora), contadores (em rota, voltando, na loja, entregues hoje, tempo médio), nova entrega
  com link do cliente + botão do WhatsApp, trocar o motoboy, marcar entregue, cancelar e "Voltou" (se o celular dele morreu).
- **Link do cliente** (`/r/CÓDIGO`): mapa com o motoboy, previsão de chegada, distância e etapas. Mostra a posição **só
  enquanto a entrega dele está a caminho**; depois de entregue mostra "entregue"; quando o motoboy volta para a loja (botão
  "Voltei" ou automático ao chegar perto da loja) o link **expira** (responde 410 "Este link expirou"). Segurança extra:
  validade máxima de 2/4/6/12 h. O cliente nunca vê telefone nem sobrenome do motoboy.
- **Mapa da TV** (`/tv/CÓDIGO`): tela cheia para a TV/computador da loja, relógio, contadores e lista dos motoboys, sem
  nenhum dado de cliente. Gere/troque/desligue em "Loja e TV".
- **Loja e TV:** marque a loja pelo GPS do aparelho, pelo endereço ou tocando no mapa; raio de "chegou na loja" (50–300 m).
- **Mapas:** Leaflet + OpenStreetMap (sem chave e sem custo); endereços viram ponto no mapa pelo Nominatim, perto da loja,
  com cache. O trajeto fica guardado 3 dias. Segurança: links de 32 caracteres aleatórios, PIN com hash, freio de tentativas
  por aparelho e por motoboy (8 erros em 15 min bloqueiam aquele WhatsApp).
- Arquivos: `includes/rastreio.php`, `api/rastreio.php`, `empresa/rastreio.php`, `site/motoboy.php`, `site/rastreio.php`,
  `site/tv.php`, `assets/css/rastreio.css`, `assets/js/rastreio-*.js`; regras `/r/`, `/m/` e `/tv/` no `.htaccess`.

## Desempenho e carga (cache de página, teste com k6)
Teste de carga feito com k6 numa réplica local (nginx + PHP-FPM + simulador do pooler do Supabase com a latência real e
o limite de 15 conexões). Antes: erros a partir de ~300 usuários simultâneos (60% de erro com 1.000). Depois: zero erro
até 1.000, 0,09% com 2.000; com 10.000 usuários os sites respondem em 1–7 ms.
- **Cache de página inteira** (`includes/cache_pagina.php`): site público e prévia saem prontos de um arquivo, sem sessão
  e sem banco (45 s; até 5 min a cópia é servida e refeita em segundo plano). Mudança no painel, pedido, agendamento,
  remarcação ou avaliação refaz as páginas da empresa na visita seguinte. Quem acabou de enviar um formulário nunca
  recebe cache. Banco fora do ar ou lotado → o visitante recebe a última cópia (até 1 dia) em vez do erro 503.
  Desligar: variável `GDS_CACHE=0`.
- **Horários da agenda** (`site/horarios.php`) em cache por 20 s. **Estatística de visitas** (`site/evento.php`) vai para
  uma fila em arquivo e entra no banco em lote (`includes/site_eventos.php`), cerca de 1 vez por minuto, ao abrir o
  "Desempenho" e pelo cron. **Visitas da prévia** contadas em arquivo; o aviso "abriu a prévia" sai depois da página.
- **Configurações numa consulta só** (`gds_config_precarregar()` em `includes/migracoes.php`): Prospecção caiu de 78
  para 35 consultas, Marketing de 60 para 15.
- Prévia não tenta mais baixar a cada visita a foto que o Google recusou (nova tentativa só após 6 h).
- **Limite que depende do Supabase:** o site usa o pooler em modo Session (porta 5432), que aceita poucas conexões ao
  mesmo tempo (padrão 15). Painel, login e rastreio ainda usam o banco a cada acesso; aumentar o "Pool Size" no
  Supabase (Database → Connection pooling) sobe esse teto (com 40, zero erro com 5.000 usuários no teste).

## Plano de marketing dos sites (regra da plataforma)
O visitante tem que dar de cara com o que veio buscar. Quem abre um delivery quer ver comida e preço; quem abre uma
barbearia quer ver serviço e horário livre. Por isso, em todo site, a ordem da primeira página é:
1. **Topo curto** que já mostra o produto ou serviço e o botão principal. No celular, o que se vende aparece na primeira
   rolagem.
2. **Logo abaixo do topo, na primeira página:** o que se vende. Delivery e loja mostram o cardápio ou os produtos com
   foto, preço e "Adicionar"; agendamento mostra serviços com preço e a agenda; orçamento mostra serviços e a galeria de
   trabalhos. Nada escondido em outra página ou atrás de um clique; o item "Cardápio"/"Serviços" do menu leva a essa
   seção.
3. **Produto em destaque e prova real:** nota do Google e avaliações.
4. **Só depois, o secundário:** como funciona, diferenciais, sobre e perguntas frequentes, para quem quiser se aventurar.
5. **Fechamento** com o botão principal de novo.

Onde está: `ia_plano_marketing()` em `includes/ia_site_engine.php`. Vai junto da estratégia de conversão em toda
geração e em toda edição pela conversa do Estúdio IA. Os visuais Limpo e Vitrine já seguem essa ordem (cardápio e
serviços logo depois do topo). Primeiro site ajustado: **teste00**.

## Visual Vitrine e "Tirar o fundo" das fotos (migração 46)
- **Visual Vitrine** (Configurações → Visual do meu site → "Vitrine"; arquivos `includes/site_vitrine.php`,
  `assets/css/site-vitrine.css`, `assets/js/site-vitrine.js`). Mesmo motor do Limpo, com:
  - topo de cor forte com o **nome da empresa gigante** e o produto recortado na frente. Até 4 destaques se revezam
    sozinhos (ou pelas setas): a cor do fundo acompanha cada produto. Os outros produtos ficam flutuando e seguem o
    mouse de leve. Embaixo, uma base branca com curva, botões e números reais (nota do Google, tempo de entrega,
    aberto/fechado);
  - faixa corrida com as categorias;
  - cardápio em **cartões coloridos**: a cor sai da própria foto do produto e o produto recortado "sai" do cartão;
  - **produto em destaque** que sobe e gira de leve com a rolagem, com letra gigante ao fundo;
  - sem produto recortado, o topo usa a foto da empresa numa moldura em arco. Sem foto nenhuma, fica só o nome.
- **Prévias** de restaurante, café, padaria, doceria, loja, pet shop, eventos e academia saem no Vitrine
  automaticamente. O site criado pelo "Fechou! Virar cliente" desses ramos também nasce no Vitrine. Sites que já
  existiam continuam no visual escolhido.
- **"✂️ Tirar o fundo"** (Cardápio): tira o fundo da foto do produto no próprio aparelho do dono, de graça
  (modelo U²-Net, Apache-2.0, em `assets/modelos/`, e ONNX Runtime Web). Cerca de 2 segundos por foto; também há
  "Tirar o fundo de N fotos" para todas de uma vez. O recorte é salvo em WebP com transparência
  (`servicos.imagem_recorte`). A foto original não muda. Trocar a foto apaga o recorte antigo e "Refazer recorte"
  tenta de novo. Funciona melhor com o produto inteiro, no centro, com fundo liso.
- **Também nos sites feitos pela IA (Estúdio IA):** o estilo "Vitrine Pop" aparece entre os estilos do Estúdio. No
  "Surpreenda-me", quem vende produto ganha o Vitrine em ~70% das vezes. A IA desenha o resto do site e encaixa os
  componentes vivos pelos marcadores `{{VITRINE_TOPO}}` (topo com nome gigante, produtos recortados e dados reais),
  `{{VITRINE_FAIXA}}`, `{{VITRINE_CARDAPIO}}` (cartões coloridos com o botão de pedir/agendar, no lugar de
  `{{SERVICOS}}`) e `{{VITRINE_DESTAQUE}}`. Os produtos recortados, as cores das fotos, as animações e o carrinho são
  os mesmos dos sites padrão. Num site de IA já pronto, basta pedir na conversa ("põe o topo colorido com o nome
  grande e o cardápio colorido"). O CSS e as fontes só carregam quando o site usa esses marcadores.
- Acessibilidade: o branco do topo tem contraste 3:1 (texto grande) e o dos cartões 4,5:1. O nome gigante espera a
  fonte carregar, para a página não "pular". "Reduzir movimento" desliga todas as animações.

## Tour 360° do imóvel, produto em 3D, privacidade, Google (migração 45)
- **Tour 360° em cada imóvel:** em Imóveis → editar, campo "Tour 360°": envie as fotos 360° de cada cômodo (até 8;
  foto comum é recusada com a explicação; o nome do ambiente vem do nome do arquivo e dá para trocar). Na ficha do
  imóvel o cliente gira a foto com o dedo e troca de cômodo (Pannellum, livre, baixado só quando a ficha tem tour);
  o cartão ganha o selo "360°". O campo "Vídeo ou tour virtual pronto" agora mostra **dentro da ficha** links do
  YouTube, Kuula, Panoee e Matterport (outros links continuam como botão).
- **Produto em 3D:** no cardápio/catálogo (modo pedidos), "🧊 Produto em 3D": envie o arquivo **.glb** (até 20 MB)
  feito de graça com KIRI Engine, Scaniverse ou Polycam. No site, o card avisa "Veja em 3D" e a tela do produto
  ganha "Ver em 3D" (model-viewer do Google, livre, baixado só ao tocar) e, no celular com suporte, "Ver no seu
  espaço" (realidade aumentada: Android Scene Viewer, iPhone Quick Look). Arquivo que não é GLB é recusado.
- **Privacidade (LGPD):** cada site tem `/site/privacidade.php?slug=…`, montada com os dados da empresa e só com o
  que o site dela coleta (agenda, pedidos, orçamentos, imóveis, aniversário, fidelidade, Pix…). Link no rodapé dos
  três visuais (e no site feito pela IA) e nos avisos dos formulários.
- **Google encontra os sites:** `/robots.txt` e `/sitemap.xml` respondem por domínio (domínio próprio: só o site da
  empresa; sitegestor.com: todos os sites publicados sem domínio próprio). Painel, APIs, prévias e links pessoais
  ficam fora da busca. O visual Limpo ganhou `canonical` e `og:url`.
- **Avaliar no Google:** em Recursos do site → "Avaliações no Google", cole o link de "Pedir avaliações" do Perfil da
  Empresa (empresa que veio da Prospecção já vem preenchida). O site mostra "Avaliar no Google" na seção de
  avaliações (e convida de novo depois que o cliente avalia no site), e o "Pedido de avaliação" do WhatsApp, depois
  do atendimento ou pedido concluído, leva direto ao Google (dá para desligar e voltar a mandar para o site).

## Treino da semana, vale-presente e "Monte o seu" (migração 44)
Ligados em **Recursos do site**:
- **Treino da semana** (academia, personal, pilates…): menu **Treinos dos alunos**. O professor monta a ficha por
  dia (exercício, séries, observação, link do vídeo; "Copiar do dia anterior"; "Duplicar" para outro aluno) e
  manda o link pelo WhatsApp. O aluno abre `/site/treino.php?t=…`, vê o treino de hoje, marca os exercícios (fica
  guardado no celular) e faz o check-in; o professor vê os check-ins da semana.
- **Vale-presente:** seção "Dê um vale-presente" no site (R$ 50 a 300, para quem, mensagem). Com o Pix da empresa
  ligado, paga na hora e o cartão vai sozinho para o WhatsApp de quem ganhou; sem Pix, a empresa recebe o aviso,
  combina o pagamento e toca "Recebi o pagamento" em **Vales-presente**. No balcão, "Abater do vale" pelo código
  (o saldo fica guardado; não passa do saldo nem da validade de 90/180/365 dias).
- **Monte o seu:** nos itens do cardápio com 2 ou mais grupos de opções, a tela do produto vira passo a passo
  ("Passo 1 de 3", não pula grupo obrigatório) com a montagem em camadas mostrando cada escolha.
- O menu do painel mostra "Treinos dos alunos", "Vales-presente" e "Reservas, fila e mesas" só quando ligados.

## Serviços: grade de aulas, acompanhe o atendimento, quiz, calculadora e tour 360° (migração 43)
Ligados em **Recursos do site** (grupo "Serviços, aulas e atendimento"):
- **Grade de aulas:** as turmas (serviços com mais de 1 vaga) dos próximos 7 dias, por abas de dia, com as vagas
  que sobram de verdade e "Reservar" que já abre o agendamento daquela turma.
- **Acompanhe o atendimento:** na Agenda, os atendimentos de hoje ganham "📍 Acompanhar". A equipe toca a etapa
  (pet: chegou → no banho → na tosa e secagem → pronto para buscar; auto: recebido → em serviço → finalizando →
  pronto para retirar; demais: recebido → em andamento → finalizando → pronto) e pode mandar foto pela câmera do
  celular. Na 1ª etapa o cliente recebe o link; na última, o aviso de pronto; foto nova também avisa. O cliente
  vê as etapas e a foto no link do agendamento (atualiza sozinho).
- **Quiz "qual serviço é para você":** até 3 perguntas montadas sozinhas (categoria, tempo e faixa de preço) e as
  3 melhores sugestões com "Agendar" / "Pedir orçamento".
- **Calculadora de orçamento:** marca serviços e quantidade, vê a estimativa; "Pedir orçamento com estes itens"
  escreve a simulação no pedido de orçamento.
- **Tour 360°:** fotos panorâmicas (modo Panorama do celular; foto comum é recusada com a explicação), até 8
  ambientes, visualizador Pannellum (livre) carregado só quando o cliente chega na seção.

## Restaurante, bar e café: reserva, fila e chamar garçom (migração 42)
Ligados em **Recursos do site** (grupo "Restaurante, bar e café"). A equipe acompanha em
**Reservas, fila e mesas** (painel da empresa), que se atualiza sozinho a cada 10 s e toca um aviso (botão "Ligar som").
- **Reserva de mesa:** no site, dia (só dias de funcionamento), horário (entre a abertura e 1 h antes de fechar,
  de 30 em 30 min), pessoas e observação. Chega como "Aguardando confirmação"; ao confirmar ou recusar, o
  cliente recebe no WhatsApp. Uma reserva por WhatsApp por dia.
- **Fila de espera:** o cliente entra pelo site (ou a recepção põe quem chegou na porta) e acompanha a posição
  numa página que se atualiza sozinha (`/site/restaurante.php?fila=…`). "Chamar" manda "sua mesa está pronta"
  no WhatsApp e a página dele mostra o aviso.
- **Chamar garçom / pedir a conta:** no cardápio aberto pelo QR Code da mesa (`?mesa=N`), dois botões fixos. O
  chamado aparece na hora no painel; "Atendido" tira da tela. Repetir o toque não duplica o chamado.

## Recursos do site (migração 41)
Painel da empresa → **Recursos do site** (ou Admin → Site da empresa → Recursos do site). Tudo com botões
Ligado/Desligado; cada recurso só aparece no site quando tem conteúdo. Custo zero (PHP, CSS e JS próprios).
- **Cartão fidelidade:** a cada N atendimentos/pedidos (5, 6, 8, 10, 12 ou 15) o cliente ganha o prêmio escrito
  pelo dono. Os selos **entram sozinhos**: cada agendamento ou pedido **concluído** desde o dia em que o recurso
  foi ligado. Atendimento feito fora do site: "+1 selo" pelo WhatsApp do cliente. Quem completou aparece com
  "Entregar prêmio" (o cartão recomeça). No site, o cliente digita o WhatsApp e vê os selos dele.
- **Cupom de aniversário:** o cliente cadastra o dia no site (vira cliente da empresa com a data). No dia, o cron
  cria um cupom só dele (NIVERxxxxx, 5–30%, válido por 15 dias) e manda os parabéns no WhatsApp — 1 vez por ano.
- **App no celular:** botão "Instalar o app" no rodapé (Android instala direto; iPhone mostra o passo a passo).
  Ícone feito com o logo (ou a inicial na cor da marca); `site/recursos.php?acao=manifest` + `/gds-sw.js`.
- **Novidades (stories):** bolinhas no topo do site; tocando, abre em tela cheia com barra de tempo (até 10).
- **Antes e depois:** fotos com barra de arrastar para comparar (até 6).
- **Vídeo no topo:** um MP4 curto (até 25 MB) no lugar da foto principal, sem som e em repetição; com
  "reduzir movimento" ligado no celular, fica parado na capa.
- O teste de qualidade (`qa-site.cjs`) agora rola de forma instantânea (sites com rolagem suave davam falso
  "botões sobrepostos").

## Prévia que vende (migração 40)
A prévia (`/previa/CODIGO`) agora mostra o que o dono vai ganhar, não só o site:
- **Imagem do link no WhatsApp:** o cartão do link mostra o site do lead dentro de um celular (nome, foto, nota
  do Google e o botão principal). É desenhada no servidor (GD + fonte Inter, licença livre) e guardada em
  `uploads/prospects/ID/og-*.jpg`.
- **"Ver no celular"** (no computador): abre a prévia dentro de uma moldura de celular.
- **Tour guiado** na primeira visita: 4 balões curtos (painel ao vivo, botão principal, serviços/cardápio,
  "Quero este site"). Não volta nas próximas visitas.
- **"Ver meu painel":** como o dono acompanha a agenda / os pedidos / os orçamentos, com **dados de exemplo**
  (marcados como exemplo) e os serviços do ramo.
- **"Receber um exemplo no meu WhatsApp":** manda o aviso de teste (novo agendamento/pedido) **só para o número
  do próprio lead** que veio do Google, no máximo 1 vez por dia, e avisa você que ele está testando.
  Só aparece quando o WhatsApp da plataforma está conectado.

## Fotos com cara de profissional, não de IA (migração 39)
O que entregava os sites como "feitos por IA" eram as fotos: modelo de rosto perfeito, pele de plástico,
fundo todo desfocado com bolinhas de luz. Agora:
- **Ordem de um designer** para o topo e o "Sobre": fotos da empresa → fotos reais de banco (fotógrafos) →
  fotos de IA no **estilo novo**. As fotos de IA antigas (com pessoas) **saem do site sozinhas** e a rotina
  automática gera novas no estilo novo (uma a cada 30 min por site, até 3). Sem foto boa, o topo fica
  tipográfico (o nome em letras grandes), que é limpo e profissional.
- **Estilo novo das fotos de IA** (`img_ia_prompt_foto`/`img_ia_cenas`): foto documental, luz do lugar, mãos no
  trabalho, o espaço e os detalhes; nada de gente posando, rosto de modelo, brilho ou desfoque exagerado.
- **Acabamento único em todas as fotos** (como um fotógrafo entrega um ensaio): Natural, Filme (cor suave e grão
  leve — o automático para fotos de IA), Quente, Preto e branco ou Na cor da marca (duotom).
- **Foto pequena não é esticada**: abaixo de 600 px não vai para o topo; "Foto inteira no topo" só com foto de
  1100 px ou mais (senão vira "foto ao lado"). Fotos muito escuras ou estouradas também não vão para o topo.
- **Prévias**: as fotos do Google passam pelo mesmo filtro (tira as pequenas/escuras) e a melhor — larga e bem
  exposta — vira a do topo.
- **Onde escolher**: Admin → Empresas → Site → "📷 Fotos do site", ou a própria empresa em Configurações →
  "Visual do meu site": *De onde vêm as fotos* (Automático, Só fotos de verdade, Sem fotos no topo, Incluir as
  fotos antigas de IA) e *Acabamento das fotos*. No Estúdio IA, as fotos antigas aparecem apagadas ("fora do site").
- **Banco aberto (Openverse) só com acervos de fotógrafos** (rawpixel e StockSnap): fotos pessoais do Flickr
  não entram mais — vinha foto sem relação nenhuma com o negócio.
- Calendário do agendamento cabe em celular de 320 px.

## Tema de época e código personalizado do site (migração 38)
Admin → Empresas → (empresa) → Site → **Conteúdo e SEO**, seção "🎄 Tema de época" e "🧩 Código personalizado"
(`includes/site_extras.php`). Vale para qualquer visual (Limpo, Completo, design da IA) e entra por cima do design:
agendamento, carrinho e formulários continuam funcionando.
- **Época por botão:** Natal, Ano Novo, Black Friday, Dia das Mães, Dia dos Namorados. Faixa no topo com a mensagem
  pronta do tipo de negócio (ou a sua) e o botão principal do site; no Natal, luzinhas e neve leve (não atrapalha
  cliques e some com "reduzir movimento"). Sai sozinha na data (Natal até 26/12, Ano Novo até 02/01…) ou na que você
  escolher.
- **Código personalizado:** CSS e HTML próprios do site (o HTML entra no fim da página), para atender pedidos do
  cliente que os campos não cobrem. Cores do site em `var(--accent)`, `var(--bg)`, `var(--txt)`.
- O mapa dos sites passou a usar o mapa grátis do Google (sem chave): com a chave da plataforma sem a "Maps Embed
  API" ligada, aparecia a mensagem de erro do Google no lugar do mapa.

## Domínio próprio do cliente
1. **Admin → Domínios**: confira o **IP do servidor** (na Hostinger: Sites → Painel → Detalhes do plano) e o endereço da plataforma.
2. A empresa (em **Meu domínio**) ou o admin cadastra o domínio. A tela mostra os registros **A** (`@` e `www`)
   para criar no Registro.br/GoDaddy/Hostinger, com passo a passo.
3. Na Hostinger: **Sites → Painel → Domínios → Domínios estacionados** → adicione o domínio (o admin recebe e-mail
   quando uma empresa cadastra um). O SSL sai sozinho em 1–2 h.
4. Clique em **Verificar**: o sistema testa DNS → ativação no servidor → HTTPS e explica o que falta.

## Componentes do site (agendamento, serviços, contato, WhatsApp…)
Os blocos funcionais do site têm design próprio, que se adapta às cores de qualquer site (claro ou escuro) —
a IA só decide onde eles ficam. No Estúdio IA, "Cor dos botões" troca a cor de destaque deles.
- **Serviços**: cartões com foto, descrição, duração, preço ("a partir de" opcional), selo de destaque,
  filtro por categoria e botão "Agendar" que já abre o agendamento com o serviço escolhido.
- **Agendamento passo a passo**: serviço → profissional → calendário só com horários livres (manhã/tarde/noite,
  respeitando pausa de almoço, folgas e feriados) → dados, com cupom de desconto e resumo do valor.
  Na confirmação: Google Agenda, arquivo para iPhone/Outlook, confirmar pelo WhatsApp e PIX.
  O cliente recebe um link para ver ou **cancelar** o agendamento sozinho.
- **Contato**: WhatsApp, telefone, e-mail, endereço com rota, Instagram e "aberto agora", mais formulário com assunto.
- **WhatsApp flutuante** com mensagem pronta configurável e balão de convite.
- **Equipe** ("Agendar com fulano"), **avaliações** (nota média, distribuição, estrelas clicáveis),
  **galeria** com ampliação, **cupons** com "copiar código", **mapa** com "Como chegar"/Waze e **horários** da semana.
- A empresa recebe **e-mail** a cada agendamento, cancelamento ou mensagem (desligável em Configurações).
- Dados estruturados para o Google (negócio local, serviços, horário, nota média).

## O que já funciona 100%
- Cadastro/login separado por papel (admin x empresa), com CSRF, recuperação de senha por e-mail e troca de senha.
- Isolamento de dados: cada empresa só vê seus próprios clientes/agenda/serviços.
- Agenda inteligente: horário de atendimento por empresa, calendário do site que esconde horários ocupados e
  checagem de conflito considerando a duração do serviço (não só a hora exata).
- CRUD de empresas, clientes, serviços, profissionais, pedidos/orçamentos, cupons, agendamentos.
- Site público com 4 estilos de template (clássico/bold/editorial/grid), banner, blocos de conteúdo livres,
  ordem de seções configurável, SEO, mapa, Analytics — **e pré-visualização ao vivo** em toda tela de edição.
- **Estúdio IA** (veja acima).
- Avaliações deixadas pelos próprios clientes no site, com aprovação da empresa antes de aparecer.
- Anti-spam nos formulários do site (campo invisível + limite de envios), sem captcha chato.
- IA (Gemini grátis ou Anthropic paga) usando diferenciais reais do negócio, não texto genérico.
- Financeiro com geração real de cobrança PIX via Mercado Pago (com token configurado).
- Relatórios de receita e ranking de empresas por faturamento.
- Templates e Segmentos editáveis pela própria tela do admin.
- Empresa vê a própria assinatura e histórico de pagamentos, e tem um indicador de "completude do site" no dashboard.

## O que precisa da SUA configuração (chaves de API)
- **IA real**: preencha `IA_API_KEY` em `config/db.php`. O arquivo
  `empresa/ia_gerar_texto.php` já mostra uma chamada real e funcional à API
  da Anthropic — é só ligar no seu editor de site.
- **Mercado Pago**: cada empresa cola o próprio Access Token em Configurações → Pagamento online para receber
  Pix dos clientes dela (sinal, delivery, orçamento, clube). A mensalidade que as empresas pagam à plataforma
  ainda é marcada à mão em `admin/financeiro.php`.
- **WhatsApp automático**: configure um dos serviços em Admin → WhatsApp (veja a seção acima).

## Segurança
- **Rode o `adicional_11_rls_seguranca.sql`.** Sem ele, qualquer pessoa com a "anon key" do Supabase
  (que é pública) consegue ler as tabelas pela API REST do Supabase — inclusive chaves de API e hashes de senha.
- Todo formulário e link de ação do painel tem proteção CSRF (verificada automaticamente em `exigir_login`).
- Pastas `includes/`, `config/` e `sql/` bloqueadas para acesso pelo navegador (`.htaccess`).
- Erros de banco não mostram mais host/usuário na tela (vão para o log do servidor).
- Senhas são armazenadas com hash (`password_hash`), nunca em texto puro (mínimo de 8 caracteres).
- Todas as queries usam prepared statements (proteção contra SQL Injection).
- Saída de dados do usuário é escapada (`htmlspecialchars`) contra XSS.
- **Apague `install.php` depois de usar.**

## Novo visual da plataforma (redesign 2026-12)
- Todos os painéis (admin, empresa, vendedor) ganharam o visual novo: fundo preto profundo, painéis de vidro escuro e destaques em azul.
- **Barra superior** em todas as telas: mostra onde você está, tem a busca e o menu da conta (com "Sair").
- **Buscar ou ir para (Ctrl+K):** aperte Ctrl+K (ou toque na lupa no celular), digite parte do nome da tela ("agenda", "config") e Enter. Só aparecem as telas do seu próprio painel.
- No admin, a barra mostra se o sistema está em dia (último ciclo do cron) e leva ao Cérebro; o botão do Jarvis abre a conversa.
- **Cérebro → Agora:** o núcleo no centro mostra o que o Cérebro está fazendo de verdade: em espera, executando tarefa, aprendendo, aguardando você, com erro ou parado. Ele não se mexe à toa: parado fica parado.


## Teleprompter dos roteiros (Jarvis → Roteiros)
- Todo roteiro de Reels, Stories ou YouTube tem o botão **Abrir no teleprompter** (também aparece na conversa quando o Jarvis cria um roteiro).
- A tela mostra só o que você fala, em letra grande, rolando sozinha. As marcações (tempo, o que mostrar, texto na tela) aparecem pequenas e podem ser escondidas em **Opções**. Trechos entre [colchetes] ficam em amarelo: é onde você completa com a sua opinião.
- Controles: ▶ começa e pausa (ou toque no texto, ou espaço), − + muda a velocidade em palavras por minuto, A− A+ muda a letra, ↺ volta ao começo. Arraste o texto para ajustar. Mostra quanto tempo falta.
- **Opções:** espelhar (para vidro de teleprompter), contagem 3-2-1, linha de leitura no alto (perto da câmera do celular) e largura do texto. As escolhas ficam guardadas no aparelho.
- **Ajustar texto:** escreva do seu jeito; linhas que começam com `##` são marcações. "Voltar ao texto do roteiro" desfaz o ajuste.
- **Câmera:** grava com a câmera frontal e o texto por cima, no próprio celular; no fim aparece **Baixar vídeo**. O vídeo não vai para o servidor. A câmera só é liberada nesta página (no resto do site continua bloqueada por segurança).

## Caçada automática do Cérebro (Prospecção → Piloto automático)
- Ligue em **Caçada automática do Cérebro**. Todo dia às 5h o Cérebro vê quem mais **respondeu de verdade** por segmento, cidade e estado, e monta uma caçada com até 40 buscas (dá para escolher 20, 40, 60 ou 100): cerca de 75% no que mais responde e 25% explorando segmentos e cidades ainda não testados. A mesma busca não se repete por 14 dias.
- Em seguida ele liga o piloto no perfil **🧠 Cérebro — caçada diária**: das 8h às 20h, todos os dias, até o teto da rampa de aquecimento (30 → 60 → 120 → 200 por dia). Os leads dos segmentos e cidades que mais respondem vão primeiro.
- **Intervalo personalizado:** o tempo entre uma mensagem e outra é calculado para chegar à meta até as 21h; fica mais curto com o número saudável e mais longo quando aparecem sinais de risco (sempre entre 1 e 15 minutos, aleatório).
- O freio continua ligado: se muita gente pedir para parar, o piloto pausa e avisa. A caçada do dia seguinte **não** religa um piloto pausado pelo freio; quem decide é você.
- A tela mostra o ranking (segmentos, cidades e estados que mais respondem). Amostra pequena não engana: a "estimativa" mistura a taxa real com a média geral. O resumo também fica na memória do Cérebro e chega no seu WhatsApp quando a caçada é criada.
- "Montar a caçada de hoje agora" roda na hora, sem esperar as 5h.
- Lembrete: o WhatsApp não tem um limite "seguro" para contato frio. Volume alto aumenta o risco de perder o número; use um número só para prospecção.

## Engenheiro conselheiro (Cérebro → Controles)
- O Claude Code do seu computador (o "engenheiro", de hora em hora, com o PC ligado) agora também **aconselha**:
  lê o retrato da plataforma (leads em conversa, clientes em risco, sites, alertas) e manda dicas.
- **Mensagens seguras saem sozinhas** (dá para desligar): só para lead que já conversou nos últimos 7 dias, está sem
  mensagem há 24 h e não pediu para parar; das 8h às 20h; até 10 por dia; uma a cada 3 dias por lead; texto curto
  sem preço, desconto, prazo, promessa ou link. O resto aparece em **Jarvis → Aprovações** com o motivo.
- **Dicas para aprovar:**
  - mensagem para cliente;
  - **design**: vira tarefa do engenheiro, que corrige e pede o seu OK para publicar;
  - **vendedora**: vira orientação que a IA da vendedora segue nas próximas respostas, sem mudar preço nem desconto;
  - dicas gerais: vão para a memória do Cérebro.
- **Site feito pelo engenheiro:** em Cérebro → Controles → "Pedir um site ao engenheiro", escolha a empresa e diga o
  que quer. Ele monta pelo Padrão GDS e entrega como prévia (celular e computador lado a lado). "Aprovar e colocar no
  ar" troca o site; o anterior fica no histórico de versões do Estúdio IA.
- Quem responde os clientes na hora continua sendo a vendedora (IA gratuita). Usar o Claude do seu plano como robô de
  atendimento não é permitido pelos termos dele; para isso seria a API paga.

## Missão definitiva (2026-12-15): pisos, ciclo de pagamento, piloto seguro, funil e risco

- **Pisos comerciais (servidor):** criação mínima **R$ 1.000** e mensalidade mínima **R$ 100**, em um só lugar
  (`includes/comercial_pisos.php`). Valem para a Prospecção, o "Virar cliente", a Vendedora IA, os vendedores, o
  Jarvis e as propostas. Vender abaixo só com **exceção autorizada pelo admin**, para um lead, com motivo (fica
  registrado com autor, data, piso, valor anterior e novo; vale 30 dias). Clientes atuais (inclusive os de R$ 99,90)
  **não foram reajustados**. Se o texto da oferta do piloto estiver abaixo do piso, ele não é usado nas mensagens.
- **Mercado Pago:** a chave é só `mercadopago_access_token` (Admin → Configurações). Um pagamento só dá baixa
  quando o webhook é válido **e** o pagamento é reconferido na API do MP (aprovado, em real, valor ≥ cobrado). O
  mesmo pagamento nunca quita duas cobranças; estorno/chargeback marca a cobrança e ela sai do recebido. Cada etapa
  fica em `pagamentos_eventos` (link gerado, cobrança emitida, confirmado, valor divergente…).
- **Piloto do WhatsApp:** janela 8h–20h para tudo que é automático; rampa 30/60/120/200; mensagem automática
  que ficou presa na fila (cadência > 2 h, resposta da IA > 12 h) não sai mais; fora da janela ela é reagendada
  para a abertura; **se você responder um lead (painel ou celular), a IA fica 24 h sem responder ele.**
- **Cérebro → Fechar vendas → "Onde a venda está parada":** interessados sem proposta, propostas sem resposta,
  aceitas sem cobrança, cobranças sem pagamento, clientes novos em implantação e clientes em risco, com o próximo passo.
- **Jarvis → Dinheiro → "Funil do dinheiro":** proposto, contratado, cobrado (emitido), recebido (confirmado),
  estornado, MRR, despesas e margem, cada um com "dados desde"; CAC só aparece com dado suficiente.
- **Jarvis — matriz de risco:** toda ação é baixo/médio/alto/crítico. Alto avisa antes de confirmar; crítico
  (suspender/cancelar cliente, apagar toda a memória, devolver a carteira de um vendedor, desligar o computador) só
  pelo painel, nunca pelo WhatsApp. Toda ação executada fica registrada (Cérebro → mudanças, origem "jarvis").
- **Backup do banco (Admin → Backup do banco):** o Supabase Free não faz backup, então a própria plataforma faz
  um por dia às 3h. A cópia fica fora da área pública do site, é conferida (registros por tabela e sha256) e são
  guardadas as 14 mais recentes. Pelo painel dá para fazer uma agora e baixar. **Baixe uma por semana e guarde fora
  da hospedagem.** A restauração é sempre num banco novo (`ferramentas/restaurar_backup.php`, passo a passo em
  `docs/operacao/BACKUP_E_RECUPERACAO.md`).
- **Prospecção → Piloto → fila e conector:** conector ligado/desligado (e quedas em 24 h), mensagens na fila agora
  e agendadas para a próxima janela, enviadas, falhas e respostas de hoje, pedidos para parar e recusas da semana.
  Mensagem automática atrasada é descartada, nunca disparada em massa quando o conector volta.
- **Diagnóstico → Operação:** saúde do backup, do cron (última execução, rotinas com erro, interrupções), do
  conector e da fila, num lugar só.
- **Planos antigos:** planos abaixo de R$ 100/mês continuam valendo para quem já os tem, mas aparecem desativados
  ("só contratos antigos") para cliente novo.


## Missão mestra (2026-12-15): WhatsApp estável, monitor externo, conciliação, aprovações e satisfação

- **Admin → WhatsApp → saúde do conector:** as quedas agora são separadas em **quedas reais** (o aparelho sumiu ou
  demorou para voltar), **religações automáticas** (o WhatsApp derrubou e o conector voltou em segundos — não
  atrapalham) e **falhas do site** (a ponte não respondeu). Mostra a **disponibilidade** em 24 h, o tempo fora do ar,
  a fila (pendentes, a mais velha, último envio e último recebimento) e três alertas: **rajada** (8+ quedas em
  15 min), **padrão repetido** (a mesma queda em intervalo regular) e **fila parada** (online mas sem enviar há 15 min).
  A rampa do piloto usa só as quedas reais, o tempo fora (≥ 2 h desce, ≥ 30 min segura) e as rajadas.
- **Conector 1.6.0:** registro estruturado em `dados/eventos.log`, **disjuntor** (6 quedas em 10 min → pausa de
  5/10/15 min em vez de religar sem parar), só zera as tentativas depois de 2 min estável, espera 8 s antes de
  enviar e, ao religar, o site manda a fila **em lotes de 3** por 5 min (não despeja o acumulado).
- **Monitor externo grátis:** `https://sitegestor.com/api/saude.php` responde **200** quando banco e cron estão em
  dia e **503** quando o cron passou de 20 min parado. Cadastre essa URL num monitor grátis (ex.: UptimeRobot, a cada
  5 min, alerta por e-mail). A resposta só diz ok/falha — nenhum dado da plataforma.
- **Financeiro → conciliação:** cada cobrança pode ser classificada como **Pix direto, transferência, Mercado Pago,
  em aberto, em negociação ou informação insuficiente**. Pix e transferência só dão baixa com a caixa "Conferi o
  dinheiro" marcada; Mercado Pago é reconferido na API do MP (sem token, fica "informação insuficiente"). Tudo fica
  registrado (quem, quando, nota). O quadro **"Onde está o dinheiro"** mostra cada cobrança num único estado
  (proposto, contratado, a vencer, vencido, negociação, não conciliado, recebido, estornado, cancelado); sem dado,
  aparece "dados insuficientes", nunca zero inventado. Estorno sai dos totais e, se era o único pagamento de quem
  veio por indicação, a indicação vira "estornada" e você recebe um aviso (os dias já dados não são tirados sozinhos).
- **Cérebro → aprovações:** toda mudança tem **risco** (baixo, médio, alto, crítico — a mesma tabela do Jarvis) e
  guarda quem pediu, o quê, por quê, os dados antes/depois, quando, **quem aprovou ou recusou, quando e o resultado**.
- **Relatórios → Pesquisa de satisfação (desligada):** pergunta de 0 a 10 por WhatsApp para os clientes do GDS com
  mais de 30 dias, no máximo uma vez a cada 90 dias, 3 por vez. **Só começa quando você clicar em "Ligar a
  pesquisa"** (fica registrado). Antes, veja como o cliente recebe em "ver a demonstração" (não grava nada). Nota de
  0 a 6 avisa você e marca o cliente como **risco alto de cancelamento** na Inteligência. O NPS só aparece com 3 ou
  mais respostas.

## Ciclo 2 da missão mestra (2026-12-15): lucro, comissão segura e painel central

- **Dashboard do admin → Painel central:** num lugar só, as vendas dos últimos 30 dias (captados, contatados,
  responderam, querem site, negociando, opt-out, propostas e contratos), o dinheiro do mês (recebido, imposto,
  comissões, despesas, lucro, MRR e vencidos), os clientes (ativos, pendentes, risco alto, suspensos, cancelados,
  indicações), a **saúde da operação** (banco, cron, backup, WhatsApp, Mercado Pago, custo de IA × teto) e as
  **aprovações pendentes** por risco. Pontos com problema aparecem num aviso no topo. Quando falta dado (ex.: o
  conector nunca mandou sinal, nenhuma despesa lançada), aparece **"dados insuficientes"**, nunca um número inventado.
- **Financeiro → Lucro e rentabilidade:** lucro conhecido do mês = recebido − imposto − comissões − despesas.
  Informe a **alíquota de imposto** (a do seu anexo/faixa do Simples, confira com o contador): fica registrada no
  Cérebro com quem mudou e quando. Sem a alíquota ou sem despesas lançadas, o lucro mostra "dados insuficientes" e
  diz o que falta. Mostra também quanto cada **canal** (indicação, vendedor, prospecção, direto) e cada **vendedor**
  trouxe nos últimos 12 meses; com menos de 3 pagamentos a tela avisa que ainda não dá para comparar.
- **Comissão de vendedor só com dinheiro recebido:** a venda fica "aguardando" até o cliente pagar. A baixa no
  Financeiro ou o pagamento confirmado no Mercado Pago libera a comissão sozinha; se o pagamento for estornado, volta
  para "aguardando". Marcar "pago" na mão sem pagamento do cliente é recusado com explicação. Comissão já paga ao
  vendedor não é desfeita sozinha (o GDS avisa você).
- **Correção:** o funil de dinheiro do Jarvis ignorava as despesas lançadas (mostrava margem maior que a real).
- **Testes de concorrência:** cliques simultâneos em "Marcar pago" geram uma única baixa, uma próxima cobrança, um
  prêmio de indicação e uma liberação de comissão; dois crons ao mesmo tempo não rodam em dobro.
- **Ensaio de recuperação:** com volume parecido com o de produção (sintético), a parte técnica da restauração do
  backup levou 6,3 s no ensaio local (`tests/ambiente/ensaio_rto.sh`).

## Sistema de fechamento da prospecção (2026-12-16)

Feito a partir da leitura das conversas reais (autorizada pelo dono): muita "resposta" era robô de atendimento, os
áudios ficavam sem leitura, ninguém recebia o preço e o funil marcava "fechado" sem pagamento.

- **Verdade do funil:** cada mensagem recebida ganha um tipo (pessoa, robô, áudio, mídia). Robô ("agradecemos o
  contato", menus "digite 1", formulários) fica na conversa, mas **não conta como resposta**, não muda o status e não
  aciona a IA. **"Fechado" só com pagamento confirmado** (a baixa no Financeiro ou no Mercado Pago faz isso sozinha);
  o painel recusa marcar "fechado" à mão sem recebimento. O histórico foi reclassificado uma vez, guardando o status
  anterior (`status_antes`), para dar para desfazer.
- **Leitor + estrategista:** a conversa vira uma **situação** (pediu o preço, precisa falar com o marido/sócio, já paga
  app, já tem site, achou caro, só se for grátis, vai pensar, sem tempo, não abre link, quem é, quer fechar, encerrou,
  reclamou das fotos, mandou áudio). Cada situação tem uma **mensagem fixa** escrita para ela (sem preço ou promessa
  inventada pela IA). No modo "sugerir", ela aparece como a sugestão nº 1; no automático, é enviada.
- **Preço na hora:** quem pergunta o preço recebe a oferta oficial — **R$ 1.000 de criação + R$ 149,90/mês** (nunca
  abaixo dos pisos; o preço que você definir para o lead vale mais) — com o **link de aceite** e a frase "Posso deixar
  o seu no ar hoje?". A mensalidade da oferta muda em Prospecção → Piloto → Vendedora IA.
- **7 dias grátis de verdade:** ao aceitar a proposta, o site entra no ar sozinho, o cliente recebe o endereço e o
  acesso no WhatsApp, e a cobrança (criação + 1ª mensalidade) vence no 7º dia. Dois dias antes, lembrete; sem
  pagamento, o site sai do ar (status suspenso) e **volta sozinho quando o pagamento cair**.
- **Áudio dos leads:** o conector já baixa e o GDS transcreve com IA (dentro do teto mensal); a transcrição entra na
  conversa no lugar de "[áudio]". Não precisa atualizar o conector.
- **Anti-robô insistente e seguro:** quando só um robô responde, o GDS pede quem cuida (1 dia depois), manda uma
  versão curta com a prévia (3 dias depois, outro horário) e então põe o lead na **sua lista** (ligação com roteiro
  pronto e, se tiver Instagram, direct). Nunca duas mensagens nossas seguidas sem alguém responder.
- **Reativação estratégica:** conversa parada há 3+ dias recebe **uma** mensagem pela situação em que parou (ex.:
  "fiquei te devendo o valor"), no máximo 8 por dia, dentro do horário comercial.
- **O Cérebro mede cada estratégia** (quantos receberam × quantos aceitaram ou pagaram, por ramo) e manda o **resumo de
  vendas às 19h** no seu WhatsApp; às segundas, vem junto o ranking das estratégias da semana.
- **Acompanhamento:** o Painel central e o Jarvis ("como estão as vendas?") mostram o **funil verdadeiro**: contatados →
  pessoas que responderam (robô fora) → receberam o preço → aceitaram → em teste → pagaram.
- Cada peça liga e desliga por botão em Prospecção → Piloto automático.
