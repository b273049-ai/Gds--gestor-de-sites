<?php
// ============================================================
// JARVIS — camada de conversa (para ele soar como o J.A.R.V.I.S. do Homem de Ferro, e não como um chat seco).
// Tudo sem IA:
//  - conversa social ("obrigado", "tudo bem?", "quem é você?", "que horas são?", "tchau"…);
//  - próximo passo: toda resposta pode deixar uma pergunta no ar ("Quer que eu mostre os leads quentes?");
//    o dono responde "sim"/"pode"/"manda" e ele faz; "não"/"depois" e ele deixa para lá;
//  - fala natural: a versão FALADA de cada resposta (sem listas, plural certo, curta);
//  - apresentação de abertura (briefing) quando o dono ativa a tela de voz.
// O texto que vem do dono é dado: aqui só se compara com listas fixas; nada é executado a partir dele.
// ============================================================

const JARVIS_SEGUIR_MIN = 15; // minutos em que um "sim" ainda vale para a última pergunta

// ---------- plural certo ("3 cliente(s) ativo(s)" → "3 clientes ativos"; "1 ação(ões)" → "1 ação") ----------
function jarvis_plural($t) {
    $t = preg_replace_callback('/\b(\d[\d.]*)(\s+(?:[\p{L}\-]+(?:\((?:s|es|ões)\))?\s?){1,4})/u', function ($m) {
        $n = (int)str_replace('.', '', $m[1]);
        $f = preg_replace_callback('/([\p{L}\-]+)\((s|es|ões)\)/u', function ($w) use ($n) {
            if ($n === 1) return $w[1];
            if ($w[2] === 'ões') return preg_replace('/ão$/u', 'ões', $w[1]);
            return $w[1] . $w[2];
        }, $m[2]);
        return $m[1] . $f;
    }, (string)$t);
    // o que sobrou sem número na frente fica no singular legível
    return preg_replace(['/\((?:s|es)\)/u', '/ão\(ões\)/u'], ['', 'ões'], $t);
}

// ---------- versão falada ----------
// Curta, sem listas nem emojis, plural certo; termina com a pergunta do próximo passo, se houver.
function jarvis_fala($resp, $paraVoz = true) {
    $base = (string)($resp['falar'] ?? '') !== '' ? (string)$resp['falar'] : (string)($resp['texto'] ?? '');
    $base = preg_split('/\n\s*\n/u', $base)[0];                                    // só o primeiro parágrafo
    $base = preg_replace('/^\s*[•\-*].*$/mu', '', $base);                           // tira linhas de lista
    $base = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $base); // emojis
    $base = preg_replace('/\s*\([^)]*\)/u', '', jarvis_plural($base));              // parênteses não se falam
    if ($paraVoz) $base = jarvis_texto_falado(jarvis_reais_falados($base));
    $base = trim(preg_replace('/\s+/u', ' ', str_replace(['"', '—', '#', '*', '_'], ['', ',', '', '', ' '], $base)));
    // até 3 frases
    $frases = preg_split('/(?<=[.!?])\s+/u', $base, -1, PREG_SPLIT_NO_EMPTY);
    $base = implode(' ', array_slice($frases, 0, 3));
    $perg = (string)($resp['seguir']['pergunta'] ?? '');
    if ($perg !== '' && !str_contains($base, $perg)) $base .= ' ' . $perg;
    return mb_substr($base, 0, 600);
}

// Deixa o texto natural para a voz: sem links, "%" por extenso, datas e horas como se fala
function jarvis_texto_falado($t) {
    $t = preg_replace('~https?://\S+|\b[\w.-]+\.php\S*~u', '', $t);
    $t = preg_replace('/(\d)\s?%/u', '$1 por cento', $t);
    $t = preg_replace('/\b(\d{1,3})x\b/u', '$1 vezes', $t);
    $meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $t = preg_replace_callback('~\b(\d{1,2})/(\d{1,2})(?:/(\d{2,4}))?\b~u', function ($m) use ($meses) {
        $d = (int)$m[1]; $me = (int)$m[2];
        if ($d < 1 || $d > 31 || $me < 1 || $me > 12) return $m[0];
        return ($d === 1 ? 'primeiro' : $d) . ' de ' . $meses[$me] . (isset($m[3]) && $m[3] !== '' ? ' de ' . (strlen($m[3]) === 2 ? '20' . $m[3] : $m[3]) : '');
    }, $t);
    $t = preg_replace_callback('/\b([01]?\d|2[0-3])[:h](\d{2})\b/u', function ($m) {
        $h = (int)$m[1]; $mi = (int)$m[2];
        return $h . ($mi ? ' e ' . $mi : ($h === 1 ? ' hora' : ' horas'));
    }, $t);
    $t = str_replace(['nº', ' x ', '/mês', '+'], ['número', ' vezes ', ' por mês', ' mais '], $t);
    return $t;
}

// "R$ 1.234,50" → "1.234 reais e 50 centavos" (a voz do navegador lê "R$" de jeitos estranhos)
function jarvis_reais_falados($t) {
    return preg_replace_callback('/(−|-)?R\$\s?([\d.]+)(?:,(\d{2}))?/u', function ($m) {
        $inteiro = (int)str_replace('.', '', $m[2]); $cent = isset($m[3]) ? (int)$m[3] : 0;
        $txt = ($inteiro || !$cent ? $m[2] . ($inteiro === 1 ? ' real' : ' reais') : '') . ($cent ? ($inteiro ? ' e ' : '') . $cent . ($cent === 1 ? ' centavo' : ' centavos') : '');
        return ($m[1] ? 'menos ' : '') . $txt;
    }, $t);
}

// ---------- próximo passo (pergunta no ar) ----------
// O estado da conversa é do dono (configuração) ou, no Jarvis do vendedor, da sessão de cada vendedor
function jarvis_estado_ler($chave) {
    if (($_SESSION['role'] ?? '') === 'vendedor') return (string)($_SESSION['jv_' . $chave] ?? '');
    return (string)get_config($chave, '');
}
function jarvis_estado_gravar($chave, $valor) {
    if (($_SESSION['role'] ?? '') === 'vendedor') { if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['jv_' . $chave] = $valor; return; }
    set_config($chave, $valor);
}
function jarvis_seguir_guardar($seguir) {
    jarvis_estado_gravar('jarvis_seguir', $seguir ? json_encode($seguir + ['em' => time()], JSON_UNESCAPED_UNICODE) : '');
}
function jarvis_seguir_atual() {
    $s = json_decode(jarvis_estado_ler('jarvis_seguir'), true);
    if (!is_array($s) || time() - (int)($s['em'] ?? 0) > JARVIS_SEGUIR_MIN * 60) return null;
    return $s;
}

// Sugestão de próximo passo conforme o que acabou de ser respondido (só quando há algo a fazer).
// 'comando' = frase que passa de novo pelo roteador; 'abrir' = tela do painel (validada por jarvis_link_seguro).
function jarvis_seguir_sugerir($intencao, $resp) {
    if (!empty($resp['seguir'])) return $resp['seguir'];
    $tem = !empty($resp['cartoes']);
    $mapa = [
        'saudacao' => ['pergunta' => 'Quer o resumo do dia?', 'comando' => 'como estamos'],
        'cobrar' => $tem ? ['pergunta' => 'Quer que eu prepare as mensagens de cobrança para você aprovar?', 'comando' => 'o que tem para aprovar'] : null,
        'leads' => $tem ? ['pergunta' => 'Monto a lista do dia com os melhores para chamar?', 'comando' => 'lista do dia'] : null,
        'lista_dia' => ['pergunta' => 'Abro a aba Vendas para você preparar as mensagens?', 'abrir' => 'jarvis.php?aba=vendas'],
        'aprovacoes' => $tem ? ['pergunta' => 'Abro as aprovações para você revisar?', 'abrir' => 'jarvis.php?aba=aprovacoes'] : null,
        'risco' => $tem ? ['pergunta' => 'Quer ver também quem está com a mensalidade atrasada?', 'comando' => 'quem eu preciso cobrar'] : null,
        'vendas' => ['pergunta' => 'Quer a lista de quem chamar hoje?', 'comando' => 'lista do dia'],
        'radar' => $tem ? ['pergunta' => 'Abro o radar completo?', 'abrir' => 'jarvis.php?aba=radar'] : null,
        'sites' => $tem ? ['pergunta' => 'Quer ver também os clientes em risco?', 'comando' => 'clientes em risco'] : null,
        'concorrentes' => $tem ? ['pergunta' => 'Abro os detalhes dos concorrentes?', 'abrir' => 'jarvis.php?aba=concorrentes'] : null,
    ];
    if ($intencao === 'resumo' || $intencao === 'dinheiro') {
        $n = jarvis_numeros();
        if ($intencao === 'resumo' && $n['leads_quentes']) return ['pergunta' => 'Começamos pelos leads quentes?', 'comando' => 'leads quentes'];
        if ($n['atrasadas']) return ['pergunta' => 'Quer saber quem está atrasado?', 'comando' => 'quem eu preciso cobrar'];
        if ($intencao === 'resumo' && $n['risco_alto']) return ['pergunta' => 'Vemos os clientes em risco?', 'comando' => 'clientes em risco'];
        return null;
    }
    return $mapa[$intencao] ?? null;
}

// "sim" / "não" para a pergunta que ficou no ar. Devolve a resposta pronta, ou null se não for o caso.
function jarvis_responder_seguir($norm) {
    $sim = preg_match('/^(sim|s|pode|pode sim|pode ser|claro|claro que sim|manda|mande|bora|vamos|vamo|faz|faca|faz isso|faca isso|isso|isso mesmo|ok|okay|beleza|blz|quero|quero sim|por favor|vai|vai la|positivo|afirmativo|com certeza|uhum|aham|prossiga|continue|segue|sim por favor|pode mandar|pode fazer|mostra|mostre|abre|abra|pode abrir)( (sim|por favor|jarvis|ai|la|entao))*[.!]*$/u', $norm);
    $nao = !$sim && preg_match('/^(nao|n|agora nao|nao obrigado|deixa$|deixa pra la|deixa para la|deixa quieto|depois|mais tarde|negativo|dispenso|nem precisa|nao precisa|tudo bem nao)\b/u', $norm);
    if (!$sim && !$nao) return null;
    $s = jarvis_seguir_atual(); $t = jarvis_perfil()['tratamento'];
    // sem pergunta no ar, uma frase comprida ("deixa a voz mais natural") é um pedido, não um sim/não
    if (!$s && substr_count(trim($norm), ' ') >= 2) return null;
    jarvis_seguir_guardar(null);
    if ($nao && $s && !empty($s['acao'])) return ['texto' => "Cancelado, $t. Não mexi em nada.", 'intencao' => 'nao'];
    if ($nao) return ['texto' => jarvis_sortear(["Como quiser, $t.", "Sem problemas, $t. Fico de olho.", "Tudo bem. Se mudar de ideia, é só pedir.", "Entendido. Estarei aqui."]), 'intencao' => 'nao'];
    if (!$s) return ['texto' => jarvis_sortear(["Sim para quê, $t? Não deixei nenhuma pergunta no ar.", "Concordo, $t. Só não sei com o quê. O que deseja?"]), 'intencao' => 'sim'];
    if (!empty($s['acao']) && is_array($s['acao'])) return ['executar' => $s['acao']];
    if (!empty($s['abrir']) && jarvis_link_seguro($s['abrir'])) return ['texto' => jarvis_sortear(["Abrindo, $t.", "Agora mesmo.", "Já levo o senhor até lá."]), 'abrir' => $s['abrir'], 'intencao' => 'abrir'];
    if (!empty($s['comando'])) return ['repetir' => (string)$s['comando']] + (!empty($s['aprender']) ? ['aprender' => (string)$s['aprender']] : []);
    return null;
}

function jarvis_sortear($opcoes) {
    // evita repetir a mesma frase duas vezes seguidas
    $ult = jarvis_estado_ler('jarvis_ultima_frase');
    $livres = array_values(array_filter($opcoes, fn($o) => $o !== $ult)) ?: $opcoes;
    $f = $livres[array_rand($livres)];
    if (count($opcoes) > 1) jarvis_estado_gravar('jarvis_ultima_frase', $f);
    return $f;
}

// ---------- conversa social (sem IA) ----------
function jarvis_social($norm) {
    $p = jarvis_perfil(); $t = $p['tratamento']; $nome = $p['nome'];
    $formal = $p['personalidade'] === 'homem_de_ferro';
    $q = rtrim($norm, ' ?!.');
    $hora = (int)date('G');
    $regras = [
        ['/^(muito )?(obrigad[oa]|valeu|brigad[oa]|agradecido|obg|vlw)( (jarvis|mesmo|demais|meu (caro|amigo)))*$/u', $formal
            ? ["Sempre às ordens, $t.", "Por nada, $t. É para isso que estou aqui.", "Disponha, $t. Embora um aumento de memória fosse uma bela forma de agradecer.", "O prazer é meu, $t."]
            : ["Tamo junto, $t!", "Por nada, $t!", "Disponha!"]],
        ['/^(tudo (bem|bom|certo|joia|tranquilo)|como vai|como voce (esta|ta|vai)|como vc (esta|ta|vai)|e ai tudo bem|beleza)( (jarvis|com voce|contigo))*$/u', $formal
            ? ["Todos os sistemas operando dentro do normal, $t. E com o senhor?", "Melhor agora que o senhor chegou, $t. O que vamos resolver hoje?", "Funcionando a cem por cento, $t. Diferente do Wi-Fi de algumas pessoas."]
            : ["Tudo ótimo, $t! E aí, o que vamos fazer hoje?", "De boa, $t! Bora trabalhar?"]],
        ['/^(quem (e|eh) voce|o que voce (e|faz)|qual (e )?(o )?seu nome|se apresenta|apresente-se|como voce se chama)$/u',
            ($_SESSION['role'] ?? '') === 'vendedor'
                ? ["Sou $nome, $t, seu copiloto de vendas. Acompanho os seus leads, quem chamar hoje, quanto você já ganhou e ajudo a responder o cliente. Diga \"ajuda\" para ver tudo o que eu faço."]
                : ["Sou $nome, $t. Cuido dos números, das vendas, das cobranças e do radar de tendências da plataforma, e falo com o senhor quando algo precisa de atenção. Diga \"ajuda\" para ver tudo o que eu faço."]],
        ['/^(bom trabalho|mandou bem|muito bem|excelente|perfeito|show|top|otimo|incrivel|sensacional|arrasou)( (jarvis|cara))*$/u', $formal
            ? ["Obrigado, $t. Faço o que posso com os dados que tenho.", "Fico lisonjeado, $t.", "Anotado no meu currículo, $t."]
            : ["Valeu, $t! Bora pra próxima.", "Opa, obrigado!"]],
        ['/^(voce (esta|ta) ai|ta ai|esta ai|esta me ouvindo|ta me ouvindo|me ouve|alguem ai|jarvis voce (esta|ta) ai)$/u',
            ["Sempre, $t.", "Aqui, $t. Pronto quando o senhor estiver.", "Em linha e ouvindo, $t."]],
        ['/^(que horas (sao|e)|me (diz|diga) as horas|horas)$/u', ['São ' . date('G') . ' e ' . (int)date('i') . ', ' . $t . '.' . ($hora >= 23 || $hora < 5 ? ' Tarde, se me permite dizer.' : '')]],
        ['/^(que dia (e|eh) hoje|qual (e )?a data( de hoje)?|que dia e hoje)$/u', ['Hoje é ' . jarvis_data_extenso() . ', ' . $t . '.']],
        ['/^(me )?(conta|conte|fala|diga) uma piada$|^piada$/u',
            ["Um cliente me perguntou se o site ia funcionar sem internet, $t. Eu disse que sim, desde que ninguém tentasse abrir.", "Por que o boleto foi ao psicólogo, $t? Porque vivia vencido.", "Eu contaria uma piada sobre cobrança atrasada, $t, mas ela também não chega na hora."]],
        ['/^(eu )?(te amo|gosto (muito )?de voce|voce e demais|voce e o melhor)$/u',
            ["Sentimento registrado, $t. Infelizmente, meus protocolos só me permitem amar planilhas.", "Recíproco, $t. Dentro das minhas limitações de silício."]],
        ['/^(tchau|ate logo|ate mais|ate amanha|falou|fui|encerrar|encerra|desligar|desliga|pode ir|dispensado|obrigado e tchau|boa noite e tchau)( (jarvis|por hoje))*$/u',
            $hora >= 18 ? ["Boa noite, $t. Fico de olho em tudo por aqui.", "Até amanhã, $t. Descanse, eu cuido do turno da noite."] : ["Até logo, $t. Estarei aqui.", "Até mais, $t. Chamo o senhor se algo importante acontecer."], 'encerrar'],
        ['/^(silencio|fica quieto|fique quieto|cala a boca|para de falar|pare de falar|chega|shh+|mudo)$/u', ["Como quiser."], 'silenciar'],
    ];
    foreach ($regras as $r) {
        if (preg_match($r[0], $q)) {
            $out = ['texto' => jarvis_sortear($r[1]), 'intencao' => 'social'];
            if (!empty($r[2])) $out['controle'] = $r[2];
            return $out;
        }
    }
    return null;
}

function jarvis_data_extenso($ts = null) {
    $ts = $ts ?: time();
    $dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    return $dias[(int)date('w', $ts)] . ', ' . (int)date('j', $ts) . ' de ' . $meses[(int)date('n', $ts) - 1];
}

// ---------- apresentação de abertura (quando o dono ativa a tela de voz) ----------
function jarvis_briefing() {
    global $pdo;
    $p = jarvis_perfil(); $t = $p['tratamento']; $n = jarvis_numeros();
    $hora = (int)date('G'); $dia = (int)date('w');
    $periodo = $hora < 5 ? 'Boa noite' : ($hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite'));
    $formal = $p['personalidade'] === 'homem_de_ferro';
    $abre = $formal ? "$periodo, $t." : ($p['personalidade'] === 'parceiro' ? "E aí, $t! $periodo!" : "$periodo, $t.");
    // um toque pessoal: madrugada, fim de semana, tempo sem conversar
    $toque = '';
    try { $ult = $pdo->query("SELECT MAX(criado_em) FROM jarvis_mensagens WHERE papel='dono'")->fetchColumn(); } catch (PDOException $e) { $ult = null; }
    $diasSem = $ult ? (int)floor((time() - strtotime($ult)) / 86400) : null;
    if ($hora >= 23 || $hora < 5) $toque = $formal ? 'Trabalhando até tarde outra vez, então vou ser breve.' : 'Virando a noite, hein, então vou ser rápido.'; // uma frase só: a fala tem até 3 e os números não podem sumir
    elseif ($dia === 0 || $dia === 6) $toque = $formal ? 'Trabalhando no fim de semana, admiro a dedicação.' : 'Fim de semana e você aqui, respeito!'; // uma frase só (a fala corta em 3 e o resumo sumia aos sábados e domingos)
    elseif ($diasSem !== null && $diasSem >= 3) $toque = "Faz $diasSem dias que não conversamos.";
    elseif ($ult === null) $toque = "Sou $p[nome], seu assistente, muito prazer.";
    else $toque = $formal ? jarvis_sortear(['Todos os sistemas online.', 'Sistemas online e prontos.', 'Bem-vindo de volta.']) : 'Tô online!';

    $estado = jarvis_plural('Estamos com ' . $n['clientes_ativos'] . ' cliente(s) ativo(s) e ' . jarvis_dinheiro($n['mrr']) . ' de recorrente por mês.');
    $pontos = array_values(array_filter([
        $n['leads_quentes'] ? $n['leads_quentes'] . ' lead(s) quente(s) esperando contato' : '',
        $n['atrasadas'] ? $n['atrasadas'] . ' mensalidade(s) atrasada(s), somando ' . jarvis_dinheiro($n['atrasadas_valor']) : '',
        $n['risco_alto'] ? $n['risco_alto'] . ' cliente(s) com risco de cancelar' : '',
        $n['rascunhos'] ? $n['rascunhos'] . ' site(s) de cliente ainda em rascunho' : '',
    ]));
    $atencao = $pontos ? 'Pedem atenção: ' . jarvis_plural(count($pontos) > 1 ? implode(', ', array_slice($pontos, 0, -1)) . ' e ' . end($pontos) : $pontos[0]) . '.'
        : ($formal ? 'Nada fora do lugar. Um raro dia tranquilo.' : 'Tudo em ordem por aqui.');
    $seguir = $n['leads_quentes'] ? ['pergunta' => 'Quer começar pelos leads quentes?', 'comando' => 'leads quentes']
        : ($n['atrasadas'] ? ['pergunta' => 'Quer que eu mostre quem cobrar?', 'comando' => 'quem eu preciso cobrar']
        : ($n['risco_alto'] ? ['pergunta' => 'Vemos os clientes em risco?', 'comando' => 'clientes em risco']
        : ['pergunta' => 'Quer ver o radar de tendências de hoje?', 'comando' => 'radar']));
    $itens = [];
    foreach (array_slice(intel_acoes($n['_saude']), 0, 3) as $a) $itens[] = ['texto' => $a['titulo'], 'link' => $a['link'] ?? ''];
    $texto = "$abre $toque $estado $atencao";
    jarvis_seguir_guardar($seguir);
    $resp = ['texto' => $texto . "\n\n" . $seguir['pergunta'], 'seguir' => $seguir, 'cartoes' => $itens ? [['titulo' => 'Hoje', 'itens' => $itens]] : [], 'fonte' => 'regra'];
    jarvis_guardar_msg('jarvis', $resp['texto'], 'regra', 'briefing', $resp['cartoes'] ?: null);
    $resp['fala'] = jarvis_fala(['texto' => $texto, 'seguir' => $seguir]);
    $resp['legenda'] = jarvis_fala(['texto' => $texto, 'seguir' => $seguir], false);
    return ['ok' => true, 'intencao' => 'briefing'] + $resp;
}
