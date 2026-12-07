<?php
// ============================================================
// ROTINAS DO JARVIS (GDSOS): uma frase faz várias coisas de uma vez.
//   "modo trabalho" → abre o painel do GDS e o Gmail, liga o não perturbe, volume em 30 e lê a agenda de hoje.
//   "cria a rotina chegada: abre o whatsapp, volume em 40 e minha agenda" → o dono monta as dele por voz.
// Cada passo é conferido na hora de criar: só entram comandos do notebook (lista fechada da ponte),
// timers e consultas que só LEEM (agenda, metas, resumo…). Nada que apague, desligue ou mude dados
// da plataforma entra numa rotina — essas coisas continuam pedindo "sim" uma por uma.
// Guardado em configuracoes ('jarvis_rotinas'). Só o dono (jp_pode_agir, checado em jarvis_os).
// ============================================================

const JROT_MAX_PASSOS = 8;

function jrot_prontas() {
    return [
        'modo trabalho' => ['abre o painel do gds', 'abre o gmail', 'liga o não perturbe', 'volume em 30', 'o que eu tenho hoje'],
        'modo foco' => ['liga o não perturbe', 'silencia', 'mostra a área de trabalho', 'timer de 25 minutos para foco'],
        'modo reuniao' => ['liga o não perturbe', 'volume em 60', 'liga o microfone', 'próximo compromisso'],
        'modo apresentacao' => ['liga o não perturbe', 'tela cheia', 'brilho em 100', 'volume em 60'],
        'modo descanso' => ['desliga o não perturbe', 'liga o modo noite', 'brilho em 30', 'volume em 20'],
        'modo fim do dia' => ['como estão as metas', 'o que eu tenho amanhã', 'liga o modo noite', 'volume em 20'],
    ];
}
function jrot_minhas() { return json_decode((string)get_config('jarvis_rotinas', '{}'), true) ?: []; }
function jrot_todas() { return jrot_minhas() + jrot_prontas(); }

// Um passo é aceito se for comando do notebook, timer, abrir um painel ou consulta só de leitura.
// Devolve ['pc'|'timer'|'consulta'|'abrir', resposta] ou null
function jrot_passo($texto) {
    $n = trim(preg_replace('/\s+/', ' ', preg_replace('/[,;!?.]+/', ' ', jarvis_normalizar($texto))));
    if ($n === '') return null;
    if ($r = jos_timer_cmd($n)) return isset($r['timer']) ? ['timer', $r] : null;
    $r = jos_pc_cmd($n, $texto) ?? jos_app_cmd($n);
    if ($r !== null) return isset($r['pc']) && empty($r['seguir']) ? ['pc', $r] : null; // desligar/reiniciar/lixeira ficam de fora
    if (preg_match('/^(abr\w*|mostr\w*) (o )?(painel|dashboard|quadro)\b/u', $n) && ($r = jos_paineis_cmd($n, $texto)) && !empty($r['abrir'])) return ['abrir', $r];
    if (preg_match('/^((qual|como) (e |esta )?(a )?)?(minha |a )?agenda\b|^(o que|oque) (eu )?tenho\b|^(qual (e )?)?(o )?(meu )?proximo compromisso$|^(como (estao|esta|andam) )?(as |minhas )?metas?( do ano)?$|^(minhas )?(notas|anotacoes)$|^(meus )?lembretes$|^como estamos$|^resumo( do dia)?$|^leads quentes$|^quem cobrar$|^clientes em risco$|^como esta o dinheiro$|^(que horas sao|que dia e hoje)$/u', $n)) return ['consulta', null];
    return null;
}

function jrot_nome($s) { return mb_substr(trim(preg_replace('/\s+/', ' ', preg_replace('/^(a |o |rotina |do |da )+/u', '', jarvis_normalizar($s))), ' .,:'), 0, 40); }

function jrot_cmd($n, $orig) {
    $t = jp_t();
    // ---- criar ----
    if (preg_match('/^(cri\w*|mont\w*|faz\w*|faca|grav\w*|ensin\w*|program\w*|configur\w*)( a| uma)?( nova)? (rotina|modo)( chamad[oa])?\s+(.{2,40}?)\s*(:|\bque\b|\bcom\b|\bfazendo\b|\bpara\b)\s*(.+)$/u', $n, $x)) {
        $nome = ($x[4] === 'modo' ? 'modo ' : '') . jrot_nome($x[6]);
        // os passos saem do texto original (mantém maiúsculas e acentos do que for digitado)
        $resto = preg_match('/\b(?:rotina|modo)(?:\s+chamad[oa])?\s+.{2,40}?\s*(?::|\bque\b|\bcom\b|\bfazendo\b|\bpara\b)\s*(.+)$/iu', (string)$orig, $y) ? $y[1] : $x[8];
        $passos = array_values(array_filter(array_map('trim', preg_split('/\s*(?:,|;|\be depois\b|\bdepois\b|\be ent[ãa]o\b|\be\b)\s*/iu', $resto)), fn($p) => mb_strlen($p) >= 2));
        if (!$passos) return ['texto' => "Quais são os passos da rotina, $t? Exemplo: \"cria a rotina chegada: abre o gmail, volume em 30 e minha agenda\"."];
        if (count($passos) > JROT_MAX_PASSOS) return ['texto' => 'Uma rotina tem até ' . JROT_MAX_PASSOS . " passos, $t. Essa tem " . count($passos) . '.'];
        $ruins = array_values(array_filter($passos, fn($p) => jrot_passo($p) === null));
        if ($ruins) return ['texto' => "Não posso pôr \"" . mb_strimwidth($ruins[0], 0, 60, '…') . "\" numa rotina, $t. Entram comandos do notebook, timers, abrir painéis e consultas (agenda, metas, resumo). Desligar, apagar ou mexer em clientes continua pedindo confirmação, um por vez."];
        if (strlen($nome) < 2 || preg_match('/^(nao perturbe|noite|noturno|escuro|claro|economia|desempenho|equilibrado|mudo)$/u', preg_replace('/^modo /u', '', $nome))) return ['texto' => "Esse nome já é um comando do notebook, $t. Escolha outro."];
        $l = jrot_minhas();
        if (!isset($l[$nome]) && count($l) >= 30) return ['texto' => "Já existem 30 rotinas suas, $t. Apague alguma antes."];
        $l[$nome] = array_map(fn($p) => mb_substr($p, 0, 200), $passos);
        set_config('jarvis_rotinas', json_encode($l, JSON_UNESCAPED_UNICODE));
        jarvis_registrar('rotinas', 'Criou a rotina "' . $nome . '" (' . count($passos) . ' passos).');
        return ['texto' => (isset(jrot_prontas()[$nome]) ? "Troquei a rotina pronta \"$nome\" pela sua" : "Rotina \"$nome\" criada") . ", $t, com " . count($passos) . ' passo' . (count($passos) > 1 ? 's' : '') . ". Para usar, diga \"$nome\".",
            'cartoes' => [['titulo' => 'Rotina ' . $nome, 'itens' => array_map(fn($p) => ['texto' => $p, 'link' => ''], $passos)]]];
    }
    // ---- listar ----
    if (preg_match('/^(minhas |quais (sao )?(as )?(minhas )?|lista\w* (as )?(minhas )?|mostr\w* (as )?(minhas )?)(rotinas|modos)$/u', $n)) {
        $minhas = jrot_minhas(); $todas = jrot_todas();
        return ['texto' => count($todas) . " rotinas, $t: " . implode(', ', array_keys($todas)) . '. Diga o nome para ativar.',
            'cartoes' => [['titulo' => 'Rotinas', 'itens' => array_map(fn($k) => ['texto' => $k . (isset($minhas[$k]) ? '' : ' (pronta)') . ' — ' . implode(' · ', $todas[$k]), 'link' => ''], array_keys($todas))]]];
    }
    // ---- apagar ----
    if (preg_match('/^(apag\w*|remov\w*|exclu\w*|esquec\w*) (a )?(rotina|modo) (.{2,40})$/u', $n, $x)) {
        $nome = ($x[3] === 'modo' ? 'modo ' : '') . jrot_nome($x[4]);
        if (!isset(jrot_minhas()[$nome])) return ['texto' => isset(jrot_prontas()[$nome]) ? "\"$nome\" é uma rotina pronta, $t. Para mudar, crie uma com o mesmo nome." : "Não achei a rotina \"$nome\", $t."];
        return jp_confirmar("Confirma apagar a rotina \"$nome\"?", ['tipo' => 'os', 'op' => 'rotina_apagar', 'nome' => $nome]);
    }
    // ---- rodar: "modo trabalho", "ativa o modo foco", "roda a rotina chegada" ----
    $alvo = preg_replace('/^(ativ\w*|lig\w*|inici\w*|rod\w*|execut\w*|faz\w*|entr\w* (no|em)|coloc\w* (no|em)|comec\w*|bora|vamos)( o| a)?\s+/u', '', $n);
    $alvo = preg_replace('/^rotina\s+/u', '', $alvo);
    $todas = jrot_todas();
    $nome = isset($todas[$alvo]) ? $alvo : (isset($todas['modo ' . $alvo]) ? 'modo ' . $alvo : null);
    if ($nome === null || !empty($GLOBALS['jrot_rodando'])) return null; // rotina dentro de rotina não roda (evita laço)
    $GLOBALS['jrot_rodando'] = true;
    try { return jrot_rodar($nome, $todas[$nome]); } finally { $GLOBALS['jrot_rodando'] = false; }
}

function jrot_rodar($nome, $passos) {
    $t = jp_t(); $pcs = []; $falas = []; $timer = null; $abrir = null; $cartoes = [];
    foreach (array_slice($passos, 0, JROT_MAX_PASSOS) as $p) {
        $r = jrot_passo($p);
        if (!$r) continue;
        [$tipo, $resp] = $r;
        if ($tipo === 'pc') $pcs[] = $resp['pc'];
        elseif ($tipo === 'timer') { $timer = $resp['timer']; $falas[] = preg_replace('/\s*Deixe esta tela aberta\.$/u', '', $resp['texto']); }
        elseif ($tipo === 'abrir') $abrir = $resp['abrir'];
        else {
            $n = trim(preg_replace('/\s+/', ' ', preg_replace('/[,;!?.]+/', ' ', jarvis_normalizar($p))));
            $rt = jarvis_rotear($n, $p);
            if ($rt) { $falas[] = (string)$rt[1]['texto']; foreach ((array)($rt[1]['cartoes'] ?? []) as $c) $cartoes[] = $c; }
        }
    }
    jarvis_registrar('rotinas', 'Rodou a rotina "' . $nome . '".');
    $txt = (str_starts_with($nome, 'modo ') ? ucfirst($nome) . ' ativado' : 'Rotina ' . $nome . ' feita') . ", $t." . ($falas ? ' ' . implode(' ', array_map(fn($f) => preg_replace('/\s+/', ' ', strip_tags($f)), $falas)) : '');
    $r = ['texto' => $txt, 'cartoes' => array_slice($cartoes, 0, 4)];
    if ($pcs) $r['pcs'] = $pcs;
    if ($timer) $r['timer'] = $timer;
    if ($abrir) $r['abrir'] = $abrir;
    return $r;
}

// Quantos passos diferentes podem entrar numa rotina e quantas rotinas distintas dá para montar com eles
// (sequências de 1 a 8 passos). É uma conta de combinações, não de funções separadas.
function jrot_passos_distintos() { return jos_pc_distintos() + 16 + 3; } // + consultas de leitura + timers (s/min/h)
function jrot_combinacoes() { $n = jrot_passos_distintos(); $s = 0.0; for ($k = 1; $k <= JROT_MAX_PASSOS; $k++) $s += pow($n, $k); return $s; }
