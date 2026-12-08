<?php
// ============================================================
// KIT DE VENDAS DO VENDEDOR — conteúdo que ajuda a vender e a apresentar.
// • Argumentos por tipo de negócio (agenda, pedido, orçamento), respostas às
//   objeções, mensagens prontas, roteiros (WhatsApp, ligação, visita),
//   checklist da visita e dica do dia.
// • Só texto: não acessa dado de nenhuma empresa. Preço e comissão vêm de
//   vend_config()/vend_planos() na tela; aqui nada promete política que a
//   plataforma não tem (sem "garantia", "fidelidade" ou desconto inventado).
// ============================================================
require_once __DIR__ . '/vendedores.php';

// agenda | pedido | orcamento — pela categoria/nome do lead (mesma regra da prospecção)
function vk_modo($p = null) {
    if (!$p) return 'agenda';
    return prosp_modo_negocio(($p['categoria'] ?? '') . ' ' . ($p['nome'] ?? '') . ' ' . ($p['segmento_slug'] ?? ''));
}

function vk_modos() {
    return ['agenda' => 'Agendamento (salão, barbearia, clínica, pet…)', 'pedido' => 'Pedidos e delivery (lanchonete, pizzaria, doceria…)', 'orcamento' => 'Orçamento (oficina, reformas, eventos, fotógrafo…)'];
}

// O que o site faz pelo negócio, no idioma do dono
function vk_argumentos($modo) {
    $comum = [
        ['Aparece no Google', 'Quem procura o serviço no bairro encontra um site com nome, endereço, horário e WhatsApp — não só um perfil perdido.'],
        ['Passa confiança', 'Site próprio com as avaliações reais do Google mostra que o negócio é sério antes mesmo do primeiro contato.'],
        ['Tudo pelo celular', 'O dono mexe no site, vê pedidos e clientes pelo painel no celular, sem precisar de técnico.'],
        ['Link para tudo', 'Um link só para colocar na bio do Instagram, no status do WhatsApp, no cartão e no Google.'],
    ];
    $porModo = [
        'agenda' => [
            ['Agenda aberta 24 horas', 'O cliente marca sozinho, até de madrugada, vendo só os horários livres de verdade. Menos tempo respondendo "tem horário?".'],
            ['Lembrete no WhatsApp', 'O sistema lembra o cliente do horário — menos falta e menos cadeira vazia.'],
            ['Equipe e serviços', 'Cada profissional com os próprios horários; cada serviço com duração e preço.'],
            ['Cliente volta mais', 'Histórico de clientes, avaliações e clube/planos para quem é fiel.'],
        ],
        'pedido' => [
            ['Cardápio digital', 'Cardápio com fotos, categorias e busca. Atualiza preço e esgotado na hora, sem reimprimir nada.'],
            ['Pedido sem taxa de aplicativo', 'O pedido chega direto para a loja, sem comissão por pedido como nos aplicativos de entrega.'],
            ['Entrega e retirada', 'Bairros com taxa de entrega, retirada no balcão, cupom de desconto e acompanhamento do pedido.'],
            ['Pedido organizado', 'Chega tudo escrito: itens, opções, observação e endereço. Acaba o pedido errado por áudio.'],
        ],
        'orcamento' => [
            ['Orçamento organizado', 'O cliente pede o orçamento pelo site respondendo as perguntas certas e mandando fotos.'],
            ['Portfólio que vende', 'Galeria com os trabalhos feitos — é o que convence quem está comparando.'],
            ['Avaliações à mostra', 'As avaliações reais mostram que o serviço é bem feito.'],
            ['Menos curioso, mais cliente', 'Quem chega pelo site já sabe o que você faz e como funciona.'],
        ],
    ];
    return array_merge($porModo[$modo] ?? $porModo['agenda'], $comum);
}

// A dor que o vendedor aponta na apresentação (perguntas, não acusações)
function vk_dores($modo) {
    $d = [
        'agenda' => ['Quantas mensagens por dia são só "tem horário hoje?"', 'Quantos clientes marcam e não aparecem?', 'Quem procura no Google acha vocês ou acha o concorrente?'],
        'pedido' => ['Quanto vai por mês para o aplicativo de entrega em comissão?', 'Quantos pedidos se perdem no meio de áudios e mensagens?', 'O cliente acha o cardápio atualizado na hora que tem fome?'],
        'orcamento' => ['Quanto tempo vai respondendo curioso que não fecha?', 'Onde o cliente vê os trabalhos que vocês já fizeram?', 'Quem procura no Google acha vocês ou o concorrente?'],
    ];
    return $d[$modo] ?? $d['agenda'];
}

// Objeções: [chave, o que o cliente diz, resposta, pergunta para seguir]
function vk_objecoes() {
    return [
        ['caro', 'Está caro.', 'Entendo. Vamos pensar juntos: quantos clientes novos por mês pagariam o site? Normalmente um ou dois já cobrem. O resto é lucro, todo mês.', 'Quanto vale, em média, um cliente novo para vocês?'],
        ['pensar', 'Vou pensar.', 'Claro, é uma decisão importante. Para eu te ajudar: o que ainda está pesando — o valor, o momento ou alguma dúvida de como funciona?', 'Posso te mandar a prévia de novo para você mostrar para quem decide junto?'],
        ['instagram', 'Já tenho Instagram.', 'O Instagram é ótimo para mostrar. O site completa: aparece no Google para quem ainda não te segue, e deixa o cliente marcar ou pedir sozinho. E o link vai direto na sua bio.', 'Hoje, quando alguém novo procura no Google, o que ele encontra?'],
        ['whatsapp', 'Atendo tudo pelo WhatsApp.', 'Perfeito, o WhatsApp continua. O site só tira o trabalho repetitivo: o cliente já chega sabendo preço, horário e endereço, e muita coisa ele resolve sozinho.', 'Quantas vezes por dia você responde a mesma pergunta?'],
        ['ifood', 'Já estou no aplicativo de entrega.', 'Continue lá, é vitrine. Mas o cliente que já te conhece pode pedir direto no seu site, sem comissão por pedido. É dinheiro que fica com você.', 'Quanto você paga de comissão por mês no aplicativo?'],
        ['sem_tempo', 'Não tenho tempo para isso agora.', 'Justamente: o site é para te dar tempo. Nós montamos tudo; você só confere. A prévia que te mandei já foi feita com os seus dados do Google.', 'Você tem 10 minutos amanhã para eu te mostrar como fica?'],
        ['sem_dinheiro', 'Agora não tenho dinheiro.', 'Entendo o momento. Vale lembrar que o site trabalha para trazer cliente — é investimento que volta. Posso ver com a plataforma as formas de pagamento disponíveis.', 'Se coubesse no seu orçamento, você faria?'],
        ['ja_tenho_site', 'Já tenho site.', 'Ótimo! Ele aparece bem no Google e deixa o cliente marcar ou pedir sozinho? Se não, vale comparar com a prévia que montei.', 'Posso te mostrar a diferença lado a lado em 2 minutos?'],
        ['sobrinho', 'Meu sobrinho/amigo faz de graça.', 'Que bom ter ajuda! A diferença é que aqui vem o sistema junto — agenda, pedidos, painel, lembretes — e alguém cuidando para ficar no ar e atualizado.', 'Quem mexe no site quando você quer mudar um preço?'],
        ['nao_preciso', 'Não preciso, já tenho clientes.', 'Que bom que o movimento está bom! O site ajuda a manter assim: cliente antigo marca mais fácil e quem é novo te acha. E ajuda a não depender só de indicação.', 'Se entrassem mais 5 clientes por mês, daria conta?'],
        ['confianca', 'Não conheço vocês.', 'Faz sentido desconfiar. Por isso a prévia: você vê o site pronto com os seus dados antes de decidir qualquer coisa.', 'O que te faria se sentir seguro para começar?'],
        ['socio', 'Preciso falar com meu sócio/esposa.', 'Claro. Quer que eu mande a prévia e um resumo da proposta para vocês olharem juntos? Também posso explicar para os dois numa chamada rápida.', 'Qual o melhor horário para falarmos os três?'],
        ['depois', 'Me chama mês que vem.', 'Combinado. Só para eu me organizar: o que muda daqui a um mês? Às vezes começar agora garante o site pronto antes do movimento.', 'Posso já deixar a prévia separada no seu nome?'],
        ['mensalidade', 'Não quero pagar mensalidade.', 'A mensalidade é o que mantém o site no ar, o sistema funcionando, as atualizações e o suporte. É menos que um cliente por mês na maioria dos negócios.', 'Quanto você ganha, em média, com um cliente?'],
        ['google_basta', 'O perfil do Google já basta.', 'O perfil do Google é a porta de entrada. O site é a sala: lá o cliente vê tudo e já marca ou pede. E o link do site vai no próprio perfil do Google.', 'Hoje, depois que te acham no Google, o que o cliente faz?'],
        ['tecnologia', 'Não sei mexer com isso.', 'Não precisa saber. O painel é feito com botões, pelo celular. E nós deixamos tudo pronto para você só usar.', 'Você usa o WhatsApp no dia a dia? Então consegue usar o painel.'],
        ['ja_tentei', 'Já tentei site e não deu resultado.', 'Entendo a frustração. Muitas vezes o site era só uma página parada. Aqui ele trabalha: agenda, pedidos, lembretes e avaliações reais.', 'O que o site antigo tinha? Ele deixava o cliente marcar ou pedir?'],
        ['desconto', 'Faz um desconto?', 'O valor já está na tabela da plataforma. O que eu posso fazer é te mostrar como o site se paga rápido com os seus números.', 'Vamos fazer a conta juntos com o seu movimento?'],
    ];
}

// Mensagens prontas. Placeholders: {nome} {vendedor} {marca} {link} {cidade} {bairro_em}
function vk_mensagens() {
    return [
        ['primeiro', 'Primeiro contato', "Oi, tudo bem? Aqui é {vendedor}, da {marca}.\nVi o {nome} no Google e montei uma prévia de site para vocês, com os dados de lá. Posso te mandar o link para dar uma olhada? É sem compromisso."],
        ['previa', 'Enviar a prévia', "Aqui está a prévia do site do {nome}: {link}\nFiz com as informações do Google. Dá uma olhada no celular e me diz o que achou!"],
        ['abriu', 'Depois que abriu a prévia', "Oi! Vi que você deu uma olhada na prévia do {nome}. O que achou? Posso ajustar cor, fotos e textos do jeito que vocês preferirem."],
        ['seguir1', 'Retomar (2 a 3 dias)', "Oi, tudo bem? Passando para saber se conseguiu ver a prévia do site do {nome}: {link}\nQualquer dúvida estou por aqui."],
        ['seguir2', 'Retomar com pergunta', "Oi! Uma pergunta rápida: hoje, quando alguém procura vocês no Google {bairro_em}, o que encontra? A prévia que montei resolve isso: {link}"],
        ['visita', 'Marcar visita ou chamada', "Oi! Posso passar aí ou te ligar 10 minutos para mostrar como o site do {nome} funcionaria na prática? Qual o melhor dia e horário?"],
        ['confirmar', 'Confirmar visita', "Oi! Só confirmando nossa conversa sobre o site do {nome}. Continua bom para você? Levo tudo pronto para mostrar."],
        ['proposta', 'Enviar proposta', "Conforme combinamos, segue o resumo da proposta do site do {nome}. A prévia continua aqui: {link}\nSe estiver tudo certo, já começo hoje."],
        ['cobrar', 'Cobrar resposta da proposta', "Oi! Conseguiu ver a proposta do site do {nome}? Se tiver alguma dúvida ou quiser ajustar algo, me fala que eu resolvo."],
        ['ultima', 'Última tentativa', "Oi! Não quero incomodar, então esta é minha última mensagem sobre o site do {nome}. Se um dia quiser retomar, a prévia fica aqui: {link}\nSucesso!"],
        ['boasvindas', 'Boas-vindas (fechou)', "Seja bem-vindo(a) à {marca}! Obrigado pela confiança. Agora vou acompanhar a montagem do site do {nome} e te aviso em cada passo."],
        ['indicacao', 'Pedir indicação', "Oi! Que bom que o site do {nome} está ajudando. Você conhece outro negócio aqui em {cidade} que também precisaria de site? Fico muito grato pela indicação!"],
        ['reativar', 'Reativar lead antigo', "Oi, tudo bem? Falamos um tempo atrás sobre o site do {nome}. Atualizei a prévia: {link}\nVale uma nova olhada?"],
        ['audio', 'Pedir para mandar áudio', "Oi! Se preferir, posso te explicar por áudio rapidinho como funciona o site do {nome}. Pode ser?"],
    ];
}

// Troca os placeholders (o texto final é escapado na tela)
function vk_preencher($texto, $p, $nomeVendedor) {
    $marca = get_config('mkt_marca', '') ?: 'GDS Sites';
    $vend = trim(explode(' ', trim((string)$nomeVendedor))[0]) ?: 'eu';
    $lugar = $p ? prosp_no_lugar(($p['bairro'] ?? '') ?: ($p['cidade'] ?? '')) : 'na região';
    return strtr($texto, [
        '{nome}' => $p ? (string)$p['nome'] : '[nome do negócio]',
        '{vendedor}' => $vend, '{marca}' => $marca,
        '{link}' => $p ? prosp_link_previa($p) : '[link da prévia]',
        '{cidade}' => $p ? ((string)($p['cidade'] ?? '') ?: 'na sua cidade') : '[cidade]',
        '{bairro_em}' => $lugar,
    ]);
}

// Roteiros: [titulo, [passos]]
function vk_roteiros() {
    return [
        'whatsapp' => ['Pelo WhatsApp', [
            'Mensagem curta, com o nome do negócio. Nada de texto gigante.',
            'Peça licença antes do link ("posso te mandar?"). Quem responde "sim" já entrou na conversa.',
            'Mande a prévia e uma pergunta aberta ("o que achou?").',
            'Respondeu? Faça uma pergunta de dor (veja "Perguntas para descobrir").',
            'Mostrou interesse? Proponha 10 minutos de chamada ou visita.',
            'Sem resposta: retome em 2–3 dias, depois em 5–7, e encerre com a "última tentativa".',
        ]],
        'ligacao' => ['Por ligação', [
            'Apresente-se em uma frase: nome, empresa e motivo ("montei uma prévia do site de vocês").',
            'Pergunte se é um bom momento. Se não for, marque um horário.',
            'Faça 2 ou 3 perguntas de descoberta e escute mais do que fala.',
            'Conecte a resposta a um benefício ("então o cliente marcaria sozinho, sem te chamar").',
            'Mande a prévia enquanto ainda estão na linha e peça para abrir.',
            'Combine o próximo passo com dia e hora.',
        ]],
        'visita' => ['Na visita', [
            'Chegue fora do horário de pico. Peça para falar com quem decide.',
            'Celular carregado e a tela "Apresentar" aberta no lead.',
            'Comece elogiando algo real (a nota do Google, uma avaliação, o capricho do lugar).',
            'Mostre a prévia no celular do próprio dono — ele sente que já é dele.',
            'Faça a conta do retorno junto com ele (Calculadora).',
            'Feche ou combine data: "posso já deixar reservado?".',
        ]],
        'descoberta' => ['Perguntas para descobrir', [
            'Como os clientes novos chegam até vocês hoje?',
            'Quantas mensagens por dia são perguntas repetidas (preço, horário, endereço)?',
            'Quanto vale, em média, um cliente para vocês?',
            'Quem procura no Google pelo seu serviço no bairro encontra vocês?',
            'O que mais atrapalha o dia a dia: atender, organizar ou divulgar?',
            'Se entrassem mais clientes pelo site, vocês dariam conta?',
        ]],
        'fechamento' => ['Técnicas de fechamento', [
            'Escolha: "prefere começar com o plano mensal ou o anual?" (as duas são sim).',
            'Resumo: repita os 3 benefícios que ele mais gostou e pergunte "faz sentido começar?".',
            'Próximo passo pequeno: "posso já pegar o e-mail para criar o acesso?".',
            'Silêncio: depois de dizer o valor, espere. Quem fala primeiro cede.',
            'Objeção final: "além disso, tem mais alguma coisa que te impede?". Resolva e feche.',
        ]],
        'posvenda' => ['Depois da venda', [
            'Mande a mensagem de boas-vindas no mesmo dia.',
            'Ajude o cliente no primeiro acesso ao painel.',
            'Quando o site estiver no ar, peça para ele colocar o link na bio e no Google.',
            'Depois de algumas semanas, pergunte como está e peça uma indicação.',
        ]],
    ];
}

function vk_checklist() {
    return [
        'Celular com bateria e internet',
        'Prévia do lead aberta e testada',
        'Nota e avaliações do Google anotadas',
        'Tabela de preços e planos na ponta da língua',
        'Calculadora de retorno pronta com o ticket do negócio',
        'Saber quem decide (dono, sócio, gerente)',
        'Duas perguntas de descoberta escolhidas',
        'Resposta para "está caro" e "vou pensar" ensaiada',
        'E-mail do cliente para criar o acesso',
        'Próximo passo combinado com dia e hora',
    ];
}

function vk_dicas() {
    return [
        'Mensagem curta tem mais resposta. Se precisar rolar a tela, está longa demais.',
        'Quem abriu a prévia está quente: chame no mesmo dia.',
        'Elogie algo real do negócio antes de falar de site.',
        'Pergunte mais do que fala. Quem fala muito, vende pouco.',
        'Horário bom para mensagem: meio da manhã e meio da tarde, fora do pico do negócio.',
        'Mostre a prévia no celular do dono. Ele sente que já é dele.',
        'Depois de dizer o preço, faça silêncio.',
        '"Vou pensar" quase sempre esconde uma dúvida. Pergunte qual.',
        'Defina a meta de contatos do dia antes de começar.',
        'Toda conversa termina com um próximo passo marcado.',
        'Negócio com nota alta e sem site é o melhor lead: tem cliente e não aparece.',
        'Use as avaliações reais do Google na apresentação: é prova que o dono reconhece.',
        'Peça indicação para todo cliente satisfeito.',
        'Registre a observação no lead logo depois da conversa.',
    ];
}

function vk_dica_do_dia() {
    $d = vk_dicas();
    return $d[(int)date('z') % count($d)];
}

// ---------- metas do vendedor (guardadas em configuracoes, sem migração) ----------
function vk_meta($vid) {
    $m = json_decode((string)get_config('vend_meta_' . (int)$vid, ''), true);
    return ['vendas' => max(0, min(500, (int)($m['vendas'] ?? 0))), 'contatos_dia' => max(0, min(500, (int)($m['contatos_dia'] ?? 0)))];
}

function vk_salvar_meta($vid, $vendas, $contatosDia) {
    set_config('vend_meta_' . (int)$vid, json_encode(['vendas' => max(0, min(500, (int)$vendas)), 'contatos_dia' => max(0, min(500, (int)$contatosDia))]));
}

// Contatos feitos hoje pelo vendedor (leads com contatado_em hoje)
function vk_contatos_hoje($vid) {
    global $pdo;
    if (!vend_pronto()) return 0;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM prospects WHERE vendedor_id=? AND contatado_em::date = CURRENT_DATE");
        $st->execute([(int)$vid]);
        return (int)$st->fetchColumn();
    } catch (PDOException $e) { return 0; }
}

// Posição no ranking do mês, sem nomes: [posicao, total_vendedores_com_venda, vendas_do_lider]
function vk_ranking($vid) {
    global $pdo;
    if (!vend_pronto()) return [0, 0, 0];
    try {
        $rows = $pdo->query("SELECT vendedor_id, COUNT(*) AS n FROM vendas_vendedor
            WHERE status<>'cancelada' AND date_trunc('month', criado_em) = date_trunc('month', NOW())
            GROUP BY vendedor_id ORDER BY n DESC")->fetchAll();
    } catch (PDOException $e) { return [0, 0, 0]; }
    $pos = 0; $lider = $rows ? (int)$rows[0]['n'] : 0;
    foreach ($rows as $i => $r) if ((int)$r['vendedor_id'] === (int)$vid) { $pos = $i + 1; break; }
    return [$pos, count($rows), $lider];
}

// Avaliações reais (JSON do Google) do lead
function vk_avaliacoes($p) {
    $r = json_decode((string)($p['avaliacoes_texto'] ?? ''), true);
    if (!is_array($r)) return [];
    $out = [];
    foreach ($r as $a) {
        $t = trim((string)($a['texto'] ?? ''));
        if ($t === '') continue;
        $out[] = ['autor' => mb_substr((string)($a['autor'] ?? 'Cliente'), 0, 60), 'nota' => max(0, min(5, (int)($a['nota'] ?? 0))), 'texto' => mb_substr($t, 0, 300)];
    }
    return array_slice($out, 0, 3);
}
