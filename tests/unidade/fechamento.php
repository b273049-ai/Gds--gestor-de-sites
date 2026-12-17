<?php
// Sistema de fechamento (migração 69): robô × pessoa, situação da conversa, oferta oficial, proposta rápida,
// teste de 7 dias, "fechado" só com pagamento e reclassificação do histórico. Dados criados e apagados aqui.
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/prospeccao_fechamento.php';
require_once $RAIZ . '/includes/mp_assinaturas.php';
global $pdo;
$sfx = substr((string)getmypid(), -4) . random_int(10, 99);

// ---------- 1. Robô × pessoa ----------
teste('fechamento: mensagens de robô reais são reconhecidas', function () {
    $robos = [
        'Olá! Agradecemos o seu contato. Em breve retornaremos.',
        "Seja bem-vindo à Barbearia! Escolha uma opção:\n1 - Agendar\n2 - Preços\n3 - Falar com atendente",
        'Esta é uma mensagem automática. Nosso horário de atendimento é de segunda a sexta.',
        "Oi! 😊\n1️⃣ Cardápio\n2️⃣ Fazer pedido",
        'Obrigado por entrar em contato! No momento não estamos disponíveis.',
        "Data da festa:\nNome do aniversariante:\nQuantidade de convidados:",
    ];
    $erros = array_values(array_filter($robos, fn($t) => pf_tipo_msg($t) !== 'robo'));
    return $erros === [] ?: 'não viu robô em: ' . json_encode($erros, JSON_UNESCAPED_UNICODE);
});
teste('fechamento: pessoa não vira robô (inclusive quem agradece e pergunta o preço)', function () {
    $pessoas = ['Quanto custa?', 'Obrigado pelo contato, quanto fica por mês?', 'Gostei! Mas preciso mostrar pro meu marido', 'Já pago um app de 60 reais', 'ok', 'Quem é você?', 'Não abrimos links'];
    $erros = array_values(array_filter($pessoas, fn($t) => pf_tipo_msg($t) !== 'pessoa'));
    return $erros === [] ?: 'virou robô: ' . json_encode($erros, JSON_UNESCAPED_UNICODE);
});
teste('fechamento: áudio e mídia têm tipo próprio', fn() => [pf_tipo_msg('[áudio]'), pf_tipo_msg('[áudio] quanto custa'), pf_tipo_msg('[imagem]')] === ['audio', 'audio', 'midia']);

// ---------- 2. Situação da conversa (objeções reais das conversas de produção) ----------
teste('fechamento: o leitor reconhece as situações reais', function () {
    $casos = [
        'Quanto custa?' => 'pediu_preco', 'Qual o valor da mensalidade?' => 'pediu_preco',
        'Preciso mostrar pro meu marido' => 'decisor_outro', 'Vou falar com meu sócio' => 'decisor_outro',
        'Já pago um app de 60 reais' => 'ja_tem_app', 'Já temos site' => 'ja_tem_site',
        'Achei caro' => 'caro', 'Se for sem pagar nada pode' => 'gratis', 'Vou pensar' => 'vou_pensar',
        'Agora não, tô sem tempo' => 'agora_nao', 'Não abrimos links' => 'nao_abre_link', 'Quem é você?' => 'quem_e',
        'Encerramos as atividades' => 'encerrou', 'Não tenho interesse' => 'nao_quer', 'Quem autorizou usar minhas fotos?' => 'fotos',
        'Pode fazer!' => 'fechar', 'Gostei muito' => 'positivo', 'Manda o link' => 'pediu_link', 'Como funciona?' => 'inclui',
    ];
    $erros = [];
    foreach ($casos as $t => $esp) if (($s = pf_situacao_texto($t)) !== $esp) $erros[] = "$t → $s (esperado $esp)";
    return $erros === [] ?: implode(' | ', $erros);
});

// ---------- 3. Oferta oficial e mensagem de preço ----------
teste('fechamento: oferta oficial respeita os pisos (R$ 1.000 + R$ 149,90) mesmo com config baixa', function () {
    $ant = get_config('prosp_oferta_valor', '');
    set_config('prosp_oferta_valor', '300');
    $o = pf_oferta([]);
    set_config('prosp_oferta_valor', $ant);
    return ($o['criacao'] >= GDS_PISO_CRIACAO && $o['mensal'] >= GDS_PISO_MENSAL && abs($o['mensal'] - 149.90) < 0.001 && $o['teste_dias'] === 7) ?: json_encode($o);
});
$lead = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status) VALUES ('Fech Barbearia $sfx', '55119788$sfx', 'Teste', 'contatado') RETURNING id")->fetchColumn();
teste('fechamento: preço que o dono definiu abaixo do piso (sem exceção) não vale; volta a oferta oficial', function () use ($pdo, $lead) {
    $pdo->exec("UPDATE prospects SET preco_criacao=200, preco_mensal=49.90 WHERE id=$lead");
    $p = $pdo->query("SELECT * FROM prospects WHERE id=$lead")->fetch();
    $o = pf_oferta($p);
    $pdo->exec("UPDATE prospects SET preco_criacao=NULL, preco_mensal=NULL WHERE id=$lead");
    return ($o['criacao'] >= 1000 && $o['mensal'] >= 100) ?: json_encode($o);
});
teste('fechamento: "quanto custa?" recebe preço oficial, 7 dias, link de aceite e a pergunta de fechamento', function () use ($pdo, $lead, $sfx) {
    prosp_receber('55119788' . $sfx, 'Oi, quanto custa?', '', 'wa-preco-' . $sfx);
    $p = $pdo->query("SELECT * FROM prospects WHERE id=$lead")->fetch();
    $e = pf_estrategia($p);
    $t = (string)$e['texto'];
    $prop = $pdo->query("SELECT conteudo FROM comercial_propostas WHERE prospect_id=$lead")->fetchColumn();
    $ok = $e['situacao'] === 'pediu_preco' && str_contains($t, 'R$ 1.000,00') && str_contains($t, 'R$ 149,90') && str_contains($t, '7 dias')
        && str_contains($t, '/site/proposta.php?t=') && str_contains($t, 'Posso deixar o seu no ar hoje?') && str_contains((string)$prop, '"rapida":true')
        && $p['humano_em'] !== null && $p['status'] === 'respondeu';
    return $ok ?: json_encode([$e, $p['status'], $p['humano_em']], JSON_UNESCAPED_UNICODE);
});
teste('fechamento: a proposta rápida é reaproveitada (não cria uma por mensagem)', function () use ($pdo, $lead) {
    $p = $pdo->query("SELECT * FROM prospects WHERE id=$lead")->fetch();
    $a = pf_proposta_rapida($p); $b = pf_proposta_rapida($p);
    $n = (int)$pdo->query("SELECT COUNT(*) FROM comercial_propostas WHERE prospect_id=$lead")->fetchColumn();
    return ($a === $b && $n === 1) ?: json_encode([$a, $b, $n]);
});
teste('fechamento: nenhuma mensagem estratégica sai com preço abaixo do piso', function () use ($pdo, $lead) {
    $p = $pdo->query("SELECT * FROM prospects WHERE id=$lead")->fetch();
    foreach (array_keys(PF_SITUACOES) as $s) {
        $t = (string)(pf_mensagem($p, $s) ?? '');
        if (preg_match_all('/R\$ ([\d.]+,\d{2})/u', $t, $m)) foreach ($m[1] as $v) {
            $n = (float)str_replace(['.', ','], ['', '.'], $v);
            if ($n < 100 && !str_contains($t, 'por dia')) return "$s: $v";
        }
    }
    return true;
});

// ---------- 4. Robô não conta como resposta ----------
$leadR = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status) VALUES ('Fech Robo $sfx', '55119789$sfx', 'Teste', 'contatado') RETURNING id")->fetchColumn();
teste('fechamento: resposta de robô não muda o status nem conta como "respondeu"', function () use ($pdo, $leadR, $sfx) {
    $r = prosp_receber('55119789' . $sfx, 'Olá! Agradecemos o seu contato. Em breve retornaremos.', '', 'wa-robo-' . $sfx);
    $p = $pdo->query("SELECT status, respondeu_em, humano_em, robo_em FROM prospects WHERE id=$leadR")->fetch();
    $tipo = $pdo->query("SELECT tipo FROM prospect_conversa WHERE prospect_id=$leadR")->fetchColumn();
    return ($r === null && $p['status'] === 'contatado' && $p['respondeu_em'] === null && $p['humano_em'] === null && $p['robo_em'] !== null && $tipo === 'robo') ?: json_encode([$r, $p, $tipo]);
});

// ---------- 5. Reclassificação do histórico ----------
teste('fechamento: reclassificação rebaixa "negociando" só-robô, desfaz "fechado" sem pagamento e mantém quem conversou', function () use ($pdo, $sfx) {
    $a = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status, respondeu_em) VALUES ('Fech Hist Robo', '55119790$sfx', 'Teste', 'negociando', NOW()) RETURNING id")->fetchColumn();
    $b = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status, respondeu_em) VALUES ('Fech Hist Pessoa', '55119791$sfx', 'Teste', 'negociando', NOW()) RETURNING id")->fetchColumn();
    $c = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status, respondeu_em) VALUES ('Fech Hist Falso', '55119792$sfx', 'Teste', 'fechado', NOW()) RETURNING id")->fetchColumn();
    $d = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status, respondeu_em) VALUES ('Fech Hist SemConversa', '55119793$sfx', 'Teste', 'negociando', NOW()) RETURNING id")->fetchColumn();
    $pdo->exec("INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto) VALUES ($a, 'in', 'lead', 'Agradecemos o seu contato! Em breve retornaremos.'),
        ($b, 'in', 'lead', 'Agradecemos o seu contato! Em breve retornaremos.'), ($b, 'in', 'lead', 'Quanto custa?')");
    $r = pf_reclassificar(true, [$a, $b, $c, $d]);
    $st = fn($id) => $pdo->query("SELECT status, status_antes, situacao FROM prospects WHERE id=$id")->fetch();
    [$sa, $sb, $sc, $sd] = [$st($a), $st($b), $st($c), $st($d)];
    $pdo->exec("DELETE FROM prospects WHERE id IN ($a,$b,$c,$d)");
    $ok = $sa['status'] === 'contatado' && $sa['status_antes'] === 'negociando' && $sa['situacao'] === 'so_robo'
        && $sb['status'] === 'negociando' && $sb['situacao'] === 'pediu_preco'
        && $sc['status'] === 'negociando' && $sc['status_antes'] === 'fechado' && $sd['status'] === 'negociando' && $r['rebaixados'] === 1;
    return $ok ?: json_encode([$r, $sa, $sb, $sc, $sd]);
});

// ---------- 6. Aceite → teste de 7 dias → fim do teste → pagamento ----------
teste('fechamento: aceite da proposta rápida põe o site no ar com teste de 7 dias e cobrança no fim (sem virar "fechado")', function () use ($pdo, $lead) {
    $pdo->exec("UPDATE comercial_propostas SET aceita_em=NOW(), aceite_nome='Dono Teste' WHERE prospect_id=$lead");
    $pid = (int)$pdo->query("SELECT id FROM comercial_propostas WHERE prospect_id=$lead")->fetchColumn();
    $r = pf_ativar_teste($pid);
    if (empty($r['ok'])) return 'não ativou: ' . json_encode($r, JSON_UNESCAPED_UNICODE);
    $emp = (int)$r['empresa_id'];
    $e = $pdo->query("SELECT status, teste_ate::date - CURRENT_DATE dias FROM empresas WHERE id=$emp")->fetch();
    $cob = $pdo->query("SELECT valor, vencimento - CURRENT_DATE dias, status FROM pagamentos_assinaturas WHERE empresa_id=$emp")->fetch();
    $p = $pdo->query("SELECT status, empresa_id FROM prospects WHERE id=$lead")->fetch();
    $pub = $pdo->query("SELECT publicado FROM sites WHERE empresa_id=$emp")->fetchColumn();
    $ok = (int)$e['dias'] === 7 && $e['status'] !== 'suspenso' && abs((float)$cob['valor'] - 1149.90) < 0.01 && (int)$cob['dias'] === 7 && $cob['status'] === 'pendente'
        && $p['status'] === 'negociando' && (int)$p['empresa_id'] === $emp && $pub;
    return $ok ?: json_encode([$e, $cob, $p, $pub]);
});
teste('fechamento: a ativação não duplica a empresa (cron e página ao mesmo tempo)', function () use ($pdo, $lead) {
    $pid = (int)$pdo->query("SELECT id FROM comercial_propostas WHERE prospect_id=$lead")->fetchColumn();
    $r = pf_ativar_teste($pid);
    $n = (int)$pdo->query("SELECT COUNT(*) FROM empresas WHERE nome=(SELECT nome FROM prospects WHERE id=$lead)")->fetchColumn();
    $c = (int)$pdo->query("SELECT COUNT(*) FROM pagamentos_assinaturas pa JOIN prospects p ON p.empresa_id=pa.empresa_id WHERE p.id=$lead")->fetchColumn();
    return (!empty($r['ja_existia']) && $n === 1 && $c === 1) ?: json_encode([$r, $n, $c]);
});
teste('fechamento: fim do teste sem pagamento tira o site do ar; pagamento volta e só então o lead vira "fechado"', function () use ($pdo, $lead) {
    $emp = (int)$pdo->query("SELECT empresa_id FROM prospects WHERE id=$lead")->fetchColumn();
    $pdo->exec("UPDATE empresas SET teste_ate=NOW() - INTERVAL '1 hour' WHERE id=$emp");
    $f = pf_teste_rotina();
    $s1 = $pdo->query("SELECT status FROM empresas WHERE id=$emp")->fetchColumn();
    $cob = (int)$pdo->query("SELECT id FROM pagamentos_assinaturas WHERE empresa_id=$emp")->fetchColumn();
    mp_baixar_assinatura($cob, 'manual-teste');
    $s2 = $pdo->query("SELECT status, teste_ate FROM empresas WHERE id=$emp")->fetch();
    $p = $pdo->query("SELECT status FROM prospects WHERE id=$lead")->fetchColumn();
    $ok = $f['encerrados'] >= 1 && $s1 === 'suspenso' && $s2['status'] === 'ativo' && $s2['teste_ate'] === null && $p === 'fechado';
    return $ok ?: json_encode([$f, $s1, $s2, $p]);
});

// ---------- 7. Áudio dos leads e funil verdadeiro ----------
teste('fechamento: números para baixar áudio vêm nas duas formas (com e sem o 9)', function () use ($pdo, $leadR, $sfx) {
    $q = substr($sfx, -4);
    $pdo->exec("UPDATE prospects SET whatsapp='551198765$q', ultimo_envio_em=NOW() WHERE id=$leadR");
    $l = pf_audio_de();
    return (in_array("551198765$q", $l, true) && in_array("55118765$q", $l, true)) ?: json_encode(array_slice($l, 0, 6));
});
teste('fechamento: funil verdadeiro separa robô de pessoa e conta pagamento', function () {
    $f = pf_funil(30);
    return ($f && $f['pessoas'] >= 1 && $f['so_robo'] >= 1 && $f['pagaram'] >= 1 && str_contains(pf_funil_texto(30), 'pagaram')) ?: json_encode($f);
});

// ---------- 8. Fluxo completo da leitura (sem IA, modo sugerir) e aprendizado ----------
teste('fechamento: leitura da resposta põe a mensagem estratégica como sugestão nº 1 e grava a situação', function () use ($pdo, $sfx) {
    $id = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status) VALUES ('Fech Leitura $sfx', '55119794$sfx', 'Teste', 'contatado') RETURNING id")->fetchColumn();
    $ant = get_config('prosp_ia_responde', 'sugerir'); set_config('prosp_ia_responde', 'sugerir');
    prosp_receber('55119794' . $sfx, 'Preciso mostrar pro meu marido primeiro', '', 'wa-dec-' . $sfx);
    $int = prosp_analisar_resposta($id, ['silencioso' => true]);
    set_config('prosp_ia_responde', $ant);
    $p = $pdo->query("SELECT situacao, ia_sugestoes FROM prospects WHERE id=$id")->fetch();
    $sug = json_decode((string)$p['ia_sugestoes'], true)['respostas'][0] ?? '';
    $pdo->exec("DELETE FROM prospects WHERE id=$id");
    return ($p['situacao'] === 'decisor_outro' && str_contains($sug, 'decidir junto') && str_contains($sug, 'proposta.php?t=')) ?: json_encode([$int, $p], JSON_UNESCAPED_UNICODE);
});
teste('fechamento: o Cérebro mede cada estratégia (enviadas × aceite/pagamento)', function () use ($pdo, $lead) {
    $pdo->exec("UPDATE prospects SET estrategia='pediu_preco', estrategia_em=NOW() - INTERVAL '1 day' WHERE id=$lead");
    $ok1 = pf_aprender();
    $r = array_values(array_filter(pf_ranking_estrategias(1), fn($x) => $x['estr'] === 'pediu_preco'))[0] ?? null;
    return ($ok1 && $r && $r['n'] >= 1 && $r['c'] >= 1 && str_contains(pf_revisao_semanal_texto(), 'Perguntou o preço')) ?: json_encode($r);
});

// ---------- 9. Anti-robô insistente e reativação (uma vez só) ----------
$cfgAnt = [];
foreach (['wa_api_tipo' => 'ponte', 'wa_api_chave' => 'chave-ponte-teste', 'wa_plataforma_ativo' => '1'] as $k => $v) { $cfgAnt[$k] = get_config($k, ''); set_config($k, $v); }
teste('fechamento: anti-robô troca de caminho (pede o responsável, depois versão curta, depois lista do dono) e nunca manda duas seguidas', function () use ($pdo, $sfx) {
    $id = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status, robo_em, instagram) VALUES ('Fech AntiRobo $sfx', '55119795$sfx', 'Teste', 'contatado', NOW() - INTERVAL '2 days', 'antirobo_teste') RETURNING id")->fetchColumn();
    $pdo->exec("INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto, tipo, criado_em) VALUES ($id, 'out', 'auto', 'Oi!', NULL, NOW() - INTERVAL '2 days 1 minute'), ($id, 'in', 'lead', 'Agradecemos o seu contato!', 'robo', NOW() - INTERVAL '2 days')");
    $msgs = fn() => $pdo->query("SELECT texto FROM whatsapp_mensagens WHERE ref_tipo='prospect' AND ref_id=$id ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    pf_robo_rotina(50, true);
    $m1 = $msgs();
    pf_robo_rotina(50, true); // mensagem ainda na fila: não manda outra
    $pdo->exec("UPDATE whatsapp_mensagens SET status='enviado' WHERE ref_tipo='prospect' AND ref_id=$id"); // o conector enviou
    $pdo->exec("INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto) VALUES ($id, 'out', 'auto', 'tentativa 1 enviada')");
    pf_robo_rotina(50, true);
    $m2 = $msgs(); // continua 1: a última é nossa, ninguém respondeu
    $pdo->exec("INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto, tipo) VALUES ($id, 'in', 'lead', 'Mensagem automática: retornaremos em breve', 'robo')");
    $pdo->exec("UPDATE prospects SET robo_em=NOW() - INTERVAL '4 days' WHERE id=$id");
    pf_robo_rotina(50, true);
    $m3 = $msgs();
    $pdo->exec("UPDATE whatsapp_mensagens SET status='enviado' WHERE ref_tipo='prospect' AND ref_id=$id");
    $pdo->exec("INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto) VALUES ($id, 'out', 'auto', 'tentativa 2 enviada'), ($id, 'in', 'lead', 'Seja bem-vindo! Digite 1')");
    $pdo->exec("UPDATE prospects SET robo_em=NOW() - INTERVAL '4 days' WHERE id=$id");
    pf_robo_rotina(50, true);
    $tarefas = (int)$pdo->query("SELECT COUNT(*) FROM cerebro_tarefas WHERE chave IN ('pf:ligar_robo:$id', 'pf:instagram:$id') AND destino='dono'")->fetchColumn();
    $m4 = $msgs();
    $pdo->exec("DELETE FROM whatsapp_mensagens WHERE ref_tipo='prospect' AND ref_id=$id"); $pdo->exec("DELETE FROM prospects WHERE id=$id");
    $ok = count($m1) === 1 && str_contains($m1[0], 'Quem cuida') && count($m2) === 1 && count($m3) === 2 && str_contains($m3[1], 'encaminhar') && count($m4) === 2 && $tarefas === 2;
    return $ok ?: json_encode([$m1, count($m2), $m3, count($m4), $tarefas], JSON_UNESCAPED_UNICODE);
});
teste('fechamento: lead parado recebe UMA reativação pela situação dele (preço), e não recebe a segunda', function () use ($pdo, $sfx) {
    $id = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status, humano_em, situacao, ultima_resposta_em, ultimo_envio_em) VALUES ('Fech Parado $sfx', '55119796$sfx', 'Teste', 'negociando', NOW() - INTERVAL '20 days', 'pediu_preco', NOW() - INTERVAL '20 days', NOW() - INTERVAL '19 days') RETURNING id")->fetchColumn();
    set_config('pf_reativar_hoje_' . date('Ymd'), '0');
    pf_reativar_rotina(30, true);
    pf_reativar_rotina(30, true);
    $m = $pdo->query("SELECT texto FROM whatsapp_mensagens WHERE ref_tipo='prospect' AND ref_id=$id")->fetchAll(PDO::FETCH_COLUMN);
    $p = $pdo->query("SELECT estrategia, preco_enviado_em FROM prospects WHERE id=$id")->fetch();
    $pdo->exec("DELETE FROM whatsapp_mensagens WHERE ref_tipo='prospect' AND ref_id=$id"); $pdo->exec("DELETE FROM comercial_propostas WHERE prospect_id=$id"); $pdo->exec("DELETE FROM prospects WHERE id=$id");
    $ok = count($m) === 1 && str_contains($m[0], 'fiquei te devendo o valor') && str_contains($m[0], 'R$ 1.000,00') && $p['estrategia'] === 'reativar_pediu_preco' && $p['preco_enviado_em'] !== null;
    return $ok ?: json_encode([$m, $p], JSON_UNESCAPED_UNICODE);
});
foreach ($cfgAnt as $k => $v) set_config($k, $v);

// Limpeza
$emp = (int)$pdo->query("SELECT COALESCE(empresa_id,0) FROM prospects WHERE id=$lead")->fetchColumn();
if ($emp) { $pdo->exec("DELETE FROM empresas WHERE id=$emp"); }
$pdo->exec("DELETE FROM prospects WHERE id IN ($lead, $leadR)");
$pdo->exec("DELETE FROM whatsapp_mensagens WHERE ref_tipo='prospect' AND ref_id IN ($lead, $leadR)");
