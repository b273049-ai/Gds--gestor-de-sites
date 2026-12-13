<?php
// ============================================================
// JARVIS NO WHATSAPP (etapa 6): o dono fala com o Jarvis pelo WhatsApp da plataforma — por texto ou ÁUDIO.
// Só obedece aos números do dono (os mesmos dos alertas: mkt_whatsapp / prosp_whatsapp_alerta).
// Fluxo: conector (whatsapp-conector ≥ 1.4) → api/whatsapp_ponte.php → jarvis_wa_separar() tira as mensagens
// do dono da fila da prospecção → depois de responder ao conector, jarvis_wa_processar() transcreve o áudio
// (Gemini, conta no limite diário de IA), passa pelo mesmo roteador do painel e responde no WhatsApp.
// ============================================================
require_once __DIR__ . '/jarvis.php';

function jarvis_wa_ligado() { return !empty(jarvis_perfil()['whatsapp_comando']); }

// Números do dono (só dígitos, últimos 11 para comparar com ou sem 55)
function jarvis_wa_numeros_dono() {
    $out = [];
    foreach (['mkt_whatsapp', 'prosp_whatsapp_alerta'] as $k) {
        $d = preg_replace('/\D/', '', (string)get_config($k, ''));
        if (strlen($d) >= 10) $out[] = substr($d, -11);
    }
    return array_values(array_unique($out));
}
function jarvis_wa_eh_dono($numero) {
    $d = substr(preg_replace('/\D/', '', (string)$numero), -11);
    if (strlen($d) < 10) return false;
    foreach (jarvis_wa_numeros_dono() as $n) if (substr($n, -10) === substr($d, -10)) return true;
    return false;
}
// Números cujo áudio o conector deve baixar e mandar (com DDI 55)
function jarvis_wa_audio_de() {
    if (!jarvis_wa_ligado()) return [];
    return array_map(fn($n) => strlen($n) <= 11 ? '55' . $n : $n, jarvis_wa_numeros_dono());
}

// Separa as mensagens do dono (vão para o Jarvis) das demais (seguem para a prospecção)
function jarvis_wa_separar($recebidas) {
    if (!jarvis_wa_ligado()) return [$recebidas, []];
    $resto = []; $dono = [];
    // Mensagem "minha" (digitada no celular da plataforma, conector 1.5+) nunca é comando para o Jarvis
    foreach ($recebidas as $m) { if (is_array($m) && empty($m['eu']) && jarvis_wa_eh_dono($m['numero'] ?? '')) $dono[] = $m; else $resto[] = $m; }
    return [$resto, array_slice($dono, 0, 10)];
}

// Áudio → texto (Gemini, gratuito dentro da cota). Devolve [ok, texto|erro].
function jarvis_transcrever($base64, $mime) {
    if (!jarvis_ia_disponivel()) return [false, 'a IA está desligada ou o limite de hoje acabou'];
    $chave = function_exists('ia_chave') ? ia_chave('gemini') : '';
    if ($chave === '') return [false, 'a transcrição usa o Google Gemini, e a chave dele não está configurada'];
    $mime = preg_match('#^audio/[a-z0-9.+-]+#i', (string)$mime, $mm) ? strtolower($mm[0]) : 'audio/ogg';
    if (strlen((string)$base64) > 4 * 1024 * 1024 || !preg_match('#^[A-Za-z0-9+/=]+$#', (string)$base64)) return [false, 'áudio grande demais ou inválido'];
    if (!function_exists('ia_teto_estourado')) require_once __DIR__ . '/cerebro.php';
    if (ia_teto_estourado()) return [false, 'o teto mensal de custo de IA foi atingido'];
    jarvis_contar_ia();
    $corpo = ['contents' => [['role' => 'user', 'parts' => [
        ['text' => 'Transcreva fielmente este áudio em português do Brasil. Responda só com a transcrição, sem comentários.'],
        ['inline_data' => ['mime_type' => $mime, 'data' => $base64]]]]], 'generationConfig' => ['maxOutputTokens' => 800, 'temperature' => 0]];
    [$cod, $data, $erro] = ia_post_json(ia_url_base('gemini') . '/v1beta/models/' . rawurlencode(GDS_MODELO_GEMINI_PADRAO) . ':generateContent', ['x-goog-api-key: ' . $chave], $corpo, 40);
    $txt = '';
    foreach ($data['candidates'][0]['content']['parts'] ?? [] as $p) $txt .= (string)($p['text'] ?? '');
    $txt = trim(mb_substr($txt, 0, 2000));
    // áudio: cobrado por tempo, não por texto — conta como ~32 tokens por segundo (base64 de opus ≈ 2 KB/s)
    ia_uso_registrar('gemini', 'includes/jarvis_whatsapp-audio', (int)(strlen((string)$base64) / 2048 * 32), $txt, $cod >= 200 && $cod < 300);
    return ($cod >= 200 && $cod < 300 && $txt !== '') ? [true, $txt] : [false, 'não consegui transcrever (' . ($erro ?: 'resposta ' . $cod) . ')'];
}

// Responde cada mensagem do dono (roda DEPOIS de liberar a resposta ao conector)
function jarvis_wa_processar($msgs) {
    if (!function_exists('prosp_alertar')) require_once __DIR__ . '/prospeccao.php';
    $GLOBALS['jarvis_canal_whatsapp'] = true;   // só chega aqui mensagem dos números do dono (jarvis_wa_separar)
    $p = jarvis_perfil();
    foreach ($msgs as $m) {
        $texto = trim((string)($m['texto'] ?? ''));
        $prefixo = '';
        if (!empty($m['audio'])) {
            [$ok, $t] = jarvis_transcrever((string)$m['audio'], (string)($m['mime'] ?? 'audio/ogg'));
            if (!$ok) { prosp_alertar('🎙 ' . $p['nome'] . ': ouvi o seu áudio, mas ' . $t . '. Pode mandar por texto?'); jarvis_registrar('whatsapp', 'Áudio não transcrito: ' . $t, 'erro'); continue; }
            $texto = $t; $prefixo = '🎙 Entendi: "' . mb_strimwidth($t, 0, 160, '…') . "\"\n\n";
        } elseif ($texto === '[áudio]') {
            prosp_alertar('🎙 ' . $p['nome'] . ': recebi um áudio, mas o conector do WhatsApp ainda não manda o som. Atualize o conector para a versão 1.4 (Admin → WhatsApp).');
            continue;
        }
        if ($texto === '' || preg_match('/^\[(imagem|vídeo|figurinha|documento|contato|localização)\]$/u', $texto)) continue;
        $r = jarvis_responder($texto, false);
        if (!$r['ok']) continue;
        $resposta = $prefixo . $r['texto'];
        foreach ((array)($r['cartoes'] ?? []) as $c) {
            $itens = array_slice((array)($c['itens'] ?? []), 0, 6);
            if ($itens) $resposta .= "\n\n" . ($c['titulo'] ?? '') . ":\n• " . implode("\n• ", array_map(fn($i) => mb_strimwidth((string)$i['texto'], 0, 160, '…'), $itens));
        }
        prosp_alertar(mb_substr($resposta, 0, 3500));
        jarvis_registrar('whatsapp', 'Respondeu pelo WhatsApp' . ($prefixo ? ' (áudio)' : '') . ': ' . mb_strimwidth($texto, 0, 120, '…'));
    }
}
