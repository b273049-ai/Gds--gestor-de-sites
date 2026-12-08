<?php
// ============================================================
// JARVIS NO GDSOS — o que o dono pede por voz no notebook:
//   • AGENDA do dono: "marca reunião com o João amanhã às 15h", "o que eu tenho hoje", "desmarca a reunião".
//   • METAS DO ANO com progresso real: "crie a meta do ano: 100 clientes", "como está a meta".
//   • PAINÉIS montados por voz: "cria um painel com minha agenda e as metas" → tela jarvis_painel.php.
//   • HORÁRIO ao chamar: ao ouvir "Jarvis", ele diz a hora antes de responder (liga/desliga por voz).
//   • NOTEBOOK: comandos para a ponte GDSOS (gdsos-ponte, roda só no próprio notebook em 127.0.0.1):
//     abrir programas e pastas, volume, brilho, print, bloquear, Wi-Fi, modo noite, música, estado do aparelho,
//     desligar e reiniciar (com confirmação). O servidor só DESCREVE a ação; quem executa é a ponte local,
//     que aceita apenas uma lista fechada de ações (nada de comando livre).
// Tudo guardado em configuracoes (JSON), sem tabela nova. Só o dono (jp_pode_agir).
// ============================================================

// ---------- armazenamento ----------
function jos_ler($k) { return json_decode((string)get_config($k, '[]'), true) ?: []; }
function jos_gravar($k, $v) { set_config($k, json_encode(array_values($v), JSON_UNESCAPED_UNICODE)); }
function jos_novo_id($lista) { $m = 0; foreach ($lista as $x) $m = max($m, (int)($x['id'] ?? 0)); return $m + 1; }
function jos_hora($ts) { return date('G', $ts) . 'h' . (date('i', $ts) !== '00' ? date('i', $ts) : ''); }
function jos_dia_txt($ts) {
    $d = date('Y-m-d', $ts);
    if ($d === date('Y-m-d')) return 'hoje';
    if ($d === date('Y-m-d', strtotime('tomorrow'))) return 'amanhã';
    if ($d === date('Y-m-d', strtotime('yesterday'))) return 'ontem';
    $sem = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'][(int)date('w', $ts)];
    return $ts - time() < 7 * 86400 && $ts > time() ? $sem : $sem . ', ' . date('d/m', $ts);
}

// ---------- datas: o jp_quando + dias da semana, "de manhã/à tarde/à noite" ----------
// Devolve [timestamp, temHora] ou null
function jos_quando($n) {
    $dias = ['domingo' => 0, 'segunda' => 1, 'terca' => 2, 'quarta' => 3, 'quinta' => 4, 'sexta' => 5, 'sabado' => 6];
    $temHora = (bool)preg_match('/\bas\s+\d{1,2}(\s*(h|:)\s*\d{2})?|\b\d{1,2}\s*h(\d{2})?\b|\bem \d+ (minutos?|horas?)|\bdaqui a\b|\bmeio dia\b/u', $n);
    $h = null; $mi = 0;
    if (preg_match('/\b(?:as\s+)?(\d{1,2})\s*(?:h|:|horas?)\s*(\d{2})?\b/u', $n, $x) || preg_match('/\bas\s+(\d{1,2})\b()/u', $n, $x)) {
        $h = (int)$x[1]; $mi = isset($x[2]) && $x[2] !== '' ? (int)$x[2] : 0;
        if (preg_match('/\b(da tarde|a tarde|de tarde|da noite|a noite|de noite)\b/u', $n) && $h >= 1 && $h <= 11) $h += 12;
    } elseif (preg_match('/\bmeio dia\b/u', $n)) { $h = 12; }
    elseif (preg_match('/\b(de manha|pela manha)\b/u', $n)) { $h = 9; }
    elseif (preg_match('/\b(a tarde|de tarde|pela tarde)\b/u', $n)) { $h = 14; }
    elseif (preg_match('/\b(a noite|de noite)\b/u', $n)) { $h = 19; }
    if ($h !== null && ($h > 23 || $mi > 59)) return null;
    if (preg_match('/\b(?:em|daqui a|daqui)\s+(\d{1,3})\s*(minutos?|min|horas?|dias?)\b/u', $n, $x)) {
        $mult = str_starts_with($x[2], 'm') ? 60 : (str_starts_with($x[2], 'h') ? 3600 : 86400);
        return [time() + max(1, (int)$x[1]) * $mult, true];
    }
    $base = null;
    if (preg_match('/\bdepois de amanha\b/u', $n)) $base = strtotime('+2 days', strtotime('today'));
    elseif (preg_match('/\bamanha\b/u', $n)) $base = strtotime('tomorrow');
    elseif (preg_match('/\bhoje\b/u', $n)) $base = strtotime('today');
    elseif (preg_match('/\bdia (\d{1,2})(?:\/(\d{1,2}))?(?:\/(\d{2,4}))?\b/u', $n, $x)) {
        $mes = isset($x[2]) && $x[2] !== '' ? (int)$x[2] : (int)date('n'); $ano = isset($x[3]) && $x[3] !== '' ? (int)$x[3] : (int)date('Y');
        if ($ano < 100) $ano += 2000;
        if (!checkdate($mes, (int)$x[1], $ano)) return null;
        $base = mktime(0, 0, 0, $mes, (int)$x[1], $ano);
        if ($base < strtotime('today')) $base = isset($x[2]) && $x[2] !== '' ? mktime(0, 0, 0, $mes, (int)$x[1], $ano + 1) : strtotime('+1 month', $base);
    } elseif (preg_match('/\b(domingo|segunda|terca|quarta|quinta|sexta|sabado)(-feira| feira)?( que vem| da semana que vem)?\b/u', $n, $x)) {
        $alvo = $dias[$x[1]]; $hoje = (int)date('w');
        $dif = ($alvo - $hoje + 7) % 7;
        if ($dif === 0 || !empty($x[3])) $dif = $dif === 0 ? 7 : $dif + (!empty($x[3]) && $dif < 7 ? 0 : 0);
        $base = strtotime("+$dif days", strtotime('today'));
    } elseif (preg_match('/\bsemana que vem\b/u', $n)) $base = strtotime('next monday');
    if ($base === null && $h !== null) { $base = strtotime('today'); if ($base + $h * 3600 + $mi * 60 <= time()) $base = strtotime('tomorrow'); }
    if ($base === null) return null;
    return [$base + ($h ?? 0) * 3600 + $mi * 60, $h !== null];
}

// Tira do texto original o verbo e as expressões de data e hora: "marca reunião com o João amanhã às 15h" → "Reunião com o João"
function jos_titulo($orig) {
    $t = ' ' . trim((string)$orig) . ' ';
    $t = preg_replace('/^\s*(ei |ok )?(jarvis[,:]?\s+)?/iu', ' ', $t);
    $t = preg_replace('/^\s*(por favor\s+)?(me\s+)?(marc\w*|agend\w*|coloc\w*|anot\w*|bot\w*|p[õo]e|cri\w*|adicion\w*|registr\w*|inclu\w*)(\s+(um|uma|o|a|na minha agenda|na agenda|no meu calend[áa]rio|no calend[áa]rio))*\s*(compromisso|evento|na agenda)?\s*(:|de|que|para|pra)?\s+/iu', ' ', $t);
    $t = preg_replace('/^\s*(tenho|vou ter)\s+(um|uma)?\s*/iu', ' ', $t);
    $exprs = ['depois de amanh[ãa]', 'amanh[ãa]', 'hoje', '(na|no|nesta|neste|nessa|nesse|pr[óo]xima|pr[óo]ximo)?\s*(domingo|segunda|ter[çc]a|quarta|quinta|sexta|s[áa]bado)(-feira| feira)?( que vem| da semana que vem)?',
        'dia \d{1,2}(\/\d{1,2})?(\/\d{2,4})?', '[àa]s\s+\d{1,2}(\s*(h|:)\s*\d{2})?\s*(h|horas)?', '\d{1,2}\s*h(\d{2})?', '\d{1,2}:\d{2}', 'meio[- ]dia',
        '(de|pela|[àa]) (manh[ãa]|tarde|noite)', 'da (manh[ãa]|tarde|noite)', 'em \d+ (minutos?|horas?|dias?)', 'daqui a \d+ (minutos?|horas?|dias?)', 'semana que vem'];
    foreach ($exprs as $e) $t = preg_replace('/\s(' . $e . ')(?=[\s,.!?]|$)/iu', ' ', $t);
    $t = trim(preg_replace('/\s+/', ' ', $t), " ,.;:!?-");
    $t = preg_replace('/\s+(de|para|pra|com|no|na|em|as|às|à)$/iu', '', $t);
    return mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1, 119);
}

// ============================================================
// AGENDA DO DONO
// ============================================================
// Compromissos que se repetem (diário, semanal, mensal) viram ocorrências dos próximos 62 dias
function jos_agenda() {
    $out = []; $ini = strtotime('today') - 86400; $fim = strtotime('today') + 62 * 86400;
    foreach (jos_ler('jarvis_agenda') as $x) {
        $rep = $x['repete'] ?? '';
        if ($rep === '') { $out[] = $x; continue; }
        $hm = $x['hora'] ? (int)date('G', $x['quando']) * 3600 + (int)date('i', $x['quando']) * 60 : 0;
        for ($d = max($ini, strtotime(date('Y-m-d', $x['quando']))); $d < $fim; $d = strtotime('+1 day', $d)) {
            $ok = $rep === 'diario' || ($rep === 'semanal' && date('w', $d) === date('w', $x['quando'])) || ($rep === 'mensal' && date('j', $d) === date('j', $x['quando']))
                || ($rep === 'util' && (int)date('N', $d) <= 5);
            if ($ok) $out[] = ['quando' => $d + $hm, 'rec' => $rep] + $x;
        }
    }
    usort($out, fn($a, $b) => $a['quando'] <=> $b['quando']);
    return $out;
}
function jos_repete_txt($r) { return ['diario' => 'todo dia', 'semanal' => 'toda semana', 'mensal' => 'todo mês', 'util' => 'dias úteis'][$r] ?? ''; }
function jos_agenda_periodo($ini, $fim) { return array_values(array_filter(jos_agenda(), fn($x) => $x['quando'] >= $ini && $x['quando'] < $fim)); }
function jos_agenda_item_txt($x, $comDia = true) {
    return (!empty($x['rec']) ? '↻ ' : '') . ($comDia ? ucfirst(jos_dia_txt($x['quando'])) . ($x['hora'] ? ' às ' : '') : ($x['hora'] ? '' : 'O dia todo · ')) . ($x['hora'] ? jos_hora($x['quando']) : ($comDia ? ' (dia todo)' : '')) . ' — ' . $x['titulo'];
}
// Agenda vencida há mais de 30 dias sai sozinha
function jos_agenda_limpar(&$l) { $l = array_values(array_filter($l, fn($x) => !empty($x['repete']) || $x['quando'] > time() - 30 * 86400)); }

function jos_agenda_cmd($n, $orig) {
    $t = jp_t();
    // --- consultar ---
    if (preg_match('/^((qual|como) (e |esta )?(a )?)?(minha |a )?agenda( de| da| do| para| pra)?\s*(hoje|amanha|depois de amanha|semana|essa semana|esta semana|da semana|semana que vem|do mes|mes|domingo|segunda|terca|quarta|quinta|sexta|sabado)?$|^(o que|oque|que) (eu )?(tenho|tem)( (na|de) agenda)?( para| pra| de)?\s*(hoje|amanha|depois de amanha|essa semana|esta semana|na semana|semana que vem|domingo|segunda|terca|quarta|quinta|sexta|sabado)?( (de|na) agenda)?$|^(meus|quais (sao )?(os )?(meus )?|lista\w* (os )?(meus )?)compromissos$|^(qual (e )?)?(o )?(meu )?proximo compromisso$|^tenho (algum )?compromisso\s*(hoje|amanha)?$/u', $n)) {
        $agenda = jos_agenda();
        if (preg_match('/proximo compromisso/u', $n)) {
            $prox = array_values(array_filter($agenda, fn($x) => $x['quando'] >= ($x['hora'] ? time() : strtotime('today'))));
            if (!$prox) return ['texto' => "Nenhum compromisso pela frente, $t."];
            $x = $prox[0];
            $falta = $x['hora'] ? $x['quando'] - time() : null;
            return ['texto' => "Próximo compromisso: {$x['titulo']}, " . jos_dia_txt($x['quando']) . ($x['hora'] ? ' às ' . jos_hora($x['quando']) : '') . '.' . ($falta !== null && $falta < 6 * 3600 ? ' Faltam ' . ($falta >= 3600 ? intdiv($falta, 3600) . 'h' . str_pad((string)intdiv($falta % 3600, 60), 2, '0', STR_PAD_LEFT) : max(1, intdiv($falta, 60)) . ' minutos') . '.' : '')];
        }
        [$ini, $fim, $rot] = jos_periodo_agenda($n);
        $l = array_values(array_filter($agenda, fn($x) => $x['quando'] >= $ini && $x['quando'] < $fim));
        if (!$l) return ['texto' => "Agenda livre $rot, $t." . ($rot === 'hoje' ? ' Quer marcar alguma coisa?' : ''), 'cartoes' => [['titulo' => 'Agenda', 'itens' => [['texto' => 'Abrir o painel da agenda', 'link' => 'jarvis_painel.php']]]]];
        $um = count($l) === 1;
        $falar = ($um ? 'Um compromisso ' : count($l) . " compromissos ") . "$rot, $t: " . implode('; ', array_map(fn($x) => ($x['hora'] ? (str_contains($rot, 'semana') || str_contains($rot, 'mes') ? jos_dia_txt($x['quando']) . ' às ' : 'às ') . jos_hora($x['quando']) . ', ' : (str_contains($rot, 'semana') ? jos_dia_txt($x['quando']) . ', ' : '')) . $x['titulo'], array_slice($l, 0, 6))) . (count($l) > 6 ? ' e mais ' . (count($l) - 6) : '') . '.';
        return ['texto' => $falar, 'cartoes' => [['titulo' => 'Agenda ' . $rot, 'itens' => array_map(fn($x) => ['texto' => jos_agenda_item_txt($x, !in_array($rot, ['hoje', 'amanhã'], true)), 'link' => 'jarvis_painel.php'], array_slice($l, 0, 15))]]];
    }

    // --- marcar ---
    if (preg_match('/^(por favor )?(me )?(marc\w*|agend\w*|coloc\w* na (minha )?agenda|anot\w* na (minha )?agenda|bot\w* na (minha )?agenda|poe na (minha )?agenda|cri\w* (um |uma )?(compromisso|evento|reuniao)|adicion\w* (na agenda|um compromisso)|tenho (uma |um )?(reuniao|consulta|visita|compromisso|call|encontro|almoco|jantar|entrevista|aula|treino|dentista|medico)|(toda|todas as) (segunda|terca|quarta|quinta|sexta)s?|(todo|todos os) (sabado|domingo|dia|mes)s?|todos os dias|dias uteis|de segunda a sexta)\b/u', $n)
        && !preg_match('/\b(lead|cliente|empresa|vendedor)\b.*\bcomo\b/u', $n) && ($q = jos_quando($n))) {
        [$quando, $temHora] = $q;
        $repete = '';
        if (preg_match('/\b(todo dia|todos os dias|diariamente)\b/u', $n)) $repete = 'diario';
        elseif (preg_match('/\b(dias? uteis|de segunda a sexta)\b/u', $n)) $repete = 'util';
        elseif (preg_match('/\b(toda|todas as) (segunda|terca|quarta|quinta|sexta|sabado|domingo)s?|\b(todo|todos os) (sabado|domingo)s?|\btoda semana\b|\bsemanalmente\b/u', $n)) $repete = 'semanal';
        elseif (preg_match('/\b(todo mes|todos os meses|mensalmente)\b/u', $n)) $repete = 'mensal';
        if ($repete !== '') { // a série começa na primeira ocorrência que ainda não passou (hoje conta)
            $hm = $temHora ? $quando - strtotime(date('Y-m-d', $quando)) : 0;
            if ($repete === 'diario' || $repete === 'util') $quando = strtotime('today') + $hm;
            elseif ($repete === 'semanal' && $quando - 7 * 86400 >= strtotime('today')) $quando -= 7 * 86400;
        }
        $titulo = jos_titulo(preg_replace('/\b(todo dia|todos os dias|diariamente|dias [úu]teis|de segunda a sexta|toda semana|semanalmente|todo m[êe]s|todos os meses|mensalmente)\b/iu', '', preg_replace('/\b(toda|todas as)\s+(segunda|ter[çc]a|quarta|quinta|sexta)s?(-feiras?)?|\b(todo|todos os)\s+(s[áa]bado|domingo)s?/iu', '', $orig)));
        if (preg_match('/^tenho\b/iu', trim(preg_replace('/^(ei |ok )?jarvis[,:]?\s*/iu', '', $orig)))) $titulo = jos_titulo(preg_replace('/^(\s*(ei |ok )?jarvis[,:]?\s*)?tenho\s+/iu', 'marca ', $orig));
        if ($titulo === '' || mb_strlen($titulo) < 2) return ['texto' => "Marcar o quê, $t? Diga, por exemplo: \"marca reunião com o João amanhã às 15h\"."];
        if (!$temHora) $quando = strtotime(date('Y-m-d', $quando));
        if ($quando > time() + 2 * 366 * 86400) return ['texto' => "Essa data está longe demais, $t. Até dois anos."];
        $l = jos_ler('jarvis_agenda'); jos_agenda_limpar($l);
        if (count($l) >= 400) return ['texto' => "A agenda está cheia (400 compromissos), $t. Apague alguns antigos."];
        // conflito no mesmo horário
        $choque = $temHora ? array_values(array_filter($l, fn($x) => $x['hora'] && abs($x['quando'] - $quando) < 3600)) : [];
        $id = jos_novo_id($l);
        $l[] = ['id' => $id, 'quando' => $quando, 'hora' => $temHora, 'titulo' => $titulo, 'criado' => time()] + ($repete !== '' ? ['repete' => $repete] : []);
        jos_gravar('jarvis_agenda', $l);
        // aviso 30 min antes no WhatsApp de alertas (mesma rotina dos lembretes)
        $aviso = '';
        if ($repete === '' && $temHora && $quando - 1800 > time() + 60) {
            $lem = jp_lembretes();
            if (count($lem) < 50) { $lem[] = ['quando' => $quando - 1800, 'texto' => 'Daqui a 30 minutos: ' . $titulo, 'em' => time(), 'agenda' => $id]; set_config('jarvis_lembretes', json_encode($lem, JSON_UNESCAPED_UNICODE)); $aviso = ' Aviso 30 minutos antes.'; }
        }
        jarvis_registrar('agenda', 'Marcou: ' . $titulo . ' (' . date('d/m H:i', $quando) . ')');
        return ['texto' => "Marcado, $t: $titulo, " . ($repete !== '' ? jos_repete_txt($repete) . ($repete === 'semanal' ? ' (' . ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'][(int)date('w', $quando)] . ')' : '') . ', a partir de ' . jos_dia_txt($quando) : jos_dia_txt($quando)) . ($temHora ? ' às ' . jos_hora($quando) : ' (dia todo)') . ".$aviso"
            . ($choque ? ' Atenção: no mesmo horário já tem "' . $choque[0]['titulo'] . '".' : ''),
            'cartoes' => [['titulo' => 'Agenda', 'itens' => [['texto' => jos_agenda_item_txt(end($l)), 'link' => 'jarvis_painel.php']]]],
            'timer' => $temHora && $quando - time() <= 3 * 3600 && $quando - 1800 > time() ? ['segundos' => $quando - 1800 - time(), 'texto' => 'Daqui a 30 minutos: ' . $titulo] : null];
    }

    // --- desmarcar ---
    if (preg_match('/^(desmarc\w*|cancel\w*|apag\w*|tir\w*|remov\w*|exclu\w*)( (o|a|meu|minha))? (compromisso|reuniao|evento|consulta|visita|call|encontro|almoco|jantar|entrevista|aula|treino|dentista|medico)\b\s*(.*)$/u', $n, $x)) {
        $resto = trim($x[5]); $agenda = jos_agenda();
        $q = jos_quando($resto);
        $cand = array_values(array_filter($agenda, function ($c) use ($resto, $q, $x) {
            if ($q) return $c['hora'] && $q[1] ? abs($c['quando'] - $q[0]) < 60 : date('Y-m-d', $c['quando']) === date('Y-m-d', $q[0]);
            $alvo = trim(preg_replace('/^(com|de|da|do|que|sobre)\s+/u', '', $resto));
            $tit = jarvis_normalizar($c['titulo']);
            return ($alvo !== '' && str_contains($tit, $alvo)) || ($alvo === '' && str_contains($tit, $x[4]));
        }));
        $cand = array_values(array_filter($cand, fn($c) => $c['quando'] >= strtotime('today')));
        $cand = array_values(array_reduce($cand, function ($acc, $c) { $acc[(int)$c['id']] = $acc[(int)$c['id']] ?? $c; return $acc; }, []));
        if (!$cand) return ['texto' => "Não achei esse compromisso na agenda, $t. Diga \"minha agenda\" para ver o que tem."];
        if (count($cand) > 1) return ['texto' => 'Achei ' . count($cand) . " compromissos parecidos, $t. Diga também o dia ou a hora.", 'cartoes' => [['titulo' => 'Qual deles?', 'itens' => array_map(fn($c) => ['texto' => jos_agenda_item_txt($c), 'link' => ''], array_slice($cand, 0, 8))]]];
        if (!empty($cand[0]['repete'])) return jp_confirmar('"' . $cand[0]['titulo'] . '" se repete (' . jos_repete_txt($cand[0]['repete']) . '). Confirma desmarcar a série toda?', ['tipo' => 'os', 'op' => 'agenda_apagar', 'id' => (int)$cand[0]['id']]);
        return jp_confirmar('Confirma desmarcar "' . $cand[0]['titulo'] . '" de ' . jos_dia_txt($cand[0]['quando']) . ($cand[0]['hora'] ? ' às ' . jos_hora($cand[0]['quando']) : '') . '?', ['tipo' => 'os', 'op' => 'agenda_apagar', 'id' => (int)$cand[0]['id']]);
    }
    // --- remarcar ---
    if (preg_match('/^(remarc\w*|mud\w*|pass\w*|transfer\w*|adi\w*)( (o|a|meu|minha))? (compromisso|reuniao|evento|consulta|visita|call|encontro|almoco|jantar|entrevista|aula|treino|dentista|medico)\b\s*(.*?)\s+(para|pra)\s+(.+)$/u', $n, $x) && ($q = jos_quando($x[7]))) {
        $alvo = trim(preg_replace('/^(com|de|da|do|que|sobre)\s+/u', '', trim($x[5])));
        $cand = array_values(array_filter(jos_agenda(), fn($c) => $c['quando'] >= strtotime('today') && ($alvo === '' ? str_contains(jarvis_normalizar($c['titulo']), $x[4]) : str_contains(jarvis_normalizar($c['titulo']), $alvo))));
        $cand = array_values(array_reduce($cand, function ($acc, $c) { $acc[(int)$c['id']] = $acc[(int)$c['id']] ?? $c; return $acc; }, []));
        if (count($cand) !== 1) return ['texto' => $cand ? "Achei mais de um compromisso assim, $t. Diga o nome completo." : "Não achei esse compromisso, $t."];
        $novo = $q[1] ? $q[0] : strtotime(date('Y-m-d', $q[0])) + ($cand[0]['hora'] ? (int)date('G', $cand[0]['quando']) * 3600 + (int)date('i', $cand[0]['quando']) * 60 : 0);
        return jp_confirmar('Confirma passar "' . $cand[0]['titulo'] . '" para ' . jos_dia_txt($novo) . ($cand[0]['hora'] || $q[1] ? ' às ' . jos_hora($novo) : '') . '?', ['tipo' => 'os', 'op' => 'agenda_mover', 'id' => (int)$cand[0]['id'], 'quando' => $novo, 'hora' => $cand[0]['hora'] || $q[1]]);
    }
    if (preg_match('/^(limp\w*|apag\w*|zer\w*) (toda )?(a )?(minha )?agenda$/u', $n)) return jp_confirmar('Confirma apagar TODOS os compromissos da agenda?', ['tipo' => 'os', 'op' => 'agenda_limpar']);
    return null;
}

function jos_periodo_agenda($n) {
    $hoje = strtotime('today');
    if (preg_match('/depois de amanha/u', $n)) return [$hoje + 2 * 86400, $hoje + 3 * 86400, 'depois de amanhã'];
    if (preg_match('/amanha/u', $n)) return [$hoje + 86400, $hoje + 2 * 86400, 'amanhã'];
    if (preg_match('/semana que vem/u', $n)) { $i = strtotime('next monday'); return [$i, $i + 7 * 86400, 'na semana que vem']; }
    if (preg_match('/semana/u', $n)) return [$hoje, strtotime('next monday'), 'nesta semana'];
    if (preg_match('/\bmes\b/u', $n)) return [$hoje, strtotime('first day of next month', $hoje), 'neste mês'];
    if (preg_match('/\b(domingo|segunda|terca|quarta|quinta|sexta|sabado)\b/u', $n, $x) && ($q = jos_quando($x[1]))) { $d = strtotime(date('Y-m-d', $q[0])); return [$d, $d + 86400, jos_dia_txt($d)]; }
    if (preg_match('/hoje/u', $n) || preg_match('/^(qual |como )?(e |esta )?(a )?(minha |a )?agenda$/u', $n) === 0) return [$hoje, $hoje + 86400, 'hoje'];
    return [$hoje, $hoje + 7 * 86400, 'nos próximos 7 dias'];
}

// ============================================================
// METAS DO ANO (com progresso real da plataforma quando a meta é um número dela)
// ============================================================
function jos_tipos_meta() {
    // chave => [rótulo, métrica do motor (jarvis_motor) ou null = manual, formato, regex]
    return [
        'receita'   => ['faturamento', 'receita', 'dinheiro', '/\b(reais|r\$|fatur\w*|receita|vender r|ganhar|entrar|recebid\w*|mil reais|em mensalidades?)\b/u'],
        'mrr'       => ['recorrente mensal', 'mrr', 'dinheiro', '/\b(mrr|recorrente|por mes de mensalidade|mensalidade somada)\b/u'],
        'clientes'  => ['clientes novos', 'clientes_novos', 'qtd', '/\b(clientes?|empresas?|assinantes?)\b/u'],
        'vendas'    => ['vendas fechadas', 'leads_fechados', 'qtd', '/\b(vendas?|vender \d+ sites?|sites? vendidos?|fechar \d+|fechamentos?)\b/u'],
        'contatos'  => ['leads contatados', 'leads_contatados', 'qtd', '/\b(leads? contatad\w*|contatos?|prospec\w*|abordag\w*)\b/u'],
        'propostas' => ['propostas aceitas', 'propostas_aceitas', 'qtd', '/\bpropostas?\b/u'],
        'ligacoes'  => ['ligações', 'ligacoes', 'qtd', '/\b(ligac(ao|oes)|telefonemas?)\b/u'],
    ];
}
// "200 mil" → 200000, "1,5 milhão" → 1500000, "R$ 80.000" → 80000, "cem" → 100
function jos_numero($s) {
    $s = jarvis_normalizar($s);
    $pal = ['cem' => 100, 'cento' => 100, 'duzentos' => 200, 'trezentos' => 300, 'quatrocentos' => 400, 'quinhentos' => 500, 'mil' => 1000, 'dez' => 10, 'vinte' => 20, 'trinta' => 30, 'quarenta' => 40, 'cinquenta' => 50, 'sessenta' => 60, 'setenta' => 70, 'oitenta' => 80, 'noventa' => 90, 'doze' => 12, 'quinze' => 15];
    if (preg_match('/(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?\s*(mil|milhao|milhoes|mi|k)?\b/u', $s, $x)) {
        $v = (float)(str_replace('.', '', $x[1]) . (isset($x[2]) && $x[2] !== '' ? '.' . $x[2] : ''));
        $suf = $x[3] ?? '';
        if ($suf === 'mil' || $suf === 'k') $v *= 1000; elseif ($suf !== '') $v *= 1000000;
        return $v;
    }
    foreach ($pal as $p => $v) if (preg_match('/\b' . $p . '\b( mil)?/u', $s, $x)) return $v * (!empty($x[1]) ? 1000 : 1);
    return null;
}
function jos_metas($ano = null) { $l = jos_ler('jarvis_metas'); return $ano ? array_values(array_filter($l, fn($m) => (int)$m['ano'] === (int)$ano)) : $l; }
function jos_ano_padrao() { return (int)date('n') === 12 && (int)date('j') >= 1 ? (int)date('Y') + 1 : (int)date('Y'); }

// Progresso: [atual, %, esperado %, projeção]
function jos_meta_progresso($m) {
    $atual = (float)($m['atual'] ?? 0);
    $ano = (int)$m['ano'];
    if (!empty($m['metrica'])) {
        require_once __DIR__ . '/jarvis_motor.php';
        $def = jm_metricas()[$m['metrica']] ?? null;
        if ($def) {
            [, , $orig, $col, $agg, $filtro] = $def;
            $where = $filtro !== '' ? [$filtro] : []; $params = [];
            if ($col !== null) { $where[] = "$col >= ? AND $col < ?"; $params = ["$ano-01-01", ($ano + 1) . '-01-01']; }
            try { $atual = (float)(jm_consultar('SELECT ' . $agg . ' AS v FROM ' . jm_origens()[$orig] . ($where ? ' WHERE ' . implode(' AND ', $where) : ''), $params)[0]['v'] ?? 0); }
            catch (PDOException $e) { error_log('GDS jarvis meta: ' . $m['metrica'] . ' ' . $e->getMessage()); }
        }
    }
    $alvo = max(0.01, (float)$m['alvo']);
    $pct = min(999, $atual / $alvo * 100);
    $iniAno = mktime(0, 0, 0, 1, 1, $ano); $fimAno = mktime(0, 0, 0, 1, 1, $ano + 1);
    $passou = max(0, min(1, (time() - $iniAno) / ($fimAno - $iniAno)));
    $snapshot = ($m['metrica'] ?? '') === 'mrr';
    $proj = $snapshot || $passou < 0.02 ? null : $atual / $passou;
    return ['atual' => $atual, 'pct' => $pct, 'esperado' => $snapshot ? null : $passou * 100, 'proj' => $proj, 'comecou' => time() >= $iniAno];
}
function jos_fmt($v, $f) { return $f === 'dinheiro' ? jarvis_dinheiro($v) : number_format((float)$v, $v == floor($v) ? 0 : 1, ',', '.'); }
function jos_meta_linha($m) {
    $p = jos_meta_progresso($m);
    $s = ucfirst($m['nome']) . ': ' . jos_fmt($p['atual'], $m['formato']) . ' de ' . jos_fmt($m['alvo'], $m['formato']) . ' (' . number_format($p['pct'], 0, ',', '.') . '%)';
    if (!$p['comecou']) $s .= ' · começa em 01/01';
    elseif ($p['esperado'] !== null) $s .= $p['pct'] + 0.5 >= $p['esperado'] ? ' · no ritmo' : ' · abaixo do ritmo (' . number_format($p['esperado'], 0) . '% esperado)';
    return $s;
}

function jos_metas_cmd($n, $orig) {
    $t = jp_t();
    $espera = jarvis_estado_ler('jos_espera');
    // resposta à pergunta "qual é a meta?"
    if ($espera !== '' && ($e = json_decode($espera, true)) && time() - (int)$e['em'] < 300 && ($e['o'] ?? '') === 'meta' && jos_numero($n) !== null && !preg_match('/^(cancel|esquece|deixa)/u', $n)) {
        jarvis_estado_gravar('jos_espera', '');
        return jos_meta_criar($n, $orig, (int)$e['ano']);
    }
    $temMeta = preg_match('/\bmetas?\b/u', $n);
    if (!$temMeta) return null;
    // criar
    if (preg_match('/^(cri\w*|defin\w*|coloc\w*|bot\w*|cadastr\w*|registr\w*|estabelec\w*|faz\w*|mont\w*|adicion\w*|nova|minha) (a |uma |minha |nova |a nova )?(nova )?meta (do|deste|desse|para o|pra o|pro|para|de)\s*(ano|\d{4})|^meta (do ano|de \d{4}|anual)|^(minha |a )?meta (do ano|de \d{4}|anual) (e|vai ser|sera)\b/u', $n)) {
        $ano = preg_match('/\b(20\d{2})\b/u', $n, $y) ? (int)$y[1] : jos_ano_padrao();
        if ($ano < (int)date('Y') || $ano > (int)date('Y') + 2) return ['texto' => "Crio metas para este ano e os dois próximos, $t."];
        $resto = preg_replace('/^.*?\bmeta (do|deste|desse|para o|pra o|pro|para|de)?\s*(ano|anual|\d{4})( de \d{4})?\s*(e|vai ser|sera|:)?\s*(de\s+)?/u', '', $n);
        if (jos_numero($resto) === null) {
            jarvis_estado_gravar('jos_espera', json_encode(['o' => 'meta', 'ano' => $ano, 'em' => time()]));
            $aviso = $ano > (int)date('Y') && (int)date('n') === 12 ? " Como estamos em dezembro, vou criar para $ano." : '';
            return ['texto' => "Qual é a meta de $ano, $t?$aviso Por exemplo: \"100 clientes novos\", \"200 mil de faturamento\" ou \"ler 12 livros\"."];
        }
        return jos_meta_criar($resto, $orig, $ano);
    }
    // ver
    if (preg_match('/^(minhas|as|quais (sao )?(as )?(minhas )?|ver|mostr\w*|como (esta|estao|anda|andam|vai|vao)( a| as| minha| minhas)?|qual (e )?(a )?(minha )?)\s*metas?( do ano| de \d{4}| anuais| anual)?$|^(progresso|andamento) da(s)? metas?( do ano)?$|^como (esta|estou|estamos) (na|nas|com a|com as) metas?( do ano)?$/u', $n)) {
        $ano = preg_match('/\b(20\d{2})\b/u', $n, $y) ? (int)$y[1] : null;
        $l = $ano ? jos_metas($ano) : jos_metas();
        if (!$l) return ['texto' => "Ainda não tem meta, $t. Diga \"crie a meta do ano\" que eu monto agora."];
        $linhas = array_map('jos_meta_linha', $l);
        $p0 = jos_meta_progresso($l[0]);
        $falar = count($l) === 1 ? $linhas[0] . '.' : count($l) . " metas, $t. " . implode('. ', array_slice($linhas, 0, 3)) . '.';
        if (count($l) === 1 && $p0['proj'] !== null && $p0['comecou']) $falar .= ' No ritmo atual, fecha o ano com ' . jos_fmt($p0['proj'], $l[0]['formato']) . '.';
        return ['texto' => $falar, 'cartoes' => [['titulo' => 'Metas', 'itens' => array_map(fn($x) => ['texto' => $x, 'link' => 'jarvis_painel.php'], $linhas)]]];
    }
    // avançar manual: "soma 2 na meta livros", "avança a meta de livros em 1"
    if (preg_match('/^(soma\w*|som\w*|avanc\w*|registr\w*|adicion\w*|marc\w*|conta\w*|lanc\w*)\s+(.*?)\bmeta( de| do| da)?\s+(.+)$/u', $n, $x)) {
        $v = jos_numero($x[2]) ?? jos_numero(preg_replace('/^.*\b(em|mais)\s+/u', '', $x[4])) ?? 1;
        $nome = trim(preg_replace('/\s+(em|mais) \d.*$/u', '', $x[4]));
        $l = jos_ler('jarvis_metas');
        foreach ($l as &$m) if (empty($m['metrica']) && str_contains(jarvis_normalizar($m['nome']), $nome)) {
            $m['atual'] = (float)($m['atual'] ?? 0) + $v; jos_gravar('jarvis_metas', $l);
            return ['texto' => "Anotado, $t. " . jos_meta_linha($m) . '.'];
        }
        unset($m);
        return ['texto' => "Não achei uma meta manual chamada \"$nome\", $t. As metas de clientes, faturamento e vendas eu calculo sozinho."];
    }
    // apagar
    if (preg_match('/^(apag\w*|remov\w*|exclu\w*|cancel\w*|tir\w*)( a| as| minha| minhas)? metas?( do ano| de \d{4})?\s*(de |do |da )?(.*)$/u', $n, $x)) {
        $alvo = trim($x[5]); $l = jos_metas();
        $c = array_values(array_filter($l, fn($m) => $alvo === '' || str_contains(jarvis_normalizar($m['nome']), $alvo)));
        if (!$c) return ['texto' => "Não achei essa meta, $t."];
        if (count($c) > 1 && $alvo !== '') return ['texto' => "Achei " . count($c) . " metas parecidas, $t. Diga o nome completo."];
        if (count($c) > 1) return jp_confirmar('Confirma apagar as ' . count($c) . ' metas?', ['tipo' => 'os', 'op' => 'meta_apagar', 'ids' => array_map(fn($m) => (int)$m['id'], $c)]);
        return jp_confirmar('Confirma apagar a meta "' . $c[0]['nome'] . '"?', ['tipo' => 'os', 'op' => 'meta_apagar', 'ids' => [(int)$c[0]['id']]]);
    }
    return null;
}

function jos_meta_criar($texto, $orig, $ano) {
    $t = jp_t();
    $v = jos_numero($texto);
    if ($v === null || $v <= 0) return ['texto' => "Não entendi o número da meta, $t. Diga, por exemplo: \"100 clientes novos\"."];
    $tipo = null;
    foreach (jos_tipos_meta() as $k => $d) if (preg_match($d[3], $texto)) { $tipo = $k; break; }
    if ($tipo === 'clientes' && preg_match('/\b(reais|r\$|fatur)/u', $texto)) $tipo = 'receita';
    if (!$tipo && $v >= 1000 && preg_match('/\b(mil|milhao|milhoes)\b/u', $texto)) $tipo = 'receita';
    if ($tipo) { [$nome, $metrica, $formato] = jos_tipos_meta()[$tipo]; }
    else {
        $metrica = null; $formato = 'qtd';
        $nome = trim(preg_replace('/^(de |ter |fazer |ler |chegar a |chegar em |bater |atingir )?/u', '', preg_replace('/(\d{1,3}(?:\.\d{3})+|\d+)(,\d+)?\s*(mil|milhao|milhoes|k)?/u', '', $texto)));
        $nome = trim(preg_replace('/\s+/', ' ', $nome), ' .,:');
        if (preg_match('/^(ler|treinar|correr|viajar|estudar|publicar|postar|gravar)\b/u', jarvis_normalizar($texto), $vb)) $nome = $vb[1] . ' ' . $nome;
        $nome = $nome !== '' ? mb_substr($nome, 0, 60) : 'meta pessoal';
    }
    $l = jos_ler('jarvis_metas');
    if (count($l) >= 30) return ['texto' => "Já tenho 30 metas guardadas, $t. Apague algumas antes."];
    // mesma meta no mesmo ano → atualiza o alvo
    foreach ($l as &$m) if ((int)$m['ano'] === $ano && $m['nome'] === $nome) {
        $m['alvo'] = $v; jos_gravar('jarvis_metas', $l);
        return ['texto' => "Atualizei a meta de $ano, $t: $nome, " . jos_fmt($v, $formato) . '. ' . jos_meta_linha($m) . '.'];
    }
    unset($m);
    $meta = ['id' => jos_novo_id($l), 'ano' => $ano, 'nome' => $nome, 'alvo' => $v, 'metrica' => $metrica, 'formato' => $formato, 'atual' => 0, 'criado' => time()];
    $l[] = $meta; jos_gravar('jarvis_metas', $l);
    jarvis_registrar('metas', "Criou a meta de $ano: $nome (" . jos_fmt($v, $formato) . ')');
    $p = jos_meta_progresso($meta);
    $porMes = $v / 12;
    return ['texto' => "Meta de $ano criada, $t: $nome, " . jos_fmt($v, $formato) . ". Isso dá cerca de " . jos_fmt($formato === 'dinheiro' ? round($porMes, 2) : ceil($porMes), $formato) . ' por mês.'
        . ($metrica ? ($p['comecou'] ? ' Já conto ' . jos_fmt($p['atual'], $formato) . ' este ano, direto da plataforma.' : ' Eu acompanho sozinho pela plataforma a partir de 1º de janeiro.') : ' Para avançar, diga "soma 1 na meta ' . $nome . '".'),
        'cartoes' => [['titulo' => "Meta $ano", 'itens' => [['texto' => jos_meta_linha($meta), 'link' => 'jarvis_painel.php']]]]];
}

// ============================================================
// PAINÉIS MONTADOS POR VOZ
// ============================================================
function jos_widgets() {
    // chave => [título, regex]
    return [
        'relogio'   => ['Relógio', '/\b(relogio|hora|horario|data)\b/u'],
        'agenda'    => ['Agenda', '/\b(agenda|compromissos?|reunioes|calendario)\b/u'],
        'metas'     => ['Metas do ano', '/\bmetas?\b/u'],
        'lembretes' => ['Lembretes', '/\blembretes?\b/u'],
        'caixa'     => ['Caixa', '/\b(caixa|dinheiro|financeiro|faturamento|receita|mrr|recorrente|financas)\b/u'],
        'cobrancas' => ['Cobranças', '/\b(cobrancas?|atrasad\w*|inadimpl\w*|a receber)\b/u'],
        'leads'     => ['Leads quentes', '/\b(leads?|prospec\w*|quem chamar)\b/u'],
        'clientes'  => ['Clientes', '/\b(clientes?|empresas?|risco)\b/u'],
        'vendas'    => ['Vendas', '/\b(vendas?|funil|propostas?)\b/u'],
        'notas'     => ['Anotações', '/\b(notas?|anotac\w*|recados?)\b/u'],
        'notebook'  => ['Notebook', '/\b(notebook|computador|pc|bateria|memoria|sistema|maquina)\b/u'],
    ];
}
function jos_paineis() { return jos_ler('jarvis_paineis'); }
function jos_painel_achar($nome) {
    $nome = trim(preg_replace('/^(o |do |da |de )?(painel |dashboard |quadro )?/u', '', $nome));
    $l = jos_paineis();
    foreach ($l as $p) if (jarvis_normalizar($p['nome']) === $nome) return $p;
    foreach ($l as $p) if ($nome !== '' && str_contains(jarvis_normalizar($p['nome']), $nome)) return $p;
    return null;
}
function jos_widgets_do_texto($s) {
    $w = [];
    foreach (jos_widgets() as $k => [, $re]) if (preg_match($re, $s)) $w[] = $k;
    if (preg_match('/\b(tudo|completo|geral|todos? os (dados|numeros))\b/u', $s)) $w = array_values(array_unique(array_merge(['relogio', 'agenda', 'metas', 'caixa', 'cobrancas', 'leads', 'clientes', 'vendas', 'lembretes'], $w)));
    return $w;
}

function jos_paineis_cmd($n, $orig) {
    $t = jp_t();
    $P = '(painel|dashboard|quadro|tela de (controle|comando))';
    // criar
    if (preg_match('/^(cri\w*|mont\w*|faz\w*|faca|ger\w*|desenh\w*|abr\w* um novo|quero um|me (da|de|faz|monta) um) (um |uma |o |novo |um novo )*' . $P . '( novo)?\b\s*(.*)$/u', $n, $x)) {
        $resto = trim(end($x));
        $nome = '';
        if (preg_match('/\b(chamado|com o nome( de)?|nome|com nome)\s+(.{2,40})$/u', $resto, $y)) {
            $resto = trim(str_replace($y[0], '', $resto));
            $nome = preg_match('/\b(chamado|com o nome( de)?|nome|com nome)\s+(.{2,40})$/iu', trim((string)$orig, " .!?"), $yo) ? trim($yo[3], " \"'.") : trim($y[3], " \"'.");
        }
        $ws = jos_widgets_do_texto($resto);
        if (!$ws) $ws = ['agenda', 'metas', 'lembretes'];
        if (!in_array('relogio', $ws, true)) array_unshift($ws, 'relogio');
        $ws = array_values(array_unique($ws));
        if ($nome === '') {
            $nomes = array_map(fn($k) => mb_strtolower(jos_widgets()[$k][0]), array_values(array_diff($ws, ['relogio'])));
            $nome = count($nomes) === 1 ? ucfirst($nomes[0]) : (count($nomes) === 2 ? ucfirst($nomes[0]) . ' e ' . $nomes[1] : 'Painel ' . (count(jos_paineis()) + 1));
        }
        $nome = mb_substr(mb_strtoupper(mb_substr($nome, 0, 1)) . mb_substr($nome, 1), 0, 40);
        $l = jos_paineis();
        if (count($l) >= 30) return ['texto' => "Já existem 30 painéis, $t. Apague algum antes."];
        $id = jos_novo_id($l);
        $l[] = ['id' => $id, 'nome' => $nome, 'widgets' => $ws, 'criado' => time()];
        jos_gravar('jarvis_paineis', $l);
        jarvis_registrar('paineis', 'Criou o painel "' . $nome . '".');
        $rot = array_map(fn($k) => mb_strtolower(jos_widgets()[$k][0]), $ws);
        return ['texto' => "Painel \"$nome\" criado do zero, $t, com " . implode(', ', array_slice($rot, 0, -1)) . (count($rot) > 1 ? ' e ' : '') . end($rot) . '. Abrindo agora.', 'abrir' => 'jarvis_painel.php?id=' . $id];
    }
    // listar
    if (preg_match('/^(meus |quais (sao )?(os )?(meus )?|lista\w* (os )?(meus )?|mostr\w* (os )?(meus )?)(paineis|dashboards|quadros)$/u', $n)) {
        $l = jos_paineis();
        if (!$l) return ['texto' => "Nenhum painel ainda, $t. Diga \"cria um painel com a minha agenda\"."];
        return ['texto' => count($l) . " painel(is), $t: " . implode(', ', array_map(fn($p) => $p['nome'], $l)) . '.', 'cartoes' => [['titulo' => 'Painéis', 'itens' => array_map(fn($p) => ['texto' => $p['nome'] . ' — ' . count($p['widgets']) . ' quadro(s)', 'link' => 'jarvis_painel.php?id=' . (int)$p['id']], $l)]]];
    }
    // abrir
    if (preg_match('/^(abr\w*|mostr\w*|exib\w*|ver|vai (para|pro)|ir (para|pro)|entr\w* (no|em)) (o )?' . $P . '\s*(.*)$/u', $n, $x)) {
        $nome = trim(end($x));
        if ($nome === '') return ['texto' => "Abrindo os painéis, $t.", 'abrir' => 'jarvis_painel.php'];
        $p = jos_painel_achar($nome);
        if (!$p) return ['texto' => "Não achei o painel \"$nome\", $t. Diga \"meus painéis\" para ver a lista."];
        return ['texto' => 'Abrindo o painel ' . $p['nome'] . ", $t.", 'abrir' => 'jarvis_painel.php?id=' . (int)$p['id']];
    }
    // adicionar / tirar quadro: "coloca as metas no painel manhã", "tira os leads do painel X"
    if (preg_match('/^(coloc\w*|adicion\w*|bot\w*|poe|inclu\w*|acrescent\w*|tir\w*|remov\w*|exclu\w*) (.+?) (no|do|ao|em|para o|pro) ' . $P . '\s*(.*)$/u', $n, $x)) {
        $tirar = (bool)preg_match('/^(tir|remov|exclu)/u', $x[1]);
        $ws = jos_widgets_do_texto($x[2]);
        if (!$ws) return ['texto' => "Não conheço esse quadro, $t. Posso pôr: " . implode(', ', array_map(fn($w) => mb_strtolower($w[0]), jos_widgets())) . '.'];
        $nome = trim(end($x)); $l = jos_paineis();
        $p = $nome !== '' ? jos_painel_achar($nome) : (count($l) === 1 ? $l[0] : null);
        if (!$p) return ['texto' => $nome === '' ? "Em qual painel, $t?" : "Não achei o painel \"$nome\", $t."];
        foreach ($l as &$pp) if ((int)$pp['id'] === (int)$p['id']) {
            $pp['widgets'] = $tirar ? array_values(array_diff($pp['widgets'], $ws)) : array_values(array_unique(array_merge($pp['widgets'], $ws)));
            if (!$pp['widgets']) $pp['widgets'] = ['relogio'];
        }
        unset($pp);
        jos_gravar('jarvis_paineis', $l);
        return ['texto' => ($tirar ? 'Tirei' : 'Coloquei') . ' ' . implode(', ', array_map(fn($k) => mb_strtolower(jos_widgets()[$k][0]), $ws)) . ($tirar ? ' do' : ' no') . ' painel ' . $p['nome'] . ", $t.", 'abrir' => 'jarvis_painel.php?id=' . (int)$p['id']];
    }
    // apagar
    if (preg_match('/^(apag\w*|remov\w*|exclu\w*|delet\w*) (o )?' . $P . '\s*(.+)$/u', $n, $x)) {
        $p = jos_painel_achar(trim(end($x)));
        if (!$p) return ['texto' => "Não achei esse painel, $t."];
        return jp_confirmar('Confirma apagar o painel "' . $p['nome'] . '"?', ['tipo' => 'os', 'op' => 'painel_apagar', 'id' => (int)$p['id']]);
    }
    // anotações (quadro "notas")
    if (preg_match('/^(anot\w*|anote|anota ai|guarda (essa )?nota|nota)[:,]?\s+(.{2,300})$/u', $n) && !preg_match('/\bna (minha )?agenda\b/u', $n)) {
        $txt = trim(preg_replace('/^\s*((ei |ok )?jarvis[,:]?\s*)?(anot\w*|anote|anota a[ií]|guarda (essa )?nota|nota)[:,]?\s+/iu', '', $orig), ' "');
        $l = jos_ler('jarvis_notas'); if (count($l) >= 100) array_shift($l);
        $l[] = ['id' => jos_novo_id($l), 'texto' => mb_substr($txt, 0, 300), 'em' => time()];
        jos_gravar('jarvis_notas', $l);
        return ['texto' => "Anotado, $t: \"" . mb_strimwidth($txt, 0, 120, '…') . '".'];
    }
    if (preg_match('/^(minhas |quais (sao )?(as )?(minhas )?|ler (as )?(minhas )?|le (as )?(minhas )?)(notas|anotacoes)$/u', $n)) {
        $l = array_reverse(jos_ler('jarvis_notas'));
        if (!$l) return ['texto' => "Nenhuma anotação, $t. Diga \"anota\" e o que quer guardar."];
        return ['texto' => count($l) . " anotação(ões), $t. A última: " . $l[0]['texto'] . '.', 'cartoes' => [['titulo' => 'Anotações', 'itens' => array_map(fn($x) => ['texto' => date('d/m', $x['em']) . ' — ' . $x['texto'], 'link' => ''], array_slice($l, 0, 15))]]];
    }
    if (preg_match('/^(apag\w*|limp\w*) (as |todas as )?(minhas )?(notas|anotacoes)$/u', $n)) return jp_confirmar('Confirma apagar todas as anotações?', ['tipo' => 'os', 'op' => 'notas_limpar']);
    return null;
}

// Dados de cada quadro (servidor). Devolve ['titulo', 'itens' => [['texto', 'sub', 'link']], 'grande' => texto em destaque]
function jos_widget_dados($w) {
    $tit = jos_widgets()[$w][0] ?? $w;
    try {
        switch ($w) {
            case 'relogio': return ['titulo' => $tit, 'relogio' => true, 'itens' => []];
            case 'agenda':
                $l = array_values(array_filter(jos_agenda(), fn($x) => $x['quando'] >= ($x['hora'] ? time() - 3600 : strtotime('today'))));
                return ['titulo' => $tit, 'grande' => ($nh = count(jos_agenda_periodo(strtotime('today'), strtotime('tomorrow')))) ? $nh . ' hoje' : 'Livre hoje', 'vazio' => 'Agenda livre. Diga "marca reunião amanhã às 10".',
                    'itens' => array_map(fn($x) => ['texto' => $x['titulo'], 'sub' => ucfirst(jos_dia_txt($x['quando'])) . ($x['hora'] ? ' · ' . jos_hora($x['quando']) : ' · dia todo')], array_slice($l, 0, 8))];
            case 'metas':
                $l = jos_metas();
                return ['titulo' => $tit, 'vazio' => 'Nenhuma meta. Diga "crie a meta do ano".', 'itens' => array_map(function ($m) { $p = jos_meta_progresso($m);
                    return ['texto' => ucfirst($m['nome']) . ' · ' . $m['ano'], 'sub' => jos_fmt($p['atual'], $m['formato']) . ' de ' . jos_fmt($m['alvo'], $m['formato']), 'pct' => round(min(100, $p['pct'])), 'esperado' => $p['esperado'] !== null && $p['comecou'] ? round($p['esperado']) : null]; }, $l)];
            case 'lembretes':
                $l = jp_lembretes(); usort($l, fn($a, $b) => $a['quando'] <=> $b['quando']);
                return ['titulo' => $tit, 'vazio' => 'Nenhum lembrete. Diga "me lembra amanhã às 9 de…".', 'itens' => array_map(fn($x) => ['texto' => $x['texto'], 'sub' => ucfirst(jos_dia_txt($x['quando'])) . ' · ' . jos_hora($x['quando'])], array_slice($l, 0, 8))];
            case 'caixa': case 'cobrancas': case 'leads': case 'clientes':
                $n = jarvis_numeros();
                if ($w === 'caixa') return ['titulo' => $tit, 'grande' => jarvis_dinheiro($n['mrr']), 'grande_sub' => 'recorrente por mês', 'link' => 'jarvis.php?aba=dinheiro',
                    'itens' => [['texto' => 'Recebido este mês', 'sub' => jarvis_dinheiro($n['receita_mes'])], ['texto' => 'Em atraso', 'sub' => jarvis_dinheiro($n['atrasadas_valor'])]]];
                if ($w === 'cobrancas') return ['titulo' => $tit, 'grande' => (string)(int)$n['atrasadas'], 'grande_sub' => 'cobrança(s) atrasada(s)', 'link' => 'financeiro.php', 'itens' => [['texto' => 'Valor em atraso', 'sub' => jarvis_dinheiro($n['atrasadas_valor'])]]];
                if ($w === 'leads') return ['titulo' => $tit, 'grande' => (string)(int)$n['leads_quentes'], 'grande_sub' => 'para chamar agora', 'link' => 'prospeccao.php#fila', 'itens' => []];
                return ['titulo' => $tit, 'grande' => (string)(int)$n['risco_alto'], 'grande_sub' => 'cliente(s) em risco', 'link' => 'empresas.php', 'itens' => [['texto' => 'Sites em rascunho', 'sub' => (string)(int)$n['rascunhos']]]];
            case 'vendas':
                require_once __DIR__ . '/jarvis_motor.php';
                $ini = date('Y-m-01'); $fim = date('Y-m-d', strtotime('first day of next month'));
                $q = fn($sql) => (int)(jm_consultar($sql, [$ini, $fim])[0]['v'] ?? 0);
                return ['titulo' => $tit . ' do mês', 'link' => 'jarvis.php?aba=vendas', 'itens' => [
                    ['texto' => 'Leads contatados', 'sub' => (string)$q("SELECT COUNT(*) v FROM prospects WHERE contatado_em >= ? AND contatado_em < ?")],
                    ['texto' => 'Responderam', 'sub' => (string)$q("SELECT COUNT(*) v FROM prospects WHERE respondeu_em >= ? AND respondeu_em < ?")],
                    ['texto' => 'Viraram cliente', 'sub' => (string)$q("SELECT COUNT(*) v FROM prospects WHERE status IN ('fechado','cliente') AND atualizado_em >= ? AND atualizado_em < ?")]]];
            case 'notas':
                $l = array_reverse(jos_ler('jarvis_notas'));
                return ['titulo' => $tit, 'vazio' => 'Nenhuma anotação. Diga "anota" e o que quer guardar.', 'itens' => array_map(fn($x) => ['texto' => $x['texto'], 'sub' => date('d/m H:i', $x['em'])], array_slice($l, 0, 8))];
            case 'notebook': return ['titulo' => $tit, 'notebook' => true, 'itens' => []];
        }
    } catch (Throwable $e) {
        error_log('GDS jarvis painel: ' . $w . ' ' . $e->getMessage());
        return ['titulo' => $tit, 'itens' => [], 'vazio' => 'Não consegui ler agora.'];
    }
    return ['titulo' => $tit, 'itens' => []];
}

// ============================================================
// HORÁRIO AO CHAMAR
// ============================================================
function jos_hora_ligada() { return get_config('jarvis_hora_chamar', '1') === '1'; }
function jos_hora_cmd($n) {
    $t = jp_t();
    if (preg_match('/^(para|pare|parar|deixa|deixe) de (falar|dizer) (o )?(horario|hora)|^(nao )?(fal\w*|diz\w*) (o )?(horario|hora) quando eu (te )?cham\w*$|^(desliga|liga)\w* (o )?(horario|hora) (ao|quando) (te )?cham\w*$/u', $n)) {
        $ligar = !preg_match('/^(para|pare|parar|deixa|deixe|nao|desliga)/u', $n);
        set_config('jarvis_hora_chamar', $ligar ? '1' : '0');
        return ['texto' => $ligar ? "Combinado, $t. Toda vez que o senhor me chamar, eu digo o horário." : "Certo, $t. Não digo mais o horário quando me chamar.", 'controle' => 'recarregar_cfg', 'cfg' => ['hora_chamar' => $ligar]];
    }
    return null;
}
// "São 14h32." no começo da resposta quando ele foi chamado pelo nome
function jos_prefixar_hora($r) {
    if (!jos_hora_ligada() || empty($r['ok'])) return $r;
    $h = (int)date('G'); $m = (int)date('i');
    $txt = $h === 0 ? 'Meia-noite' : ($h === 12 && $m === 0 ? 'Meio-dia' : ($h === 1 ? 'É 1h' : "São {$h}h")) . ($m ? sprintf('%02d', $m) : '') . ($h === 0 || ($h === 12 && $m === 0) ? '' : '');
    if ($h === 0 && $m) $txt = 'Meia-noite e ' . $m;
    foreach (['texto', 'fala', 'legenda'] as $k) if (!empty($r[$k])) $r[$k] = $txt . '. ' . $r[$k];
    if (!empty($r['falar'])) $r['falar'] = $txt . '. ' . $r['falar'];
    return $r;
}

// ============================================================
// NOTEBOOK (ponte GDSOS) — o servidor só descreve; a ponte local executa da lista fechada
// ============================================================
function jos_apps() {
    // nome falado (regex) => [chave da ponte, rótulo]
    return [
        '(o )?(navegador|chrome|google chrome|firefox|internet)' => ['navegador', 'o navegador'],
        '(os )?(arquivos|gerenciador de arquivos|explorador( de arquivos)?|meus arquivos)' => ['arquivos', 'os arquivos'],
        '(o )?terminal' => ['terminal', 'o terminal'],
        '(a )?calculadora' => ['calculadora', 'a calculadora'],
        '(o )?(editor( de texto)?|bloco de notas|notas)' => ['editor', 'o editor de texto'],
        '(as )?(configuracoes|configuracao|ajustes|preferencias)( do (sistema|notebook|computador))?' => ['configuracoes', 'as configurações'],
        '(a )?(loja( de (apps|aplicativos|programas))?|central de programas|gerenciador de programas)' => ['loja', 'a loja de programas'],
        '(o )?(player de )?(musica|musicas|rhythmbox|spotify)' => ['musica', 'a música'],
        '(o )?(player de )?(video|videos|vlc|celluloid)' => ['videos', 'o player de vídeo'],
        '(o )?(monitor do sistema|gerenciador de tarefas)' => ['monitor', 'o monitor do sistema'],
        '(a )?(camera|webcam)' => ['camera', 'a câmera'],
        '(o )?(libreoffice|writer|documento de texto|word)' => ['texto', 'o editor de documentos'],
        '(a )?(planilha|calc|excel)' => ['planilha', 'a planilha'],
    ];
}
function jos_sites() {
    return [
        '(o )?(whats ?app|whatsapp web|whatsapp)' => ['https://web.whatsapp.com', 'o WhatsApp Web'],
        '(o )?youtube' => ['https://www.youtube.com', 'o YouTube'],
        '(o )?instagram' => ['https://www.instagram.com', 'o Instagram'],
        '(o )?(gmail|e-?mail|email)' => ['https://mail.google.com', 'o Gmail'],
        '(o )?(google|pesquisa)' => ['https://www.google.com', 'o Google'],
        '(o )?(painel|gds|plataforma|sitegestor|meu painel)( do gds)?' => ['https://sitegestor.com/admin/', 'o painel do GDS'],
        '(a )?(agenda do google|google agenda|calendario do google)' => ['https://calendar.google.com', 'o Google Agenda'],
        '(o )?(drive|google drive)' => ['https://drive.google.com', 'o Google Drive'],
        '(o )?(mapa|maps|google maps)' => ['https://www.google.com/maps', 'o Google Maps'],
        '(o )?tiktok' => ['https://www.tiktok.com', 'o TikTok'],
        '(o )?chat ?gpt' => ['https://chatgpt.com', 'o ChatGPT'],
        '(o )?claude' => ['https://claude.ai', 'o Claude'],
    ];
}
function jos_pastas() {
    return ['downloads|baixados' => 'downloads', 'documentos' => 'documentos', 'imagens|fotos' => 'imagens', 'musicas|musica' => 'musicas', 'videos' => 'videos', 'area de trabalho|desktop' => 'area_de_trabalho', 'pessoal|home|inicio' => 'pessoal', 'prints|capturas( de tela)?' => 'prints'];
}

function jos_timer_cmd($n) {
    $t = jp_t();
    if (preg_match('/^(coloc\w* |cri\w* |faz\w* |liga\w* |inici\w* |me (da|de) )?(um |uma )?(timer|temporizador|alarme|contagem) (de|para|pra|em)?\s*(\d{1,3})\s*(segundos?|seg|minutos?|min|horas?|h)\b(.*)$/u', $n, $x)
        || preg_match('/^(me )?(avisa|chama)\w* (em|daqui a)\s*(\d{1,3})\s*(segundos?|seg|minutos?|min|horas?|h)\b()(.*)$/u', $n, $y)) {
        if (isset($y) && $y) $x = [0, '', '', '', '', '', $y[4], $y[5], $y[7]];
        $u = $x[7]; $q = (int)$x[6];
        $seg = str_starts_with($u, 's') ? $q : (str_starts_with($u, 'm') ? $q * 60 : $q * 3600);
        if ($seg < 5 || $seg > 3 * 3600) return ['texto' => "Faço timer de 5 segundos até 3 horas, $t. Para mais tempo, peça um lembrete."];
        $sobre = trim(preg_replace('/^(para|pra|de|do|da)\s+/u', '', trim($x[8])));
        $rot = $seg >= 3600 ? intdiv($seg, 3600) . 'h' . ($seg % 3600 ? sprintf('%02d', intdiv($seg % 3600, 60)) : '') : ($seg >= 60 ? intdiv($seg, 60) . ' minuto' . ($seg >= 120 ? 's' : '') : $seg . ' segundos');
        return ['texto' => "Timer de $rot ligado, $t." . ($sobre !== '' ? " Para: $sobre." : '') . ' Deixe esta tela aberta.', 'timer' => ['segundos' => $seg, 'texto' => 'Tempo! ' . ($sobre !== '' ? ucfirst($sobre) : 'O timer de ' . $rot . ' acabou.')]];
    }
    return null;
}

function jos_pc_cmd($n, $orig) {
    $t = jp_t();
    $pc = function ($acao, $texto, $extra = []) { return ['texto' => $texto, 'pc' => ['acao' => $acao] + $extra]; };
    $soNotebook = !empty($GLOBALS['jarvis_canal_whatsapp']);
    $ehPc = false;
    $res = (function () use ($n, $orig, $t, $pc) {
        // pareamento
        if (preg_match('/^(parear|pareia|conect\w*|lig\w*) (o |com o )?(notebook|computador|pc|gdsos)( com o codigo| codigo)?\s*(\d{6})$/u', $n, $x)) return $pc('parear', "Pareando com o notebook, {$t}…", ['codigo' => $x[5]]);
        if (preg_match('/^(parear|pareia|conect\w*) (o |com o )?(notebook|computador|pc|gdsos)$/u', $n)) return ['texto' => "No notebook, abra o terminal e rode: gdsos-ponte parear. Aparece um código de 6 números. Depois diga: \"parear notebook\" e o código, $t."];
        if (preg_match('/^(despare\w*|desconect\w*|esquec\w*) (o )?(notebook|computador|pc|gdsos)$/u', $n)) return $pc('desparear', "Pronto, $t. Este navegador esqueceu o notebook.");
        // estado
        if (preg_match('/^(como (esta|anda|ta) (o )?(notebook|computador|pc|sistema|maquina)|status do (notebook|computador|pc|sistema)|(qual|quanto)( e| esta)? (a |de )?(bateria|memoria|espaco( em disco)?|disco|temperatura|cpu|processador)( do (notebook|computador|pc))?|quanto (de )?(bateria|memoria|espaco) (tem|tenho|sobra|resta)|diagnostico( do (notebook|computador|pc|sistema))?)$/u', $n)) return $pc('status', "Verificando o notebook, {$t}…");
        // volume
        if (preg_match('/^(coloc\w*|pe\w*|mud\w*|ajust\w*|defin\w*|deix\w*|bot\w*|poe)? ?(o )?volume (em|para|pra|no|a)?\s*(\d{1,3})( ?%| por cento)?$/u', $n, $x)) { $v = max(0, min(100, (int)$x[4])); return $pc('volume', "Volume em $v%, $t.", ['valor' => $v]); }
        if (preg_match('/^(aument\w*|sob\w*|mais) (o )?(volume|som)|^(volume|som) (mais alto|pra cima)|^mais alto$/u', $n)) return $pc('volume_mais', "Aumentando o volume, $t.");
        if (preg_match('/^(abaix\w*|diminu\w*|baix\w*|reduz\w*|menos) (o )?(volume|som)|^(volume|som) (mais baixo|pra baixo)|^mais baixo$/u', $n)) return $pc('volume_menos', "Abaixando o volume, $t.");
        if (preg_match('/^(silenci\w*|mut\w*|tir\w* o som|desliga\w* o som|fica mudo|modo mudo|sem som)$/u', $n)) return $pc('mudo', "Som desligado, $t.", ['ligar' => true]);
        if (preg_match('/^(volt\w*|liga\w*|devolv\w*|ativ\w*) o som|^(tir\w*|desliga\w*) (o )?mudo$/u', $n)) return $pc('mudo', "Som de volta, $t.", ['ligar' => false]);
        // brilho
        if (preg_match('/^(coloc\w*|mud\w*|ajust\w*|defin\w*|deix\w*|bot\w*|poe)? ?(o )?brilho (da tela )?(em|para|pra|no|a)?\s*(\d{1,3})( ?%| por cento)?$/u', $n, $x)) { $v = max(5, min(100, (int)$x[5])); return $pc('brilho', "Brilho em $v%, $t.", ['valor' => $v]); }
        if (preg_match('/^(aument\w*|sob\w*|mais) (o )?brilho|^(clareia|clarear) (a tela)?$/u', $n)) return $pc('brilho_mais', "Mais brilho, $t.");
        if (preg_match('/^(abaix\w*|diminu\w*|baix\w*|reduz\w*|menos) (o )?brilho|^(escurec\w*) (a tela)?$/u', $n)) return $pc('brilho_menos', "Menos brilho, $t.");
        // tela
        if (preg_match('/^(tir\w*|faz\w*|faca|captur\w*|bat\w*) (um |uma )?(print|captura( de tela)?|screenshot|foto da tela)( da tela)?$/u', $n)) return $pc('print', "Print feito, $t. Está na pasta de prints.");
        if (preg_match('/^(bloque\w*|tranc\w*|trav\w*) (a tela|o notebook|o computador|o pc|tudo)$/u', $n)) return $pc('bloquear', "Bloqueando a tela, $t.");
        if (preg_match('/^(apag\w*|deslig\w*) (a )?tela$/u', $n)) return $pc('tela_desligar', "Desligando a tela, $t. Mexa no mouse para voltar.");
        // energia (com confirmação)
        if (preg_match('/^(deslig\w*|encerr\w*|deslig\w* tudo) (o )?(notebook|computador|pc|sistema)?\s*(agora)?$/u', $n) && !preg_match('/\b(tela|som|wi ?fi|bluetooth|modo|volume)\b/u', $n) && preg_match('/\b(notebook|computador|pc|sistema)\b/u', $n)) return jp_confirmar("Confirma DESLIGAR o notebook agora?", ['tipo' => 'os', 'op' => 'pc', 'pc' => ['acao' => 'desligar']]);
        if (preg_match('/^(reinici\w*|reset\w*) (o )?(notebook|computador|pc|sistema)( agora)?$/u', $n)) return jp_confirmar("Confirma REINICIAR o notebook agora?", ['tipo' => 'os', 'op' => 'pc', 'pc' => ['acao' => 'reiniciar']]);
        if (preg_match('/^(suspend\w*|hibern\w*|coloc\w* (o notebook |o computador )?(para |pra )?dormir|modo (de )?suspensao)( o (notebook|computador|pc))?$/u', $n)) return $pc('suspender', "Suspendendo, $t. Até já.");
        if (preg_match('/^(esvazi\w*|limp\w*) (a )?lixeira$/u', $n)) return jp_confirmar('Confirma esvaziar a lixeira do notebook? Não dá para desfazer.', ['tipo' => 'os', 'op' => 'pc', 'pc' => ['acao' => 'lixeira']]);
        // conexões e conforto
        if (preg_match('/^(lig\w*|ativ\w*|desliga\w*|desativ\w*) (o )?(wi ?fi|wifi|wireless|internet sem fio)$/u', $n, $x)) { $on = !preg_match('/^desliga|^desativ/u', $x[1]); return $pc('wifi', 'Wi-Fi ' . ($on ? 'ligado' : 'desligado') . ", $t.", ['ligar' => $on]); }
        if (preg_match('/^(lig\w*|ativ\w*|desliga\w*|desativ\w*) (o )?bluetooth$/u', $n, $x)) { $on = !preg_match('/^desliga|^desativ/u', $x[1]); return $pc('bluetooth', 'Bluetooth ' . ($on ? 'ligado' : 'desligado') . ", $t.", ['ligar' => $on]); }
        if (preg_match('/^(lig\w*|ativ\w*|desliga\w*|desativ\w*) (o )?(modo noite|modo noturno|luz noturna|filtro de luz azul)$/u', $n, $x)) { $on = !preg_match('/^desliga|^desativ/u', $x[1]); return $pc('modo_noite', 'Modo noite ' . ($on ? 'ligado' : 'desligado') . ", $t.", ['ligar' => $on]); }
        if (preg_match('/^(lig\w*|ativ\w*|desliga\w*|desativ\w*) (o )?(modo )?(nao perturbe|silencioso|foco)$/u', $n, $x)) { $on = !preg_match('/^desliga|^desativ/u', $x[1]); return $pc('nao_perturbe', ($on ? 'Não perturbe ligado' : 'Notificações de volta') . ", $t.", ['ligar' => $on]); }
        // música
        if (preg_match('/^(pausa\w*|pause|para\w* a musica|continu\w* a musica|toca\w*|play|solta a musica|volta a musica)( a musica| o som)?$/u', $n)) return $pc('midia', "Certo, $t.", ['op' => 'tocar_pausar']);
        if (preg_match('/^(proxima|pula\w*|avanc\w*)( musica| faixa)?$/u', $n)) return $pc('midia', "Próxima, $t.", ['op' => 'proxima']);
        if (preg_match('/^(anterior|volta\w* a musica|musica anterior|faixa anterior)$/u', $n)) return $pc('midia', "Anterior, $t.", ['op' => 'anterior']);
        // pesquisar
        if (preg_match('/^(pesquis\w*|procur\w*|busc\w*|googl\w*)( no google| na internet)?( por| sobre)?\s+(.{2,120}?)( no google| na internet)?$/u', $n, $x) && !preg_match('/\b(lead|cliente|empresa|vendedor)\b/u', $n)) {
            $q = trim(preg_replace('/^\s*((ei |ok )?jarvis[,:]?\s*)?(pesquis\w*|procur\w*|busc\w*|googl\w*)( no google| na internet)?( por| sobre)?\s+/iu', '', $orig));
            $q = trim(preg_replace('/\s+(no google|na internet)$/iu', '', $q));
            return $pc('pesquisar', "Pesquisando \"$q\", $t.", ['texto' => mb_substr($q, 0, 120)]);
        }
        // janelas
        if (preg_match('/^(mostr\w*|vai pra|vai para|ir para) (a )?area de trabalho$|^minimiz\w* tudo$/u', $n)) return $pc('janela', "Área de trabalho, $t.", ['op' => 'area_de_trabalho']);
        if (preg_match('/^(troc\w*|alterna\w*|mud\w*) (de )?janela$|^proxima janela$/u', $n)) return $pc('janela', "Trocando de janela, $t.", ['op' => 'alternar']);
        if (preg_match('/^maximiz\w*( a)?( janela)?$/u', $n)) return $pc('janela', "Maximizada, $t.", ['op' => 'maximizar']);
        if (preg_match('/^minimiz\w*( a)?( janela)?$/u', $n)) return $pc('janela', "Minimizada, $t.", ['op' => 'minimizar']);
        if (preg_match('/^(coloc\w* em |deix\w* em |modo )?tela cheia$/u', $n)) return $pc('janela', "Tela cheia, $t.", ['op' => 'tela_cheia']);
        if (preg_match('/^fech\w* (essa|esta|a) janela$/u', $n)) return $pc('janela', "Fechando a janela, $t.", ['op' => 'fechar']);
        if (preg_match('/^(nova aba|abre uma nova aba|abr\w* (uma )?(nova )?aba)$/u', $n)) return $pc('janela', "Nova aba, $t.", ['op' => 'nova_aba']);
        if (preg_match('/^fech\w* (a |essa |esta )?aba$/u', $n)) return $pc('janela', "Aba fechada, $t.", ['op' => 'fechar_aba']);
        if (preg_match('/^(atualiz\w*|recarreg\w*) (a )?(pagina|tela)$/u', $n)) return $pc('janela', "Recarregando, $t.", ['op' => 'recarregar']);
        if (preg_match('/^(aument\w*|mais) (o )?zoom$|^zoom (mais|maior)$/u', $n)) return $pc('janela', "Zoom maior, $t.", ['op' => 'zoom_mais']);
        if (preg_match('/^(diminu\w*|menos|tir\w*) (o )?zoom$|^zoom (menos|menor)$/u', $n)) return $pc('janela', "Zoom menor, $t.", ['op' => 'zoom_menos']);
        if (preg_match('/^(rol\w*|desc\w*) (a pagina )?(para |pra )?baixo$/u', $n)) return $pc('janela', "Descendo, $t.", ['op' => 'rolar_baixo']);
        if (preg_match('/^(rol\w*|sob\w*) (a pagina )?(para |pra )?cima$/u', $n)) return $pc('janela', "Subindo, $t.", ['op' => 'rolar_cima']);
        // ditado e área de transferência (texto vai como dado; a ponte digita, não executa)
        if (preg_match('/^(digit\w*( ai| isso| no notebook)?|escrev\w* (ai|no notebook|na tela))[:,]?\s+(.{1,500})$/u', $n) && !preg_match('/\bpara (o |a )?(lead|cliente)\b/u', $n)) {
            $txt = trim(preg_replace('/^\s*((ei |ok )?jarvis[,:]?\s*)?(digit\w*( a[ií]| isso| no notebook)?|escrev\w* (a[ií]|no notebook|na tela))[:,]?\s+/iu', '', $orig));
            return $pc('digitar', "Digitado, $t.", ['texto' => mb_substr($txt, 0, 500)]);
        }
        if (preg_match('/^(copi\w*|cola\w* na area de transferencia)[:,]?\s+(.{1,500})$/u', $n) && !preg_match('/^copia (o |a )?(link|mensagem|texto) d/u', $n)) {
            $txt = trim(preg_replace('/^\s*((ei |ok )?jarvis[,:]?\s*)?(copi\w*)[:,]?\s+/iu', '', $orig));
            return $pc('copiar', "Copiado, $t. É só colar.", ['texto' => mb_substr($txt, 0, 500)]);
        }
        // microfone, tema, energia
        if (preg_match('/^(mut\w*|silenci\w*|desliga\w*|corta\w*) (o )?microfone$/u', $n)) return $pc('microfone', "Microfone mudo, $t.", ['ligar' => false]);
        if (preg_match('/^(lig\w*|ativ\w*|volt\w*|desmut\w*) (o )?microfone$/u', $n)) return $pc('microfone', "Microfone ligado, $t.", ['ligar' => true]);
        if (preg_match('/^(lig\w*|ativ\w*|coloc\w*|pe\w*|poe|mud\w* para|mud\w* pro)( o)? (tema|modo) escuro$/u', $n)) return $pc('tema', "Tema escuro, $t.", ['escuro' => true]);
        if (preg_match('/^(lig\w*|ativ\w*|coloc\w*|pe\w*|poe|mud\w* para|mud\w* pro)( o)? (tema|modo) claro$|^desliga\w* (o )?(tema|modo) escuro$/u', $n)) return $pc('tema', "Tema claro, $t.", ['escuro' => false]);
        if (preg_match('/^(modo |ativ\w* (o )?modo |lig\w* (o )?modo )?(economia( de (energia|bateria))?|economizar bateria|poupar bateria)$/u', $n)) return $pc('energia_modo', "Modo economia, $t.", ['modo' => 'economia']);
        if (preg_match('/^(modo |ativ\w* (o )?modo |lig\w* (o )?modo )?(desempenho|performance|turbo|potencia maxima)$/u', $n)) return $pc('energia_modo', "Modo desempenho, $t.", ['modo' => 'desempenho']);
        if (preg_match('/^(modo |ativ\w* (o )?modo |volt\w* (pro|para o) modo )?(equilibrado|normal de energia|balanceado)$/u', $n)) return $pc('energia_modo', "Modo equilibrado, $t.", ['modo' => 'equilibrado']);
        if (preg_match('/^(quais|que) (programas|aplicativos|apps) (eu )?(tenho|estao instalados|tem no notebook)$|^lista\w* (os )?(programas|aplicativos|apps)$/u', $n)) return $pc('apps_listar', "Vendo os programas, {$t}…");
        // abrir/fechar programas, sites e pastas
        if (preg_match('/^(abr\w*|abre|inici\w*|execut\w*|rod\w*|lig\w*|chama\w*|entr\w* (no|na))\s+(.{2,60})$/u', $n, $x) || preg_match('/^(fech\w*|encerr\w*|mat\w*|finaliz\w*|sai\w* do|sai\w* da)\s+(.{2,60})$/u', $n, $x)) {
            $fechar = (bool)preg_match('/^(fech|encerr|mat|finaliz|sai)/u', $x[1]);
            $alvo = trim(end($x));
            foreach (jos_apps() as $re => [$k, $rot]) if (preg_match('/^(' . $re . ')( do notebook| do computador)?$/u', $alvo)) return $pc($fechar ? 'fechar' : 'abrir', ($fechar ? 'Fechando ' : 'Abrindo ') . "$rot, $t.", ['app' => $k]);
            if (!$fechar) {
                foreach (jos_sites() as $re => [$url, $rot]) if (preg_match('/^(' . $re . ')$/u', $alvo)) return $pc('site', "Abrindo $rot, $t.", ['url' => $url]);
                foreach (jos_pastas() as $re => $k) if (preg_match('/^(a )?(pasta )?(de |dos |das |do |da )?(' . $re . ')$/u', $alvo)) return $pc('pasta', "Abrindo a pasta, $t.", ['pasta' => $k]);
            }
        }
        if (preg_match('/^(fala|mostra|manda|envia) (uma )?notificac\w*( no notebook)?[:,]?\s+(.{2,140})$/u', $n, $x)) return $pc('notificar', "Notificação enviada, $t.", ['texto' => trim(preg_replace('/^.*?notifica\S*( no notebook)?[:,]?\s+/iu', '', $orig))]);
        return null;
    })();
    if ($res === null) return null;
    if ($soNotebook) return ['texto' => "Esse comando só funciona com o Jarvis aberto no notebook, $t."];
    return $res;
}

// Qualquer programa instalado ("abre o GIMP"). Roda DEPOIS dos poderes, para "abre o financeiro" e
// "abre a Pet Feliz" continuarem abrindo telas e clientes do painel. A ponte só procura entre os atalhos
// (.desktop) do próprio notebook.
function jos_app_cmd($n) {
    if (!jp_pode_agir()) return null;
    $t = jp_t();
    if (preg_match('/^(abr\w*|abre|inici\w*|execut\w*|rod\w*)\s+(o |a |os |as )?(programa |aplicativo |app )?([a-z0-9][a-z0-9 .+-]{1,38})$/u', $n, $x)
        && !preg_match('/\b(painel|dashboard|quadro|tela|aba|lead|cliente|empresa|site|cadastro|ficha|rotina|modo)\b/u', $x[4])) {
        if (!empty($GLOBALS['jarvis_canal_whatsapp'])) return ['texto' => "Esse comando só funciona com o Jarvis aberto no notebook, $t."];
        return ['texto' => 'Procurando ' . $x[4] . " no notebook, {$t}…", 'pc' => ['acao' => 'app_nome', 'nome' => $x[4]]];
    }
    return null;
}

// ============================================================
// ROTEADOR E EXECUÇÃO
// ============================================================
function jarvis_os($norm, $orig) {
    if (!jp_pode_agir()) return null;
    $n = trim(preg_replace('/\s+/', ' ', preg_replace('/[,;!?]+/', ' ', rtrim($norm, ' ?!.'))));
    require_once __DIR__ . '/jarvis_rotinas.php';
    foreach (['jos_hora_cmd', 'jos_timer_cmd', 'jrot_cmd', 'jos_metas_cmd', 'jos_paineis_cmd', 'jos_agenda_cmd', 'jos_pc_cmd'] as $fn) {
        $r = in_array($fn, ['jos_hora_cmd', 'jos_timer_cmd'], true) ? $fn($n) : $fn($n, $orig);
        if ($r !== null) return $r;
    }
    return null;
}

function jos_executar($a) {
    $t = jp_t();
    switch ((string)($a['op'] ?? '')) {
        case 'agenda_apagar':
            $l = jos_ler('jarvis_agenda'); $x = null;
            foreach ($l as $c) if ((int)$c['id'] === (int)$a['id']) $x = $c;
            if (!$x) return ['texto' => "Esse compromisso já não está na agenda, $t."];
            jos_gravar('jarvis_agenda', array_filter($l, fn($c) => (int)$c['id'] !== (int)$a['id']));
            set_config('jarvis_lembretes', json_encode(array_values(array_filter(jp_lembretes(), fn($r) => (int)($r['agenda'] ?? 0) !== (int)$a['id'])), JSON_UNESCAPED_UNICODE));
            jarvis_registrar('agenda', 'Desmarcou: ' . $x['titulo']);
            return ['texto' => "Desmarcado, $t: " . $x['titulo'] . '.'];
        case 'agenda_mover':
            $l = jos_ler('jarvis_agenda'); $ok = false; $tit = '';
            foreach ($l as &$c) if ((int)$c['id'] === (int)$a['id']) { $c['quando'] = (int)$a['quando']; $c['hora'] = !empty($a['hora']); $ok = true; $tit = $c['titulo']; }
            unset($c);
            if (!$ok) return ['texto' => "Esse compromisso já não está na agenda, $t."];
            jos_gravar('jarvis_agenda', $l);
            $lem = array_values(array_filter(jp_lembretes(), fn($r) => (int)($r['agenda'] ?? 0) !== (int)$a['id']));
            if (!empty($a['hora']) && (int)$a['quando'] - 1800 > time() + 60) $lem[] = ['quando' => (int)$a['quando'] - 1800, 'texto' => 'Daqui a 30 minutos: ' . $tit, 'em' => time(), 'agenda' => (int)$a['id']];
            set_config('jarvis_lembretes', json_encode($lem, JSON_UNESCAPED_UNICODE));
            return ['texto' => "Remarcado, $t: $tit, " . jos_dia_txt((int)$a['quando']) . (!empty($a['hora']) ? ' às ' . jos_hora((int)$a['quando']) : '') . '.'];
        case 'agenda_limpar':
            jos_gravar('jarvis_agenda', []);
            set_config('jarvis_lembretes', json_encode(array_values(array_filter(jp_lembretes(), fn($r) => empty($r['agenda']))), JSON_UNESCAPED_UNICODE));
            return ['texto' => "Agenda apagada, $t."];
        case 'meta_apagar':
            $ids = array_map('intval', (array)($a['ids'] ?? []));
            jos_gravar('jarvis_metas', array_filter(jos_ler('jarvis_metas'), fn($m) => !in_array((int)$m['id'], $ids, true)));
            return ['texto' => (count($ids) > 1 ? 'Metas apagadas' : 'Meta apagada') . ", $t."];
        case 'painel_apagar':
            jos_gravar('jarvis_paineis', array_filter(jos_paineis(), fn($p) => (int)$p['id'] !== (int)$a['id']));
            return ['texto' => "Painel apagado, $t."];
        case 'rotina_apagar':
            require_once __DIR__ . '/jarvis_rotinas.php';
            $l = jrot_minhas(); unset($l[(string)($a['nome'] ?? '')]);
            set_config('jarvis_rotinas', json_encode($l ?: new stdClass(), JSON_UNESCAPED_UNICODE));
            return ['texto' => "Rotina apagada, $t."];
        case 'notas_limpar':
            jos_gravar('jarvis_notas', []);
            return ['texto' => "Anotações apagadas, $t."];
        case 'pc':
            $acao = (string)($a['pc']['acao'] ?? '');
            if (!in_array($acao, ['desligar', 'reiniciar', 'lixeira'], true)) break;
            $txt = ['desligar' => "Desligando o notebook, $t. Até logo.", 'reiniciar' => "Reiniciando o notebook, $t. Volto já.", 'lixeira' => "Lixeira esvaziada, $t."][$acao];
            return ['texto' => $txt, 'pc' => ['acao' => $acao, 'confirmado' => true]];
    }
    return ['texto' => "Não consegui fazer isso, $t."];
}

// Comandos distintos do notebook (cada ação × cada alvo fixo; sem contar variações de frase)
function jos_pc_distintos() {
    return count(jos_apps()) * 2 + count(jos_sites()) + count(jos_pastas())
        + 5 + 3 + 3            // som (valor, +, −, mudo, volta), brilho (valor, +, −), print/bloquear/apagar tela
        + 2 + 2 * 4 + 3        // suspender, lixeira-fora; Wi-Fi, Bluetooth, modo noite, não perturbe (liga/desliga); música
        + 2 + 3                // pesquisar, notificar; estado, parear, desparear
        + 13                   // janelas: área de trabalho, alternar, maximizar, minimizar, tela cheia, fechar, aba nova/fechar, recarregar, zoom ±, rolar ±
        + 2 + 2 + 2 + 3 + 2;   // digitar, copiar, microfone liga/desliga, tema escuro/claro, energia (3), programa por nome, listar programas
}
// Quantos comandos distintos este módulo entende (para o catálogo; contagem honesta, sem multiplicar variações de frase)
function jos_contar() {
    $agenda = 1 + 4 + 10 + 1 + 1 + 1 + 1;             // marcar, 4 repetições, 10 períodos de consulta, próximo, desmarcar, remarcar, limpar
    $metas = count(jos_tipos_meta()) + 1 + 3;         // 7 metas automáticas + manual, ver, avançar, apagar
    $paineis = count(jos_widgets()) + 5 + 3;          // criar com cada quadro, listar/abrir/pôr/tirar/apagar, anotações (anotar, ler, limpar)
    $hora = 2 + 3;                                    // liga/desliga a hora; timer em segundos, minutos, horas
    require_once __DIR__ . '/jarvis_rotinas.php';
    $rotinas = count(jrot_prontas()) + 3;             // rotinas prontas + criar, listar, apagar
    return $agenda + $metas + $paineis + $hora + $rotinas + jos_pc_distintos();
}
