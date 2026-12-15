<?php
// ============================================================
// RESPOSTAS PRONTAS E VARIADAS NO DIRECT DO INSTAGRAM
// 1) Palavra-chave do vídeo (ex.: "google", "quero muito") → resposta pronta, sorteando entre as variações
//    cadastradas em Admin → Respostas do direct (nunca repete a última enviada para a mesma pessoa).
// 2) Regras sem IA: "obrigado", "oi", "ok", "não quero" e pedido de orçamento.
// 3) Só o que não cair nas regras vai para a IA (o que economiza chamadas).
// Orçamento: a configuração mkt_orcamento_ia decide (0 = resposta pronta sem valor + aviso para você; 1 = a IA responde).
// ============================================================

function atd_norm($t) {
    $t = mb_strtolower(trim((string)$t), 'UTF-8');
    $t = strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'í' => 'i', 'ì' => 'i',
        'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ò' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'ç' => 'c']);
    return ' ' . trim(preg_replace('/[^a-z0-9]+/', ' ', $t)) . ' ';
}
function atd_bool($v) { return $v === true || $v === 1 || $v === '1' || $v === 't' || $v === 'true'; }

function atd_palavras() {
    global $pdo;
    static $c = null;
    if ($c !== null) return $c;
    $c = [];
    try {
        foreach ($pdo->query("SELECT palavra, respostas FROM marketing_respostas WHERE ativo ORDER BY length(palavra) DESC")->fetchAll() as $r) {
            $v = json_decode((string)$r['respostas'], true);
            $lista = is_array($v) ? array_values(array_filter($v, fn($x) => is_string($x) && trim($x) !== '')) : [];
            $p = atd_norm($r['palavra']);
            if (trim($p) !== '' && $lista) $c[] = ['palavra' => $p, 'respostas' => $lista];
        }
    } catch (Throwable $e) { /* tabela ainda não criada: o sistema cria sozinho */ }
    return $c;
}
function atd_achar_palavra($texto) {
    $n = atd_norm($texto);
    foreach (atd_palavras() as $p) if (str_contains($n, $p['palavra'])) return $p;
    return null;
}
function atd_palavra_cadastrada($texto) { return atd_achar_palavra($texto) !== null; }

function atd_variar(array $v, $ultima = '') {
    $ult = trim((string)$ultima);
    $op = array_values(array_filter($v, fn($x) => trim($x) !== $ult));
    $lista = $op ?: array_values($v);
    return $lista[random_int(0, count($lista) - 1)];
}

function atd_montar($modelo, $usuario, $post = [], $origem = 'direct') {
    $whats = function_exists('soc_link_whats') ? soc_link_whats($origem) : '';
    // Sem número de WhatsApp configurado: tira a frase do link em vez de mandar a mensagem quebrada
    if ($whats === '') $modelo = preg_replace('/[^.!?\n]*\{whats\}[^.!?\n]*[.!?]?/u', '', $modelo);
    $isca = trim((string)($post['dm_texto'] ?? '')) ?: (get_config('mkt_isca', '') ?: 'eu monto uma prévia GRÁTIS do site do seu negócio, com agendamento e WhatsApp automático, pra você ver como fica. Sem compromisso.');
    $txt = strtr($modelo, ['{nome}' => $usuario ? '@' . $usuario : 'tudo bem', '{isca}' => $isca, '{whats}' => $whats]);
    return mb_substr(trim(preg_replace("/[ \t]+\n/", "\n", preg_replace("/\n{3,}/", "\n\n", $txt))), 0, 950);
}

// Resposta ao comentário / mensagem com palavra-chave (usada por soc_texto_dm). Vazio = usa o texto padrão de antes.
function atd_dm_variada($usuario, $post, $textoCliente = '') {
    $p = $textoCliente !== '' ? atd_achar_palavra($textoCliente) : null;
    if ($p) return atd_montar(atd_variar($p['respostas']), $usuario, (array)$post, 'post');
    // Texto geral com variações: separe cada versão com uma linha contendo só ---
    $geral = trim((string)get_config('mkt_dm_texto', ''));
    if ($geral !== '' && preg_match('/^\s*---\s*$/m', $geral)) {
        $vs = array_values(array_filter(array_map('trim', preg_split('/^\s*---\s*$/m', $geral))));
        if ($vs) return atd_montar(atd_variar($vs), $usuario, (array)$post, 'post');
    }
    return '';
}

function atd_regra_resposta($lead, array $variacoes) {
    global $pdo;
    $txt = atd_montar(atd_variar($variacoes, $lead['ultima_resposta'] ?? ''), (string)($lead['usuario'] ?? ''), [], 'direct');
    if ($txt === '') return null;
    try { $pdo->prepare("UPDATE marketing_leads SET ultima_resposta=? WHERE id=?")->execute([$txt, (int)$lead['id']]); } catch (Throwable $e) { /* coluna ainda não criada */ }
    return $txt;
}

// Devolve: null = não é caso de regra (segue para a IA) · '' = não responder · texto = responder com isso
function atd_regra_dm($lead, $texto) {
    global $pdo;
    $n = atd_norm($texto);
    $palavras = count(array_filter(explode(' ', trim($n))));

    // Quem pediu para parar só volta se comentar/mandar uma palavra-chave de novo
    if (atd_bool($lead['opt_out'] ?? false)) {
        if (!atd_palavra_cadastrada($texto)) return '';
        try { $pdo->prepare("UPDATE marketing_leads SET opt_out=false WHERE id=?")->execute([(int)$lead['id']]); } catch (Throwable $e) {}
        $p = atd_achar_palavra($texto);
        return $p ? atd_regra_resposta($lead, $p['respostas']) : '';
    }

    if (preg_match('/ (nao quero|sem interesse|nao tenho interesse|nao me chame|nao me chama|parar|pare|cancela|cancelar|remover|remove|deixa quieto) /', $n)) {
        try { $pdo->prepare("UPDATE marketing_leads SET opt_out=true WHERE id=?")->execute([(int)$lead['id']]); } catch (Throwable $e) {}
        return atd_regra_resposta($lead, [
            'Sem problema! Agradeço a atenção 🙏 Não vou mais te enviar mensagens. Se um dia quiser conversar sobre um site para o seu negócio, é só chamar.',
            'Tranquilo, respeito a sua decisão! Vou parar por aqui. Se precisar no futuro, é só falar com a gente. Sucesso! 🙌',
        ]) ?? '';
    }

    // Palavra-chave de novo (mensagem curta): manda a resposta pronta da palavra
    if ($palavras <= 4 && ($p = atd_achar_palavra($texto))) return atd_regra_resposta($lead, $p['respostas']) ?? '';

    if (preg_match('/ (orcamento|quanto custa|quanto fica|quanto sai|quanto e|valor|valores|preco|precos|mensalidade|investimento) /', $n)) {
        if (get_config('mkt_orcamento_ia', '0') === '1') return null; // a IA responde (usa o preço de Marketing, se houver)
        if (!function_exists('prosp_alertar') && is_file(__DIR__ . '/prospeccao.php')) require_once __DIR__ . '/prospeccao.php';
        if (function_exists('prosp_alertar') && get_config('mkt_aviso_lead', '1') === '1') {
            prosp_alertar('💰 Pediram valor no direct' . (!empty($lead['usuario']) ? ': @' . $lead['usuario'] : '') . "\n\"" . mb_strimwidth((string)$texto, 0, 140, '…') . '"' . "\nResponda você com a proposta.");
        }
        return atd_regra_resposta($lead, [
            'Boa pergunta! O valor depende do que o seu negócio precisa, então prefiro te passar algo certo, sem chutar. Me conta o seu ramo e o que você quer no site que já te respondo com a proposta. Se preferir, fala direto no WhatsApp: {whats}',
            'Entendi! Cada negócio tem uma necessidade, então o orçamento é feito sob medida. Me diz o que você faz e se quer agendamento online, que eu já encaminho. Atalho: {whats}',
        ]) ?? '';
    }

    if ($palavras <= 6 && preg_match('/ (obrigado|obrigada|obg|valeu|vlw|brigado|brigada) /', $n)) {
        return atd_regra_resposta($lead, [
            'Imagina! 😊 Quando quiser ver como fica o site do seu negócio, é só me chamar: {whats}',
            'Por nada! Se surgir qualquer dúvida, estou por aqui. WhatsApp: {whats}',
            'Eu que agradeço! 🙌 Qualquer coisa, o contato direto é este: {whats}',
            'De nada! Quando quiser seguir, me chama por aqui mesmo 😉',
        ]) ?? '';
    }
    if ($palavras <= 4 && preg_match('/^ (oi|ola|opa|e ai|eae|bom dia|boa tarde|boa noite) /', $n)) {
        return atd_regra_resposta($lead, [
            'Oi! Tudo bem? 😊 Me conta: qual é o seu negócio e como posso te ajudar?',
            'Olá! Que bom falar com você. Qual é o seu ramo? Assim já te explico como o site pode ajudar.',
            'Opa, tudo certo? Me diz o que você faz que eu te mostro como fica o seu site.',
        ]) ?? '';
    }
    if ($palavras <= 3 && preg_match('/^ (ok|certo|beleza|blz|tendi|entendi|show|combinado|fechado) /', $n)) {
        return atd_regra_resposta($lead, [
            'Perfeito! 👍 Qualquer dúvida, é só mandar.',
            'Combinado! Quando quiser seguir, me chama por aqui. 🙌',
            'Show! Fico à disposição.',
        ]) ?? '';
    }
    return null;
}
