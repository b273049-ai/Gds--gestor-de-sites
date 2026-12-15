<?php
// ============================================================
// POLÍTICA COMERCIAL DA IA (missão central, Etapa 5 — decisões do dono em 2026-12-08)
// No automático, a IA da prospecção responde sozinha SÓ o roteiro:
//   • "quem é"         → apresenta-se como ASSISTENTE VIRTUAL (nunca finge ser pessoa) e manda a prévia;
//   • "quanto custa"   → só o preço que o DONO definiu para aquele lead (sem preço no lead: não responde e avisa o dono);
//   • "o que inclui"   → o texto que o dono cadastrou (Prospecção → Piloto → Vendedora IA);
//   • pediu o link / mostrou interesse → manda a prévia.
// Proposta, fechamento, negociação, desconto e qualquer outro assunto voltam para o dono. Desconto sem
// autorização: 0%. As respostas automáticas são MODELOS fixos (não texto livre da IA), para nunca sair preço,
// promessa ou desconto inventado. As sugestões da IA continuam aparecendo para o dono decidir.
// ============================================================

const COM_ROTEIRO = ['quem', 'preco', 'inclui', 'link', 'interessado'];
const COM_INCLUI_PADRAO = 'agendamento online, confirmação e lembrete no WhatsApp e o seu domínio';

function com_dinheiro($v) { return 'R$ ' . number_format((float)$v, 2, ',', '.'); }

// Preço que o dono definiu para o lead, em texto. null = o dono ainda não definiu (a IA não fala de preço).
function com_preco_lead($p) {
    $cri = isset($p['preco_criacao']) && $p['preco_criacao'] !== null && $p['preco_criacao'] !== '' ? (float)$p['preco_criacao'] : null;
    $men = isset($p['preco_mensal']) && $p['preco_mensal'] !== null && $p['preco_mensal'] !== '' ? (float)$p['preco_mensal'] : null;
    if ($cri === null && $men === null) return null;
    $partes = [];
    if ($cri !== null) $partes[] = $cri > 0 ? 'criação do site por ' . com_dinheiro($cri) : 'criação do site sem custo';
    if ($men !== null) $partes[] = ($cri !== null ? 'depois ' : '') . com_dinheiro($men) . ' por mês';
    $obs = trim((string)($p['preco_obs'] ?? ''));
    return implode(', ', $partes) . ($obs !== '' ? " ($obs)" : '');
}

// O preço gravado no lead respeita os pisos (ou tem exceção autorizada)? Fase C.
function com_preco_lead_no_piso($p) {
    require_once __DIR__ . '/comercial_pisos.php';
    foreach (['criacao', 'mensal'] as $t) {
        $v = $p['preco_' . $t] ?? null;
        if ($v === null || $v === '') continue;
        if (!comercial_validar_preco($t, $v, (int)($p['id'] ?? 0))['ok']) return false;
    }
    return true;
}

function com_inclui_txt() {
    return trim((string)get_config('prosp_inclui', '')) ?: COM_INCLUI_PADRAO;
}

function com_marca() { return trim((string)get_config('mkt_marca', '')) ?: 'GDS Sites'; }
function com_responsavel() { return trim((string)get_config('prosp_vendedor', '')) ?: 'o responsável'; }

// A IA já se apresentou a este lead? (para dizer "assistente virtual" na primeira resposta automática)
function com_ja_se_apresentou($p) {
    global $pdo;
    try {
        $st = $pdo->prepare("SELECT 1 FROM whatsapp_mensagens WHERE ref_tipo='prospect' AND ref_id=? AND evento='prosp_ia' LIMIT 1");
        $st->execute([(int)$p['id']]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) { return false; }
}

// Texto da resposta automática do roteiro. null = fora do roteiro (ou preço não definido): não responde sozinha.
function com_resposta_roteiro($p, $intencao) {
    if (!in_array($intencao, COM_ROTEIRO, true)) return null;
    $link = prosp_link_previa($p);
    $marca = com_marca();
    $ola = com_ja_se_apresentou($p) ? '' : "Oi! Aqui é a assistente virtual da $marca. ";
    switch ($intencao) {
        case 'quem':
            $resp = com_responsavel();
            return "Oi! Aqui é a assistente virtual da $marca" . ($resp !== 'o responsável' ? ", eu ajudo $resp no atendimento" : '') . ". A gente monta sites para negócios da região, e preparei uma demonstração com o nome de vocês: $link\nQuer que eu explique como funciona?";
        case 'preco':
            $preco = com_preco_lead($p);
            if ($preco === null || !com_preco_lead_no_piso($p)) return null; // abaixo do piso sem exceção: o dono decide
            return $ola . "Para a {$p['nome']}: $preco. Já vem com " . com_inclui_txt() . ". Olha como fica o de vocês: $link\nSe quiser seguir, " . com_responsavel() . " te chama para combinar os detalhes. Pode ser?";
        case 'inclui':
            return $ola . 'Já vem com ' . com_inclui_txt() . ". Dá uma olhada em como fica o de vocês: $link\nQuer saber mais alguma coisa?";
        case 'link':
        case 'interessado':
            return $ola . "Claro! Aqui está a demonstração com o nome e as fotos de vocês: $link\nMe conta o que achou?";
    }
    return null;
}

// Sem preço definido: o pedido vai para o dono (alerta + tarefa na fila única do Cérebro)
function com_pedir_preco_ao_dono($p) {
    try {
        require_once __DIR__ . '/cerebro_nucleo.php';
        if (function_exists('cerebro_tarefa_criar')) cerebro_tarefa_criar('definir_preco', 'Definir o preço para ' . mb_strimwidth((string)$p['nome'], 0, 80, '…') . ' (perguntou quanto custa)',
            ['destino' => 'dono', 'area' => 'comercial', 'chave' => 'preco:' . (int)$p['id'], 'origem' => 'jarvis', 'ajuste' => 10, 'dados' => ['prospect_id' => (int)$p['id']]]);
    } catch (Throwable $e) {}
}
