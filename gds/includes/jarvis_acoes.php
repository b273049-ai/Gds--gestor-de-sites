<?php
// ============================================================
// JARVIS — AÇÕES COM APROVAÇÃO E ALERTAS (etapa 4, migração 53).
// O Jarvis PREPARA (sem IA, pelos dados da plataforma) e o dono APROVA antes de qualquer envio:
//   • cobrança atrasada → lembrete com o link de pagamento (quando existe);
//   • lead quente (pediu o site / abriu a prévia) → mensagem para chamar agora;
//   • cliente com risco alto de cancelar → mensagem de ajuda (a mesma da Central de inteligência);
//   • cliente pagando com site em rascunho → lembrete para publicar.
// Envio: WhatsApp da plataforma (wa_remetente). Sem WhatsApp configurado, vira link pronto (wa.me) para um toque.
// Limite: no máximo 30 envios aprovados por dia. Tudo fica no histórico.
// Alertas diretos ao dono (sem aprovação, são avisos para ele): conector de WhatsApp desligado e erro no banco.
// ============================================================
require_once __DIR__ . '/jarvis.php';
require_once __DIR__ . '/inteligencia.php';

const JARVIS_ACOES_TIPOS = ['cobranca' => '💸 Cobrança', 'lead' => '🔥 Lead quente', 'risco' => '🚨 Cliente em risco', 'rascunho' => '🧱 Site em rascunho',
    'contato' => '👋 Primeiro contato', 'followup' => '🔁 Follow-up', 'reativar' => '♻️ Reativar lead', 'fechar' => '💰 Fechar venda'];
const JARVIS_ENVIOS_DIA = 30;

function ja_semana() { return date('o-\WW'); }   // uma sugestão do mesmo assunto por semana

function ja_sugerir($chave, $tipo, $titulo, $alvo, $tel, $msg, $link, $ref) {
    global $pdo;
    try {
        $st = $pdo->prepare("INSERT INTO jarvis_acoes (chave, tipo, titulo, alvo_nome, telefone, mensagem, link, ref_id) VALUES (?,?,?,?,?,?,?,?) ON CONFLICT (chave) DO NOTHING");
        $st->execute([mb_substr($chave, 0, 80), $tipo, mb_substr($titulo, 0, 300), mb_substr((string)$alvo, 0, 200), mb_substr(preg_replace('/\D/', '', (string)$tel), 0, 20) ?: null, mb_substr($msg, 0, 1500), $link, (int)$ref ?: null]);
        return $st->rowCount() > 0;
    } catch (PDOException $e) { return false; }
}

// Procura o que fazer e cria as sugestões novas (idempotente)
function jarvis_acoes_gerar() {
    global $pdo;
    $novas = 0; $sem = ja_semana(); $marca = jr_marca_acoes();
    $q = function ($sql) use ($pdo) { try { return $pdo->query($sql)->fetchAll(); } catch (PDOException $e) { return []; } };
    // 1) Cobranças atrasadas
    foreach ($q("SELECT pa.id, pa.valor, pa.vencimento, pa.link_pagamento, e.id empresa_id, e.nome, e.whatsapp FROM pagamentos_assinaturas pa JOIN empresas e ON e.id = pa.empresa_id
                 WHERE pa.status IN ('pendente','atrasado') AND pa.vencimento < CURRENT_DATE AND COALESCE(e.whatsapp,'') <> '' ORDER BY pa.vencimento LIMIT 20") as $r) {
        $msg = "Oi, {$r['nome']}! Tudo bem? A mensalidade do seu site (" . intel_dinheiro($r['valor']) . ") venceu em " . date('d/m', strtotime($r['vencimento'])) . '.'
            . (!empty($r['link_pagamento']) ? " Para pagar é só tocar aqui: {$r['link_pagamento']}" : ' Me avisa por aqui como prefere pagar (Pix ou cartão).') . " Qualquer dúvida, estou à disposição. — $marca";
        $novas += ja_sugerir("cobranca:{$r['id']}:$sem", 'cobranca', 'Cobrar ' . $r['nome'] . ' — ' . intel_dinheiro($r['valor']) . ' vencidos em ' . date('d/m', strtotime($r['vencimento'])), $r['nome'], $r['whatsapp'], $msg, 'financeiro.php', $r['id']);
    }
    // 2) Leads quentes ainda não chamados depois do sinal
    foreach ($q("SELECT id, nome, whatsapp, quer_site_em, previa_aberta_em FROM prospects
                 WHERE COALESCE(status,'novo') NOT IN ('fechado','descartado','cliente') AND COALESCE(whatsapp,'') <> ''
                   AND (quer_site_em IS NOT NULL OR previa_aberta_em > NOW() - INTERVAL '3 days')
                   AND (contatado_em IS NULL OR contatado_em < COALESCE(quer_site_em, previa_aberta_em))
                 ORDER BY (quer_site_em IS NOT NULL) DESC, COALESCE(quer_site_em, previa_aberta_em) DESC LIMIT 15") as $r) {
        $quer = !empty($r['quer_site_em']);
        $msg = $quer ? "Oi! Vi que você pediu o site da {$r['nome']} 🙌 Posso te mostrar como fica com as suas fotos e já deixar no ar ainda esta semana?"
                     : "Oi! Vi que você deu uma olhada na prévia do site da {$r['nome']}. Gostou? Se quiser, ajusto alguma coisa e te mostro hoje.";
        $novas += ja_sugerir('lead:' . $r['id'] . ':' . ($quer ? 'quer' : 'previa'), 'lead', ($quer ? 'Pediu o site: ' : 'Abriu a prévia: ') . $r['nome'], $r['nome'], $r['whatsapp'], $msg, 'comercial.php?aba=pesquisa&id=' . (int)$r['id'], $r['id']);
    }
    // 3) Clientes com risco alto (mensagem já preparada pela Central de inteligência)
    foreach (intel_saude_empresas() as $s) {
        if ($s['risco'] !== 'alto' || empty($s['whatsapp']) || empty($s['mensagem'])) continue;
        $novas += ja_sugerir("risco:{$s['id']}:$sem", 'risco', 'Ajudar ' . $s['nome'] . ' (risco alto: ' . implode(', ', array_slice((array)$s['ruim'], 0, 2)) . ')', $s['nome'], $s['whatsapp'], $s['mensagem'], 'empresa_editar.php?id=' . (int)$s['id'], $s['id']);
    }
    // 4) Pagando com o site em rascunho
    foreach ($q("SELECT e.id, e.nome, e.whatsapp FROM sites s JOIN empresas e ON e.id = s.empresa_id WHERE s.publicado = false AND e.status = 'ativo' AND COALESCE(e.whatsapp,'') <> '' LIMIT 15") as $r) {
        $msg = "Oi, {$r['nome']}! Seu site está quase pronto — só falta publicar. Quer que eu te ajude a deixar no ar hoje? Leva 5 minutinhos. — $marca";
        $novas += ja_sugerir("rascunho:{$r['id']}:$sem", 'rascunho', 'Lembrar ' . $r['nome'] . ' de publicar o site', $r['nome'], $r['whatsapp'], $msg, 'site_hub.php?empresa_id=' . (int)$r['id'], $r['id']);
    }
    // 5) Vendas (etapa 7): follow-up (com o piloto desligado), reativação de frios e fechamento de proposta aceita
    require_once __DIR__ . '/jarvis_vendas.php';
    $novas += jv_gerar_acoes();
    set_config('jarvis_acoes_ultima', (string)time());
    if ($novas) jarvis_registrar('acoes', $novas . ' nova(s) sugestão(ões) esperando aprovação.', 'aguardando');
    return $novas;
}
function jr_marca_acoes() { return trim((string)get_config('mkt_marca', '')) ?: 'Equipe do seu site'; }

function jarvis_acoes_pendentes($limite = 50) {
    global $pdo;
    try { return $pdo->query("SELECT * FROM jarvis_acoes WHERE status = 'aguardando' ORDER BY CASE tipo WHEN 'lead' THEN 0 WHEN 'cobranca' THEN 1 WHEN 'risco' THEN 2 ELSE 3 END, id DESC LIMIT " . (int)$limite)->fetchAll(); } catch (PDOException $e) { return []; }
}
function jarvis_acoes_feitas($limite = 30) {
    global $pdo;
    try { return $pdo->query("SELECT * FROM jarvis_acoes WHERE status <> 'aguardando' ORDER BY decidido_em DESC NULLS LAST LIMIT " . (int)$limite)->fetchAll(); } catch (PDOException $e) { return []; }
}
function jarvis_envios_hoje() {
    global $pdo;
    try { return (int)$pdo->query("SELECT COUNT(*) FROM jarvis_acoes WHERE status IN ('executada','manual') AND decidido_em::date = CURRENT_DATE")->fetchColumn(); } catch (PDOException $e) { return 0; }
}

// Aprovar: envia (ou devolve o link pronto). A mensagem pode ter sido editada pelo dono.
function jarvis_acao_aprovar($id, $mensagem = null) {
    global $pdo;
    $st = $pdo->prepare("SELECT * FROM jarvis_acoes WHERE id = ? AND status = 'aguardando'"); $st->execute([(int)$id]);
    $a = $st->fetch();
    if (!$a) return ['ok' => false, 'erro' => 'Ação não encontrada ou já decidida.'];
    if (jarvis_envios_hoje() >= JARVIS_ENVIOS_DIA) return ['ok' => false, 'erro' => 'Limite de ' . JARVIS_ENVIOS_DIA . ' envios por dia atingido (segurança). Amanhã continuo.'];
    $msg = $mensagem !== null ? mb_substr(trim(strip_tags($mensagem)), 0, 1500) : (string)$a['mensagem'];
    if ($msg === '') return ['ok' => false, 'erro' => 'A mensagem está vazia.'];
    // trava contra clique duplo: só um pedido muda o status de 'aguardando'
    $trava = $pdo->prepare("UPDATE jarvis_acoes SET status = 'executando', mensagem = ?, decidido_em = NOW() WHERE id = ? AND status = 'aguardando'");
    $trava->execute([$msg, (int)$id]);
    if (!$trava->rowCount()) return ['ok' => false, 'erro' => 'Esta ação já está sendo processada.'];
    $rem = function_exists('wa_remetente') ? wa_remetente(['wa_modo' => 'plataforma']) : null;
    $tel = (string)$a['telefone'];
    if ($a['tipo'] === 'fechar') {
        // fechar não é só mensagem: cria a empresa e o site e manda acesso + pagamento (o mesmo fechamento da vendedora IA)
        require_once __DIR__ . '/jarvis_vendas.php';
        $f = jv_fechar((int)$a['ref_id']);
        $status = !empty($f['ok']) ? 'executada' : 'erro';
        $res = !empty($f['ok']) ? 'Cliente criado: ' . ($f['url'] ?? '') . (empty($f['enviado']) ? ' (mande você o acesso: o WhatsApp da plataforma não enviou)' : ' — acesso e pagamento enviados.') : 'Falhou: ' . mb_substr((string)($f['erro'] ?? ''), 0, 200);
    } elseif ($rem && $tel !== '') {
        $r = wa_enviar_agora($rem, $tel, $msg);
        $status = $r['ok'] ? 'executada' : 'erro';
        $res = $r['ok'] ? 'Enviada no WhatsApp.' : 'Falhou: ' . mb_substr((string)($r['erro'] ?? ''), 0, 200);
    } else {
        $status = 'manual';
        $res = function_exists('link_whatsapp') ? link_whatsapp($tel, $msg) : '';
    }
    $pdo->prepare("UPDATE jarvis_acoes SET status = ?, resultado = ? WHERE id = ?")->execute([$status, $res, (int)$id]);
    if (in_array($a['tipo'], ['contato', 'followup', 'reativar'], true)) { require_once __DIR__ . '/jarvis_vendas.php'; jv_depois_de_enviar($a, $status); }
    if ($a['tipo'] === 'lead' && $status !== 'erro') {
        try { $pdo->prepare("UPDATE prospects SET contatado_em = NOW(), status = CASE WHEN COALESCE(status,'novo') = 'novo' THEN 'contatado' ELSE status END WHERE id = ?")->execute([(int)$a['ref_id']]); } catch (PDOException $e) {}
    }
    jarvis_registrar('acao', ($status === 'executada' ? 'Enviou' : ($status === 'manual' ? 'Preparou o link para' : 'Falhou ao enviar para')) . ' ' . $a['alvo_nome'] . ': ' . $a['titulo'], $status === 'erro' ? 'erro' : 'feito');
    return ['ok' => $status !== 'erro', 'status' => $status, 'link' => $status === 'manual' ? $res : '', 'erro' => $status === 'erro' ? $res : ''];
}

function jarvis_acao_recusar($id) {
    global $pdo;
    $st = $pdo->prepare("UPDATE jarvis_acoes SET status = 'recusada', decidido_em = NOW() WHERE id = ? AND status = 'aguardando' RETURNING titulo");
    $st->execute([(int)$id]);
    if ($t = $st->fetchColumn()) jarvis_registrar('acao', 'Recusou: ' . $t, 'recusado');
}

// ---------- rotina (cron.php): sugestões a cada hora + alertas ao dono ----------
function jarvis_acoes_rotina() {
    $out = [];
    if (time() - (int)get_config('jarvis_acoes_ultima', '0') >= 3600) $out['jarvis_acoes_novas'] = jarvis_acoes_gerar();
    $out['jarvis_alertas'] = jarvis_alertas_rotina();
    return $out;
}

// Alertas diretos ao dono (no WhatsApp de alertas), cada um no máximo 1 vez a cada 6 horas
function jarvis_alertas_rotina() {
    $enviados = json_decode((string)get_config('jarvis_alertas_env', '{}'), true) ?: [];
    $avisos = [];
    if (function_exists('wa_api') && wa_api()['tipo'] === 'ponte' && function_exists('wa_ponte_online') && !wa_ponte_online())
        $avisos['conector'] = '🔌 ' . jarvis_perfil()['nome'] . ': o conector de WhatsApp está DESLIGADO. As mensagens ficam na fila até ele voltar.';
    if (($erro = (string)get_config('schema_erro', '')) !== '')
        $avisos['banco'] = '⚠️ ' . jarvis_perfil()['nome'] . ': o banco não terminou de atualizar. Abra Admin → Diagnóstico. Detalhe: ' . mb_strimwidth($erro, 0, 200, '…');
    $feitos = [];
    foreach ($avisos as $k => $txt) {
        if (time() - (int)($enviados[$k] ?? 0) < 6 * 3600) continue;
        if (!function_exists('prosp_alertar')) require_once __DIR__ . '/prospeccao.php';
        prosp_alertar($txt);
        $enviados[$k] = time(); $feitos[] = $k;
        jarvis_registrar('alerta', $txt);
    }
    if ($feitos) set_config('jarvis_alertas_env', json_encode($enviados));
    return $feitos ?: 'nada';
}
