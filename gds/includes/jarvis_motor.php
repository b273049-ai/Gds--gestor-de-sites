<?php
// ============================================================
// JARVIS — MOTOR DE CONSULTAS SEM IA (Jarvis Pro).
// Responde perguntas sobre os números da plataforma combinando, sem IA:
//   MÉTRICA (o quê)  ×  PERÍODO (quando)  ×  MODO (valor, comparação, quebra por dimensão, evolução, ranking).
// Ex.: "quanto entrou este mês?", "receita do mês passado por plano", "leads novos por cidade nos últimos 30 dias",
//      "agendamentos de março por empresa", "compare os pedidos desta semana com a passada", "top 5 cidades em leads".
// Segurança: todo pedaço de SQL vem do catálogo abaixo (constantes do código). Do texto do dono só saem ESCOLHAS
// entre opções fixas (qual métrica, qual período, qual dimensão) e números inteiros limitados; as datas vão como
// parâmetros do prepare. Nada do que o dono fala é concatenado na consulta.
// Disponível só para o admin (o Jarvis do vendedor tem as próprias regras e não vê números da plataforma).
// ============================================================
require_once __DIR__ . '/jarvis.php';

// ---------- origens (FROM) e dimensões reutilizáveis ----------
function jm_origens() {
    $emp = "LEFT JOIN segmentos sg ON sg.id = e.segmento_id";
    return [
        'E'  => "empresas e $emp LEFT JOIN planos pl ON pl.id = e.plano_id",
        'PA' => "pagamentos_assinaturas pa JOIN empresas e ON e.id = pa.empresa_id $emp LEFT JOIN planos pl ON pl.id = pa.plano_id",
        'P'  => "prospects p LEFT JOIN usuarios u ON u.id = p.vendedor_id",
        'L'  => "prosp_ligacoes l LEFT JOIN prospects p ON p.id = l.prospect_id",
        'V'  => "vendas_vendedor v JOIN usuarios u ON u.id = v.vendedor_id LEFT JOIN planos pl ON pl.id = v.plano_id",
        'CP' => "comercial_propostas cp LEFT JOIN planos pl ON pl.id = cp.plano_id LEFT JOIN prospects p ON p.id = cp.prospect_id",
        'AG' => "agendamentos a JOIN empresas e ON e.id = a.empresa_id $emp",
        'PD' => "pedidos pd JOIN empresas e ON e.id = pd.empresa_id $emp",
        'LD' => "leads ld JOIN empresas e ON e.id = ld.empresa_id $emp",
        'AV' => "avaliacoes av JOIN empresas e ON e.id = av.empresa_id $emp",
        'CL' => "clientes c JOIN empresas e ON e.id = c.empresa_id $emp",
        'W'  => "whatsapp_mensagens w LEFT JOIN empresas e ON e.id = w.empresa_id",
        'S'  => "sites s JOIN empresas e ON e.id = s.empresa_id $emp LEFT JOIN planos pl ON pl.id = e.plano_id",
        'MP' => "marketing_posts mp",
        'ML' => "marketing_leads ml",
        'JR' => "jarvis_roteiros r",
        'JT' => "jarvis_trends t",
        'JA' => "jarvis_acoes ja",
        'IA' => "ia_logs il LEFT JOIN empresas e ON e.id = il.empresa_id",
        'JD' => "jarvis_despesas d",
        'U'  => "usuarios u",
    ];
}

// Dimensões: rótulo, regex (no texto normalizado) e, por origem, a expressão SQL do agrupamento
function jm_dimensoes() {
    return [
        'segmento' => ['segmento', '/\bpor (segmento|ramo|nicho|setor|tipo de negocio)s?\b/u'],
        'plano'    => ['plano', '/\bpor planos?\b/u'],
        'cidade'   => ['cidade', '/\bpor cidades?\b|\b(quais|qual|que) cidades?\b/u'],
        'bairro'   => ['bairro', '/\bpor bairros?\b/u'],
        'categoria'=> ['categoria', '/\bpor categorias?\b/u'],
        'status'   => ['situação', '/\bpor (status|situac\w+|etapas?)\b/u'],
        'vendedor' => ['vendedor', '/\bpor vendedor(es|a|as)?\b|\b(qual|quais|que) vendedor(es|a)?\b/u'],
        'empresa'  => ['cliente', '/\bpor (empresa|cliente|loja|negocio)s?\b|\b(qual|quais|que) (empresa|cliente|loja)s?\b|\branking (de|das|dos) (empresas|clientes)\b/u'],
        'fonte'    => ['fonte', '/\bpor (fonte|origem|origens)\b/u'],
        'metodo'   => ['forma de pagamento', '/\bpor (metodo|forma|meio)s?( de pagamento)?\b/u'],
        'resultado'=> ['resultado', '/\bpor resultados?\b/u'],
        'canal'    => ['canal', '/\bpor (canal|canais)\b/u'],
        'evento'   => ['tipo de mensagem', '/\bpor (evento|tipo de mensagem)s?\b/u'],
        'rede'     => ['rede', '/\bpor (rede|redes sociais|rede social)\b/u'],
        'formato'  => ['formato', '/\bpor formatos?\b/u'],
        'tipo'     => ['tipo', '/\bpor tipos?\b/u'],
        'entrega'  => ['entrega', '/\bpor (tipo de )?entrega\b/u'],
        'nota'     => ['nota', '/\bpor (nota|estrelas?)\b/u'],
        'modo'     => ['modo de atendimento', '/\bpor modo( de atendimento)?\b/u'],
    ];
}

const JM_TEMPO = ['dia' => ['dia a dia', '/\b(por dia|dia a dia|diari[oa]s?|cada dia)\b/u'],
    'semana' => ['semana a semana', '/\b(por semana|semana a semana|semanal)\b/u'],
    'mes' => ['mês a mês', '/\b(por mes|mes a mes|mensal(mente)?|cada mes)\b/u']];

// ---------- catálogo de métricas ----------
// [nome falado, regex, origem, coluna de data (null = retrato de agora), agregação, filtro fixo, tipo, dims {chave => expr}, link]
function jm_metricas() {
    static $m = null; if ($m !== null) return $m;
    $dE = ['segmento' => "COALESCE(sg.nome,'Sem segmento')", 'plano' => "COALESCE(pl.nome,'Sem plano')", 'status' => "COALESCE(e.status,'—')", 'modo' => "COALESCE(e.modo_atendimento,'padrão')", 'empresa' => 'e.nome'];
    $dPA = ['segmento' => "COALESCE(sg.nome,'Sem segmento')", 'plano' => "COALESCE(pl.nome,'Sem plano')", 'metodo' => "COALESCE(NULLIF(pa.metodo,''),'não informado')", 'empresa' => 'e.nome'];
    $dP = ['cidade' => "COALESCE(NULLIF(p.cidade,''),'Sem cidade')", 'bairro' => "COALESCE(NULLIF(p.bairro,''),'Sem bairro')", 'categoria' => "COALESCE(NULLIF(p.categoria,''),'Sem categoria')",
        'segmento' => "COALESCE(NULLIF(p.segmento_slug,''),'Sem segmento')", 'fonte' => "COALESCE(NULLIF(p.fonte,''),'—')", 'status' => "COALESCE(p.status,'novo')", 'vendedor' => "COALESCE(u.nome,'Piloto / dono')"];
    $dL = ['resultado' => "COALESCE(NULLIF(l.resultado,''),'—')", 'canal' => "COALESCE(NULLIF(l.canal,''),'—')", 'cidade' => "COALESCE(NULLIF(p.cidade,''),'Sem cidade')"];
    $dV = ['vendedor' => 'u.nome', 'status' => 'v.status', 'plano' => "COALESCE(pl.nome,'Sem plano')"];
    $dCP = ['plano' => "COALESCE(pl.nome,'Sem plano')", 'cidade' => "COALESCE(NULLIF(p.cidade,''),'Sem cidade')"];
    $dAG = ['empresa' => 'e.nome', 'status' => "COALESCE(a.status,'—')", 'segmento' => "COALESCE(sg.nome,'Sem segmento')", 'fonte' => "COALESCE(NULLIF(a.origem,''),'site')"];
    $dPD = ['empresa' => 'e.nome', 'status' => "COALESCE(pd.status,'—')", 'tipo' => "COALESCE(NULLIF(pd.tipo,''),'pedido')", 'entrega' => "COALESCE(NULLIF(pd.tipo_entrega,''),'—')",
        'metodo' => "COALESCE(NULLIF(pd.forma_pagamento,''),'não informado')", 'segmento' => "COALESCE(sg.nome,'Sem segmento')"];
    $dLD = ['empresa' => 'e.nome', 'fonte' => "COALESCE(NULLIF(ld.origem,''),'site')", 'segmento' => "COALESCE(sg.nome,'Sem segmento')", 'status' => "COALESCE(NULLIF(ld.etapa,''),'novo')"];
    $dAV = ['empresa' => 'e.nome', 'nota' => "av.nota::text || ' estrela(s)'", 'fonte' => "COALESCE(NULLIF(av.origem,''),'site')", 'segmento' => "COALESCE(sg.nome,'Sem segmento')"];
    $dCL = ['empresa' => 'e.nome', 'segmento' => "COALESCE(sg.nome,'Sem segmento')"];
    $dW = ['evento' => "COALESCE(NULLIF(w.evento,''),'—')", 'empresa' => "COALESCE(e.nome,'Plataforma')", 'canal' => "COALESCE(NULLIF(w.canal,''),'—')", 'status' => 'w.status'];
    $dS = ['segmento' => "COALESCE(sg.nome,'Sem segmento')", 'plano' => "COALESCE(pl.nome,'Sem plano')", 'empresa' => 'e.nome', 'formato' => "COALESCE(NULLIF(s.visual,''),'limpo')"];
    $pago = "pa.status = 'pago'"; $venc = "pa.status IN ('pendente','atrasado') AND pa.vencimento < CURRENT_DATE";
    return $m = [
        // --- clientes da plataforma ---
        'clientes_novos' => ['clientes novos', '/\b(clientes?|empresas?|assinantes?) nov[oa]s?\b|\bnov[oa]s? (clientes?|empresas?|assinantes?)\b|\bcadastr\w+ de (clientes?|empresas?)\b|\bquantos clientes (entraram|chegaram|fechamos)\b/u', 'E', 'e.criado_em', 'COUNT(*)', '', 'qtd', $dE, 'empresas.php'],
        'clientes_ativos' => ['clientes ativos', '/\b(clientes?|empresas?|assinantes?) ativ[oa]s?\b|\bquantos clientes (eu )?tenho\b|\bbase de clientes\b/u', 'E', null, 'COUNT(*)', "e.status = 'ativo'", 'qtd', $dE, 'empresas.php?status=ativo'],
        'clientes_suspensos' => ['clientes suspensos', '/\b(clientes?|empresas?) suspens[oa]s?\b/u', 'E', null, 'COUNT(*)', "e.status = 'suspenso'", 'qtd', $dE, 'empresas.php?status=suspenso'],
        'clientes_pendentes' => ['clientes pendentes', '/\b(clientes?|empresas?) pendentes?\b/u', 'E', null, 'COUNT(*)', "e.status = 'pendente'", 'qtd', $dE, 'empresas.php?status=pendente'],
        'clientes_cancelados' => ['clientes cancelados', '/\b(clientes?|empresas?) cancelad[oa]s?\b|\bcancelamentos?\b/u', 'E', null, 'COUNT(*)', "e.status = 'cancelado'", 'qtd', $dE, 'empresas.php?status=cancelado'],
        'mrr' => ['recorrente mensal', '/\b(mrr|recorrente|receita recorrente|mensalidades? somadas?|soma dos planos)\b/u', 'E', null, 'COALESCE(SUM(pl.valor),0)', "e.status = 'ativo'", 'dinheiro', $dE, 'relatorios.php'],
        'plano_medio' => ['valor médio do plano', '/\b(plano medio|valor medio (do|dos) planos?|ticket medio (do|dos) planos?)\b/u', 'E', null, 'COALESCE(AVG(pl.valor),0)', "e.status = 'ativo'", 'dinheiro', $dE, 'planos.php'],
        'sites_publicados' => ['sites publicados', '/\bsites? (publicados?|no ar|online)\b/u', 'S', null, 'COUNT(*)', 's.publicado = true', 'qtd', $dS, 'empresas.php'],
        'sites_rascunho' => ['sites em rascunho', '/\bsites? (em rascunho|sem publicar|nao publicados?|fora do ar)\b/u', 'S', null, 'COUNT(*)', "s.publicado = false AND e.status = 'ativo'", 'qtd', $dS, 'empresas.php'],
        'sites_ia' => ['sites feitos pela IA', '/\bsites? (feitos? )?(pela|com|por) ia\b/u', 'S', null, 'COUNT(*)', 's.ia_modo_total = true', 'qtd', $dS, 'empresas.php'],
        // --- dinheiro ---
        'pedidos_valor' => ['valor dos pedidos', '/\b(valor|faturamento|receita|vendas) (dos|de|em|nos) pedidos?\b/u', 'PD', 'pd.criado_em', 'COALESCE(SUM(pd.valor),0)', "COALESCE(pd.status,'') <> 'cancelado'", 'dinheiro', $dPD, 'empresas.php'],
        'agendamentos_valor' => ['valor dos agendamentos', '/\b(valor|faturamento|receita) (dos|de|nos) agendamentos?\b/u', 'AG', 'a.data_hora', 'COALESCE(SUM(a.valor),0)', "a.status NOT IN ('cancelado','faltou')", 'dinheiro', $dAG, 'empresas.php'],
        'pagamentos' => ['pagamentos recebidos', '/\b(pagamentos? (recebidos?|confirmados?|feitos?)|quantos pagaram|quantas mensalidades (foram )?pagas?)\b/u', 'PA', 'pa.pago_em', 'COUNT(*)', $pago, 'qtd', $dPA, 'financeiro.php'],
        'pedidos_ticket' => ['ticket médio dos pedidos', '/\bticket medio (dos|de) pedidos?\b|\bvalor medio (dos|de) pedidos?\b/u', 'PD', 'pd.criado_em', 'COALESCE(AVG(pd.valor),0)', "COALESCE(pd.status,'') <> 'cancelado' AND pd.valor > 0", 'dinheiro', $dPD, 'empresas.php'],
        'ticket' => ['ticket médio', '/\b(ticket medio|valor medio (pago|recebido|das mensalidades|dos pagamentos))\b/u', 'PA', 'pa.pago_em', 'COALESCE(AVG(pa.valor),0)', $pago, 'dinheiro', $dPA, 'financeiro.php'],
        'cobrancas_vencidas' => ['cobranças vencidas', '/\b(cobrancas?|mensalidades?|faturas?|boletos?) (vencid\w+|atrasad\w+|em atraso)\b|\binadimpl\w+\b/u', 'PA', 'pa.vencimento', 'COUNT(*)', $venc, 'qtd', $dPA, 'financeiro.php'],
        'valor_vencido' => ['valor em atraso', '/\b(valor|dinheiro|total) (vencido|atrasado|em atraso|devido)\b|\bquanto (me )?devem\b/u', 'PA', 'pa.vencimento', 'COALESCE(SUM(pa.valor),0)', $venc, 'dinheiro', $dPA, 'financeiro.php'],
        'a_receber' => ['a receber', '/\b(a receber|vai entrar|vao pagar|previsto para entrar|mensalidades? a vencer|vencimentos?)\b/u', 'PA', 'pa.vencimento', 'COALESCE(SUM(pa.valor),0)', "pa.status = 'pendente' AND pa.vencimento >= CURRENT_DATE", 'dinheiro', $dPA, 'financeiro.php'],
        'custos_fixos' => ['custos fixos', '/\b(custos? fixos?|despesas? fixas?|contas? fix\w+)\b/u', 'JD', null, 'COALESCE(SUM(d.valor),0)', 'd.fixa = true AND COALESCE(d.ativa,true) = true', 'dinheiro', ['categoria' => "COALESCE(NULLIF(d.categoria,''),'outros')"], 'jarvis.php?aba=dinheiro'],
        'despesas' => ['despesas lançadas', '/\b(despesas?|gastos?|gastei|custos? variave\w+|saidas?)\b/u', 'JD', 'd.data', 'COALESCE(SUM(d.valor),0)', 'COALESCE(d.fixa,false) = false', 'dinheiro', ['categoria' => "COALESCE(NULLIF(d.categoria,''),'outros')"], 'jarvis.php?aba=dinheiro'],
        // --- prospecção ---
        'leads_responderam' => ['leads que responderam', '/\b(leads?|prospects?|contatos?) (que )?respond\w+\b|\brespostas? (dos|de) leads?\b|\bquantos respond\w+\b/u', 'P', 'p.respondeu_em', 'COUNT(*)', '', 'qtd', $dP, 'prospeccao.php'],
        'previas_abertas' => ['prévias abertas', '/\bpr[e]vias? (abertas?|vistas?|visitadas?)\b|\babriram a previa\b/u', 'P', 'p.previa_aberta_em', 'COUNT(*)', '', 'qtd', $dP, 'prospeccao.php'],
        'quero_site' => ['pedidos de "quero este site"', '/\bquer(o|em) (este|esse|o) site\b|\bpediram o site\b/u', 'P', 'p.quer_site_em', 'COUNT(*)', '', 'qtd', $dP, 'prospeccao.php'],
        'leads_contatados' => ['leads contatados', '/\b(leads?|prospects?) (contatad\w+|chamad\w+|abordad\w+)\b|\bquantos (eu )?(chamei|contatei|abordei)\b|\bprimeiros? contatos?\b/u', 'P', 'p.contatado_em', 'COUNT(*)', '', 'qtd', $dP, 'prospeccao.php'],
        'leads_fechados' => ['leads que viraram cliente', '/\b(leads?|prospects?) (fechad\w+|convertid\w+|que (viraram|fecharam))\b|\bvendas? fechadas?\b|\bquantos (sites )?(eu )?(vendi|fechei)\b/u', 'P', 'p.atualizado_em', 'COUNT(*)', "p.status IN ('fechado','cliente')", 'qtd', $dP, 'prospeccao.php'],
        'leads_descartados' => ['leads descartados', '/\b(leads?|prospects?) descartad\w+\b/u', 'P', 'p.atualizado_em', 'COUNT(*)', "p.status = 'descartado'", 'qtd', $dP, 'prospeccao.php'],
        'optouts' => ['leads que pediram para parar', '/\b(opt ?outs?|pediram para (parar|sair)|descadastr\w+)\b/u', 'P', 'p.optout_em', 'COUNT(*)', '', 'qtd', $dP, 'prospeccao.php'],
        'score_medio' => ['score médio dos leads', '/\b(score|nota) medi[oa] (dos|de) leads?\b|\bscore medio\b/u', 'P', 'p.score_ia_em', 'COALESCE(AVG(p.score_ia),0)', 'p.score_ia IS NOT NULL', 'media', $dP, 'comercial.php'],
        'leads_base' => ['leads na base', '/\b(leads?|prospects?) (na base|no total|cadastrados?|em aberto)\b|\btamanho da base\b/u', 'P', null, 'COUNT(*)', "COALESCE(p.status,'novo') NOT IN ('fechado','descartado','cliente')", 'qtd', $dP, 'prospeccao.php'],
        'ligacoes' => ['ligações', '/\b(ligac(ao|oes)|chamadas? telefonic\w+|telefonemas?|liguei)\b/u', 'L', 'l.criado_em', 'COUNT(*)', '', 'qtd', $dL, 'ligacoes.php'],
        'duracao_ligacao' => ['duração média das ligações', '/\b(duracao|tempo) medi[oa] (das|de) ligac\w+\b/u', 'L', 'l.criado_em', 'COALESCE(AVG(l.duracao_seg),0)', 'l.duracao_seg > 0', 'segundos', $dL, 'ligacoes.php'],
        'valor_propostas' => ['valor das propostas aceitas', '/\bvalor (das|de) propostas?\b/u', 'CP', 'cp.aceita_em', 'COALESCE(SUM(cp.valor),0)', 'cp.aceita_em IS NOT NULL', 'dinheiro', $dCP, 'comercial.php'],
        'propostas_aceitas' => ['propostas aceitas', '/\bpropostas? aceit\w+\b/u', 'CP', 'cp.aceita_em', 'COUNT(*)', '', 'qtd', $dCP, 'comercial.php'],
        'propostas_vistas' => ['propostas vistas', '/\bpropostas? (vistas?|abertas?|lidas?)\b/u', 'CP', 'cp.vista_em', 'COUNT(*)', '', 'qtd', $dCP, 'comercial.php'],
        'propostas' => ['propostas criadas', '/\bpropostas?\b/u', 'CP', 'cp.criado_em', 'COUNT(*)', '', 'qtd', $dCP, 'comercial.php'],
        // --- vendedores ---
        'comissoes_pagas' => ['comissões pagas', '/\bcomiss(ao|oes) pagas?\b/u', 'V', 'v.comissao_paga_em', 'COALESCE(SUM(v.comissao),0)', "v.status = 'comissao_paga'", 'dinheiro', $dV, 'vendedores.php'],
        'comissoes_pagar' => ['comissões a pagar', '/\bcomiss(ao|oes) (a pagar|liberad\w+|pendentes?|para pagar)\b/u', 'V', null, 'COALESCE(SUM(v.comissao),0)', "v.status = 'pago'", 'dinheiro', $dV, 'vendedores.php'],
        'comissoes' => ['comissões geradas', '/\bcomiss(ao|oes)\b/u', 'V', 'v.criado_em', 'COALESCE(SUM(v.comissao),0)', "v.status <> 'cancelada'", 'dinheiro', $dV, 'vendedores.php'],
        'valor_criacao' => ['taxas de criação vendidas', '/\b(taxas? de criac\w+|valor de criac\w+|criac(ao|oes) vendidas?)\b/u', 'V', 'v.criado_em', 'COALESCE(SUM(v.valor_criacao),0)', "v.status <> 'cancelada'", 'dinheiro', $dV, 'vendedores.php'],
        'vendas_vendedores' => ['vendas dos vendedores', '/\bvendas? (dos|das|de) vendedor\w*\b|\bvendedor\w* (vendeu|venderam|fechou|fecharam)\b|\bvendas da equipe\b/u', 'V', 'v.criado_em', 'COUNT(*)', "v.status <> 'cancelada'", 'qtd', $dV, 'vendedores.php'],
        'vendedores_ativos' => ['vendedores ativos', '/\bvendedor(es|as)? ativ[oa]s?\b|\bquantos vendedores\b/u', 'U', null, 'COUNT(*)', "u.role = 'vendedor' AND u.ativo = true", 'qtd', [], 'vendedores.php'],
        // --- o que acontece nos sites dos clientes ---
        'agendamentos_cancelados' => ['agendamentos cancelados', '/\bagendamentos? cancelad\w+\b|\bfaltas?\b|\bno ?shows?\b/u', 'AG', 'a.data_hora', 'COUNT(*)', "a.status IN ('cancelado','faltou')", 'qtd', $dAG, 'empresas.php'],
        'agendamentos' => ['agendamentos', '/\b(agendamentos?|horarios? marcados?|marcac(ao|oes)|reservas? de horario)\b/u', 'AG', 'a.data_hora', 'COUNT(*)', "a.status <> 'cancelado'", 'qtd', $dAG, 'empresas.php'],
        'pedidos_cancelados' => ['pedidos cancelados', '/\bpedidos? cancelad\w+\b/u', 'PD', 'pd.criado_em', 'COUNT(*)', "pd.status = 'cancelado'", 'qtd', $dPD, 'empresas.php'],
        'pedidos' => ['pedidos', '/\b(pedidos?|encomendas?|delivery|orcamentos? (pedidos|recebidos))\b/u', 'PD', 'pd.criado_em', 'COUNT(*)', "COALESCE(pd.status,'') <> 'cancelado'", 'qtd', $dPD, 'empresas.php'],
        'contatos_sites' => ['contatos recebidos pelos sites', '/\b(contatos?|mensagens?|formularios?) (recebid\w+ )?(pelos|nos|dos) sites?\b|\bleads? dos clientes\b/u', 'LD', 'ld.criado_em', 'COUNT(*)', '', 'qtd', $dLD, 'empresas.php'],
        'nota_media' => ['nota média das avaliações', '/\b(nota|media) (media )?(das|de) avaliac\w+\b|\bnota media\b|\bmedia de estrelas\b/u', 'AV', 'av.criado_em', 'COALESCE(AVG(av.nota),0)', '', 'media', $dAV, 'empresas.php'],
        'avaliacoes' => ['avaliações', '/\b(avaliac(ao|oes)|reviews?|estrelas recebidas)\b/u', 'AV', 'av.criado_em', 'COUNT(*)', '', 'qtd', $dAV, 'empresas.php'],
        'clientes_finais' => ['clientes cadastrados pelas empresas', '/\bclientes? (finais|das empresas|dos clientes|cadastrados pelas empresas)\b/u', 'CL', 'c.criado_em', 'COUNT(*)', '', 'qtd', $dCL, 'empresas.php'],
        // --- WhatsApp, marketing, Jarvis ---
        'wa_erros' => ['mensagens de WhatsApp com erro', '/\b(mensagens?|envios?|whats\w*|zap) (com )?(erro|falha|falharam|falhad\w+)\b|\bfalhas? (no|do|de) (whats\w*|zap|envio)\b/u', 'W', 'w.criado_em', 'COUNT(*)', "w.status = 'erro'", 'qtd', $dW, 'whatsapp.php'],
        'wa_fila' => ['mensagens na fila do WhatsApp', '/\b(fila|na fila) (do|de) (whats\w*|zap)\b|\bmensagens? (na fila|pendentes?|esperando)\b/u', 'W', null, 'COUNT(*)', "w.status IN ('pendente','manual','aguardando')", 'qtd', $dW, 'whatsapp.php'],
        'wa_enviadas' => ['mensagens de WhatsApp enviadas', '/\b(mensagens?|whats\w*|zaps?) (enviad\w+|mandad\w+|disparad\w+)\b|\bquantas mensagens\b|\benvios? (de|no) (whats\w*|zap)\b/u', 'W', 'w.enviado_em', 'COUNT(*)', "w.status = 'enviado'", 'qtd', $dW, 'whatsapp.php'],
        'posts' => ['posts criados', '/\b(posts?|postagens?|publicac(ao|oes))( de marketing| criad\w+)?\b/u', 'MP', 'mp.criado_em', 'COUNT(*)', '', 'qtd', ['rede' => "COALESCE(NULLIF(mp.rede,''),'—')", 'formato' => "COALESCE(NULLIF(mp.formato,''),'—')"], 'marketing.php'],
        'leads_redes' => ['leads das redes sociais', '/\bleads? (das|de|nas) redes( sociais)?\b|\bleads? (do|de) (instagram|tiktok|facebook)\b|\bcomentarios? que viraram leads?\b/u', 'ML', 'ml.criado_em', 'COUNT(*)', '', 'qtd', ['rede' => "COALESCE(NULLIF(ml.rede,''),'—')", 'status' => "COALESCE(NULLIF(ml.etapa,''),'novo')"], 'marketing.php'],
        'roteiros' => ['roteiros criados', '/\broteiros?\b/u', 'JR', 'r.criado_em', 'COUNT(*)', '', 'qtd', ['formato' => "COALESCE(r.formato,'—')", 'status' => "COALESCE(r.status,'—')", 'fonte' => "COALESCE(r.fonte,'—')"], 'jarvis.php?aba=roteiros'],
        'tendencias' => ['tendências coletadas', '/\b(tendencias?|trends?) (coletad\w+|encontrad\w+|do radar)\b/u', 'JT', 't.criado_em', 'COUNT(*)', '', 'qtd', ['fonte' => "COALESCE(t.fonte,'—')", 'segmento' => "COALESCE(NULLIF(t.nicho,''),'geral')"], 'jarvis.php?aba=radar'],
        'acoes_enviadas' => ['ações aprovadas e enviadas', '/\b(acoes?|sugestoes?|mensagens?) (aprovad\w+|enviad\w+ pelo jarvis|executad\w+)\b/u', 'JA', 'ja.decidido_em', 'COUNT(*)', "ja.status IN ('executada','manual')", 'qtd', ['tipo' => 'ja.tipo'], 'jarvis.php?aba=aprovacoes'],
        'acoes_sugeridas' => ['ações sugeridas pelo Jarvis', '/\b(acoes?|sugestoes?) (sugerid\w+|preparad\w+|criad\w+)\b/u', 'JA', 'ja.criado_em', 'COUNT(*)', '', 'qtd', ['tipo' => 'ja.tipo', 'status' => 'ja.status'], 'jarvis.php?aba=aprovacoes'],
        'uso_ia' => ['usos de IA pelas empresas', '/\b(uso|usos|chamadas?) (de|da) ia\b|\bquantas vezes (usaram|usou) a ia\b/u', 'IA', 'il.criado_em', 'COUNT(*)', '', 'qtd', ['empresa' => "COALESCE(e.nome,'Plataforma')"], 'diagnostico.php'],
        'leads_novos' => ['leads novos', '/\b(leads?|prospects?|contatos? de prospec\w+)( nov[oa]s?| encontrad\w+| achad\w+| cacad\w+)?\b/u', 'P', 'p.criado_em', 'COUNT(*)', '', 'qtd', $dP, 'prospeccao.php'],
        'receita' => ['receita recebida', '/\b(receita|faturamento|fatur\w+|entrou|entraram|recebi|recebemos|recebid[oa]s?|ganhei|ganhamos|arrecad\w+|vendi em mensalidades?)\b/u', 'PA', 'pa.pago_em', 'COALESCE(SUM(pa.valor),0)', $pago, 'dinheiro', $dPA, 'financeiro.php'],
    ];
}

// ---------- períodos ----------
// Cada um devolve [início, fim (exclusivo), início anterior, fim anterior, rótulo, rótulo do anterior]; null = sem filtro
const JM_MESES = ['janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const JM_MESES_ROT = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const JM_DIAS_FIXOS = [7, 15, 30, 60, 90];

function jm_periodos_lista() {
    $l = ['hoje' => '/\bhoje\b/u', 'ontem' => '/\bontem\b/u', 'semana_passada' => '/\bsemana passada\b|\bultima semana\b/u', 'esta_semana' => '/\b(esta|essa|nessa|nesta|desta|dessa) semana\b|\bda semana\b|\bsemana atual\b/u',
        'mes_passado' => '/\bmes passado\b|\bultimo mes\b/u', 'este_mes' => '/\b(este|esse|neste|nesse|deste|desse) mes\b|\bdo mes\b|\bno mes\b|\bmes atual\b/u',
        'ano_passado' => '/\bano passado\b/u', 'este_ano' => '/\b(este|esse|neste|nesse|deste|desse) ano\b|\bdo ano\b|\bno ano\b/u'];
    foreach (JM_DIAS_FIXOS as $d) $l['dias_' . $d] = '/\bultimos ' . $d . ' dias\b/u';
    foreach (JM_MESES as $i => $mes) $l['mes_' . ($i + 1)] = '/\b(em|de|no mes de|durante) ' . $mes . '\b/u';
    $l['total'] = '/\b(desde (sempre|o inicio|o comeco)|no total|de todos os tempos|total geral|historico)\b/u';
    return $l;
}

function jm_periodo_datas($chave, $nDias = null) {
    $d = fn($ts) => date('Y-m-d', $ts);
    $hoje = strtotime('today'); $amanha = strtotime('tomorrow');
    if ($chave === 'total') return null;
    if ($chave === 'hoje') return [$d($hoje), $d($amanha), $d($hoje - 86400), $d($hoje), 'hoje', 'ontem'];
    if ($chave === 'ontem') return [$d($hoje - 86400), $d($hoje), $d($hoje - 2 * 86400), $d($hoje - 86400), 'ontem', 'anteontem'];
    $seg = strtotime('monday this week', $hoje);
    if ($chave === 'esta_semana') return [$d($seg), $d($amanha), $d(strtotime('-7 days', $seg)), $d(strtotime('-7 days', $amanha)), 'nesta semana', 'o mesmo trecho da semana passada'];
    if ($chave === 'semana_passada') return [$d(strtotime('-7 days', $seg)), $d($seg), $d(strtotime('-14 days', $seg)), $d(strtotime('-7 days', $seg)), 'na semana passada', 'a semana anterior'];
    $ini = strtotime(date('Y-m-01', $hoje));
    if ($chave === 'este_mes') { $pIni = strtotime('-1 month', $ini); $pFim = min(strtotime('-1 month', $amanha), $ini); return [$d($ini), $d($amanha), $d($pIni), $d($pFim), 'neste mês', 'o mesmo período do mês passado']; }
    if ($chave === 'mes_passado') { $pIni = strtotime('-1 month', $ini); return [$d($pIni), $d($ini), $d(strtotime('-1 month', $pIni)), $d($pIni), 'no mês passado', 'o mês anterior']; }
    $ano = strtotime(date('Y-01-01', $hoje));
    if ($chave === 'este_ano') return [$d($ano), $d($amanha), $d(strtotime('-1 year', $ano)), $d(strtotime('-1 year', $amanha)), 'neste ano', 'o mesmo período do ano passado'];
    if ($chave === 'ano_passado') { $a1 = strtotime('-1 year', $ano); return [$d($a1), $d($ano), $d(strtotime('-1 year', $a1)), $d($a1), 'no ano passado', 'o ano anterior']; }
    if (str_starts_with($chave, 'dias_')) {
        $n = max(1, min(730, (int)($nDias ?: substr($chave, 5))));
        $i = strtotime("-" . ($n - 1) . " days", $hoje);
        return [$d($i), $d($amanha), $d(strtotime("-$n days", $i)), $d($i), "nos últimos $n dias", "os $n dias anteriores"];
    }
    if (str_starts_with($chave, 'mes_')) {
        $m = (int)substr($chave, 4); $a = (int)date('Y');
        if ($m > (int)date('n')) $a--;
        $i = strtotime(sprintf('%04d-%02d-01', $a, $m)); $f = strtotime('+1 month', $i);
        return [$d($i), $d($f), $d(strtotime('-1 month', $i)), $d($i), 'em ' . JM_MESES_ROT[$m - 1] . ($a !== (int)date('Y') ? " de $a" : ''), JM_MESES_ROT[($m + 10) % 12]];
    }
    return null;
}

// ---------- entender a pergunta ----------
function jm_entender($norm) {
    if (($_SESSION['role'] ?? '') === 'vendedor') return null;
    if (preg_match('/\\b(quentes?|lista do dia|em risco)\\b/u', $norm)) return null;
    $met = null;
    foreach (jm_metricas() as $k => $def) if (preg_match($def[1], $norm)) { $met = $k; break; }
    if (!$met) return null;
    $per = null; $nDias = null;
    if (preg_match('/\bultimos (\d{1,3}) dias\b/u', $norm, $x)) { $per = 'dias_' . (in_array((int)$x[1], JM_DIAS_FIXOS, true) ? (int)$x[1] : 'n'); $nDias = (int)$x[1]; }
    else foreach (jm_periodos_lista() as $k => $re) if (preg_match($re, $norm)) { $per = $k; break; }
    $dim = null; foreach (jm_dimensoes() as $k => $dd) if (preg_match($dd[1], $norm)) { $dim = $k; break; }
    if (!$dim && preg_match('/\b(top \d+|ranking|maiores|melhores|piores|campe\w+|lider\w*)\b/u', $norm)) {
        $nomes = ['cidade' => 'cidades?', 'bairro' => 'bairros?', 'segmento' => 'segmentos?|nichos?|ramos?', 'vendedor' => 'vendedor(es|as)?', 'empresa' => 'empresas?|clientes?|lojas?',
            'plano' => 'planos?', 'categoria' => 'categorias?', 'rede' => 'redes?', 'fonte' => 'fontes?|origens?', 'formato' => 'formatos?'];
        foreach ($nomes as $k => $re) if (preg_match('/\b(top \d+|ranking|maiores|melhores|piores|campe\w+|lider\w*)( de| das| dos| da| do)? (' . $re . ')\b/u', $norm)) { $dim = $k; break; }
    }
    $tempo = null; foreach (JM_TEMPO as $k => $tt) if (preg_match($tt[1], $norm)) { $tempo = $k; break; }
    $comparar = (bool)preg_match('/\b(compar\w+|versus|vs|contra|em relacao a|cresceu|caiu|aumentou|diminuiu|variac\w+|evoluiu)\b/u', $norm);
    $asc = (bool)preg_match('/\b(menor(es)?|menos|pior(es)?|mais fracos?|ultimos colocados)\b/u', $norm);
    $lim = preg_match('/\b(?:top|os|as)?\s*(\d{1,2}) (?:maiores|menores|melhores|piores|primeiros|mais)\b|\btop (\d{1,2})\b/u', $norm, $x) ? (int)($x[1] ?: $x[2]) : 10;
    $pergunta = (bool)preg_match('/\b(quant[oa]s?|qual|quais|total|numero de|media|ranking|top|maior|menor|soma|compar\w+|mostr\w+|me (diz|diga|fala)|como (foi|foram|esta|estao|ta|tao)|tivemos|tive|teve|houve)\b/u', $norm);
    $curta = count(explode(' ', $norm)) >= 2 && count(explode(' ', $norm)) <= 7 && !in_array($met, ['receita', 'leads_novos'], true);
    if (!$per && !$dim && !$tempo && !$comparar && !$pergunta && !$curta) return null;
    // "quanto entrou este mês?" puro: a rotina de dinheiro dá a visão completa (receita, despesas, a receber)
    if ($met === 'receita' && !$dim && !$tempo && !$comparar && in_array($per, [null, 'este_mes'], true)) return null;
    return ['metrica' => $met, 'periodo' => $per, 'n_dias' => $nDias, 'dim' => $dim, 'tempo' => $tempo, 'comparar' => $comparar, 'asc' => $asc, 'limite' => max(1, min(20, $lim))];
}

// ---------- executar ----------
function jm_formatar($v, $tipo) {
    if ($tipo === 'dinheiro') return jarvis_dinheiro((float)$v);
    if ($tipo === 'media') return number_format((float)$v, 1, ',', '.');
    if ($tipo === 'segundos') { $s = (int)round((float)$v); return $s >= 60 ? intdiv($s, 60) . ' min ' . ($s % 60) . ' s' : $s . ' s'; }
    return number_format((float)$v, 0, ',', '.');
}

function jm_consultar($sql, $params) {
    global $pdo;
    $st = $pdo->prepare($sql); $st->execute($params);
    return $st->fetchAll();
}

function jm_responder_consulta($q) {
    $defs = jm_metricas(); $def = $defs[$q['metrica']] ?? null;
    if (!$def) return null;
    [$nome, , $orig, $col, $agg, $filtro, $tipo, $dims, $link] = $def;
    $from = jm_origens()[$orig];
    $t = jarvis_perfil()['tratamento'];
    $snapshot = $col === null;
    $per = $snapshot ? null : ($q['periodo'] ?: (in_array($nome, ['cobrancas_vencidas', 'valor_vencido', 'a_receber'], true) ? 'total' : 'este_mes'));
    $datas = $per ? jm_periodo_datas($per, $q['n_dias']) : null;
    $where = $filtro !== '' ? [$filtro] : [];
    $params = [];
    if ($datas) { $where[] = "$col >= ? AND $col < ?"; $params[] = $datas[0]; $params[] = $datas[1]; }
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $quando = $snapshot ? 'agora' : ($datas ? $datas[4] : 'desde o início');
    $card = []; $texto = '';
    try {
        if ($q['tempo'] && !$snapshot) {
            $trunc = ['dia' => 'day', 'semana' => 'week', 'mes' => 'month'][$q['tempo']];
            $fmt = ['dia' => 'd/m', 'semana' => 'd/m', 'mes' => 'm/Y'][$q['tempo']];
            $rs = jm_consultar("SELECT date_trunc('$trunc', $col) AS g, $agg AS v FROM $from$w GROUP BY 1 ORDER BY 1 DESC LIMIT 31", $params);
            $rs = array_reverse($rs);
            if (!$rs) return ['texto' => jarvis_frase('ok') . " Não houve $nome $quando."];
            $melhor = $rs[0]; foreach ($rs as $r) if ((float)$r['v'] > (float)$melhor['v']) $melhor = $r;
            $soma = array_sum(array_map(fn($r) => (float)$r['v'], $rs));
            $texto = jarvis_frase('ok') . ' ' . ucfirst($nome) . ' ' . JM_TEMPO[$q['tempo']][0] . " $quando. O pico foi " . ($q['tempo'] === 'semana' ? 'na semana de ' : 'em ') . date($fmt, strtotime($melhor['g'])) . ' com ' . jm_formatar($melhor['v'], $tipo) . '.';
            if (in_array($tipo, ['qtd', 'dinheiro'], true)) $texto .= ' Total: ' . jm_formatar($soma, $tipo) . '.';
            $card = ['titulo' => ucfirst($nome) . ' — ' . JM_TEMPO[$q['tempo']][0], 'itens' => array_map(fn($r) => ['texto' => date($fmt, strtotime($r['g'])) . ': ' . jm_formatar($r['v'], $tipo), 'link' => $link], array_slice($rs, -12))];
        } elseif ($q['dim']) {
            if (!isset($dims[$q['dim']])) {
                $ok = array_map(fn($k) => jm_dimensoes()[$k][0], array_keys($dims));
                return ['texto' => "Não separo $nome por " . jm_dimensoes()[$q['dim']][0] . ", $t." . ($ok ? ' Consigo por: ' . implode(', ', $ok) . '.' : '')];
            }
            $expr = $dims[$q['dim']]; $ordem = $q['asc'] ? 'ASC' : 'DESC'; $lim = (int)$q['limite'];
            $rs = jm_consultar("SELECT $expr AS g, $agg AS v FROM $from$w GROUP BY 1 ORDER BY 2 $ordem NULLS LAST, 1 LIMIT $lim", $params);
            if (!$rs) return ['texto' => jarvis_frase('ok') . " Não houve $nome $quando."];
            $rot = jm_dimensoes()[$q['dim']][0];
            $texto = jarvis_frase('ok') . ' ' . ucfirst($nome) . " por $rot, $quando. " . ($q['asc'] ? 'O menor' : 'Na frente') . ': ' . $rs[0]['g'] . ', com ' . jm_formatar($rs[0]['v'], $tipo) . '.';
            if (count($rs) > 1) $texto .= ' Depois vem ' . $rs[1]['g'] . ' (' . jm_formatar($rs[1]['v'], $tipo) . ').';
            $card = ['titulo' => ucfirst($nome) . " por $rot", 'itens' => array_map(fn($r) => ['texto' => $r['g'] . ': ' . jm_formatar($r['v'], $tipo), 'link' => $link], $rs)];
        } else {
            $v = (float)(jm_consultar("SELECT $agg AS v FROM $from$w", $params)[0]['v'] ?? 0);
            $texto = jarvis_frase('ok') . ' ' . ucfirst($nome) . ($snapshot ? ' agora' : " $quando") . ': ' . jm_formatar($v, $tipo) . '.';
            $itens = [['texto' => ucfirst($nome) . ' (' . $quando . '): ' . jm_formatar($v, $tipo), 'link' => $link]];
            if (($q['comparar'] || in_array($per, ['hoje', 'esta_semana', 'este_mes', 'mes_passado', 'semana_passada'], true)) && $datas) {
                $p2 = $params; $p2[count($p2) - 2] = $datas[2]; $p2[count($p2) - 1] = $datas[3];
                $ant = (float)(jm_consultar("SELECT $agg AS v FROM $from$w", $p2)[0]['v'] ?? 0);
                $var = $ant > 0 ? round(($v - $ant) / $ant * 100) : null;
                $frase = $var === null ? ($v > 0 ? ' Comparado com ' . $datas[5] . ', é tudo novo: lá não houve nada.' : '')
                    : ($var == 0 ? ' Igual a ' . $datas[5] . '.' : ' ' . ($var > 0 ? "Subiu $var%" : 'Caiu ' . abs($var) . '%') . ' comparado com ' . $datas[5] . ' (' . jm_formatar($ant, $tipo) . ').');
                if ($q['comparar'] || $var !== null) $texto .= $frase;
                $itens[] = ['texto' => ucfirst($datas[5]) . ': ' . jm_formatar($ant, $tipo) . ($var !== null ? ' (' . ($var >= 0 ? '+' : '') . $var . '%)' : ''), 'link' => $link];
            }
            $card = ['titulo' => ucfirst($nome), 'itens' => $itens];
        }
    } catch (PDOException $e) {
        error_log('GDS jarvis motor: ' . $q['metrica'] . ' ' . $e->getMessage());
        return ['texto' => "Não consegui ler $nome agora, $t. Essa parte da plataforma pode ainda não ter dados."];
    }
    return ['texto' => $texto, 'cartoes' => [$card], 'seguir' => jm_sugerir_proximo($q, $dims, $snapshot)];
}

// próximo passo natural: quebrar por uma dimensão ou comparar
function jm_sugerir_proximo($q, $dims, $snapshot) {
    if ($q['dim'] || $q['tempo']) return null;
    $nome = jm_metricas()[$q['metrica']][0];
    $per = $q['periodo'] ?? 'este_mes';
    $fr = ['hoje' => 'hoje', 'ontem' => 'ontem', 'esta_semana' => 'esta semana', 'semana_passada' => 'semana passada', 'este_mes' => 'este mes', 'mes_passado' => 'mes passado',
        'este_ano' => 'este ano', 'ano_passado' => 'ano passado', 'total' => 'no total'][$per] ?? null;
    if ($fr === null && str_starts_with($per, 'dias_')) $fr = 'ultimos ' . ((int)($q['n_dias'] ?: substr($per, 5))) . ' dias';
    if ($fr === null && str_starts_with($per, 'mes_')) $fr = 'em ' . JM_MESES[(int)substr($per, 4) - 1];
    $falas = ['segmento' => 'por segmento', 'empresa' => 'por cliente', 'cidade' => 'por cidade', 'plano' => 'por plano', 'vendedor' => 'por vendedor', 'status' => 'por situação', 'fonte' => 'por origem', 'categoria' => 'por categoria', 'tipo' => 'por tipo', 'rede' => 'por rede', 'evento' => 'por tipo de mensagem'];
    foreach ($falas as $k => $f) if (isset($dims[$k])) return ['pergunta' => "Quer ver $f?", 'comando' => "quantos $nome $f" . ($snapshot ? '' : ' ' . ($fr ?: 'este mes'))];
    return null;
}

// ---------- capacidades (contagem honesta, calculada do catálogo) ----------
function jm_contar() {
    $per = count(jm_periodos_lista());   // períodos fixos reconhecidos (sem contar "últimos N dias" livres)
    $tot = 0; $porMetrica = [];
    foreach (jm_metricas() as $k => $d) {
        $nd = count($d[7]);
        if ($d[3] === null) $c = 1 + $nd * 2;                         // valor de agora + cada dimensão (maiores e menores)
        else $c = $per * (1 + $nd * 2 + count(JM_TEMPO)) + ($per - 1); // por período: valor, dimensões × 2 ordens, evolução; + comparação
        $porMetrica[$k] = $c; $tot += $c;
    }
    return ['total' => $tot, 'metricas' => count(jm_metricas()), 'periodos' => $per, 'dimensoes' => count(jm_dimensoes()), 'por_metrica' => $porMetrica];
}

// ---------- catálogo completo (aba Comandos e "o que você sabe fazer") ----------
// Cada grupo informa quantas capacidades DISTINTAS tem (resultado diferente para cada uma) e exemplos para falar.
function jarvis_catalogo() {
    require_once __DIR__ . '/jarvis_poderes.php';
    require_once __DIR__ . '/jarvis_os.php';
    require_once __DIR__ . '/jarvis_util.php';
    $c = jm_contar(); $u = ju_contar();
    $acoes = [
        'Suspender / reativar / cancelar / deixar pendente um cliente' => 4, 'Publicar ou tirar do ar o site de um cliente' => 2, 'Limpar o cache de um site ou de todos' => 2,
        'Trocar o plano de um cliente' => 1, 'Prorrogar o vencimento' => 1, 'Mandar mensagem no WhatsApp para cliente ou lead' => 2, 'Ficha de um cliente, lead ou vendedor' => 3,
        'Mudar a situação de um lead (6 situações)' => 6, 'Adiar um lead' => 1, 'Anotar no lead' => 1, 'Preparar mensagem para um lead' => 1, 'Passar lead para um vendedor' => 1,
        'Ativar / desativar vendedor' => 2, 'Liberar os leads de um vendedor' => 1, 'Confirmar pagamento da venda / comissão paga' => 2,
        'Aprovar todas / a próxima / recusar todas as ações' => 3, 'Ligar / desligar piloto, radar, relatório, resumo da manhã, WhatsApp do Jarvis e IA' => 12,
        'Ajustar metas, limites e preços (10 números)' => count(jp_numeros_cfg()), 'Rodar agora: radar, concorrentes, sugestões, régua de cobrança' => 4,
        'Apagar a última despesa, esquecer memórias, apagar a conversa' => 4, 'Desfazer a última ação' => 1,
    ];
    $proprios = ['Mudar o próprio nome' => 1, 'Personalidade (formal, parceiro, direto)' => 3, 'Falar mais rápido / mais devagar / velocidade exata / normal' => 4, 'Voz mais grave / mais aguda / normal' => 3,
        'Falar sempre / só quando eu falar' => 2, 'Trocar a voz (qualquer, masculina, feminina)' => 3, 'Ligar / desligar a voz' => 2,
        'Atalhos: aprender, listar, esquecer (até 100)' => 3, 'Lembretes no WhatsApp: criar, listar, cancelar' => 3];
    $grupos = [
        ['Perguntas sobre os números (motor de consultas)', $c['total'], "{$c['metricas']} métricas × {$c['periodos']} períodos × valor, comparação, " . ($c['dimensoes']) . ' quebras (por plano, cidade, segmento, vendedor, cliente…) em ordem crescente e decrescente e evolução dia a dia, semana a semana e mês a mês.',
            ['Receita deste ano mês a mês', 'Receita do mês passado por plano', 'Leads novos por cidade nos últimos 30 dias', 'Compare os pedidos desta semana com a passada', 'Top 5 cidades em leads', 'Agendamentos de março por cliente', 'Mensagens de WhatsApp com erro por tipo de mensagem', 'Comissões a pagar por vendedor', 'Clientes novos mês a mês este ano']],
        ['Ações na plataforma (pede confirmação)', array_sum($acoes), 'Cada uma funciona com qualquer cliente, lead ou vendedor pelo nome.',
            ['Suspender a Barbearia do Zé', 'Publicar o site da Pet Feliz', 'Passa o plano da Pizzaria Bella para o Plano Pro', 'Prorroga o vencimento da Clínica Sorriso em 10 dias', 'Manda mensagem para a Barbearia do Zé: seu site está no ar!', 'Marca o lead Padaria Sol como negociando', 'Desliga o piloto automático', 'Muda a meta de vendas para 30', 'Aprovar todas', 'Desfazer']],
        ['Ajustes nele mesmo', array_sum($proprios), 'Nome, personalidade, voz e atalhos ensinados.',
            ['Seu nome agora é Sexta-feira', 'Seja mais direto', 'Fala mais devagar', 'Voz mais grave', 'Troca a voz', 'Quando eu disser bom dia equipe, faça resumo', 'Me lembra amanhã às 9 de ligar para o João', 'Meus lembretes']],
        ['Abrir telas do painel', count(jp_telas()), 'Qualquer tela do admin e aba do Jarvis pelo nome.', ['Abrir o financeiro', 'Vai para a prospecção', 'Abre o cadastro da Pet Feliz', 'Me leva para as aprovações']],
        ['Conversões de unidade', $u['conversoes'], 'Comprimento, massa, volume, tempo, área, velocidade, dados e temperatura (cada par de unidades).', ['Converter 5 km em milhas', 'Quantos ml tem 2 litros', '30 graus celsius em fahrenheit', '2 gb em mb']],
        ['Datas, feriados e datas comerciais', $u['datas'] + 9, 'Dia da semana, dias que faltam, daqui a / há N dias, feriados móveis (Páscoa, Carnaval, Corpus Christi), datas comerciais.', ['Quantos dias faltam para o Natal?', 'Quando é o Carnaval?', 'Próximo feriado', 'Datas comerciais deste ano', 'Que dia cai 25/12?', 'Que dia vai ser daqui a 45 dias?']],
        ['Contas e finanças', 12, 'Calculadora, porcentagem, desconto, acréscimo, variação, parcelas com juros, juros compostos, margem, markup, raiz, metas de venda da plataforma.', ['Quanto é 15% de 300?', '89,90 com 10% de desconto', '1000 em 12x com 2% ao mês', 'Preço para margem de 30% com custo 50', 'Quantos sites preciso vender para ganhar 10 mil?', '(250 + 80) * 3']],
        ['Geradores e texto', 7, 'Senha forte, sorteio, dado, cara ou coroa, escolher entre opções, contar texto, link de WhatsApp, validar CPF/CNPJ.', ['Gera uma senha forte', 'Sorteia um número de 1 a 100', 'Escolhe entre pizza, sushi ou hambúrguer', 'Gera um link de WhatsApp para 11999998888', 'Valida o CPF 529.982.247-25']],
        ['GDSOS: agenda, metas, painéis e o notebook', jos_contar(), 'Agenda do dono (marcar, repetir todo dia/semana/mês/dias úteis, consultar, próximo, desmarcar, remarcar, aviso 30 min antes), rotinas (uma frase faz até 8 coisas), timer, metas do ano com progresso real da plataforma, painéis montados por voz com 11 quadros, anotações, horário ao chamar e o notebook pela ponte local (qualquer programa instalado, sites, pastas, janelas e abas, ditado, área de transferência, som, microfone, brilho, tema, print, Wi-Fi, Bluetooth, modo noite, música, perfis de energia).',
            ['Modo trabalho', 'Cria a rotina chegada: abre o gmail, volume em 30 e minha agenda', 'Toda segunda às 9 reunião de equipe', 'Timer de 25 minutos', 'Marca reunião com o João amanhã às 15h', 'O que eu tenho hoje?', 'Crie a meta do ano: 100 clientes novos', 'Como estão as metas?', 'Cria um painel agora com a minha agenda', 'Anota comprar cabo HDMI', 'Abre o YouTube', 'Volume em 40', 'Tira um print', 'Abre o Spotify', 'Digita: bom dia, equipe', 'Tela cheia', 'Muta o microfone', 'Tema escuro', 'Como está o notebook?', 'Desliga o notebook']],
        ['Faz qualquer coisa', 9, 'Tempo agora e previsão de 3 dias de qualquer cidade, cotação de 6 moedas, "quem foi / o que é" pela Wikipédia em português (mais de 1 milhão de artigos), sem IA e sem chave. Com IA ligada, qualquer pedido vira os comandos acima (até 3 de uma vez, com as mesmas confirmações) ou uma resposta falada. Sem resposta, abre a pesquisa no Google no notebook.',
            ['Como está o tempo?', 'Minha cidade é Itu', 'Vai chover amanhã?', 'Quanto está o dólar?', 'Quem foi Santos Dumont?', 'O que é inflação?', 'Prepara o notebook pra eu trabalhar', 'Me dá uma ideia de promoção']],
        ['Rotinas de negócio que já existiam', count(jarvis_comandos()) - 1 + 11, 'Resumo do dia, dinheiro, cobranças, leads quentes, clientes em risco, radar, roteiros, aprovações, vendas, concorrentes, memória, conversa social.', ['Como estamos?', 'Leads quentes', 'Clientes em risco', 'Radar', 'Roteiro de reels sobre agendamento online', 'Lista do dia', 'Gastei 50 de anúncio']],
    ];
    require_once __DIR__ . '/jarvis_rotinas.php';
    return ['total' => array_sum(array_column($grupos, 1)), 'grupos' => $grupos, 'acoes' => $acoes, 'proprios' => $proprios,
        'rotina_passos' => jrot_passos_distintos(), 'rotina_combinacoes' => jrot_combinacoes()];
}
