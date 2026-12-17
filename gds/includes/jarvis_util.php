<?php
// ============================================================
// JARVIS — UTILITÁRIOS SEM IA (Jarvis Pro): contas, porcentagens, conversões de unidade, datas e feriados,
// juros e parcelas, margem e markup, metas de venda da plataforma, geradores (senha, sorteio, dado, moeda),
// ferramentas de texto (contar, link de WhatsApp, CPF/CNPJ).
// Nada aqui executa o que o dono diz: a calculadora é um analisador próprio (só números e + − × ÷ ^ % e parênteses),
// sem eval.
// ============================================================

// ---------- calculadora segura ----------
function ju_tokens($expr) {
    $expr = str_replace(['×', '÷', 'x', ','], ['*', '/', '*', '.'], $expr);
    if (!preg_match('/^[\d.\s+\-*\/^%()]+$/', $expr)) return null;
    preg_match_all('/\d+(?:\.\d+)?|[+\-*\/^%()]/', $expr, $m);
    return $m[0];
}
function ju_calcular($expr) {
    $tk = ju_tokens($expr); if (!$tk || count($tk) > 200) return null;
    $pos = 0;
    $prim = function () use (&$tk, &$pos, &$soma, &$prim) {
        $t = $tk[$pos] ?? null;
        if ($t === '-') { $pos++; $v = $prim(); return $v === null ? null : -$v; }
        if ($t === '+') { $pos++; return $prim(); }
        if ($t === '(') { $pos++; $v = $soma(); if (($tk[$pos] ?? null) !== ')') return null; $pos++; }
        elseif ($t !== null && is_numeric($t)) { $v = (float)$t; $pos++; }
        else return null;
        if (($tk[$pos] ?? null) === '%') { $pos++; $v /= 100; }
        if (($tk[$pos] ?? null) === '^') { $pos++; $e = $prim(); if ($e === null || abs($e) > 64) return null; $v = $v ** $e; }
        return $v;
    };
    $mult = function () use (&$tk, &$pos, $prim) {
        $v = $prim(); if ($v === null) return null;
        while (in_array($tk[$pos] ?? null, ['*', '/'], true)) {
            $op = $tk[$pos++]; $d = $prim(); if ($d === null) return null;
            if ($op === '/') { if ($d == 0) return INF; $v /= $d; } else $v *= $d;
        }
        return $v;
    };
    $soma = function () use (&$tk, &$pos, $mult) {
        $v = $mult(); if ($v === null) return null;
        while (in_array($tk[$pos] ?? null, ['+', '-'], true)) { $op = $tk[$pos++]; $d = $mult(); if ($d === null) return null; $v = $op === '+' ? $v + $d : $v - $d; }
        return $v;
    };
    $r = $soma();
    return ($r === null || $pos !== count($tk)) ? null : $r;
}
function ju_num($v, $dec = 2) {
    if (!is_finite($v)) return 'infinito';
    $s = number_format($v, abs($v - round($v)) < 1e-9 ? 0 : $dec, ',', '.');
    return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
}
function ju_valor($s) { return (float)str_replace(',', '.', str_replace('.', '', preg_replace('/(\d)\.(\d{3})(?!\d)/', '$1$2', (string)$s))); }

// ---------- unidades ----------
// categoria => [unidade => [fator para a base, sinônimos regex, rótulo]]
function ju_unidades() {
    return [
        'comprimento' => ['km' => [1000, 'km|quilometros?|kilometros?', 'km'], 'm' => [1, 'm|metros?', 'm'], 'cm' => [0.01, 'cm|centimetros?', 'cm'], 'mm' => [0.001, 'mm|milimetros?', 'mm'],
            'mi' => [1609.344, 'milhas?', 'milhas'], 'pe' => [0.3048, 'pes|pe|ft', 'pés'], 'pol' => [0.0254, 'polegadas?|pol', 'polegadas'], 'jarda' => [0.9144, 'jardas?', 'jardas']],
        'massa' => ['t' => [1000000, 'toneladas?|t', 'toneladas'], 'kg' => [1000, 'kg|quilos?|quilogramas?|kilos?', 'kg'], 'g' => [1, 'g|gramas?', 'g'], 'mg' => [0.001, 'mg|miligramas?', 'mg'],
            'lb' => [453.59237, 'libras?|lb|lbs', 'libras'], 'oz' => [28.349523, 'oncas?|oz', 'onças'], 'arroba' => [15000, 'arrobas?', 'arrobas']],
        'volume' => ['m3' => [1000, 'm3|metros? cubicos?', 'm³'], 'l' => [1, 'l|litros?', 'litros'], 'ml' => [0.001, 'ml|mililitros?', 'ml'], 'gal' => [3.785411784, 'galoes|galao|gal', 'galões'],
            'xic' => [0.24, 'xicaras?', 'xícaras'], 'colher' => [0.015, 'colheres de sopa|colher de sopa', 'colheres de sopa']],
        'tempo' => ['ano' => [31536000, 'anos?', 'anos'], 'mes' => [2592000, 'meses|mes', 'meses'], 'semana' => [604800, 'semanas?', 'semanas'], 'dia' => [86400, 'dias?', 'dias'],
            'h' => [3600, 'horas?|h', 'horas'], 'min' => [60, 'minutos?|min', 'minutos'], 's' => [1, 'segundos?|s|seg', 'segundos']],
        'area' => ['km2' => [1000000, 'km2|quilometros? quadrados?', 'km²'], 'ha' => [10000, 'hectares?|ha', 'hectares'], 'alq' => [24200, 'alqueires?', 'alqueires (paulista)'], 'm2' => [1, 'm2|metros? quadrados?', 'm²'],
            'cm2' => [0.0001, 'cm2|centimetros? quadrados?', 'cm²']],
        'velocidade' => ['kmh' => [1, 'km\/h|kmh|quilometros? por hora', 'km/h'], 'ms' => [3.6, 'm\/s|metros? por segundo', 'm/s'], 'mph' => [1.609344, 'mph|milhas? por hora', 'mph'], 'no' => [1.852, 'nos', 'nós']],
        'dados' => ['tb' => [1099511627776, 'tb|terabytes?|tera', 'TB'], 'gb' => [1073741824, 'gb|gigabytes?|giga|gigas', 'GB'], 'mb' => [1048576, 'mb|megabytes?|mega|megas', 'MB'],
            'kb' => [1024, 'kb|kilobytes?|quilobytes?', 'KB'], 'b' => [1, 'bytes?', 'bytes']],
        'temperatura' => ['c' => [null, 'celsius|graus celsius|c|graus', '°C'], 'f' => [null, 'fahrenheit|f', '°F'], 'k' => [null, 'kelvin|k', 'K']],
    ];
}
function ju_achar_unidade($txt) {
    $txt = trim($txt);
    foreach (ju_unidades() as $cat => $us) foreach ($us as $k => $u) if (preg_match('/^(' . $u[1] . ')$/u', $txt)) return [$cat, $k];
    return null;
}
function ju_converter($v, $cat, $de, $para) {
    if ($cat === 'temperatura') {
        $c = $de === 'c' ? $v : ($de === 'f' ? ($v - 32) * 5 / 9 : $v - 273.15);
        return $para === 'c' ? $c : ($para === 'f' ? $c * 9 / 5 + 32 : $c + 273.15);
    }
    $u = ju_unidades()[$cat];
    return $v * $u[$de][0] / $u[$para][0];
}

// ---------- datas e feriados ----------
function ju_pascoa($ano) { return easter_date_seguro($ano); }
function easter_date_seguro($ano) {
    // algoritmo de Meeus/Jones/Butcher (não depende da extensão calendar)
    $a = $ano % 19; $b = intdiv($ano, 100); $c = $ano % 100; $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $mes = intdiv($h + $l - 7 * $m + 114, 31); $dia = (($h + $l - 7 * $m + 114) % 31) + 1;
    return mktime(0, 0, 0, $mes, $dia, $ano);
}
function ju_feriados($ano) {
    $p = ju_pascoa($ano); $dia = 86400;
    $l = [
        mktime(0, 0, 0, 1, 1, $ano) => 'Confraternização Universal', $p - 48 * $dia => 'Carnaval (segunda)', $p - 47 * $dia => 'Carnaval (terça)', $p - 46 * $dia => 'Quarta-feira de Cinzas (meio período)',
        $p - 2 * $dia => 'Sexta-feira Santa', $p => 'Páscoa', mktime(0, 0, 0, 4, 21, $ano) => 'Tiradentes', mktime(0, 0, 0, 5, 1, $ano) => 'Dia do Trabalho',
        $p + 60 * $dia => 'Corpus Christi', mktime(0, 0, 0, 9, 7, $ano) => 'Independência', mktime(0, 0, 0, 10, 12, $ano) => 'Nossa Senhora Aparecida',
        mktime(0, 0, 0, 11, 2, $ano) => 'Finados', mktime(0, 0, 0, 11, 15, $ano) => 'Proclamação da República', mktime(0, 0, 0, 11, 20, $ano) => 'Consciência Negra', mktime(0, 0, 0, 12, 25, $ano) => 'Natal',
    ];
    // datas comerciais (não são feriado, mas importam para quem vende)
    $maes = strtotime('second sunday of may ' . $ano); $pais = strtotime('second sunday of august ' . $ano);
    $bf = strtotime('last friday of november ' . $ano);
    $l += [$maes => 'Dia das Mães (data comercial)', $pais => 'Dia dos Pais (data comercial)', mktime(0, 0, 0, 6, 12, $ano) => 'Dia dos Namorados (data comercial)',
        mktime(0, 0, 0, 10, 12, $ano) + 1 => 'Dia das Crianças (data comercial)', $bf => 'Black Friday (data comercial)', mktime(0, 0, 0, 3, 15, $ano) => 'Dia do Consumidor (data comercial)'];
    ksort($l);
    return $l;
}
const JU_DATAS = ['natal' => [12, 25], 'ano novo' => [1, 1], 'reveillon' => [12, 31], 'dia das criancas' => [10, 12], 'dia dos namorados' => [6, 12], 'tiradentes' => [4, 21], 'finados' => [11, 2],
    'independencia' => [9, 7], 'dia do trabalho' => [5, 1], 'proclamacao da republica' => [11, 15], 'consciencia negra' => [11, 20], 'dia do consumidor' => [3, 15]];
const JU_MOVEIS = ['pascoa' => 0, 'carnaval' => -47, 'sexta feira santa' => -2, 'sexta-feira santa' => -2, 'corpus christi' => 60, 'quarta feira de cinzas' => -46];
function ju_data_evento($nome) {
    $hoje = strtotime('today'); $ano = (int)date('Y');
    foreach ([$ano, $ano + 1] as $a) {
        if (isset(JU_DATAS[$nome])) $ts = mktime(0, 0, 0, JU_DATAS[$nome][0], JU_DATAS[$nome][1], $a);
        elseif (isset(JU_MOVEIS[$nome])) $ts = ju_pascoa($a) + JU_MOVEIS[$nome] * 86400;
        elseif ($nome === 'dia das maes') $ts = strtotime('second sunday of may ' . $a);
        elseif ($nome === 'dia dos pais') $ts = strtotime('second sunday of august ' . $a);
        elseif ($nome === 'black friday') $ts = strtotime('last friday of november ' . $a);
        else return null;
        if ($ts >= $hoje) return $ts;
    }
    return null;
}
function ju_parse_data($s) {
    if (preg_match('/^(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?$/', trim($s), $x)) {
        $a = isset($x[3]) && $x[3] !== '' ? (int)$x[3] : (int)date('Y'); if ($a < 100) $a += 2000;
        if (!checkdate((int)$x[2], (int)$x[1], $a)) return null;
        $ts = mktime(0, 0, 0, (int)$x[2], (int)$x[1], $a);
        if (!isset($x[3]) && $ts < strtotime('today')) $ts = mktime(0, 0, 0, (int)$x[2], (int)$x[1], $a + 1);
        return $ts;
    }
    if (preg_match('/^(\d{1,2}) de (' . implode('|', JM_MESES_U) . ')(?: de (\d{4}))?$/u', trim($s), $x)) {
        $m = array_search($x[2], JM_MESES_U, true) + 1; $a = isset($x[3]) ? (int)$x[3] : (int)date('Y');
        if (!checkdate($m, (int)$x[1], $a)) return null;
        $ts = mktime(0, 0, 0, $m, (int)$x[1], $a);
        if (!isset($x[3]) && $ts < strtotime('today')) $ts = mktime(0, 0, 0, $m, (int)$x[1], $a + 1);
        return $ts;
    }
    return ju_data_evento($s);
}
const JM_MESES_U = ['janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
function ju_extenso($ts) { return jarvis_data_extenso($ts) . ' de ' . date('Y', $ts); }

// ============================================================
// ROTEADOR DOS UTILITÁRIOS
// ============================================================
function jarvis_utilitarios($norm, $orig) {
    $n = rtrim(trim($norm), ' ?!.'); $t = jarvis_perfil()['tratamento'];
    $ok = fn($txt, $extra = []) => ['texto' => jarvis_frase('ok') . ' ' . $txt] + $extra;

    // --- porcentagens ---
    if (preg_match('/^(quanto (e|da|eh) )?(\d[\d.,]*)\s*(%|por cento) de (r\$\s*)?(\d[\d.,]*)$/u', $n, $x)) { $v = ju_valor($x[3]) / 100 * ju_valor($x[6]); return $ok(ju_num(ju_valor($x[3])) . '% de ' . ju_num(ju_valor($x[6])) . ' é ' . ju_num($v) . '.'); }
    if (preg_match('/^(quanto (fica|e|da) )?(r\$\s*)?(\d[\d.,]*) (com|menos) (\d[\d.,]*)\s*(%|por cento)( de desconto)?$/u', $n, $x)) { $b = ju_valor($x[4]); $p = ju_valor($x[6]); return $ok(ju_num($b) . ' com ' . ju_num($p) . '% de desconto fica ' . ju_num($b * (1 - $p / 100)) . ' (desconto de ' . ju_num($b * $p / 100) . ').'); }
    if (preg_match('/^(quanto (fica|e|da) )?(r\$\s*)?(\d[\d.,]*) (mais|com acrescimo de|com aumento de|\+) (\d[\d.,]*)\s*(%|por cento)$/u', $n, $x)) { $b = ju_valor($x[4]); $p = ju_valor($x[6]); return $ok(ju_num($b) . ' mais ' . ju_num($p) . '% fica ' . ju_num($b * (1 + $p / 100)) . '.'); }
    if (preg_match('/^(\d[\d.,]*) (e|sao|representa) quantos (%|por cento) de (\d[\d.,]*)$|^quantos (%|por cento) (e|sao) (\d[\d.,]*) de (\d[\d.,]*)$/u', $n, $x)) {
        [$a, $b] = isset($x[7]) && $x[7] !== '' ? [ju_valor($x[7]), ju_valor($x[8])] : [ju_valor($x[1]), ju_valor($x[4])];
        return $b == 0 ? null : $ok(ju_num($a) . ' é ' . ju_num($a / $b * 100, 1) . '% de ' . ju_num($b) . '.');
    }
    if (preg_match('/^(qual (foi |e )?o )?(aumento|crescimento|queda|variacao|diferenca percentual) de (r\$\s*)?(\d[\d.,]*) (para|pra) (r\$\s*)?(\d[\d.,]*)$/u', $n, $x)) {
        $a = ju_valor($x[5]); $b = ju_valor($x[8]); if ($a == 0) return null;
        $v = ($b - $a) / $a * 100; return $ok('De ' . ju_num($a) . ' para ' . ju_num($b) . ' é uma ' . ($v >= 0 ? 'alta' : 'queda') . ' de ' . ju_num(abs($v), 1) . '%.');
    }

    // --- conversões ---
    if (preg_match('/^(converter?|converta|transform\w*|passa\w*|quanto (e|da|sao|fica)|quantos? \S+ (tem|ha|da|dao|sao) (em )?)?\s*(-?\d[\d.,]*)\s*([a-z\/0-9 ]{1,30}?)\s+(em|para|pra|to|eh quantos?|sao quantos?|e quantos?|da quantos?|em quantos?|quantos?)\s+([a-z\/0-9 ]{1,30})$/u', $n, $x)) {
        $de = ju_achar_unidade($x[6]); $pa = ju_achar_unidade($x[8]);
        if ($de && $pa && $de[0] === $pa[0] && $de[1] !== $pa[1]) {
            $v = ju_valor($x[5]); $r = ju_converter($v, $de[0], $de[1], $pa[1]); $u = ju_unidades()[$de[0]];
            return $ok(ju_num($v, 4) . ' ' . $u[$de[1]][2] . ' = ' . ju_num($r, abs($r) < 1 ? 6 : 2) . ' ' . $u[$pa[1]][2] . '.');
        }
    }
    if (preg_match('/^quant[oa]s? ([a-z\/0-9 ]{1,30}?) (tem|ha|cabem) (em |num |numa )?(-?\d[\d.,]*)?\s*([a-z\/0-9 ]{1,30})$/u', $n, $x)) {
        $pa = ju_achar_unidade($x[1]); $de = ju_achar_unidade($x[5]);
        if ($de && $pa && $de[0] === $pa[0] && $de[1] !== $pa[1]) {
            $v = isset($x[4]) && $x[4] !== '' ? ju_valor($x[4]) : 1.0; $r = ju_converter($v, $de[0], $de[1], $pa[1]); $u = ju_unidades()[$de[0]];
            return $ok(ju_num($v, 4) . ' ' . $u[$de[1]][2] . ' tem ' . ju_num($r, abs($r) < 1 ? 6 : 2) . ' ' . $u[$pa[1]][2] . '.');
        }
    }

    // --- juros, parcelas, margem, markup ---
    if (preg_match('/^(r\$\s*)?(\d[\d.,]*) em (\d{1,3}) ?(x|vezes|parcelas)( com| a)? (\d[\d.,]*)\s*% (ao|a|por) mes$/u', $n, $x)) {
        $pv = ju_valor($x[2]); $nn = (int)$x[3]; $i = ju_valor($x[6]) / 100; if ($nn < 1) return null;
        $parc = $i > 0 ? $pv * $i / (1 - (1 + $i) ** -$nn) : $pv / $nn;
        return $ok(jarvis_dinheiro($pv) . " em $nn vezes a " . ju_num($i * 100) . '% ao mês dá ' . $nn . ' parcelas de ' . jarvis_dinheiro($parc) . '. Total pago: ' . jarvis_dinheiro($parc * $nn) . ' (juros de ' . jarvis_dinheiro($parc * $nn - $pv) . ').');
    }
    if (preg_match('/^(r\$\s*)?(\d[\d.,]*) (a|com) (\d[\d.,]*)\s*% (ao|a|por) (mes|ano) (por|durante|em) (\d{1,3}) (meses|mes|anos?)$/u', $n, $x)) {
        $pv = ju_valor($x[2]); $i = ju_valor($x[4]) / 100; $per = (int)$x[8];
        if (($x[6] === 'ano') !== (str_starts_with($x[9], 'ano'))) $per = str_starts_with($x[9], 'ano') ? $per * 12 : $per; // taxa ao mês com prazo em anos
        if ($x[6] === 'ano' && !str_starts_with($x[9], 'ano')) $i = (1 + $i) ** (1 / 12) - 1;
        $fv = $pv * (1 + $i) ** $per;
        return $ok(jarvis_dinheiro($pv) . ' a juros compostos vira ' . jarvis_dinheiro($fv) . ' (rendimento de ' . jarvis_dinheiro($fv - $pv) . ').');
    }
    if (preg_match('/^(qual o )?preco (de venda )?(para|pra|com) (margem|lucro) de (\d[\d.,]*)\s*% (com|e|para) custo (de )?(r\$\s*)?(\d[\d.,]*)$/u', $n, $x)) {
        $mg = ju_valor($x[5]) / 100; $c = ju_valor($x[9]); if ($mg >= 1) return ['texto' => "Margem precisa ser menor que 100%, $t."];
        return $ok('Para ter ' . ju_num($mg * 100) . '% de margem sobre o preço com custo de ' . jarvis_dinheiro($c) . ', venda por ' . jarvis_dinheiro($c / (1 - $mg)) . '. Com markup de ' . ju_num($mg * 100) . '% sobre o custo seria ' . jarvis_dinheiro($c * (1 + $mg)) . '.');
    }
    if (preg_match('/^(qual (e )?a )?margem (de|se eu vend\w*( por)?) (r\$\s*)?(\d[\d.,]*) (com|e|com um) custo (de )?(r\$\s*)?(\d[\d.,]*)$/u', $n, $x)) {
        $p = ju_valor($x[6]); $c = ju_valor($x[10]); if ($p == 0) return null;
        return $ok('Vendendo por ' . jarvis_dinheiro($p) . ' com custo de ' . jarvis_dinheiro($c) . ', o lucro é ' . jarvis_dinheiro($p - $c) . ': margem de ' . ju_num(($p - $c) / $p * 100, 1) . '% e markup de ' . ($c > 0 ? ju_num(($p - $c) / $c * 100, 1) . '%' : '—') . '.');
    }
    // metas da plataforma: quantos sites para ganhar X / quantos clientes para cobrir X
    if (preg_match('/^quant[oa]s? (sites|clientes|vendas) (eu )?(preciso|tenho que|devo) (vender|fechar|ter) (para|pra) (ganhar|faturar|tirar|cobrir|pagar) (r\$\s*)?(\d[\d.,]*)( mil)?( por mes| no mes| de custo)?$/u', $n, $x)) {
        $alvo = ju_valor($x[8]) * (!empty($x[9]) ? 1000 : 1);
        require_once __DIR__ . '/vendedores.php';
        $vc = vend_config(); $taxa = $vc['taxa_minima']; $plano = $vc['plano_minimo'];
        $n2 = jarvis_numeros(); $ticket = $n2['clientes_ativos'] ? $n2['mrr'] / $n2['clientes_ativos'] : $plano;
        $porCriacao = $taxa > 0 ? (int)ceil($alvo / $taxa) : 0; $porMensal = $ticket > 0 ? (int)ceil($alvo / $ticket) : 0;
        return $ok('Para ' . jarvis_dinheiro($alvo) . ": com a taxa de criação mínima (" . jarvis_dinheiro($taxa) . ") são $porCriacao site(s) vendido(s). Só com mensalidades, no ticket médio de " . jarvis_dinheiro($ticket) . ", são $porMensal cliente(s) ativo(s). Hoje o senhor tem " . $n2['clientes_ativos'] . '.');
    }

    // --- datas ---
    if (preg_match('/^(que dia (e|cai|sera)|qual (o )?dia da semana( cai| e)?|em que dia (da semana )?cai) (o |a )?(dia )?(.{3,30})$/u', $n, $x) && ($ts = ju_parse_data(trim($x[8])))) return $ok(ucfirst(trim($x[8])) . ' cai ' . (date('Y-m-d', $ts) === date('Y-m-d') ? 'hoje, ' : '') . 'em ' . ju_extenso($ts) . '.');
    if (preg_match('/^quantos dias (faltam )?(para|pra|ate) (o |a )?(dia )?(.{3,30})$/u', $n, $x) && ($ts = ju_parse_data(trim($x[5])))) { $d = (int)round(($ts - strtotime('today')) / 86400); return $ok($d === 0 ? 'É hoje!' : "Faltam $d dia(s) para " . trim($x[5]) . ' (' . ju_extenso($ts) . ').'); }
    if (preg_match('/^quantos dias (tem|ha) (entre|de) (\d{1,2}\/\d{1,2}(?:\/\d{2,4})?) (e|ate|a) (\d{1,2}\/\d{1,2}(?:\/\d{2,4})?)$/u', $n, $x) && ($a = ju_parse_data($x[3])) && ($b = ju_parse_data($x[5]))) return $ok('Entre ' . $x[3] . ' e ' . $x[5] . ' há ' . abs((int)round(($b - $a) / 86400)) . ' dia(s).');
    if (preg_match('/^(que dia (vai ser|sera|e)|qual (a )?data) (daqui a|em|depois de) (\d{1,4}) (dias?|semanas?|meses|mes|anos?)$/u', $n, $x)) {
        $u = ['d' => 'days', 's' => 'weeks', 'm' => 'months', 'a' => 'years'][$x[6][0]]; $ts = strtotime('+' . (int)$x[5] . " $u", strtotime('today'));
        return $ok('Daqui a ' . (int)$x[5] . ' ' . $x[6] . ' será ' . ju_extenso($ts) . '.');
    }
    if (preg_match('/^(que dia (foi|era)|qual (era )?a data) (ha|faz) (\d{1,4}) (dias?|semanas?|meses|mes|anos?)( atras)?$/u', $n, $x)) {
        $u = ['d' => 'days', 's' => 'weeks', 'm' => 'months', 'a' => 'years'][$x[6][0]]; $ts = strtotime('-' . (int)$x[5] . " $u", strtotime('today'));
        return $ok('Há ' . (int)$x[5] . ' ' . $x[6] . ' foi ' . ju_extenso($ts) . '.');
    }
    if (preg_match('/^(quando (e|cai|sera) (o |a )?|que dia (e|cai) (o |a )?)(pascoa|carnaval|sexta(-| )feira santa|corpus christi|quarta feira de cinzas|natal|ano novo|dia das maes|dia dos pais|dia das criancas|dia dos namorados|black friday|tiradentes|finados|independencia|dia do trabalho|proclamacao da republica|consciencia negra|dia do consumidor)( deste ano| este ano)?$/u', $n, $x)) {
        $ts = ju_data_evento(str_replace('-', ' ', $x[6])); if (!$ts) return null;
        return $ok(ucfirst($x[6]) . ': ' . ju_extenso($ts) . ' (daqui a ' . (int)round(($ts - strtotime('today')) / 86400) . ' dia(s)).');
    }
    if (preg_match('/^(qual (e )?o |quando e o )?proximo feriado$/u', $n)) {
        foreach ([(int)date('Y'), (int)date('Y') + 1] as $a) foreach (ju_feriados($a) as $ts => $nome) if ($ts >= strtotime('today') && !str_contains($nome, 'comercial')) return $ok("O próximo feriado é $nome, " . ju_extenso($ts) . ' (daqui a ' . (int)round(($ts - strtotime('today')) / 86400) . ' dia(s)).');
    }
    if (preg_match('/^(quais (sao )?os |lista de |me (diz|fala) os )?(feriados|datas comerciais|datas importantes)( (de|do|deste|desse|em) (este |esse )?(mes|ano|\d{4}|' . implode('|', JM_MESES_U) . '))?$/u', $n, $x)) {
        $ano = (int)date('Y'); $mes = null;
        if (!empty($x[8])) { if (is_numeric($x[8])) $ano = (int)$x[8]; elseif ($x[8] === 'mes') $mes = (int)date('n'); elseif ($x[8] !== 'ano') $mes = array_search($x[8], JM_MESES_U, true) + 1; }
        if ($ano < 1900 || $ano > 2200) return null;
        $comerciais = str_contains($x[4], 'comerciais') || str_contains($x[4], 'importantes');
        $l = array_filter(ju_feriados($ano), fn($nome, $ts) => ($mes === null || (int)date('n', $ts) === $mes) && ($comerciais || !str_contains($nome, 'comercial')), ARRAY_FILTER_USE_BOTH);
        if (!$l) return $ok('Nenhum ' . ($comerciais ? 'feriado ou data comercial' : 'feriado nacional') . ' nesse período.');
        return $ok(count($l) . ' data(s)' . ($mes ? ' em ' . JM_MESES_ROT[$mes - 1] : " em $ano") . '.', ['cartoes' => [['titulo' => $comerciais ? 'Feriados e datas comerciais' : 'Feriados nacionais', 'itens' => array_map(fn($ts, $nome) => ['texto' => date('d/m', $ts) . ' (' . ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][(int)date('w', $ts)] . ') — ' . $nome, 'link' => ''], array_keys($l), $l)]]]);
    }
    if (preg_match('/^(que semana (do ano )?(e|estamos)|em que semana estamos|numero da semana)$/u', $n)) return $ok('Estamos na semana ' . (int)date('W') . ' do ano.');
    if (preg_match('/^(quantos dias (faltam )?(para|pra|ate) (acabar|terminar|o fim d)(o)? (o )?(mes|ano))$/u', $n, $x)) {
        $fim = $x[7] === 'mes' ? strtotime(date('Y-m-t')) : mktime(0, 0, 0, 12, 31, (int)date('Y'));
        return $ok('Faltam ' . (int)round(($fim - strtotime('today')) / 86400) . ' dia(s) para acabar o ' . ($x[7] === 'mes' ? 'mês' : 'ano') . '.');
    }
    if (preg_match('/^(o ano|este ano|\d{4}) (e|sera|foi) bissexto$/u', $n, $x)) { $a = is_numeric($x[1]) ? (int)$x[1] : (int)date('Y'); $b = ($a % 4 === 0 && $a % 100 !== 0) || $a % 400 === 0; return $ok("$a " . ($b ? 'é' : 'não é') . ' bissexto.'); }

    // --- geradores ---
    if (preg_match('/^(ger\w*|cri\w*|me (da|de)|sugir\w*) (uma )?senha( forte| segura)?( (de|com) (\d{1,2}) (caracteres|digitos|letras))?$/u', $n, $x)) {
        $tam = max(8, min(40, (int)($x[8] ?? 16) ?: 16)); $ch = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%&*?'; $s = '';
        for ($i = 0; $i < $tam; $i++) $s .= $ch[random_int(0, strlen($ch) - 1)];
        return ['texto' => "Aqui está, $t: $s", 'falar' => "Gerei uma senha de $tam caracteres. Está na tela."];
    }
    if (preg_match('/^(sorte\w*|escolh\w*|ger\w*|tir\w*) (um )?numero (aleatorio )?(de|entre) (-?\d{1,9}) (a|e|ate) (-?\d{1,9})$/u', $n, $x)) { $a = (int)$x[5]; $b = (int)$x[7]; if ($a > $b) [$a, $b] = [$b, $a]; return $ok('Deu ' . random_int($a, $b) . '.'); }
    if (preg_match('/^(cara ou coroa|joga (uma )?moeda|jogue (uma )?moeda)$/u', $n)) return $ok(random_int(0, 1) ? 'Deu cara.' : 'Deu coroa.');
    if (preg_match('/^(joga|jogue|rola|role|lanca|lance) (um |o )?dado( de (\d{1,3}) lados)?$/u', $n, $x)) { $l = max(2, min(100, (int)($x[4] ?? 6) ?: 6)); return $ok('Deu ' . random_int(1, $l) . '.'); }
    if (preg_match('/^(escolh\w*|sorte\w*|decid\w*) (entre|um entre|uma entre) (.{3,300})$/u', $n, $x)) {
        $op = array_values(array_filter(array_map('trim', preg_split('/,| ou | e /u', jp_orig_u($orig, '/(?:entre)\s+(.{3,300})$/iu') ?: $x[3]))));
        if (count($op) < 2) return null;
        return $ok('Escolho: ' . $op[random_int(0, count($op) - 1)] . '.');
    }

    // --- texto ---
    if (preg_match('/^(cont\w*|quantas) (as )?(letras|caracteres|palavras)( tem| de| em| no texto)?\s*[:,]?\s*(.{1,2000})$/u', $n, $x)) {
        $txt = jp_orig_u($orig, '/(?:letras|caracteres|palavras)(?:\s+(?:tem|de|em|no texto))?\s*[:,]?\s*(.{1,2000})$/iu');
        return $ok('O texto tem ' . mb_strlen($txt) . ' caractere(s) e ' . count(preg_split('/\s+/u', trim($txt), -1, PREG_SPLIT_NO_EMPTY)) . ' palavra(s).');
    }
    if (preg_match('/^(ger\w*|cri\w*|faz\w*|me (da|de)) (um )?link (de|do|para o|pro) whats\w* (para|pro|pra|do numero)? ?\(?(\d[\d\s()\-]{9,18})\)?( com (a )?mensagem[: ]+(.{1,500}))?$/u', $n, $x)) {
        $num = preg_replace('/\D/', '', $x[6]); if (strlen($num) <= 11) $num = '55' . $num;
        $msg = !empty($x[9]) ? jp_orig_u($orig, '/mensagem[: ]+(.{1,500})$/iu') : '';
        $l = 'https://wa.me/' . $num . ($msg !== '' ? '?text=' . rawurlencode($msg) : '');
        return ['texto' => "Aqui está o link, $t: $l", 'falar' => 'O link do WhatsApp está na tela.'];
    }
    if (preg_match('/^(valid\w*|confer\w*|verific\w*|checa\w*) (o |esse |este )?(cpf|cnpj) ?(\d[\d.\-\/ ]{10,20})$/u', $n, $x)) {
        $d = preg_replace('/\D/', '', $x[4]); $tipo = $x[3];
        $ok2 = $tipo === 'cpf' ? ju_cpf($d) : ju_cnpj($d);
        return ['texto' => 'Esse ' . strtoupper($tipo) . ($ok2 ? ' é válido' : ' NÃO é válido') . ", $t" . ($ok2 ? ' (os dígitos conferem).' : '.')];
    }

    // --- calculadora (por último: só números e operadores) ---
    $expr = preg_replace(['/^(quanto (e|da|eh|fica|sao)|calcul\w*|calcula|conta|resolve|resultado de)\s+/u', '/\s*(=|\?)$/u'], '', $n);
    $expr = strtr($expr, [' mais ' => '+', ' menos ' => '-', ' vezes ' => '*', ' multiplicado por ' => '*', ' dividido por ' => '/', ' sobre ' => '/', ' elevado a ' => '^', ' elevado ao ' => '^', ' por cento' => '%']);
    if (preg_match('/^raiz (quadrada )?de (\d[\d.,]*)$/u', $expr, $x)) return $ok('A raiz quadrada de ' . ju_num(ju_valor($x[2])) . ' é ' . ju_num(sqrt(ju_valor($x[2])), 4) . '.');
    if (preg_match('/\d/', $expr) && preg_match('/[+\-*\/^x×÷%]/u', $expr) && preg_match('/^[\d.,\s+\-*\/^%()x×÷]+$/u', $expr) && !preg_match('/^\d{1,2}\/\d{1,2}(\/\d{2,4})?$/', trim($expr))) {
        $r = ju_calcular(str_replace(',', '.', preg_replace('/(\d)\.(\d{3})(?!\d)/', '$1$2', $expr)));
        if ($r !== null) return ['texto' => trim($expr) . ' = ' . ju_num($r, 6), 'falar' => 'Dá ' . ju_num($r, 4) . '.'];
    }
    return null;
}
function jp_orig_u($orig, $re) { return preg_match($re, trim((string)$orig), $x) ? trim(end($x), " .!?\"'") : ''; }
function ju_cpf($d) {
    if (strlen($d) !== 11 || preg_match('/^(\d)\1{10}$/', $d)) return false;
    for ($t = 9; $t < 11; $t++) { $s = 0; for ($i = 0; $i < $t; $i++) $s += (int)$d[$i] * (($t + 1) - $i); if ((int)$d[$t] !== ((10 * $s) % 11) % 10) return false; }
    return true;
}
function ju_cnpj($d) {
    if (strlen($d) !== 14 || preg_match('/^(\d)\1{13}$/', $d)) return false;
    foreach ([12, 13] as $t) { $s = 0; $p = $t - 7; for ($i = 0; $i < $t; $i++) { $s += (int)$d[$i] * $p--; if ($p < 2) $p = 9; } $r = $s % 11 < 2 ? 0 : 11 - $s % 11; if ((int)$d[$t] !== $r) return false; }
    return true;
}

// Quantos utilitários distintos existem (para o catálogo): cada par de unidades conta uma vez
function ju_contar() {
    $pares = 0; foreach (ju_unidades() as $us) $pares += count($us) * (count($us) - 1);
    $datas = count(JU_DATAS) + count(JU_MOVEIS) + 3;   // datas especiais que ele calcula
    return ['conversoes' => $pares, 'datas' => $datas, 'outros' => 32];
}
