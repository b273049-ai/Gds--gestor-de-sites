<?php
// Fase C — pisos comerciais (R$ 1.000 de criação e R$ 100/mês) e exceções autorizadas.
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/comercial_pisos.php';
require_once $RAIZ . '/includes/comercial_politica.php';
require_once $RAIZ . '/includes/vendedores.php';

global $pdo;
$cfgAntes = [];
foreach (['vend_taxa_minima', 'vend_plano_minimo', 'jarvis_preco_minimo', 'prosp_oferta', 'mkt_preco'] as $k) $cfgAntes[$k] = get_config($k, '');
$novoLead = function ($nome) use ($pdo) {
    $st = $pdo->prepare("INSERT INTO prospects (origem_id, fonte, nome, status) VALUES (?, 'teste', ?, 'novo') RETURNING id");
    $st->execute(['teste:' . bin2hex(random_bytes(6)), $nome]);
    return (int)$st->fetchColumn();
};

teste('pisos: padrão é R$ 1.000 de criação e R$ 100/mês', fn() => comercial_pisos() === ['criacao' => 1000.0, 'mensal' => 100.0] ?: json_encode(comercial_pisos()));
teste('pisos: configuração menor (500 / 69,90) não baixa o piso', function () {
    set_config('vend_taxa_minima', '500'); set_config('vend_plano_minimo', '69.90'); set_config('jarvis_preco_minimo', '0');
    $p = comercial_pisos(); return ($p['criacao'] === 1000.0 && $p['mensal'] === 100.0) ?: json_encode($p);
});
teste('pisos: configuração maior sobe o piso', function () {
    set_config('vend_taxa_minima', '1500'); $p = comercial_pisos(); set_config('vend_taxa_minima', '500');
    return $p['criacao'] === 1500.0 ?: json_encode($p);
});
teste('pisos: criação de R$ 500 recusada', fn() => comercial_validar_preco('criacao', 500)['ok'] === false);
teste('pisos: criação de R$ 1.000 aceita (inclusive "1.000,00")', fn() => comercial_validar_preco('criacao', '1.000,00')['ok'] === true);
teste('pisos: mensal de R$ 99,90 recusado', fn() => comercial_validar_preco('mensal', '99,90')['ok'] === false);
teste('pisos: mensal de R$ 100 aceito', fn() => comercial_validar_preco('mensal', 100)['ok'] === true);
teste('pisos: plano anual de R$ 1.080 (=90/mês) recusado', fn() => comercial_validar_preco('mensal', comercial_mensal_do_plano(1080, 'anual'))['ok'] === false);
teste('pisos: vendedores (vend_config) nunca abaixo do piso', fn() => (vend_config()['taxa_minima'] >= 1000 && vend_config()['plano_minimo'] >= 100) ?: json_encode(vend_config()));
teste('pisos: vendedor não vê plano de R$ 99,90 para cliente novo', function () use ($pdo) {
    $pdo->exec("INSERT INTO planos (nome, valor, ativo) VALUES ('Teste 99', 99.90, true)");
    $tem = array_filter(vend_planos(), fn($p) => (float)$p['valor'] < 100);
    return !$tem ?: 'apareceu plano abaixo do piso';
});
teste('pisos: Jarvis não consegue baixar o preço mínimo do piso', function () {
    global $RAIZ; require_once $RAIZ . '/includes/jarvis_poderes.php';
    $c = jp_numeros_cfg();
    return ($c['preco_minimo'][2] >= 100 && $c['taxa_minima'][2] >= 1000 && $c['plano_minimo'][2] >= 100) ?: json_encode([$c['preco_minimo'][2], $c['taxa_minima'][2], $c['plano_minimo'][2]]);
});
teste('pisos: oferta "1.000 por 500 … R$ 99,90/mês" é detectada', fn() => count(comercial_texto_viola_pisos('Criação de R$ 1.000 por R$ 500 até 31/12/2026. Depois R$ 99,90/mês, sem fidelidade')) === 2 ?: json_encode(comercial_texto_viola_pisos('Criação de R$ 1.000 por R$ 500 até 31/12/2026. Depois R$ 99,90/mês')));
teste('pisos: oferta "1º mês por R$ 49" é detectada', fn() => count(comercial_texto_viola_pisos('1º mês por R$ 49, depois R$ 97/mês')) === 2);
teste('pisos: oferta dentro do piso passa', fn() => comercial_texto_viola_pisos('Criação por R$ 1.200 e depois R$ 129,90/mês, sem fidelidade') === []);
teste('pisos: oferta abaixo do piso não é usada nas mensagens', function () {
    set_config('prosp_oferta', 'Criação de R$ 1.000 por R$ 500. Depois R$ 99,90/mês'); set_config('mkt_preco', '');
    global $RAIZ; require_once $RAIZ . '/includes/prospeccao_vendedor.php';
    return prosp_oferta_txt() === '' ?: 'usou: ' . prosp_oferta_txt();
});

// Exceções
$leadA = $novoLead('Lead teste piso A');
$leadB = $novoLead('Lead teste piso B');
teste('excecao: quem não é admin não autoriza', function () use ($leadA) {
    $_SESSION = ['role' => 'empresa', 'usuario_id' => 1];
    return comercial_autorizar_excecao('criacao', 700, $leadA, 'parceria antiga')['ok'] === false;
});
teste('excecao: admin sem motivo é recusado', function () use ($leadA) {
    $_SESSION = ['role' => 'admin', 'usuario_id' => 1];
    return comercial_autorizar_excecao('criacao', 700, $leadA, '')['ok'] === false;
});
teste('excecao: admin com motivo autoriza R$ 700 para o lead A (registro com autor e piso)', function () use ($leadA, $pdo) {
    $_SESSION = ['role' => 'admin', 'usuario_id' => 1];
    $r = comercial_autorizar_excecao('criacao', 700, $leadA, 'indicação de cliente antigo', 1000);
    if (!$r['ok']) return $r['erro'];
    $l = $pdo->query("SELECT * FROM comercial_excecoes_preco WHERE id=" . (int)$r['id'])->fetch();
    return ((float)$l['valor_piso'] === 1000.0 && (float)$l['valor_novo'] === 700.0 && $l['motivo'] !== '' && (int)$l['autor_id'] === 1) ?: json_encode($l);
});
teste('excecao: R$ 700 vale para o lead A', fn() => comercial_validar_preco('criacao', 700, $leadA)['ok'] === true);
teste('excecao: R$ 700 não vale para o lead B', fn() => comercial_validar_preco('criacao', 700, $leadB)['ok'] === false);
teste('excecao: valor diferente (R$ 600) não vale nem para o lead A', fn() => comercial_validar_preco('criacao', 600, $leadA)['ok'] === false);
teste('excecao: vencida não vale', function () use ($leadA, $pdo) {
    $pdo->prepare("UPDATE comercial_excecoes_preco SET expira_em = NOW() - INTERVAL '1 minute' WHERE prospect_id=?")->execute([$leadA]);
    return comercial_validar_preco('criacao', 700, $leadA)['ok'] === false;
});
teste('preco do lead: IA não responde preço abaixo do piso sem exceção', function () use ($leadB) {
    return com_preco_lead_no_piso(['id' => $leadB, 'preco_criacao' => 500, 'preco_mensal' => 99.9]) === false;
});
teste('preco do lead: dentro do piso a IA pode responder', fn() => com_preco_lead_no_piso(['id' => $leadB, 'preco_criacao' => 1000, 'preco_mensal' => 120]) === true);
teste('clientes atuais: a regra não reajusta planos nem empresas (sem UPDATE em planos/empresas)', function () {
    global $RAIZ; $src = file_get_contents($RAIZ . '/includes/comercial_pisos.php');
    return !preg_match('/UPDATE\s+(planos|empresas|pagamentos_assinaturas)/i', $src) ?: 'achou UPDATE';
});

// restaura configurações do banco de teste
foreach ($cfgAntes as $k => $v) set_config($k, $v);
$_SESSION = [];
