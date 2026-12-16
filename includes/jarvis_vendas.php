<?php
// ============================================================
// JARVIS — VENDAS (etapa 7). Sem IA e sem tabela nova: tudo sai da Prospecção (prospects, cadência, prévia,
// respostas prontas, roteiro de ligação, caçadas) e da Inteligência Comercial (propostas com aceite).
//   • Funil, conversão por nicho e por cidade, melhor horário de resposta e previsão de vendas do mês.
//   • Lista do dia (os melhores leads ainda não chamados), "quem sumiu" e leads frios para reativar.
//   • Ações com aprovação (aba Aprovações): primeiro contato, follow-up (só com o piloto automático desligado,
//     para não mandar duas vezes), reativação e fechamento quando a proposta é aceita.
//   • Simulador de preço e desconto (com o mínimo que o dono define) e respostas para objeções.
// ============================================================
require_once __DIR__ . '/jarvis.php';
require_once __DIR__ . '/prospeccao.php';

const JV_FECHADOS = "('cliente','fechado')";

function jv_q($sql, $params = []) {
    global $pdo;
    try { $st = $pdo->prepare($sql); $st->execute($params); return $st->fetchAll(); } catch (PDOException $e) { return []; }
}
function jv_um($sql, $params = []) { $r = jv_q($sql, $params); return $r ? $r[0] : []; }

// Lead "vivo": não virou cliente, não foi descartado e não pediu para parar
function jv_vivo($alias = '') {
    $a = $alias ? $alias . '.' : '';
    require_once __DIR__ . '/vendedores.php';
    return "COALESCE({$a}status,'novo') NOT IN ('cliente','fechado','descartado') AND {$a}optout_em IS NULL AND {$a}empresa_id IS NULL" . vend_filtro_livre($alias);
}

// ---------- funil ----------
function jv_funil($dias = 90) {
    $d = max(7, min(365, (int)$dias));
    $r = jv_um("SELECT COUNT(*) AS leads,
            COUNT(*) FILTER (WHERE contatado_em IS NOT NULL) AS chamados,
            COUNT(*) FILTER (WHERE previa_aberta_em IS NOT NULL OR quer_site_em IS NOT NULL) AS previa,
            COUNT(*) FILTER (WHERE respondeu_em IS NOT NULL) AS conversa,
            COUNT(*) FILTER (WHERE status IN ('cliente','fechado') OR empresa_id IS NOT NULL) AS clientes
        FROM prospects WHERE criado_em > NOW() - (? || ' days')::interval", [(string)$d]);
    $prop = jv_um("SELECT COUNT(*) AS n, COUNT(*) FILTER (WHERE aceita_em IS NOT NULL) AS aceitas FROM comercial_propostas WHERE criado_em > NOW() - (? || ' days')::interval", [(string)$d]);
    $etapas = [
        ['chave' => 'leads', 'nome' => 'Leads encontrados', 'n' => (int)($r['leads'] ?? 0)],
        ['chave' => 'chamados', 'nome' => 'Chamados', 'n' => (int)($r['chamados'] ?? 0)],
        ['chave' => 'previa', 'nome' => 'Abriram a prévia', 'n' => (int)($r['previa'] ?? 0)],
        ['chave' => 'conversa', 'nome' => 'Responderam', 'n' => (int)($r['conversa'] ?? 0)],
        ['chave' => 'proposta', 'nome' => 'Receberam proposta', 'n' => (int)($prop['n'] ?? 0)],
        ['chave' => 'clientes', 'nome' => 'Viraram cliente', 'n' => (int)($r['clientes'] ?? 0)],
    ];
    $topo = max(1, $etapas[0]['n']);
    foreach ($etapas as $i => &$e) {
        $e['pct_total'] = round($e['n'] * 100 / $topo, 1);
        $ant = $i ? $etapas[$i - 1]['n'] : 0;
        $e['pct_etapa'] = $i && $ant ? round($e['n'] * 100 / $ant, 1) : null;
    }
    unset($e);
    return ['dias' => $d, 'etapas' => $etapas, 'propostas_aceitas' => (int)($prop['aceitas'] ?? 0)];
}

// ---------- conversão por nicho ou por cidade ----------
function jv_conversao_por($campo, $dias = 180, $limite = 10) {
    $col = $campo === 'cidade' ? "COALESCE(NULLIF(cidade,''),'(sem cidade)')" : "COALESCE(NULLIF(categoria,''), NULLIF(segmento_slug,''), '(sem nicho)')";
    $rs = jv_q("SELECT $col AS grupo, COUNT(*) AS leads,
            COUNT(*) FILTER (WHERE contatado_em IS NOT NULL) AS chamados,
            COUNT(*) FILTER (WHERE respondeu_em IS NOT NULL) AS responderam,
            COUNT(*) FILTER (WHERE status IN ('cliente','fechado') OR empresa_id IS NOT NULL) AS clientes
        FROM prospects WHERE criado_em > NOW() - (? || ' days')::interval GROUP BY 1 HAVING COUNT(*) >= 1
        ORDER BY clientes DESC, responderam DESC, leads DESC LIMIT " . (int)$limite, [(string)max(7, (int)$dias)]);
    foreach ($rs as &$r) {
        $ch = max(1, (int)$r['chamados']);
        $r['taxa_resposta'] = (int)$r['chamados'] ? round($r['responderam'] * 100 / $ch, 1) : null;
        $r['taxa_cliente'] = (int)$r['chamados'] ? round($r['clientes'] * 100 / $ch, 1) : null;
    }
    unset($r);
    return $rs;
}

// ---------- melhor dia e hora para chamar: quando as respostas chegam ----------
function jv_melhor_horario() {
    $dias = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
    $h = jv_q("SELECT EXTRACT(HOUR FROM respondeu_em)::int AS hora, COUNT(*) AS n FROM prospects WHERE respondeu_em IS NOT NULL GROUP BY 1 ORDER BY n DESC, hora LIMIT 3");
    $d = jv_q("SELECT EXTRACT(DOW FROM respondeu_em)::int AS dia, COUNT(*) AS n FROM prospects WHERE respondeu_em IS NOT NULL GROUP BY 1 ORDER BY n DESC, dia LIMIT 2");
    $total = (int)(jv_um("SELECT COUNT(*) AS n FROM prospects WHERE respondeu_em IS NOT NULL")['n'] ?? 0);
    if ($total < 5) return ['ok' => false, 'total' => $total, 'texto' => 'Ainda há poucas respostas (' . $total . ') para saber o melhor horário. Até lá, o melhor costuma ser entre 9h e 11h e entre 14h e 16h, de terça a quinta.'];
    $horas = array_map(fn($r) => sprintf('%02dh', $r['hora']), $h);
    $ds = array_map(fn($r) => $dias[(int)$r['dia']], $d);
    return ['ok' => true, 'total' => $total, 'horas' => $horas, 'dias' => $ds,
        'texto' => 'As respostas chegam mais ' . implode(' e ', $ds) . ', por volta de ' . implode(', ', $horas) . ' (de ' . $total . ' respostas). Mande nesses horários.'];
}

// ---------- previsão de vendas do mês ----------
function jv_previsao_mes() {
    $fechados = (int)(jv_um("SELECT COUNT(*) AS n FROM prospects WHERE (status IN ('cliente','fechado') OR empresa_id IS NOT NULL) AND date_trunc('month', COALESCE(ia_fechou_em, atualizado_em)) = date_trunc('month', NOW())")['n'] ?? 0);
    $hist = jv_um("SELECT COUNT(*) FILTER (WHERE respondeu_em IS NOT NULL) AS resp, COUNT(*) FILTER (WHERE status IN ('cliente','fechado') OR empresa_id IS NOT NULL) AS cli FROM prospects WHERE criado_em > NOW() - INTERVAL '180 days'");
    $taxa = (int)($hist['resp'] ?? 0) ? min(0.6, (int)$hist['cli'] / (int)$hist['resp']) : 0.15;
    $quentes = (int)(jv_um("SELECT COUNT(*) AS n FROM prospects WHERE " . jv_vivo() . " AND (quer_site_em IS NOT NULL OR (respondeu_em IS NOT NULL AND respondeu_em > NOW() - INTERVAL '21 days'))")['n'] ?? 0);
    $diaHoje = (int)date('j'); $diasMes = (int)date('t');
    $ritmo = $diaHoje > 0 ? $fechados / $diaHoje * $diasMes : 0;
    $previsto = (int)round(max($fechados + $quentes * $taxa, $ritmo));
    $ticket = (float)(jv_um("SELECT COALESCE(AVG(valor),0) AS v FROM pagamentos_assinaturas WHERE status='pago' AND pago_em > NOW() - INTERVAL '90 days'")['v'] ?? 0);
    if ($ticket <= 0) $ticket = (float)str_replace(',', '.', (string)get_config('prosp_oferta_valor', '0'));
    $meta = (int)get_config('jarvis_meta_vendas', '0');
    return ['fechados' => $fechados, 'quentes' => $quentes, 'taxa' => round($taxa * 100, 1), 'previsto' => $previsto,
        'recorrente_novo' => round($previsto * $ticket, 2), 'ticket' => round($ticket, 2), 'meta' => $meta,
        'falta_por_dia' => $meta > $fechados ? round(($meta - $fechados) / max(1, $diasMes - $diaHoje + 1), 1) : 0];
}

// ---------- listas ----------
// Os melhores leads ainda não chamados (com WhatsApp), pela pontuação da Prospecção e pelo Score IA
function jv_lista_do_dia($limite = 10) {
    return jv_q("SELECT id, nome, categoria, cidade, bairro, whatsapp, nota, avaliacoes, pontuacao, score_ia, tem_site, token
        FROM prospects WHERE " . jv_vivo() . " AND contatado_em IS NULL AND COALESCE(whatsapp,'') <> '' AND COALESCE(passo,0) = 0
        ORDER BY GREATEST(COALESCE(score_ia,0), COALESCE(pontuacao,0)) DESC, nota DESC NULLS LAST, avaliacoes DESC NULLS LAST, id DESC LIMIT " . (int)$limite);
}

// Chamados que não responderam há 7 dias ou mais (ainda no meio da cadência ou no fim dela)
function jv_sumiram($limite = 15) {
    return jv_q("SELECT id, nome, cidade, whatsapp, passo, ultimo_envio_em, previa_aberta_em FROM prospects
        WHERE " . jv_vivo() . " AND contatado_em IS NOT NULL AND respondeu_em IS NULL AND COALESCE(whatsapp,'') <> ''
          AND COALESCE(ultimo_envio_em, contatado_em) < NOW() - INTERVAL '7 days' AND COALESCE(ultimo_envio_em, contatado_em) > NOW() - INTERVAL '30 days'
        ORDER BY (previa_aberta_em IS NOT NULL) DESC, ultimo_envio_em DESC LIMIT " . (int)$limite);
}

// Frios: último contato há mais de 30 dias e nenhuma resposta, ou respondeu "agora não" há mais de 30 dias
function jv_frios($limite = 15) {
    return jv_q("SELECT id, nome, cidade, whatsapp, ia_intencao, ultimo_envio_em FROM prospects
        WHERE " . jv_vivo() . " AND COALESCE(whatsapp,'') <> '' AND COALESCE(ultimo_envio_em, contatado_em) < NOW() - INTERVAL '30 days'
          AND (respondeu_em IS NULL OR ia_intencao IN ('sem_tempo','preco','duvida','interessado'))
          AND COALESCE(ia_intencao,'') NOT IN ('nao_quer','parar','ja_tenho')
        ORDER BY ultimo_envio_em DESC NULLS LAST LIMIT " . (int)$limite);
}

// ---------- ações com aprovação (entram em jarvis_acoes) ----------
function jv_prospect($id) { $r = jv_q("SELECT * FROM prospects WHERE id = ?", [(int)$id]); return $r ? $r[0] : null; }

function jv_sugerir_contato($id) {
    require_once __DIR__ . '/jarvis_acoes.php';
    $p = jv_prospect($id);
    if (!$p || !empty($p['optout_em']) || trim((string)$p['whatsapp']) === '') return false;
    $passo = (int)$p['passo'] === 0 ? 1 : min(3, (int)$p['passo'] + 1);
    $msg = prosp_mensagem($p, $passo === 1 ? null : $passo);
    $titulo = ($passo === 1 ? 'Primeiro contato: ' : 'Follow-up ' . $passo . '/3: ') . $p['nome'];
    return ja_sugerir('venda:' . $p['id'] . ':p' . $passo, $passo === 1 ? 'contato' : 'followup', $titulo, $p['nome'], $p['whatsapp'], $msg, 'prospeccao.php?id=' . (int)$p['id'], $p['id']);
}

function jv_gerar_acoes() {
    require_once __DIR__ . '/jarvis_acoes.php';
    $novas = 0;
    $piloto = get_config('prosp_auto', '0') === '1';
    // follow-up: só quando o piloto automático está desligado (com ele ligado, a plataforma já manda a cadência)
    if (!$piloto) {
        foreach (jv_q("SELECT id FROM prospects WHERE " . jv_vivo() . " AND COALESCE(whatsapp,'') <> '' AND passo BETWEEN 1 AND 2
                AND respondeu_em IS NULL AND proximo_contato IS NOT NULL AND proximo_contato <= CURRENT_DATE ORDER BY proximo_contato LIMIT 10") as $r)
            $novas += jv_sugerir_contato($r['id']) ? 1 : 0;
    }
    // reativação de frios (uma vez por mês por lead)
    $mes = date('Y-m');
    foreach (jv_frios(5) as $p) {
        $msg = 'Oi! Aqui é ' . (trim((string)get_config('prosp_vendedor_nome', '')) ?: 'da equipe') . ' de novo 🙂 Faz um tempinho que falamos sobre o site da ' . $p['nome'] . '. '
            . 'Este mês estou com condição especial para quem começar agora. Quer que eu te mostre como ficaria?';
        $novas += ja_sugerir('reativar:' . $p['id'] . ':' . $mes, 'reativar', 'Reativar lead frio: ' . $p['nome'], $p['nome'], $p['whatsapp'], $msg, 'prospeccao.php?id=' . (int)$p['id'], $p['id']) ? 1 : 0;
    }
    // proposta aceita e ainda não fechada → fechar (cria o site e manda acesso + link de pagamento)
    foreach (jv_q("SELECT cp.id AS proposta_id, p.id, p.nome, p.whatsapp FROM comercial_propostas cp JOIN prospects p ON p.id = cp.prospect_id
            WHERE cp.aceita_em IS NOT NULL AND cp.aceita_em > NOW() - INTERVAL '30 days' AND p.empresa_id IS NULL AND COALESCE(p.status,'novo') NOT IN ('cliente','fechado','descartado')") as $r) {
        $msg = 'Ao aprovar, eu crio o site da ' . $r['nome'] . ' (já publicado), mando o acesso ao painel e o link de pagamento do Mercado Pago no WhatsApp dele.';
        $novas += ja_sugerir('fechar:' . $r['id'], 'fechar', '💰 Fechar ' . $r['nome'] . ' (aceitou a proposta)', $r['nome'], $r['whatsapp'], $msg, 'comercial.php?aba=propostas', $r['id']) ? 1 : 0;
    }
    return $novas;
}

// Depois que o dono aprova (chamado por jarvis_acao_aprovar)
function jv_depois_de_enviar($a, $status) {
    if ($status === 'erro' || empty($a['ref_id'])) return;
    if (in_array($a['tipo'], ['contato', 'followup', 'reativar'], true)) {
        try { prosp_registrar_envio((int)$a['ref_id']); } catch (Throwable $e) { error_log('GDS jarvis vendas envio: ' . $e->getMessage()); }
    }
}

// Fechamento aprovado: usa o mesmo fechamento da vendedora IA (cria a empresa e o site, manda acesso e pagamento)
function jv_fechar($prospectId) {
    require_once __DIR__ . '/prospeccao_vendedor.php';
    require_once __DIR__ . '/prospeccao_piloto.php';
    $p = jv_prospect($prospectId);
    if (!$p) return ['ok' => false, 'erro' => 'Lead não encontrado.'];
    if (!empty($p['empresa_id'])) return ['ok' => false, 'erro' => 'Este lead já virou cliente.'];
    return prosp_ia_fechar($p);
}

// ---------- simulador de preço ----------
function jv_simular_preco($preco, $descontoPct = 0, $meses = 12) {
    $preco = max(0, round((float)$preco, 2)); $desc = max(0, min(90, (float)$descontoPct)); $meses = max(1, min(60, (int)$meses));
    require_once __DIR__ . '/comercial_pisos.php';
    $minimo = comercial_pisos()['mensal'];
    $final = round($preco * (1 - $desc / 100), 2);
    $ativos = (int)(jv_um("SELECT COUNT(*) AS n FROM empresas WHERE status = 'ativo'")['n'] ?? 0);
    return ['preco' => $preco, 'desconto' => $desc, 'final' => $final, 'meses' => $meses, 'total' => round($final * $meses, 2),
        'perda' => round(($preco - $final) * $meses, 2), 'minimo' => $minimo, 'abaixo_minimo' => $minimo > 0 && $final < $minimo,
        'anual_vista' => round($final * 12 * 0.85, 2), 'ativos' => $ativos];
}

// ---------- objeções: respostas prontas da Prospecção ----------
function jv_objecao($texto) {
    $t = jarvis_normalizar($texto);
    $mapa = [['/(caro|preco|valor|quanto custa|barato)/u', 'preco'], ['/(ja tenho|tenho site|tenho instagram|so instagram)/u', 'ja_tenho'],
        ['/(quem (e|eh) voce|quem fala|golpe|confi)/u', 'quem'], ['/(depois|agora nao|sem tempo|vou pensar|pensar)/u', 'depois'], ['/(nao quero|sem interesse|nao tenho interesse)/u', 'nao']];
    foreach ($mapa as [$re, $chave]) if (preg_match($re, $t)) return ['chave' => $chave, 'rotulo' => prosp_respostas_padrao()[$chave]['rotulo'], 'texto' => prosp_resposta_modelo($chave)];
    return null;
}

// ---------- comandos da conversa ----------
function jarvis_cmd_vendas($m, $orig) {
    $f = jv_funil(30); $pv = jv_previsao_mes(); $h = jv_melhor_horario(); $p = jarvis_perfil();
    $et = $f['etapas'];
    $texto = jarvis_frase('ok') . ' Nos últimos 30 dias: ' . $et[0]['n'] . ' leads, ' . $et[1]['n'] . ' chamados, ' . $et[3]['n'] . ' responderam e ' . $et[5]['n'] . ' viraram cliente. '
        . 'Previsão do mês: ' . $pv['previsto'] . ' venda(s)' . ($pv['recorrente_novo'] > 0 ? ' (≈ ' . jarvis_dinheiro($pv['recorrente_novo']) . '/mês a mais)' : '') . '.'
        . ($pv['meta'] ? ' Meta: ' . $pv['meta'] . ($pv['falta_por_dia'] ? ', faltam ' . str_replace('.', ',', (string)$pv['falta_por_dia']) . ' por dia.' : ', batida! 🎉') : '');
    $itens = array_map(fn($e) => ['texto' => $e['nome'] . ': ' . $e['n'] . ($e['pct_etapa'] !== null && $e['pct_etapa'] <= 100 ? ' (' . str_replace('.', ',', (string)$e['pct_etapa']) . '% da etapa anterior)' : ''), 'link' => 'jarvis.php?aba=vendas'], $et);
    $cartoes = [['titulo' => 'Funil (30 dias)', 'itens' => $itens], ['titulo' => 'Melhor horário', 'itens' => [['texto' => $h['texto'], 'link' => 'jarvis.php?aba=vendas']]]];
    $falar = jarvis_frase('ok') . ' ' . $et[5]['n'] . ' cliente(s) novo(s) em 30 dias e previsão de ' . $pv['previsto'] . ' venda(s) no mês.';
    // Funil verdadeiro (sistema de fechamento): robô não conta como resposta e venda é só a que foi paga
    try {
        require_once __DIR__ . '/prospeccao_fechamento.php';
        if ($vf = pf_funil(30)) {
            array_unshift($cartoes, ['titulo' => 'Funil verdadeiro (30 dias)', 'itens' => array_map(fn($x) => ['texto' => $x, 'link' => 'index.php#painel-central'], [
                $vf['contatados'] . ' contatados', $vf['pessoas'] . ' pessoas responderam (' . $vf['so_robo'] . ' só robô, fora da conta)', $vf['preco_enviado'] . ' receberam o preço',
                $vf['propostas_aceitas'] . ' aceitaram', $vf['em_teste'] . ' em teste grátis agora', $vf['pagaram'] . ' pagaram'])]);
            $texto .= ' Contando só gente de verdade: ' . $vf['pessoas'] . ' pessoas responderam, ' . $vf['preco_enviado'] . ' receberam o preço e ' . $vf['pagaram'] . ' pagaram.';
            $falar = jarvis_frase('ok') . ' ' . $vf['pessoas'] . ' pessoas responderam em 30 dias, ' . $vf['em_teste'] . ' estão no teste grátis e ' . $vf['pagaram'] . ' pagaram.';
        }
    } catch (Throwable $e) {}
    return ['texto' => $texto, 'cartoes' => $cartoes, 'falar' => $falar];
}

function jarvis_cmd_lista_dia($m, $orig) {
    $l = jv_lista_do_dia(10);
    if (!$l) return ['texto' => 'Não há leads novos com WhatsApp esperando o primeiro contato, ' . jarvis_perfil()['tratamento'] . '. Peça uma caçada: "caçar barbearias em Jundiaí".'];
    return ['texto' => jarvis_frase('ok') . ' Os ' . count($l) . ' melhores leads para chamar hoje. Em Jarvis → Vendas, toque em "Preparar mensagem" e eu deixo na fila de aprovação.',
        'cartoes' => [['titulo' => 'Lista do dia', 'itens' => array_map(fn($r) => ['texto' => $r['nome'] . ($r['cidade'] ? ' (' . $r['cidade'] . ')' : '') . ' — chance ' . (int)max((int)$r['score_ia'], (int)$r['pontuacao']) . '/100' . ($r['nota'] ? ' · nota ' . str_replace('.', ',', (string)$r['nota']) : ''), 'link' => 'jarvis.php?aba=vendas'], $l)]]];
}

function jarvis_cmd_sumiram($m, $orig) {
    $l = jv_sumiram(10);
    if (!$l) return ['texto' => jarvis_frase('ok') . ' Ninguém sumiu: todos os chamados nos últimos 30 dias responderam ou ainda estão no prazo.'];
    return ['texto' => count($l) . ' lead(s) chamados há mais de 7 dias sem resposta, ' . jarvis_perfil()['tratamento'] . '. Os que abriram a prévia vêm primeiro.',
        'cartoes' => [['titulo' => 'Quem sumiu', 'itens' => array_map(fn($r) => ['texto' => $r['nome'] . ' — último contato em ' . date('d/m', strtotime((string)$r['ultimo_envio_em'])) . ($r['previa_aberta_em'] ? ' · abriu a prévia' : ''), 'link' => 'prospeccao.php?id=' . (int)$r['id']], $l)]]];
}

function jarvis_cmd_objecao($m, $orig) {
    $o = jv_objecao($orig);
    if (!$o) return ['texto' => 'Tenho respostas prontas para: "tá caro", "já tenho site/Instagram", "quem é você?", "agora não" e "não tenho interesse". Diga qual o cliente falou.'];
    return ['texto' => 'Para ' . $o['rotulo'] . ', responda assim (é o texto da sua Prospecção, com o nome e a prévia de cada lead):' . "\n\n" . $o['texto'],
        'cartoes' => [['titulo' => 'Editar as respostas prontas', 'itens' => [['texto' => 'Prospecção → Mensagens', 'link' => 'prospeccao.php#mensagens']]]]];
}

function jarvis_cmd_ligacao($m, $orig) {
    $nome = trim((string)($m[3] ?? ''));
    $r = $nome !== '' ? jv_q("SELECT id, nome, ligacao_roteiro FROM prospects WHERE nome ILIKE ? ORDER BY (ligacao_roteiro IS NOT NULL) DESC, id DESC LIMIT 1", ['%' . $nome . '%']) : [];
    if (!$r) return ['texto' => 'Não achei esse lead, ' . jarvis_perfil()['tratamento'] . '. Diga "roteiro de ligação para" e o nome do negócio como está na Prospecção.'];
    $p = $r[0];
    return ['texto' => trim((string)$p['ligacao_roteiro']) !== '' ? 'Roteiro de ligação para ' . $p['nome'] . ":\n\n" . mb_substr((string)$p['ligacao_roteiro'], 0, 1800)
            : 'Ainda não há roteiro de ligação para ' . $p['nome'] . '. Abra o lead em Ligações e toque em "Gerar roteiro".',
        'cartoes' => [['titulo' => 'Atalho', 'itens' => [['texto' => 'Abrir em Ligações', 'link' => 'ligacoes.php?id=' . (int)$p['id']]]]]];
}

function jarvis_cmd_cacar($m, $orig) {
    $segTxt = trim((string)($m[2] ?? '')); $area = trim((string)($m[4] ?? ''));
    if (mb_strlen($segTxt) < 3 || mb_strlen($area) < 3) return ['texto' => 'Diga assim: "caçar barbearias em Jundiaí".'];
    // nomes com acento vêm do texto original (o regex roda no normalizado)
    if (preg_match('/ca[cç]ar\s+(.{3,60}?)\s+(?:em|no|na|de)\s+(.{3,80})$/iu', trim($orig), $o)) { $segTxt = trim($o[1]); $area = trim($o[2], " .!?"); }
    $r = prosp_criar_cacada([['nome' => mb_substr($segTxt, 0, 60), 'slug' => null]], [$area], 1, 'auto', 'Jarvis: ' . $segTxt . ' em ' . $area);
    if (empty($r['ok'])) return ['texto' => 'Não consegui criar a caçada: ' . ($r['erro'] ?? 'erro desconhecido')];
    jarvis_registrar('vendas', 'Criou caçada: ' . $segTxt . ' em ' . $area . '.');
    return ['texto' => jarvis_frase('ok') . ' Caçada criada: ' . $segTxt . ' em ' . $area . '. Ela roda sozinha nos próximos minutos; os achados entram na Prospecção e na sua lista do dia.',
        'cartoes' => [['titulo' => 'Atalho', 'itens' => [['texto' => 'Acompanhar a caçada', 'link' => 'prospeccao.php']]]]];
}

function jarvis_cmd_simular($m, $orig) {
    if (!preg_match('/(\d+(?:[.,]\d{1,2})?)/u', $orig, $v)) return ['texto' => 'Diga assim: "simular preço 89,90 com 10% de desconto".'];
    $preco = (float)str_replace(',', '.', $v[1]);
    $desc = preg_match('/(\d{1,2})\s*%/u', $orig, $d) ? (float)$d[1] : 0;
    $s = jv_simular_preco($preco, $desc, 12);
    $t = 'Com ' . jarvis_dinheiro($s['preco']) . ($s['desconto'] ? ' e ' . str_replace('.', ',', (string)$s['desconto']) . '% de desconto' : '') . ': fica ' . jarvis_dinheiro($s['final']) . '/mês, '
        . jarvis_dinheiro($s['total']) . ' em 12 meses' . ($s['desconto'] ? ' (você abre mão de ' . jarvis_dinheiro($s['perda']) . ' no ano)' : '') . '. Anual à vista com 15%: ' . jarvis_dinheiro($s['anual_vista']) . '.';
    if ($s['abaixo_minimo']) $t .= ' ⚠ Abaixo do seu mínimo de ' . jarvis_dinheiro($s['minimo']) . '.';
    return ['texto' => $t];
}
