<?php
/* ============================================================
   JARVIS — entender a INTENÇÃO, não a frase decorada (sem IA).
   Entra quando nenhum comando reconheceu a frase, antes da IA:
     1) limpa o que não muda o pedido ("você pode", "por favor", "eu queria"…);
     2) troca sinônimos pelo vocabulário que os comandos conhecem ("bloqueia" → "suspender",
        "faturamento" → "receita", "coloca o site no ar" → "publicar o site"…) e tenta de novo;
     3) compara a frase com o banco de intenções por SEMELHANÇA (palavras com o mesmo radical,
        erros de digitação/voz, peso maior para palavras raras). Muito parecido → faz;
        parecido → pergunta "Você quis dizer…?". No "sim", aprende a frase (vira atalho).
   Nada aqui executa ação sozinho: ações continuam pedindo confirmação no comando de destino.
   ============================================================ */

// palavras que não mudam o sentido do pedido
const JE_VAZIAS = ['o', 'a', 'os', 'as', 'um', 'uma', 'uns', 'umas', 'de', 'da', 'do', 'das', 'dos', 'em', 'no', 'na', 'nos', 'nas', 'para', 'pra', 'pro',
    'por', 'que', 'e', 'com', 'me', 'mim', 'meu', 'minha', 'meus', 'minhas', 'seu', 'sua', 'seus', 'suas', 'isso', 'isto', 'esse', 'essa', 'este', 'esta',
    'ai', 'la', 'ja', 'so', 'voce', 'vc', 'tu', 'eu', 'ele', 'ela', 'nos', 'favor', 'jarvis', 'agora', 'entao', 'tipo', 'ne', 'ta', 'aqui', 'pouco', 'bem',
    'ao', 'aos', 'se', 'te', 'lhe', 'como', 'qual', 'quais', 'quanto', 'quantos', 'quanta', 'quantas', 'tem', 'ter', 'estou', 'esta', 'estao', 'ser', 'sao',
    'fazer', 'faz', 'faca', 'pode', 'consegue', 'quero', 'queria', 'gostaria', 'preciso', 'mais', 'menos', 'muito', 'muita', 'bom', 'boa', 'dar', 'da', 'ver',
    'algum', 'alguma', 'alguns', 'algumas', 'alguem', 'coisa', 'coisas', 'coloca', 'coloque', 'bota', 'bote', 'poe', 'ponha', 'usa', 'use', 'deixa', 'deixe', 'fica', 'fique', 'quer', 'tao', 'demais', 'ainda', 'hein', 'mesmo', 'tudo', 'aquele', 'aquela'];

// 1) limpeza: tira pedidos de cortesia e enchimento no começo e no fim
function je_limpar($n) {
    $n = trim(preg_replace('/[?!.,;:]+/u', ' ', $n));
    $n = preg_replace('/\s+/u', ' ', $n);
    $inicio = '/^(por favor|pfv|pf|ei|ok|oi|e ai|jarvis|entao|bom|olha|escuta|cara|mano|amigo|rapidinho|ai|tipo|hum|ah|eh|beleza|seguinte|o seguinte'
        . '|(voce|vc|tu) (pode|poderia|podia|consegue|conseguiria|sabe|saberia)( me)?|(pode|poderia|podia|consegue|conseguiria|sabe|saberia)( me)?'
        . '|(eu )?(quero|queria|gostaria|gostaria de|preciso|precisava|preciso de|desejo)( que (voce|vc))?( me)?'
        . '|(da|daria|tem como|e possivel|seria possivel)( pra| para| de)?( (voce|vc))?( me)?|(me )?(faz|faca) (um|o) favor( de)?|vamos|vamo|bora|vai|ve se|veja se|tenta)\s+/u';
    $fim = '/\s+(por favor|pfv|pra mim|para mim|ai|ae|rapidinho|jarvis|ok|ta bom|ta|beleza|obrigado|valeu|agora|ja|tambem|pf|meu|cara|mano)$/u';
    for ($i = 0; $i < 6; $i++) {
        $antes = $n;
        $n = preg_replace($inicio, '', $n); $n = preg_replace($fim, '', $n);
        if ($n === $antes) break;
    }
    return trim($n);
}

// 2) sinônimos → vocabulário dos comandos (só trocas seguras; o nome do cliente fica intacto)
function je_sinonimos($n) {
    $mapa = [
        // mostrar/ver: o verbo de pedir não importa
        '/^(me )?(mostra|mostre|exibe|exiba|passa|passe|conta|conte|fala|diga|diz|informa|informe|traz|traga)( pra mim| ai)? (?=(o|a|os|as|quantos?|quantas?|quanto|qual|quais|quem|como|meu|minha|meus|minhas|minha) )/u' => '',
        '/^(quero ver|deixa eu ver|deixa ver|quero saber|preciso saber|gostaria de saber|me diz|me diga|me fala|me conta|me mostra|me passa)\s+/u' => '',
        // situação do cliente
        '/^(bloque\w*|trav\w*|congel\w*|cort\w* o acesso d[aoe]s?|cort\w*|desativ\w* (o |a )?(cliente|empresa|conta)( d[aoe]s?)?)\s+/u' => 'suspender ',
        '/^(desbloque\w*|destrav\w*|descongel\w*|libera\w* (o acesso|a conta|o cliente|a empresa)( d[aoe]s?)?|reabr\w*|volt\w* com|religa\w*)\s+/u' => 'reativar ',
        // site no ar
        '/^(coloca|coloque|bota|bote|poe|ponha|sobe|suba|deixa|deixe) (o )?site d([aoe]s?) (.+?) no ar$/u' => 'publicar o site d$3 $4',
        '/^(coloca|coloque|bota|bote|poe|ponha|sobe|suba) no ar (o )?site/u' => 'publicar o site',
        '/^(lanca|lance|ativa|ative|libera|libere|solta|solte) (o )?site/u' => 'publicar o site',
        '/^(derruba|derrube|esconde|esconda|despublica\w*|desativa|desative|desliga|desligue) (o )?site/u' => 'tirar do ar o site',
        // vencimento
        '/^(aumenta|aumente|estende|estenda|prolonga|prolongue|empurra|empurre|adia|adie|da mais|de mais) (o )?(prazo|vencimento|vencimento do plano|prazo de pagamento)/u' => 'prorroga o vencimento',
        // mensagem
        '/^(envia|envie|dispara|dispare|escreve|escreva|mande|manda|mandar|enviar|disparar) (um |uma )?(zap|whatsapp|whats|recado|msg|texto|mensagem|mensagem no whatsapp)\b/u' => 'manda mensagem',
        // ligar/desligar rotinas
        '/^(pausa|pause|para|pare|interrompe|interrompa|corta|corte|segura|segure|stop) (o |a )?(?=(piloto|radar|relatorio|resumo|ia|inteligencia|voz))/u' => 'desliga o ',
        '/^(retoma|retome|volta|volte|reinicia|reinicie|religa|religue|solta|solte|liga de novo) (o |a )?(?=(piloto|radar|relatorio|resumo|ia|inteligencia|voz))/u' => 'liga o ',
        // dinheiro
        '/\b(faturamento|faturei|faturou|faturamos|entrada de dinheiro|recebemos|arrecadei|arrecadamos)\b/u' => 'receita',
        '/\b(grana|bufunfa|dindin|financas)\b/u' => 'dinheiro',
        '/\b(gastos|custos|saidas)\b/u' => 'despesas',
        // gente
        '/\b(potenciais clientes|possiveis clientes|prospects?|contatos novos|interessados)\b/u' => 'leads',
        '/\b(assinantes|lojas|lojistas|negocios cadastrados)\b/u' => 'clientes',
        '/\b(devedores|caloteiros|inadimplentes|que estao devendo|que nao pagaram|em atraso|atrasados)\b/u' => 'atrasados',
    ];
    return trim(preg_replace('/\s+/u', ' ', preg_replace(array_keys($mapa), array_values($mapa), $n)));
}

function je_reescrever($n) { return je_sinonimos(je_limpar($n)); }

// Vocabulário seguro, aplicado em toda frase antes do roteador (só substantivos sem ambiguidade)
function je_vocabulario($n) {
    $mapa = [
        // "abre aí a tela", "mostra lá os leads": a interjeição depois do verbo não muda nada
        '/^(?!e )([a-z]{3,}) (ai|ae|la)( |$)/u' => '$1$3',
        // reclamação: "tá falando muito rápido" → mais devagar; "muito devagar" → mais rápido
        '/^(?=.*\b(falando|fala|voz|voce)\b).*\b(muito|tao|bem|super|meio) (rapid\w*|acelerad\w*|depressa|corrid\w*)\b.*$|^(?=.*\b(falando|fala|voz|voce)\b).*\b(rapid\w*|acelerad\w*|depressa) demais\b.*$|^(ta|esta|voce ta|voce esta) (muito|bem|meio|super) (rapid\w*|acelerad\w*)$/u' => 'fala mais devagar',
        '/^(?=.*\b(falando|fala|voz|voce)\b).*\b(muito|tao|bem|super|meio) (devagar|lent\w*|arrastad\w*)\b.*$|^(?=.*\b(falando|fala|voz|voce)\b).*\b(devagar|lent\w*) demais\b.*$|^(ta|esta|voce ta|voce esta) (muito|bem|meio|super) (devagar|lent\w*)$/u' => 'fala mais rapido',
        // "manda um zap pra…" é mandar mensagem
        '/^(mand\w*|envi\w*|dispar\w*|escrev\w*) (um |uma )?(zap|whatsapp|whats|recado|msg|texto)\b( no whatsapp)?/u' => '$1 mensagem',
        '/\b(lembr\w*|avis\w*) de mim\b/u' => '$1',
        '/\b(grana|bufunfa|dindin)\b/u' => 'dinheiro', '/\b(faturamento|faturei|faturou|faturamos)\b/u' => 'receita',
        '/\b(devedores|caloteiros|inadimplentes)\b/u' => 'atrasados', '/\b(potenciais clientes|possiveis clientes)\b/u' => 'leads'];
    return preg_replace(array_keys($mapa), array_values($mapa), $n);
}

// radical simples do português (sem dicionário): tira terminações comuns
function je_radical($w) {
    foreach (['amentos', 'imentos', 'amento', 'imento', 'acoes', 'icoes', 'mente', 'acao', 'icao', 'ando', 'endo', 'indo', 'aram', 'eram', 'iram', 'ados', 'idos',
        'ado', 'ido', 'ava', 'ias', 'ar', 'er', 'ir', 'ou', 'ei', 'am', 'em', 'es', 'as', 'os', 'ia', 's', 'a', 'o', 'e'] as $suf) {
        if (strlen($w) - strlen($suf) >= 4 && str_ends_with($w, $suf)) return substr($w, 0, -strlen($suf));
    }
    return $w;
}
function je_tokens($n) {
    $out = [];
    foreach (preg_split('/[^a-z0-9%]+/u', $n, -1, PREG_SPLIT_NO_EMPTY) as $w) {
        if (in_array($w, JE_VAZIAS, true) || strlen($w) < 2) continue;
        $out[je_radical($w)] = true;
    }
    return array_keys($out);
}
// dois radicais "batem": iguais, um começa com o outro (4+ letras) ou um erro de uma letra (5+ letras)
function je_bate($a, $b) {
    if ($a === $b) return true;
    $la = strlen($a); $lb = strlen($b);
    if (min($la, $lb) >= 4 && abs($la - $lb) <= 3 && (str_starts_with($a, $b) || str_starts_with($b, $a))) return true;
    return min($la, $lb) >= 5 && abs($la - $lb) <= 1 && levenshtein($a, $b) <= 1;
}

// 3) banco de intenções: [frase que os comandos entendem, palavras do assunto, palavra obrigatória (regex) ou null]
function je_banco() {
    static $b = null; if ($b !== null) return $b;
    $nav = '/\b(abr\w*|abre|ir|vai|va|leva\w*|entr\w*|acess\w*|tela|pagina|aba|mostr\w*)\b/u';
    $navPal = ' abrir abre ir vai leva levar entra entrar acessa acessar mostra mostrar tela pagina aba';
    $liga = '/\b(lig\w*|ativ\w*|habilit\w*|acion\w*|retom\w*|volt\w*)\b/u';
    $desliga = '/\b(deslig\w*|desativ\w*|desabilit\w*|paus\w*|par\w*|interromp\w*|cort\w*)\b/u';
    $b = [
        ['como estamos', 'resumo situacao geral panorama status andamento negocio plataforma hoje novidades visao como vai anda indo andamento', null],
        ['leads quentes', 'leads quentes interessados prontos chamar oportunidades boas melhores contatos potenciais quentinhos', null],
        ['quem eu preciso cobrar', 'cobrar cobranca atrasados devendo deve devem inadimplentes pagamento pagar pagaram atraso devedores mensalidade vencidas vencidos', null],
        ['clientes em risco', 'risco cancelar perder perdendo saindo churn insatisfeitos problema reclamando clientes', null],
        ['radar', 'tendencias radar viral alta moda ideias post conteudo bombando trends', null],
        ['lista do dia', 'lista dia chamar hoje ligar contatar falar quem prospectar abordar', null],
        ['o que tem para aprovar', 'aprovar aprovacoes pendentes pendencias esperando autorizar mensagens preparadas fila', null],
        ['como esta o dinheiro', 'dinheiro financeiro caixa lucro receita entrou ganhei despesas saldo financas', null],
        ['como estao as vendas', 'vendas vendi vendemos funil conversao fechamentos fechei negocios previsao', null],
        ['quem sumiu', 'sumiu sumiram responderam resposta ignoraram vacuo sumidos', null],
        ['concorrentes', 'concorrentes concorrencia rivais competidores', null],
        ['resultados', 'resultados desempenho placar funcionou certo semana relatorio', null],
        ['sites em rascunho', 'sites rascunho parados publicar publicados prontos', null],
        ['whatsapp', 'whatsapp zap conector mensagens fila conectado celular', null],
        ['ajuda', 'ajuda comandos sabe fazer funcoes capacidades consegue pode lista opcoes faz ensina', null],
        ['o que voce sabe sobre mim', 'sabe mim memoria lembra preferencias conhece', null],
        ['melhora a voz', 'voz melhor melhorar melhore natural bonita humana robotica robo ruim estranha feia artificial realista aprimorar caprichar arruma ajusta', '/\b(voz|fala|falando|som)\b/u'],
        ['troca a voz', 'troca trocar muda mudar outra diferente proxima voz alterna ouvir escutar testar', '/\bvoz\b/u'],
        ['voz feminina', 'voz feminina mulher moca menina', '/\b(voz|fala)\b/u'],
        ['voz masculina', 'voz masculina homem rapaz', '/\b(voz|fala)\b/u'],
        ['fala mais devagar', 'devagar lento lenta calma pausado devagarinho calmo lentamente', '/\b(fal\w*|voz|ritmo|velocidade|devagar\w*|calm\w*|pausad\w*)\b/u'],
        ['fala mais rapido', 'rapido rapida acelera ligeiro depressa rapidinho agil acelerado', '/\b(fal\w*|voz|ritmo|velocidade)\b/u'],
        ['voz mais grave', 'grave grossa profunda encorpada engrossa engrossar engrosse', null],
        ['voz mais aguda', 'aguda fina afina afinar afine', null],
        ['seja mais direto', 'direto objetivo curto resumido breve enrolacao enrola respostas', null],
        ['seja mais formal', 'formal elegante serio educado mordomo britanico', null],
        ['seja mais descontraido', 'descontraido informal amigo parceiro leve brincalhao animado', null],
        ['fala sempre', 'fala sempre todas respostas alta', '/\bsempre\b/u'],
        ['meus lembretes', 'lembretes agendados avisos marcados', null],
        ['meus atalhos', 'atalhos ensinei aprendeu aprendidos', null],
        ['desfazer', 'desfaz desfazer volta voltar anterior ultima errei reverter', '/\b(desfa\w*|volt\w*|revert\w*|err\w*)\b/u'],
        ['aprovar todas', 'aprova aprovar todas tudo todos', '/\b(todas|todos|tudo)\b/u'],
        ['recusar todas', 'recusa recusar rejeita rejeitar todas tudo todos', '/\b(todas|todos|tudo)\b/u'],
        ['proximo feriado', 'feriado feriados folga proximo chegando vem emenda', null],
        ['gera uma senha forte', 'senha forte gerar segura', '/\bsenha\b/u'],
        ['que horas sao', 'horas hora relogio', null],
        ['liga a voz', 'liga ativa voz falar volta', '/\bvoz\b/u'],
        ['desliga a voz', 'desliga silencio voz cala mudo', '/\b(voz|cal\w*|mudo|silencio)\b/u'],
    ];
    foreach (jp_telas() as $link => [$rot, $re]) {
        $alias = explode('|', preg_replace('/\([^)]*\)\??/u', '', $re));
        $b[] = ['abrir ' . trim($alias[0]), implode(' ', $alias) . ' ' . jarvis_normalizar($rot) . $navPal, $nav];
    }
    foreach (['piloto' => 'piloto automatico prospeccao', 'radar' => 'radar tendencias', 'relatorio' => 'relatorio semanal', 'ia' => 'ia inteligencia artificial'] as $k => $kw) {
        $b[] = ['liga o ' . $k, $kw, $liga];
        $b[] = ['desliga o ' . $k, $kw, $desliga];
    }
    return $b;
}

// compara a frase com o banco; devolve [[pontos, frase], ...] do melhor para o pior
function je_parecidos($n) {
    $q = je_tokens($n); if (!$q) return [];
    $banco = je_banco();
    // quantas intenções usam cada radical (palavra comum vale menos)
    static $df = null, $toks = null;
    if ($df === null) {
        $df = []; $toks = [];
        foreach ($banco as $i => $e) { $toks[$i] = je_tokens($e[1] . ' ' . $e[0]); foreach ($toks[$i] as $t) $df[$t] = ($df[$t] ?? 0) + 1; }
    }
    $peso = function ($t) use ($df) {
        if (preg_match('/^\d+$/', $t)) return 0.3;
        $d = 0; foreach ($df as $k => $v) if (je_bate($t, $k)) $d = max($d, $v);
        return $d ? 1 / sqrt(1 + $d) : 1.0; // palavra desconhecida pesa: se o pedido tem muito do que não conheço, a nota cai
    };
    $pesos = array_map($peso, $q); $total = array_sum($pesos);
    $res = [];
    foreach ($banco as $i => $e) {
        if ($e[2] && !preg_match($e[2], $n)) continue;
        $ganho = 0; $acertos = 0;
        foreach ($q as $j => $t) foreach ($toks[$i] as $k) if (je_bate($t, $k)) { $ganho += $pesos[$j]; $acertos++; break; }
        if (!$acertos) continue;
        $res[] = [round($ganho / $total, 3) + $acertos * 0.001, $e[0]];
    }
    usort($res, fn($a, $b) => $b[0] <=> $a[0]);
    return $res;
}

// Ponto de entrada: devolve [intencao, resposta] ou null (aí vai para a IA / resposta honesta)
function je_entender($norm, $orig) {
    $t = jarvis_perfil()['tratamento'];
    $limpa = je_limpar($norm); $n2 = je_sinonimos($limpa);
    $guarda = null;
    if ($n2 !== '' && $n2 !== $norm) {
        $rt = jarvis_rotear($n2, $n2 === $limpa ? $orig : $n2);
        if ($rt && empty($rt[1]['nao_achei'])) return [$rt[0], $rt[1] + ['entendido_como' => $n2]];
        $guarda = $rt;
    }
    $p = je_parecidos(trim($limpa . ' ' . $n2)); // a frase limpa guarda o verbo ("mostra", "leva"); a reescrita traz os sinônimos
    if ($p) {
        [$nota, $frase] = $p[0];
        $segunda = 0; foreach (array_slice($p, 1) as $x) if ($x[1] !== $frase) { $segunda = $x[0]; break; }
        if ($nota >= 0.7 && $nota - $segunda >= 0.12) {
            $rt = jarvis_rotear(jarvis_normalizar($frase), $frase);
            if ($rt) return [$rt[0], $rt[1] + ['entendido_como' => $frase]];
        }
        if ($guarda) return $guarda;
        if ($nota >= 0.45) {
            $outras = []; foreach (array_slice($p, 1) as $x) if ($x[1] !== $frase && $x[0] >= 0.35 && count($outras) < 2) $outras[] = '"' . $x[1] . '"';
            $perg = 'Você quis dizer "' . $frase . '"?';
            return ['sugestao', ['texto' => "Acho que entendi, $t, mas quero ter certeza. $perg" . ($outras ? ' Se não for, pode ser ' . implode(' ou ', $outras) . '.' : ''),
                'falar' => "Acho que entendi, $t.", // a pergunta entra sozinha no fim da fala
                'seguir' => ['pergunta' => $perg, 'comando' => $frase, 'aprender' => mb_substr(rtrim($norm, ' ?!.'), 0, 120)]]];
        }
    }
    return $guarda;
}

// "sim" para "Você quis dizer…?": guarda a frase como atalho, para entender direto da próxima vez
function je_aprender($gatilho, $comando) {
    $gatilho = trim((string)$gatilho); $comando = trim((string)$comando);
    if ($gatilho === '' || $comando === '' || mb_strlen($gatilho) > 120 || $gatilho === jarvis_normalizar($comando)) return;
    $lista = jp_atalhos();
    foreach ($lista as $a) if (($a['gatilho'] ?? '') === $gatilho) return;
    $lista[] = ['gatilho' => $gatilho, 'tipo' => 'comando', 'valor' => $comando, 'aprendido' => true];
    set_config('jarvis_atalhos', json_encode(array_slice($lista, -100), JSON_UNESCAPED_UNICODE));
}
