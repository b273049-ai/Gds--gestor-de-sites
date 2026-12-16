<?php
// ============================================================
// SISTEMA DE FECHAMENTO DA PROSPECÇÃO (migração 69 — decisões do dono em 2026-12-16)
// O que a leitura das conversas reais mostrou e o que este arquivo resolve:
//   1. Verdade do funil: robô de atendimento ("agradecemos o contato", menus "digite 1") contava como resposta.
//      Agora cada mensagem recebida tem um tipo (pessoa | robo | audio | midia) e só pessoa/áudio contam.
//      "Fechado" só existe com pagamento confirmado (pf_ao_pagar, chamado na baixa).
//   2. Leitor + estrategista: cada lead que respondeu ganha uma SITUAÇÃO lida da conversa (pediu preço,
//      precisa falar com o marido, já paga app, vou pensar, não abre link…) e a resposta é um MODELO fixo
//      escrito para aquela situação. Nada de preço, promessa ou desconto inventado pela IA.
//   3. Preço padronizado: R$ 1.000 de criação + R$ 149,90/mês (pisos centrais), enviado na hora com o link
//      de aceite (proposta rápida, sem IA) e a frase que mais funcionou nas conversas do dono.
//   4. Teste de 7 dias de verdade: aceitou → o site entra no ar, a cobrança vence no 7º dia; sem pagamento
//      o site sai do ar sozinho (e volta sozinho se pagar).
//   5. Anti-robô insistente e seguro: quando só um robô responde, troca de caminho (pede o responsável,
//      tenta outro dia/hora, vai para a lista de ligação/Instagram do dono). Nunca duas mensagens nossas
//      seguidas sem resposta de uma pessoa, exceto UMA reativação estratégica por lead parado.
// Áudio: o conector baixa os áudios dos leads (audio_de) e a IA transcreve (dentro do teto mensal de IA).
// ============================================================
require_once __DIR__ . '/prospeccao_piloto.php';
require_once __DIR__ . '/comercial_politica.php';
require_once __DIR__ . '/comercial_pisos.php';

const PF_TIPOS = ['pessoa', 'robo', 'audio', 'midia'];

// Situações que o leitor reconhece: rótulo para o painel, o que fazer e em quantos dias voltar a falar.
// acao: responder (modelo automático) | dono (vai para a lista do dono) | parar (sai da prospecção) | aguardar
const PF_SITUACOES = [
    'pediu_preco'   => ['rotulo' => 'Perguntou o preço',              'acao' => 'responder'],
    'positivo'      => ['rotulo' => 'Gostou / quer',                  'acao' => 'responder'],
    'pediu_link'    => ['rotulo' => 'Pediu para ver',                 'acao' => 'responder'],
    'inclui'        => ['rotulo' => 'Quer saber o que vem incluído',  'acao' => 'responder'],
    'quem_e'        => ['rotulo' => 'Quer saber quem é',              'acao' => 'responder'],
    'decisor_outro' => ['rotulo' => 'Precisa falar com outra pessoa', 'acao' => 'responder'],
    'ja_tem_app'    => ['rotulo' => 'Já paga um app ou sistema',      'acao' => 'responder'],
    'ja_tem_site'   => ['rotulo' => 'Já tem site',                    'acao' => 'responder'],
    'caro'          => ['rotulo' => 'Achou caro',                     'acao' => 'responder'],
    'gratis'        => ['rotulo' => 'Só se for sem pagar',            'acao' => 'responder'],
    'vou_pensar'    => ['rotulo' => 'Vai pensar',                     'acao' => 'responder'],
    'agora_nao'     => ['rotulo' => 'Agora não / sem tempo',          'acao' => 'responder'],
    'nao_abre_link' => ['rotulo' => 'Desconfia / não abre link',      'acao' => 'responder'],
    'fotos'         => ['rotulo' => 'Reclamou das fotos',             'acao' => 'dono'],
    'fechar'        => ['rotulo' => 'Quer fechar 💰',                 'acao' => 'responder'],
    'encerrou'      => ['rotulo' => 'Encerrou o negócio',             'acao' => 'parar'],
    'nao_quer'      => ['rotulo' => 'Não quer',                       'acao' => 'parar'],
    'so_robo'       => ['rotulo' => 'Só respondeu um robô',           'acao' => 'aguardar'],
    'audio'         => ['rotulo' => 'Mandou áudio',                   'acao' => 'dono'],
    'outro'         => ['rotulo' => 'Outro assunto',                  'acao' => 'dono'],
];

// ---------- 1. Tipo da mensagem recebida ----------
function pf_eh_robo($texto) {
    $t = mb_strtolower(trim((string)$texto));
    if ($t === '') return false;
    // Menus numerados ("1 - Agendar", "1️⃣ Orçamento", "Digite 2") são sempre robô
    if (preg_match_all('/(^|\n)\s*(\d{1,2}\s*[-–.)]|\d\x{FE0F}?\x{20E3})/u', $t) >= 2) return true;
    $fortes = '/mensagem autom[aá]tica|resposta autom[aá]tica|n[aã]o estamos dispon[ií]veis|fora do (nosso )?hor[aá]rio|nosso hor[aá]rio de (atendimento|funcionamento)'
        . '|hor[aá]rio de atendimento|agradece(mos)? (o|a|pelo|pela|seu|sua) (seu |sua )?(contato|mensagem)|obrigad[oa] (por|pelo) (entrar em )?contato'
        . '|em breve (retornaremos|responderemos|entraremos|um de nossos|voc[eê] ser[aá])|retornaremos (o mais breve|assim que|em breve)|logo (retornaremos|responderemos)'
        . '|assim que poss[ií]vel (retornaremos|responderemos)|seja bem[- ]vind[oa]|como (posso|podemos) (te )?ajud[aá]-?lo|digite (o n[uú]mero|a op[cç][aã]o|\d)'
        . '|escolha (uma|a) op[cç][aã]o|selecione (uma|a) op[cç][aã]o|data da festa:|nome do aniversariante|cep:|endere[cç]o de entrega:'
        . '|aguarde (um momento|que (j[aá] )?(vamos|iremos))|nossa equipe (ir[aá]|vai) (te )?(atender|responder)|atendimento (virtual|automatizado)/u';
    if (!preg_match($fortes, $t)) return false;
    // "Obrigado pelo contato, quanto custa?" é pessoa: pergunta dirigida a nós vence o padrão de robô
    if (preg_match('/quanto|pre[cç]o|valor|interess|quero|gostei|n[aã]o (quero|preciso)|quem [eé] voc/u', $t) && mb_strlen($t) < 220) return false;
    return true;
}

function pf_tipo_msg($texto) {
    $t = trim((string)$texto);
    if (preg_match('/^\[[aá]udio\]/iu', $t)) return 'audio';
    if (preg_match('/^\[(imagem|v[ií]deo|figurinha|documento|contato|localiza[cç][aã]o)\]$/iu', $t)) return 'midia';
    return pf_eh_robo($t) ? 'robo' : 'pessoa';
}

// ---------- 2. Situação da conversa ----------
// Lê as últimas mensagens de PESSOA (o robô não conta) e devolve a situação mais forte.
function pf_situacao_texto($texto) {
    $t = mb_strtolower((string)$texto);
    if (trim($t) === '') return 'outro';
    $regras = [
        'encerrou'      => '/encerr(amos|ei|ou)|fech(amos|ei) (a loja|o (sal[aã]o|com[eé]rcio|neg[oó]cio|estabelecimento))|n[aã]o (trabalho|trabalhamos|atuo|atuamos) mais|paramos (de funcionar|as atividades)/u',
        'nao_quer'      => '/n[aã]o (tenho|temos) interesse|sem interesse|n[aã]o (quero|queremos|preciso|precisamos)\b|n[aã]o,? obrigad|dispenso|pode (me )?tirar|para de (me )?mandar/u',
        'fotos'         => '/(minhas?|nossas?) fotos|usou (a|as) fotos?|us(ar|aram|ou) (minha|nossa) (imagem|foto|marca)|autoriz(ei|ou|a[cç][aã]o)|direito de imagem/u',
        'fechar'        => '/pode (fazer|criar|colocar no ar|deixar no ar)|vamos fazer|bora fazer|quero (o site|fechar|contratar)|fechado!?$|aceito|manda o pix|como (eu )?pago|qual (o|a) (pix|chave)/u',
        'pediu_preco'   => '/quanto (custa|[eé]|fica|sai|cobra)|qual (o|é o) (valor|pre[cç]o)|pre[cç]o|valor|mensalidade|or[cç]amento|tabela/u',
        'decisor_outro' => '/(meu|minha) (marido|esposa|mulher|s[oó]ci[oa]|chefe|patr[aã]o|gerente|dono|dona|filh[oa])|falar com (o|a) (respons[aá]vel|dono|dona|s[oó]ci)|n[aã]o sou (o|a) (dono|dona|respons[aá]vel)|vou mostrar (pr|para)/u',
        'ja_tem_app'    => '/(j[aá] )?(pago|uso|usamos|tenho|temos) (um |o )?(app|aplicativo|sistema|plataforma|trinks|booksy|avec|agenda online)|trinks|booksy|ifood|goomer|anota ai|cardápio digital/u',
        'ja_tem_site'   => '/j[aá] (tenho|temos|possuo|possu[ií]mos) (um |o )?site|nosso site|meu site [eé]/u',
        'caro'          => '/caro|muito dinheiro|n[aã]o (tenho|temos) (como|condi[cç][aã]o|dinheiro|verba)|fora do (meu )?or[cç]amento|apertad|sem grana/u',
        'gratis'        => '/(de )?gr[aá]tis|sem (pagar|custo)|de gra[cç]a|se for (de )?gr[aá]tis|n[aã]o vou pagar/u',
        'nao_abre_link' => '/n[aã]o (abro|abrimos|clico|clicamos) (em )?link|golpe|[eé] (confi[aá]vel|seguro)|como (eu )?sei que|desconfi|v[ií]rus/u',
        'quem_e'        => '/quem ([eé]|fala|s[aã]o)|de onde (voc[eê]|vc|[eé])|qual (empresa|o nome)|como conseguiu (meu|o) n[uú]mero/u',
        'vou_pensar'    => '/vou pensar|vou ver|vamos ver|vou analisar|depois (eu )?(te )?(falo|vejo|respondo|retorno)|qualquer coisa (eu )?(te )?(chamo|falo)/u',
        'agora_nao'     => '/agora n[aã]o|sem tempo|ocupad|corrido|m[eê]s que vem|ano que vem|outra hora|n[aã]o [eé] o momento|mais pra frente/u',
        'inclui'        => '/o que (vem|tem|inclui)|como funciona|tem agendamento|faz o qu[eê]|serve pra qu[eê]|o que [eé] isso/u',
        'pediu_link'    => '/manda|envia|pode mandar|link|quero ver|mostra/u',
        'positivo'      => '/gostei|lindo|ficou (bom|[oó]timo|top|show|legal|massa)|interess|quero|top|show|perfeito|maravilh|parab[eé]ns|sim\b|pode\b|bacana|legal/u',
    ];
    foreach ($regras as $sit => $re) if (preg_match($re, $t)) return $sit;
    return 'outro';
}

// Situação do lead pela conversa: a mensagem de pessoa mais recente manda; áudio sem transcrição vira 'audio'.
function pf_situacao_lead($leadId) {
    global $pdo;
    $st = $pdo->prepare("SELECT texto, tipo FROM prospect_conversa WHERE prospect_id=? AND direcao='in' ORDER BY criado_em DESC, id DESC LIMIT 6");
    $st->execute([(int)$leadId]);
    $msgs = $st->fetchAll();
    $humanas = [];
    foreach ($msgs as $m) {
        $tipo = $m['tipo'] ?: pf_tipo_msg($m['texto']);
        if ($tipo === 'pessoa') $humanas[] = $m['texto'];
        elseif ($tipo === 'audio') {
            $tx = trim(preg_replace('/^\[[aá]udio\]\s*/iu', '', (string)$m['texto']));
            if ($tx === '') { if (!$humanas) return 'audio'; } else $humanas[] = $tx;
        }
        if (count($humanas) >= 3) break;
    }
    if (!$humanas) return $msgs ? 'so_robo' : 'outro';
    // A última mensagem decide; se ela não diz nada ("ok", "?"), olha as anteriores
    foreach ($humanas as $h) { $s = pf_situacao_texto($h); if ($s !== 'outro') return $s; }
    return 'outro';
}

// ---------- 3. Oferta oficial ----------
function pf_teste_dias() { return max(0, min(14, (int)get_config('pf_teste_dias', '7'))); }

function pf_oferta($p = []) {
    $cri = max(GDS_PISO_CRIACAO, (float)str_replace(',', '.', (string)get_config('prosp_oferta_valor', '1000')) ?: 1000);
    $men = max(GDS_PISO_MENSAL, (float)str_replace(',', '.', (string)get_config('pf_oferta_mensal', '149.90')) ?: 149.90);
    // Preço que o dono definiu para o lead (com piso ou exceção autorizada) tem prioridade
    if ($p && com_preco_lead($p) !== null && com_preco_lead_no_piso($p)) {
        if (isset($p['preco_criacao']) && $p['preco_criacao'] !== null && $p['preco_criacao'] !== '') $cri = (float)$p['preco_criacao'];
        if (isset($p['preco_mensal']) && $p['preco_mensal'] !== null && $p['preco_mensal'] !== '') $men = (float)$p['preco_mensal'];
    }
    return ['criacao' => round($cri, 2), 'mensal' => round($men, 2), 'teste_dias' => pf_teste_dias(),
            'texto' => ($cri > 0 ? 'criação do site por ' . com_dinheiro($cri) . ' e depois ' : '') . com_dinheiro($men) . ' por mês'];
}

// Proposta rápida (sem IA): uma por lead, reaproveitada enquanto não for aceita. Devolve o link público.
function pf_proposta_rapida($p) {
    global $pdo;
    $o = pf_oferta($p);
    try {
        $st = $pdo->prepare("SELECT token FROM comercial_propostas WHERE prospect_id=? AND aceita_em IS NULL AND conteudo LIKE '%\"rapida\":true%' ORDER BY id DESC LIMIT 1");
        $st->execute([(int)$p['id']]);
        $token = (string)$st->fetchColumn();
        if ($token === '') {
            $token = bin2hex(random_bytes(12));
            $c = [
                'rapida' => true,
                'empresa' => ['nome' => $p['nome'], 'categoria' => $p['categoria'] ?? '', 'cidade' => $p['cidade'] ?? '', 'nota' => $p['nota'] ?? null, 'avaliacoes' => $p['avaliacoes'] ?? null, 'tem_site' => !empty($p['site'])],
                'plano' => ['nome' => 'Site completo', 'valor' => $o['mensal'], 'ciclo' => 'mensal'],
                'criacao' => $o['criacao'], 'teste_dias' => $o['teste_dias'],
                'solucao' => 'Um lugar só para o seu negócio: site com o seu nome no Google, ' . com_inclui_txt() . '.',
                'entregas' => ['Site no ar com o nome, as fotos e os serviços de vocês', 'Agenda ou pedidos online, com confirmação e lembrete no WhatsApp', 'Painel para vocês mesmos mudarem preços, fotos e horários', 'Suporte pelo WhatsApp'],
                'como_funciona' => $o['teste_dias'] > 0
                    ? ['Você aceita aqui embaixo', 'O site entra no ar e você usa ' . $o['teste_dias'] . ' dias sem pagar', 'Gostou? Paga a criação e a 1ª mensalidade pelo link (Pix, cartão ou boleto)', 'Não gostou? É só avisar e ele sai do ar, sem custo']
                    : ['Você aceita aqui embaixo', 'Paga a criação e a 1ª mensalidade pelo link (Pix, cartão ou boleto)', 'O site entra no ar'],
                'previa' => prosp_link_previa($p),
                'proximo_passo' => $o['teste_dias'] > 0 ? 'Os ' . $o['teste_dias'] . ' primeiros dias são no ar, sem pagar nada.' : '',
            ];
            $pdo->prepare("INSERT INTO comercial_propostas (prospect_id, token, titulo, conteudo, valor) VALUES (?,?,?,?,?)")
                ->execute([(int)$p['id'], $token, mb_substr('Site profissional para ' . $p['nome'], 0, 200), json_encode($c, JSON_UNESCAPED_UNICODE), $o['mensal']]);
        }
        try { $pdo->prepare("UPDATE prospects SET proposta_token=? WHERE id=?")->execute([$token, (int)$p['id']]); } catch (PDOException $e) {}
        return prosp_url_base() . '/site/proposta.php?t=' . $token;
    } catch (Throwable $e) {
        error_log('GDS proposta rápida: ' . mb_substr($e->getMessage(), 0, 200));
        return null;
    }
}

// ---------- 4. Mensagens estratégicas (modelos fixos por situação) ----------
function pf_mensagem($p, $situacao) {
    $o = pf_oferta($p);
    $marca = com_marca();
    $resp = com_responsavel();
    $previa = prosp_link_previa($p);
    $ola = com_ja_se_apresentou($p) ? '' : "Oi! Aqui é a assistente virtual da $marca. ";
    $teste = $o['teste_dias'] > 0 ? "E você testa {$o['teste_dias']} dias com o site no ar sem pagar nada: se não gostar, não paga." : '';
    $precisaLink = in_array($situacao, ['pediu_preco', 'positivo', 'fechar', 'decisor_outro', 'gratis', 'caro'], true);
    $proposta = $precisaLink ? pf_proposta_rapida($p) : null;
    if ($precisaLink && !$proposta) $proposta = $previa;
    $pergunta = 'Posso deixar o seu no ar hoje?';
    $n = $p['nome'];
    $txt = match ($situacao) {
        'pediu_preco' => $ola . "Para a $n: {$o['texto']}, já com " . com_inclui_txt() . ". $teste\nTodos os detalhes e o aceite estão aqui: $proposta\n$pergunta",
        'positivo', 'fechar' => $ola . "Que bom que gostou! Para ficar com ele: {$o['texto']}. $teste\nÉ só aceitar aqui: $proposta\n$pergunta",
        'pediu_link' => $ola . "Claro! Aqui está o site que montei com o nome de vocês: $previa\nMontei só para você ver, nada foi publicado. Me conta o que achou?",
        'inclui' => $ola . 'Já vem com ' . com_inclui_txt() . ". Tudo num lugar só, no seu nome. Dá uma olhada em como fica o de vocês: $previa\nQuer saber o valor?",
        'quem_e' => "Oi! Aqui é a assistente virtual da $marca" . ($resp !== 'o responsável' ? ", eu ajudo $resp no atendimento" : '') . ". A gente monta sites com agenda e WhatsApp para negócios da região, e preparei uma demonstração com o nome de vocês: $previa\nSe preferir conferir antes, é só procurar \"$marca\" no Google ou no Instagram.",
        'decisor_outro' => "Claro, faz todo sentido decidir junto! Para facilitar, aqui está um resumo com o valor e o que vem incluído, é só encaminhar: $proposta\n" . ($teste ? "$teste\n" : '') . "Se ajudar, $resp explica numa ligação rápida. Qual horário fica bom?",
        'ja_tem_app' => "Entendi! A ideia é justamente juntar tudo num lugar só: site com o seu nome no Google, agenda online e confirmação no WhatsApp, sem depender de app de terceiro. " . ($teste ? "Dá para testar {$o['teste_dias']} dias no ar sem pagar e comparar com o que você usa hoje. " : '') . 'Quer que eu deixe o seu pronto para você ver funcionando?',
        'ja_tem_site' => "Que ótimo que já têm! Muita gente nos procura para somar agenda online e confirmação automática no WhatsApp ao que já tem. Se um dia quiser comparar, a demonstração com o nome de vocês fica aqui: $previa\nSucesso por aí!",
        'caro' => 'Entendo. Fazendo a conta: ' . com_dinheiro($o['mensal']) . ' por mês dá uns ' . com_dinheiro($o['mensal'] / 30) . " por dia, menos que um cliente que deixa de marcar por não achar vocês. " . ($teste ? "E os {$o['teste_dias']} primeiros dias são no ar sem pagar, para você ver se compensa: $proposta" : "Os detalhes estão aqui: $proposta") . "\nQuer testar?",
        'gratis' => ($teste ? "Pode sim: os {$o['teste_dias']} primeiros dias são de graça, com o site no ar de verdade. Se gostar, aí sim vem a criação e a mensalidade ({$o['texto']}); se não gostar, é só avisar e ele sai do ar, sem custo. Aqui estão os detalhes: $proposta\n$pergunta"
                                 : "O valor é {$o['texto']}. Os detalhes estão aqui: $proposta"),
        'vou_pensar' => 'Claro, pensa com calma! Só para ajudar: ' . ($teste ? "você testa {$o['teste_dias']} dias no ar sem pagar nada, e se não fizer diferença, não paga. " : '') . 'Quer que eu já deixe pronto para você ver funcionando?',
        'agora_nao' => 'Tranquilo! Te chamo daqui a uns dias, pode ser? 🙂',
        'nao_abre_link' => "Super entendo, tem muito golpe por aí. Não precisa abrir nada: procure \"$marca\" no Google ou no Instagram para conferir quem somos. Se preferir, $resp te liga rapidinho para explicar. Pode ser?",
        'encerrou' => 'Poxa, sinto muito! Obrigado por responder e boa sorte nos próximos passos 🙏',
        default => null,
    };
    return $txt === null ? null : preg_replace("/ +\n|\n{2,}/u", "\n", trim(preg_replace('/  +/u', ' ', $txt)));
}

// Reativação: UMA mensagem por lead que respondeu e a conversa morreu. Usa a situação que ele deixou.
function pf_mensagem_reativar($p, $situacao) {
    $o = pf_oferta($p);
    $previa = prosp_link_previa($p);
    $teste = $o['teste_dias'] > 0 ? " Você testa {$o['teste_dias']} dias no ar sem pagar nada." : '';
    return match ($situacao) {
        'pediu_preco', 'caro', 'gratis' => "Oi! Desculpa, fiquei te devendo o valor certinho: {$o['texto']}, já com " . com_inclui_txt() . ".$teste\nOs detalhes estão aqui: " . (pf_proposta_rapida($p) ?: $previa) . "\nPosso deixar o seu no ar?",
        'decisor_outro' => 'Oi! Conseguiu mostrar a demonstração para quem decide aí?' . $teste . ' Se quiserem, ' . com_responsavel() . ' explica numa ligação rápida.',
        'vou_pensar', 'positivo', 'pediu_link', 'inclui', 'fechar' => "Oi! Passando para saber se deu para ver o site de vocês: $previa$teste\nPosso deixar ele no ar?",
        'ja_tem_app' => 'Oi! Lembrei de vocês: o nosso junta site, agenda e WhatsApp num lugar só, no nome de vocês.' . $teste . ' Quer ver funcionando?',
        default => null,
    };
}

// ---------- 5. Leitura e resposta (chamada pelo prosp_analisar_resposta) ----------
// Devolve ['situacao','texto'|null,'acao'] e grava a situação no lead.
function pf_estrategia($p) {
    global $pdo;
    $sit = pf_situacao_lead((int)$p['id']);
    $def = PF_SITUACOES[$sit] ?? PF_SITUACOES['outro'];
    $txt = $def['acao'] === 'responder' || $def['acao'] === 'parar' ? pf_mensagem($p, $sit) : null;
    try { $pdo->prepare("UPDATE prospects SET situacao=?, situacao_em=NOW() WHERE id=?")->execute([$sit, (int)$p['id']]); } catch (PDOException $e) {}
    return ['situacao' => $sit, 'texto' => $txt, 'acao' => $def['acao'], 'rotulo' => $def['rotulo']];
}

// Situação do leitor → intenção antiga do piloto (o resto do sistema e o Cérebro usam PROSP_INTENCOES)
function pf_intencao_de($sit) {
    return ['pediu_preco' => 'preco', 'positivo' => 'interessado', 'pediu_link' => 'link', 'inclui' => 'inclui', 'quem_e' => 'quem', 'fechar' => 'fechar',
            'decisor_outro' => 'duvida', 'ja_tem_app' => 'ja_tenho', 'ja_tem_site' => 'ja_tenho', 'caro' => 'duvida', 'gratis' => 'duvida', 'vou_pensar' => 'sem_tempo',
            'agora_nao' => 'sem_tempo', 'nao_abre_link' => 'duvida', 'encerrou' => 'nao_quer', 'nao_quer' => 'nao_quer'][$sit] ?? 'outro';
}

// Efeitos no lead depois de enviar a estratégia
function pf_aplicar_efeitos($p, $sit, $enviou) {
    global $pdo;
    $id = (int)$p['id'];
    try {
        if ($enviou) $pdo->prepare("UPDATE prospects SET estrategia=?, estrategia_em=NOW() WHERE id=?")->execute([$sit, $id]);
        if (in_array($sit, ['pediu_preco', 'positivo', 'fechar', 'gratis', 'caro'], true) && $enviou)
            $pdo->prepare("UPDATE prospects SET preco_enviado_em=COALESCE(preco_enviado_em, NOW()) WHERE id=?")->execute([$id]);
        if ($sit === 'encerrou') $pdo->prepare("UPDATE prospects SET status='descartado', proximo_contato=NULL WHERE id=?")->execute([$id]);
        elseif ($sit === 'agora_nao' || $sit === 'vou_pensar') $pdo->prepare("UPDATE prospects SET proximo_contato=CURRENT_DATE + 5 WHERE id=?")->execute([$id]);
        elseif ($sit === 'ja_tem_site') $pdo->prepare("UPDATE prospects SET proximo_contato=NULL WHERE id=?")->execute([$id]);
    } catch (PDOException $e) { error_log('GDS fechamento efeitos: ' . mb_substr($e->getMessage(), 0, 200)); }
    // Situações que pedem o dono: ligação (desconfiança, decisor) ou cuidado (fotos)
    if (in_array($sit, ['nao_abre_link', 'decisor_outro', 'fotos', 'audio', 'fechar'], true)) pf_tarefa_dono($p, $sit);
}

// Lista do dono (fila única do Cérebro): ligar, mandar direct no Instagram, cuidar das fotos
function pf_tarefa_dono($p, $motivo) {
    try {
        require_once __DIR__ . '/cerebro_nucleo.php';
        if (!function_exists('cerebro_tarefa_criar')) return;
        $nome = mb_strimwidth((string)$p['nome'], 0, 70, '…');
        [$tipo, $titulo] = match ($motivo) {
            'fotos' => ['fotos_lead', "Responder $nome sobre as fotos (ofereça apagar a demonstração)"],
            'audio' => ['ouvir_audio', "Ouvir o áudio de $nome e responder"],
            'fechar' => ['fechar_venda', "💰 $nome quer fechar: confirme e mande o link de pagamento"],
            'instagram' => ['instagram_direct', "Mandar direct no Instagram para $nome (o WhatsApp só tem robô)"],
            'ligar_robo' => ['ligar_lead', "Ligar para $nome (o WhatsApp só tem robô) — roteiro na tarefa"],
            default => ['ligar_lead', "Ligar para $nome — " . (PF_SITUACOES[$motivo]['rotulo'] ?? 'conversa parada')],
        };
        cerebro_tarefa_criar($tipo, $titulo, ['destino' => 'dono', 'area' => 'comercial', 'chave' => 'pf:' . $motivo . ':' . (int)$p['id'], 'origem' => 'cerebro', 'ajuste' => $motivo === 'fechar' ? 30 : 10,
            'dados' => ['prospect_id' => (int)$p['id'], 'roteiro' => pf_roteiro_ligacao($p, $motivo), 'instagram' => (string)($p['instagram'] ?? '')]]);
    } catch (Throwable $e) {}
}

function pf_roteiro_ligacao($p, $motivo) {
    $o = pf_oferta($p);
    return "1) \"Oi, aqui é " . com_responsavel() . ' da ' . com_marca() . ". Montei um site de demonstração para a {$p['nome']}, posso te mostrar em 1 minuto?\"\n"
        . "2) Mostre a prévia: " . prosp_link_previa($p) . "\n"
        . "3) Valor: {$o['texto']}" . ($o['teste_dias'] > 0 ? "; {$o['teste_dias']} dias no ar sem pagar" : '') . ".\n"
        . "4) Feche com: \"Posso deixar o seu no ar hoje?\"";
}

// ---------- 6. Áudio dos leads ----------
// Números de leads em conversa ativa (últimos 14 dias) cujo áudio o conector deve baixar
function pf_audio_de($limite = 60) {
    global $pdo;
    if (get_config('pf_transcrever', '1') !== '1') return [];
    try {
        $st = $pdo->query("SELECT regexp_replace(whatsapp, '\\D', '', 'g') FROM prospects WHERE COALESCE(whatsapp,'') <> '' AND optout_em IS NULL
            AND status NOT IN ('descartado','fechado') AND GREATEST(ultimo_envio_em, ultima_resposta_em) > NOW() - INTERVAL '14 days'
            ORDER BY GREATEST(ultimo_envio_em, ultima_resposta_em) DESC NULLS LAST LIMIT " . (int)$limite);
        $nums = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $n) {
            if (strlen($n) <= 11) $n = '55' . $n;
            $nums[] = $n;
            // O WhatsApp às vezes identifica o celular sem o 9 da frente (ou com ele): manda as duas formas
            if (strlen($n) === 13 && $n[4] === '9') $nums[] = substr($n, 0, 4) . substr($n, 5);
            elseif (strlen($n) === 12) $nums[] = substr($n, 0, 4) . '9' . substr($n, 4);
        }
        return array_values(array_unique($nums));
    } catch (PDOException $e) { return []; }
}

// Guarda o áudio recebido nesta requisição para transcrever depois de responder ao conector
function pf_guardar_audio($leadId, $waId, $base64, $mime) {
    if ($base64 === '' || strlen($base64) > 4 * 1024 * 1024) return;
    $GLOBALS['pf_audios'][(int)$leadId][] = ['wa_id' => (string)$waId, 'b64' => $base64, 'mime' => (string)$mime];
}

// Transcreve os áudios guardados do lead e troca "[áudio]" pelo texto na conversa
function pf_transcrever_lead($leadId) {
    global $pdo;
    $lista = $GLOBALS['pf_audios'][(int)$leadId] ?? [];
    unset($GLOBALS['pf_audios'][(int)$leadId]);
    $feitos = 0;
    foreach (array_slice($lista, 0, 3) as $a) {
        $r = ia_transcrever_audio($a['b64'], $a['mime'], 'includes/prospeccao_fechamento-audio');
        if (!$r[0]) { error_log('GDS áudio do lead: ' . mb_substr($r[1], 0, 120)); continue; }
        $txt = '[áudio] ' . mb_substr($r[1], 0, 1900);
        if ($a['wa_id'] !== '') $pdo->prepare("UPDATE prospect_conversa SET texto=? WHERE prospect_id=? AND wa_id=? AND direcao='in'")->execute([$txt, (int)$leadId, mb_substr($a['wa_id'], 0, 120)]);
        else $pdo->prepare("UPDATE prospect_conversa SET texto=? WHERE id=(SELECT id FROM prospect_conversa WHERE prospect_id=? AND direcao='in' AND texto='[áudio]' ORDER BY id DESC LIMIT 1)")->execute([$txt, (int)$leadId]);
        $feitos++;
    }
    return $feitos;
}

// ---------- 7. Teste de 7 dias ----------
// Aceitou a proposta rápida: vira empresa com o site no ar, cobrança (criação + 1ª mensalidade) vence no fim do teste.
function pf_ativar_teste($propostaId) {
    global $pdo;
    $st = $pdo->prepare("SELECT * FROM comercial_propostas WHERE id=? AND aceita_em IS NOT NULL");
    $st->execute([(int)$propostaId]);
    if (!($pr = $st->fetch()) || !$pr['prospect_id']) return ['ok' => false, 'erro' => 'Proposta não aceita.'];
    $c = json_decode((string)$pr['conteudo'], true) ?: [];
    if (empty($c['rapida'])) return ['ok' => false, 'erro' => 'Proposta comum: o dono fecha.'];
    // Uma ativação por proposta (o cron tenta de novo se a página caiu no meio)
    require_once __DIR__ . '/prospeccao_cliente.php';
    $trava = $pdo->prepare("SELECT pg_try_advisory_lock(69, ?)");
    $trava->execute([(int)$propostaId]);
    if (!$trava->fetchColumn()) return ['ok' => false, 'erro' => 'Ativação em andamento.'];
    try { $r = prosp_virar_cliente((int)$pr['prospect_id'], ['publicar' => true]); }
    finally { $pdo->prepare("SELECT pg_advisory_unlock(69, ?)")->execute([(int)$propostaId]); }
    if (empty($r['ok'])) { error_log('GDS teste 7 dias: ' . mb_substr((string)($r['erro'] ?? ''), 0, 200)); return $r; }
    $empId = (int)$r['empresa_id'];
    if (!empty($r['ja_existia'])) return $r;
    $dias = max(1, (int)($c['teste_dias'] ?? pf_teste_dias()) ?: 7);
    $valor = round((float)($c['criacao'] ?? 0) + (float)($c['plano']['valor'] ?? 0), 2);
    try {
        $pdo->prepare("UPDATE empresas SET teste_ate=NOW() + make_interval(days => ?), vencimento=CURRENT_DATE + ?::int WHERE id=?")->execute([$dias, $dias, $empId]);
        $pdo->prepare("INSERT INTO pagamentos_assinaturas (empresa_id, plano_id, valor, vencimento, status) VALUES (?, ?, ?, CURRENT_DATE + ?::int, 'pendente')")
            ->execute([$empId, pf_plano_id($c['plano']['valor'] ?? 0), $valor, $dias]);
    } catch (PDOException $e) { error_log('GDS teste cobrança: ' . mb_substr($e->getMessage(), 0, 200)); }
    $link = null;
    try { require_once __DIR__ . '/mp_assinaturas.php'; if (mp_plat_token() !== '') { $pa = $pdo->prepare("SELECT id FROM pagamentos_assinaturas WHERE empresa_id=? AND status='pendente' ORDER BY id DESC LIMIT 1"); $pa->execute([$empId]); $l = mp_link_assinatura((int)$pa->fetchColumn()); $link = $l['ok'] ? $l['link'] : null; } } catch (Throwable $e) {}
    $st = $pdo->prepare("SELECT * FROM prospects WHERE id=?"); $st->execute([(int)$pr['prospect_id']]);
    if ($p = $st->fetch()) {
        prosp_enviar_plataforma($p, "Pronto, o site da {$p['nome']} está no ar: {$r['url']} 🎉\nSão $dias dias para você usar sem pagar. Para entrar no painel e mudar fotos, preços e horários: " . prosp_url_base() . "/login.php\nE-mail: {$r['email']}\nSenha: {$r['senha']}\n"
            . ($link ? "Se gostar, o pagamento (" . com_dinheiro($valor) . ") é por aqui, até o fim do teste: $link" : 'Qualquer dúvida, é só responder aqui.'), 'prosp_humano', random_int(20, 60));
    }
    prosp_alertar("🎉 {$pr['titulo']}: aceitou e o teste de $dias dias começou. Site: {$r['url']} · cobrança de " . com_dinheiro($valor) . " vence no fim do teste.");
    return $r + ['teste_dias' => $dias, 'valor' => $valor];
}

function pf_plano_id($mensal) {
    global $pdo;
    $id = (int)get_config('pf_plano_id', '0');
    if ($id) return $id;
    try { $st = $pdo->prepare("SELECT id FROM planos WHERE ABS(valor - ?) < 0.01 ORDER BY id LIMIT 1"); $st->execute([(float)$mensal]); return (int)$st->fetchColumn() ?: null; }
    catch (PDOException $e) { return null; }
}

// Cron: lembra 2 dias antes; no fim do teste sem pagamento, o site sai do ar (volta sozinho ao pagar)
function pf_teste_rotina() {
    global $pdo;
    $feito = ['lembretes' => 0, 'encerrados' => 0, 'ativados' => 0];
    try {
        // Aceites que não viraram empresa (a página caiu no meio): ativa agora
        foreach ($pdo->query("SELECT cp.id FROM comercial_propostas cp JOIN prospects p ON p.id=cp.prospect_id WHERE cp.aceita_em IS NOT NULL AND cp.aceita_em > NOW() - INTERVAL '3 days'
                AND cp.conteudo LIKE '%\"rapida\":true%' AND p.empresa_id IS NULL LIMIT 3")->fetchAll(PDO::FETCH_COLUMN) as $pid) {
            if (!empty(pf_ativar_teste((int)$pid)['ok'])) $feito['ativados']++;
        }
        $pagou = "EXISTS (SELECT 1 FROM pagamentos_assinaturas pa WHERE pa.empresa_id=e.id AND pa.status='pago' AND pa.estornado_em IS NULL)";
        $lem = $pdo->query("SELECT e.id, e.nome, e.whatsapp FROM empresas e WHERE e.teste_ate IS NOT NULL AND e.status <> 'suspenso' AND NOT $pagou
            AND e.teste_ate BETWEEN NOW() + INTERVAL '1 day' AND NOW() + INTERVAL '2 days'")->fetchAll();
        foreach ($lem as $e) {
            $chave = 'pf_lembrete_' . (int)$e['id'];
            if (get_config($chave, '') !== '') continue;
            set_config($chave, date('c'));
            pf_avisar_empresa($e, "Oi! O teste do site da {$e['nome']} termina em 2 dias. Para ele continuar no ar, é só pagar pelo link que mandei (ou me pedir um novo). Gostou até aqui?");
            $feito['lembretes']++;
        }
        $fim = $pdo->query("SELECT e.id, e.nome, e.whatsapp FROM empresas e WHERE e.teste_ate IS NOT NULL AND e.teste_ate < NOW() AND e.status NOT IN ('suspenso','cancelado') AND NOT $pagou")->fetchAll();
        foreach ($fim as $e) {
            $pdo->prepare("UPDATE empresas SET status='suspenso' WHERE id=? AND status NOT IN ('suspenso','cancelado')")->execute([$e['id']]);
            if (function_exists('gds_cache_invalidar')) gds_cache_invalidar((int)$e['id']);
            pf_avisar_empresa($e, "O teste do site da {$e['nome']} terminou e ele saiu do ar por enquanto. Está tudo guardado: assim que o pagamento cair, ele volta sozinho. Quer o link de pagamento?");
            prosp_alertar("⏳ Teste de {$e['nome']} terminou sem pagamento: o site saiu do ar (volta sozinho se pagar).");
            $feito['encerrados']++;
        }
    } catch (PDOException $e) { error_log('GDS teste rotina: ' . mb_substr($e->getMessage(), 0, 200)); }
    return $feito;
}

function pf_avisar_empresa($e, $texto) {
    try {
        require_once __DIR__ . '/whatsapp.php';
        if (empty($e['whatsapp'])) return;
        global $pdo;
        $pdo->prepare("INSERT INTO whatsapp_mensagens (empresa_id, telefone, texto, evento, para, status, canal) VALUES (?, ?, ?, 'pf_teste', 'empresa', 'pendente', 'plataforma')")
            ->execute([(int)$e['id'], wa_numero($e['whatsapp']), $texto]);
    } catch (Throwable $ex) { error_log('GDS aviso do teste: ' . mb_substr($ex->getMessage(), 0, 150)); }
}

// Chamado em toda baixa confirmada (mp_depois_da_baixa): só aqui o lead vira "fechado"
function pf_ao_pagar($empresaId) {
    global $pdo;
    try {
        $pdo->prepare("UPDATE empresas SET teste_ate=NULL WHERE id=?")->execute([(int)$empresaId]);
        $pdo->prepare("UPDATE prospects SET status='fechado', status_antes=NULL, proximo_contato=NULL, atualizado_em=NOW() WHERE empresa_id=? AND status <> 'fechado'")->execute([(int)$empresaId]);
    } catch (PDOException $e) { error_log('GDS fechado ao pagar: ' . mb_substr($e->getMessage(), 0, 150)); }
}

// ---------- 8. Anti-robô e reativação (cron, dentro da janela comercial) ----------
// Lead cujo único retorno foi robô e a última mensagem da conversa é do robô (nunca duas nossas seguidas).
// Tentativa 1 (1 dia depois): pede quem cuida. Tentativa 2 (3 dias depois, outro horário): versão curta.
// Depois: lista do dono (ligação com roteiro e, se tiver, direct no Instagram). Para de vez.
function pf_robo_rotina($limite = 5, $ignorarJanela = false) {
    global $pdo;
    if ((!$ignorarJanela && !prosp_janela_aberta()) || get_config('pf_antirobo', '1') !== '1') return 0;
    $feitos = 0;
    try {
        $st = $pdo->query("SELECT p.* FROM prospects p WHERE p.robo_em IS NOT NULL AND p.humano_em IS NULL AND p.optout_em IS NULL AND p.empresa_id IS NULL
            AND p.status NOT IN ('descartado','fechado') AND COALESCE(p.robo_tentativas,0) < 3
            AND p.robo_em < NOW() - (CASE WHEN COALESCE(p.robo_tentativas,0)=0 THEN INTERVAL '20 hours' ELSE INTERVAL '3 days' END)
            AND (SELECT c.direcao FROM prospect_conversa c WHERE c.prospect_id=p.id ORDER BY c.criado_em DESC, c.id DESC LIMIT 1) = 'in'
            AND NOT EXISTS (SELECT 1 FROM whatsapp_mensagens w WHERE w.ref_tipo='prospect' AND w.ref_id=p.id AND w.status='pendente')
            ORDER BY p.robo_em LIMIT " . (int)$limite);
        foreach ($st->fetchAll() as $p) {
            $n = (int)$p['robo_tentativas'];
            if ($n >= 2) {
                pf_tarefa_dono($p, 'ligar_robo');
                if (!empty($p['instagram'])) pf_tarefa_dono($p, 'instagram');
                $pdo->prepare("UPDATE prospects SET robo_tentativas=3 WHERE id=?")->execute([$p['id']]);
                continue;
            }
            $txt = $n === 0
                ? "Oi! Acho que caiu no atendimento automático 🙂 Sou da " . com_marca() . ". Montei uma demonstração de site para a {$p['nome']}. Quem cuida dessa parte aí? Posso mandar para a pessoa certa?"
                : "Oi, {$p['nome']}! Só para não se perder: o site de demonstração de vocês está aqui " . prosp_link_previa($p) . " — se for para outra pessoa, pode encaminhar 🙏";
            if (prosp_enviar_plataforma($p, $txt, 'prosp_cadencia', random_int(30, 600))['ok']) {
                $pdo->prepare("UPDATE prospects SET robo_tentativas=COALESCE(robo_tentativas,0)+1, estrategia='antirobo_" . ($n + 1) . "', estrategia_em=NOW() WHERE id=?")->execute([$p['id']]);
                $feitos++;
            }
        }
    } catch (PDOException $e) { error_log('GDS anti-robô: ' . mb_substr($e->getMessage(), 0, 200)); }
    return $feitos;
}

// Lead que respondeu (pessoa), a conversa morreu há 3+ dias e nunca foi reativado: UMA mensagem pela situação dele.
function pf_reativar_rotina($limite = null, $ignorarJanela = false) {
    global $pdo;
    if ((!$ignorarJanela && !prosp_janela_aberta()) || get_config('pf_reativar', '1') !== '1') return 0;
    $limite = $limite ?? max(0, min(30, (int)get_config('pf_reativar_dia', '8')));
    $hoje = (int)get_config('pf_reativar_hoje_' . date('Ymd'), '0');
    if ($hoje >= $limite) return 0;
    $feitos = 0;
    try {
        $st = $pdo->query("SELECT p.* FROM prospects p WHERE p.humano_em IS NOT NULL AND p.optout_em IS NULL AND p.empresa_id IS NULL
            AND p.status IN ('respondeu','negociando') AND COALESCE(p.estrategia,'') NOT LIKE 'reativ%'
            AND COALESCE(p.situacao,'') IN ('pediu_preco','caro','gratis','decisor_outro','vou_pensar','positivo','pediu_link','inclui','fechar','ja_tem_app')
            AND GREATEST(p.ultima_resposta_em, p.ultimo_envio_em) < NOW() - INTERVAL '3 days'
            AND (p.proximo_contato IS NULL OR p.proximo_contato <= CURRENT_DATE)
            AND NOT EXISTS (SELECT 1 FROM whatsapp_mensagens w WHERE w.ref_tipo='prospect' AND w.ref_id=p.id AND w.status='pendente')
            ORDER BY (p.situacao IN ('pediu_preco','fechar','positivo')) DESC, p.ultima_resposta_em DESC LIMIT " . (int)($limite - $hoje));
        foreach ($st->fetchAll() as $p) {
            if (prosp_humano_assumiu((int)$p['id'], 72)) continue;
            $txt = pf_mensagem_reativar($p, $p['situacao']);
            if (!$txt) continue;
            if (prosp_enviar_plataforma($p, $txt, 'prosp_ia', random_int(30, 900))['ok']) {
                $pdo->prepare("UPDATE prospects SET estrategia=?, estrategia_em=NOW() WHERE id=?")->execute(['reativar_' . $p['situacao'], $p['id']]);
                if (in_array($p['situacao'], ['pediu_preco', 'caro', 'gratis'], true)) $pdo->prepare("UPDATE prospects SET preco_enviado_em=COALESCE(preco_enviado_em, NOW()) WHERE id=?")->execute([$p['id']]);
                $feitos++;
            }
        }
        if ($feitos) set_config('pf_reativar_hoje_' . date('Ymd'), (string)($hoje + $feitos));
    } catch (PDOException $e) { error_log('GDS reativação: ' . mb_substr($e->getMessage(), 0, 200)); }
    return $feitos;
}

// ---------- 9. Reclassificação do histórico (uma vez; reversível por status_antes) ----------
function pf_reclassificar($forcar = false, array $soIds = []) {
    global $pdo;
    if (!$forcar && get_config('pf_reclassificado', '') !== '') return null;
    // $soIds limita a alguns leads (testes). Vazio = todos.
    $ids = implode(',', array_map('intval', $soIds));
    $fp = $ids !== '' ? " AND p.id IN ($ids)" : '';
    $fc = $ids !== '' ? " AND prospect_id IN ($ids)" : '';
    $r = ['mensagens' => 0, 'robo' => 0, 'rebaixados' => 0, 'fechado_falso' => 0, 'situacoes' => 0];
    try {
        $st = $pdo->query("SELECT id, texto FROM prospect_conversa WHERE direcao='in' AND tipo IS NULL$fc ORDER BY id LIMIT 20000");
        $up = $pdo->prepare("UPDATE prospect_conversa SET tipo=? WHERE id=?");
        $pdo->beginTransaction();
        foreach ($st->fetchAll() as $m) { $t = pf_tipo_msg($m['texto']); $up->execute([$t, $m['id']]); $r['mensagens']++; if ($t === 'robo') $r['robo']++; }
        $pdo->exec("UPDATE prospects p SET humano_em = x.h FROM (SELECT prospect_id, MIN(criado_em) h FROM prospect_conversa WHERE direcao='in' AND tipo IN ('pessoa','audio','midia')$fc GROUP BY prospect_id) x WHERE x.prospect_id=p.id AND p.humano_em IS NULL");
        $pdo->exec("UPDATE prospects p SET robo_em = x.r FROM (SELECT prospect_id, MAX(criado_em) r FROM prospect_conversa WHERE direcao='in' AND tipo='robo'$fc GROUP BY prospect_id) x WHERE x.prospect_id=p.id AND p.robo_em IS NULL");
        // Só robô respondeu: não é resposta. Volta para "contatado" (o status anterior fica guardado em status_antes).
        // Lead sem nenhuma mensagem recebida gravada fica como está (não dá para saber quem respondeu).
        $r['rebaixados'] = $pdo->exec("UPDATE prospects p SET status_antes=p.status, status='contatado', situacao='so_robo', situacao_em=NOW()
            WHERE p.status IN ('respondeu','negociando') AND p.humano_em IS NULL AND p.respondeu_em IS NOT NULL AND p.empresa_id IS NULL$fp
            AND EXISTS (SELECT 1 FROM prospect_conversa c WHERE c.prospect_id=p.id AND c.direcao='in')");
        // "Fechado" sem pagamento confirmado não é venda
        $r['fechado_falso'] = $pdo->exec("UPDATE prospects p SET status_antes='fechado', status='negociando' WHERE p.status='fechado'$fp
            AND NOT EXISTS (SELECT 1 FROM pagamentos_assinaturas pa WHERE pa.empresa_id=p.empresa_id AND pa.status='pago' AND pa.estornado_em IS NULL)");
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('GDS reclassificar: ' . mb_substr($e->getMessage(), 0, 200));
        return ['erro' => 'falhou'];
    }
    // Situação de quem conversou de verdade (para a reativação e o painel)
    foreach ($pdo->query("SELECT p.id FROM prospects p WHERE p.humano_em IS NOT NULL AND p.situacao IS NULL$fp LIMIT 3000")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $pdo->prepare("UPDATE prospects SET situacao=?, situacao_em=NOW() WHERE id=?")->execute([pf_situacao_lead((int)$id), $id]);
        $r['situacoes']++;
    }
    if ($ids === '') set_config('pf_reclassificado', json_encode($r + ['em' => date('c')]));
    return $r;
}

// Desfaz a reclassificação (volta o status anterior). Só pelo admin, se algo sair errado.
function pf_desfazer_reclassificacao() {
    global $pdo;
    $n = $pdo->exec("UPDATE prospects SET status=status_antes, status_antes=NULL WHERE status_antes IS NOT NULL");
    set_config('pf_reclassificado', json_encode(['desfeito' => date('c')]));
    return $n;
}

// ---------- 10. Funil verdadeiro (painel, Jarvis, resumo diário) ----------
function pf_funil($dias = 30) {
    global $pdo;
    $d = max(1, min(365, (int)$dias));
    try {
        $f = $pdo->query("SELECT
            COUNT(*) FILTER (WHERE ultimo_envio_em > NOW() - INTERVAL '$d days') contatados,
            COUNT(*) FILTER (WHERE humano_em > NOW() - INTERVAL '$d days') pessoas,
            COUNT(*) FILTER (WHERE robo_em > NOW() - INTERVAL '$d days' AND humano_em IS NULL) so_robo,
            COUNT(*) FILTER (WHERE preco_enviado_em > NOW() - INTERVAL '$d days') preco_enviado,
            COUNT(*) FILTER (WHERE status='negociando' AND humano_em IS NOT NULL) negociando
            FROM prospects")->fetch();
        $f['propostas_aceitas'] = (int)$pdo->query("SELECT COUNT(*) FROM comercial_propostas WHERE aceita_em > NOW() - INTERVAL '$d days'")->fetchColumn();
        $f['em_teste'] = (int)$pdo->query("SELECT COUNT(*) FROM empresas e WHERE teste_ate > NOW() AND NOT EXISTS (SELECT 1 FROM pagamentos_assinaturas pa WHERE pa.empresa_id=e.id AND pa.status='pago' AND pa.estornado_em IS NULL)")->fetchColumn();
        $f['pagaram'] = (int)$pdo->query("SELECT COUNT(DISTINCT p.id) FROM prospects p JOIN pagamentos_assinaturas pa ON pa.empresa_id=p.empresa_id WHERE pa.status='pago' AND pa.estornado_em IS NULL AND pa.pago_em > NOW() - INTERVAL '$d days'")->fetchColumn();
        $f['situacoes'] = $pdo->query("SELECT situacao, COUNT(*) n FROM prospects WHERE situacao IS NOT NULL AND situacao_em > NOW() - INTERVAL '$d days' GROUP BY situacao ORDER BY n DESC")->fetchAll(PDO::FETCH_KEY_PAIR);
        return array_map(fn($v) => is_array($v) ? $v : (int)$v, $f);
    } catch (PDOException $e) { return null; }
}

function pf_funil_texto($dias = 30) {
    $f = pf_funil($dias);
    if (!$f) return 'O funil verdadeiro ainda não está disponível (a migração 69 não rodou).';
    $tx = "Funil verdadeiro ({$dias} dias): {$f['contatados']} contatados → {$f['pessoas']} pessoas responderam (fora {$f['so_robo']} só com robô) → {$f['preco_enviado']} receberam o preço → {$f['propostas_aceitas']} aceitaram → {$f['em_teste']} em teste → {$f['pagaram']} pagaram.";
    if ($f['situacoes']) {
        $p = [];
        foreach (array_slice($f['situacoes'], 0, 4, true) as $s => $n) $p[] = $n . ' ' . mb_strtolower(PF_SITUACOES[$s]['rotulo'] ?? $s);
        $tx .= "\nO que disseram: " . implode(', ', $p) . '.';
    }
    return $tx;
}

// ---------- 11. O Cérebro aprende com cada estratégia ----------
// Para cada estratégia enviada (estrategia), conta quantos leads a receberam e quantos depois aceitaram a proposta
// ou pagaram. Fica em cerebro_objecoes com a chave "estr:<situação>", por ramo, ao lado das objeções.
function pf_aprender() {
    global $pdo;
    try {
        $pdo->exec("INSERT INTO cerebro_objecoes (segmento_slug, chave, ocorrencias, conversoes, atualizado_em)
            SELECT COALESCE(p.segmento_slug, ''), 'estr:' || p.estrategia, COUNT(*),
                COUNT(*) FILTER (WHERE EXISTS (SELECT 1 FROM comercial_propostas cp WHERE cp.prospect_id=p.id AND cp.aceita_em > p.estrategia_em)
                    OR EXISTS (SELECT 1 FROM pagamentos_assinaturas pa WHERE pa.empresa_id=p.empresa_id AND pa.status='pago' AND pa.estornado_em IS NULL)), NOW()
            FROM prospects p WHERE p.estrategia IS NOT NULL AND p.estrategia_em IS NOT NULL GROUP BY 1, 2
            ON CONFLICT (segmento_slug, chave) DO UPDATE SET ocorrencias = EXCLUDED.ocorrencias, conversoes = EXCLUDED.conversoes, atualizado_em = NOW()");
        return true;
    } catch (Throwable $e) { return false; }
}

// Ranking das estratégias (todos os ramos somados). Só afirma algo com amostra mínima.
function pf_ranking_estrategias($minimo = 5) {
    global $pdo;
    try {
        $l = $pdo->query("SELECT substring(chave from 6) estr, SUM(ocorrencias)::int n, SUM(conversoes)::int c FROM cerebro_objecoes WHERE chave LIKE 'estr:%' GROUP BY 1 ORDER BY 3 DESC, 2 DESC")->fetchAll();
    } catch (Throwable $e) { return []; }
    return array_map(fn($r) => $r + ['taxa' => $r['n'] >= $minimo ? round(100 * $r['c'] / max(1, $r['n']), 1) : null], $l);
}

function pf_revisao_semanal_texto() {
    $r = pf_ranking_estrategias();
    if (!$r) return "Ainda não há estratégias enviadas para comparar.";
    $nome = fn($e) => PF_SITUACOES[preg_replace('/^(reativar_|antirobo_\d)/', '', $e)]['rotulo'] ?? $e;
    $linhas = [];
    foreach (array_slice($r, 0, 6) as $x) $linhas[] = '• ' . (str_starts_with($x['estr'], 'reativar_') ? 'Reativação: ' : (str_starts_with($x['estr'], 'antirobo') ? 'Anti-robô: ' : '')) . $nome($x['estr'])
        . " — {$x['n']} enviada(s), {$x['c']} aceite/pagamento" . ($x['taxa'] !== null ? " ({$x['taxa']}%)" : ' (amostra pequena)');
    return "Estratégias da semana (o que levou a aceite ou pagamento):\n" . implode("\n", $linhas);
}

// Rotina do cron (a cada 5 min): reclassifica uma vez, teste de 7 dias, anti-robô e reativação
function pf_rotina() {
    try { pf_reclassificar(); } catch (Throwable $e) { error_log('GDS pf reclass: ' . mb_substr($e->getMessage(), 0, 150)); }
    $r = ['teste' => pf_teste_rotina()];
    $r['antirobo'] = pf_robo_rotina();
    $r['reativados'] = pf_reativar_rotina();
    // Resumo diário para o dono às 19h (uma vez por dia)
    if ((int)date('G') >= 19 && get_config('pf_resumo_dia', '') !== date('Y-m-d') && get_config('pf_resumo', '1') === '1') {
        set_config('pf_resumo_dia', date('Y-m-d'));
        pf_aprender();
        $semana = date('N') === '1' ? "\n\n" . pf_revisao_semanal_texto() : ''; // segunda-feira: revisão da semana
        prosp_alertar("📊 Resumo de vendas de hoje\n" . pf_funil_texto(1) . "\n\n" . pf_funil_texto(30) . $semana . "\nSua lista (ligações, Instagram, fechamentos): Admin → Cérebro.");
    }
    return $r;
}
