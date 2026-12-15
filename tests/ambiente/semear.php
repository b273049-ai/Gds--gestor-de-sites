<?php
// Dados FICTÍCIOS para os testes (banco gds_teste). Cria: admin, Empresa A (agendamento), Empresa B (delivery),
// um usuário de cada empresa, e registros em cada tabela principal — os da Empresa B levam a marca SEGREDO_B
// para os testes detectarem vazamento. Grava os ids em tests/resultados/fixtures.json.
if (getenv('GDS_DB_NAME') !== 'gds_teste') { fwrite(STDERR, "Recusado: semear.php só roda no banco gds_teste.\n"); exit(1); }
require __DIR__ . '/../../gds/config/db.php';
require __DIR__ . '/../../gds/includes/migracoes.php';
gds_garantir_schema(true);
$senha = password_hash('Senha-Teste-123', PASSWORD_DEFAULT);
$ins = function ($sql, $p) use ($pdo) { $st = $pdo->prepare($sql . ' RETURNING id'); $st->execute($p); return (int)$st->fetchColumn(); };

$planoIa = $ins("INSERT INTO planos (nome, valor, permite_ia, max_profissionais) VALUES ('Plano Teste', 49.90, true, 10)", []);
$seg = fn($slug) => (int)$pdo->query("SELECT id FROM segmentos WHERE slug=" . $pdo->quote($slug))->fetchColumn() ?: null;
$admin = $ins("INSERT INTO usuarios (nome, email, senha_hash, role) VALUES ('Admin Teste', 'admin@teste.local', ?, 'admin')", [$senha]);

$f = ['admin' => ['id' => $admin, 'email' => 'admin@teste.local'], 'senha' => 'Senha-Teste-123'];
foreach (['A' => ['barbearia', 'agendamento'], 'B' => ['pizzaria', 'catalogo']] as $L => [$segSlug, $modo]) {
    $marca = $L === 'B' ? 'SEGREDO_B' : 'DADO_A';
    $e = $ins("INSERT INTO empresas (nome, slug, email, status, plano_id, segmento_id, whatsapp, modo_atendimento) VALUES (?,?,?,'ativo',?,?,?,?)",
        ["Empresa $L Teste", 'empresa-' . strtolower($L) . '-teste', "empresa" . strtolower($L) . "@teste.local", $planoIa, $seg($segSlug), $L === 'A' ? '11999990001' : '11999990002', $modo]);
    $pdo->prepare("INSERT INTO sites (empresa_id, publicado, titulo) VALUES (?, true, ?)")->execute([$e, "Site $L"]);
    $u = $ins("INSERT INTO usuarios (empresa_id, nome, email, senha_hash, role) VALUES (?,?,?,?, 'empresa')", [$e, "Dono $L", "dono" . strtolower($L) . "@teste.local", $senha]);
    $prof = $ins("INSERT INTO profissionais (empresa_id, nome) VALUES (?,?)", [$e, "Profissional $marca"]);
    $serv = $ins("INSERT INTO servicos (empresa_id, nome, preco, duracao_minutos) VALUES (?,?,?,30)", [$e, "Servico $marca", 50]);
    $cli = $ins("INSERT INTO clientes (empresa_id, nome, telefone) VALUES (?,?,?)", [$e, "Cliente $marca", '1198888000' . ($L === 'A' ? 1 : 2)]);
    $ag = $ins("INSERT INTO agendamentos (empresa_id, cliente_id, servico_id, profissional_id, data_hora, status, observacoes) VALUES (?,?,?,?, NOW() + INTERVAL '2 days', 'agendado', ?)",
        [$e, $cli, $serv, $prof, "Obs $marca"]);
    $ped = $ins("INSERT INTO pedidos (empresa_id, cliente_id, descricao, valor, status, token) VALUES (?,?,?,?, 'novo', ?)", [$e, $cli, "Pedido $marca", 80, bin2hex(random_bytes(16))]);
    $lead = $ins("INSERT INTO leads (empresa_id, nome, mensagem, telefone) VALUES (?,?,?,?)", [$e, "Lead $marca", "Mensagem $marca", '11977770000']);
    $aval = $ins("INSERT INTO avaliacoes (empresa_id, nome_autor, nota, comentario, aprovado) VALUES (?,?,5,?, false)", [$e, "Avaliador $marca", "Comentario $marca"]);
    $cup = $ins("INSERT INTO cupons (empresa_id, codigo, desconto_percentual) VALUES (?,?, 10)", [$e, $L === 'B' ? 'CUPOMB' : 'CUPOMA']);
    $imo = 0; try { $imo = $ins("INSERT INTO imoveis (empresa_id, titulo) VALUES (?,?)", [$e, "Imovel $marca"]); } catch (PDOException $x) {}
    $f[$L] = ['empresa_id' => $e, 'slug' => 'empresa-' . strtolower($L) . '-teste', 'usuario_id' => $u, 'email' => "dono" . strtolower($L) . "@teste.local", 'profissional_id' => $prof, 'servico_id' => $serv,
        'cliente_id' => $cli, 'agendamento_id' => $ag, 'pedido_id' => $ped, 'lead_id' => $lead, 'avaliacao_id' => $aval, 'cupom_id' => $cup, 'imovel_id' => $imo];
}
// Usuário extra da Empresa A para os testes de desativação/suspensão
$f['A2'] = ['usuario_id' => $ins("INSERT INTO usuarios (empresa_id, nome, email, senha_hash, role) VALUES (?,?,?,?, 'empresa')", [$f['A']['empresa_id'], 'Funcionario A', 'func.a@teste.local', $senha]), 'email' => 'func.a@teste.local'];
// Lead da prospecção com dados "do Google" maliciosos (XSS armazenado vindo de fonte externa)
$f['prospect_xss'] = $ins("INSERT INTO prospects (nome, categoria, cidade, nota, avaliacoes, avaliacoes_texto, status, origem_id) VALUES (?,?,?,4.8,120,?, 'novo', 'g:xss')",
    ['<img src=x onerror="window.__xss=\'prospect-nome\'">Bar XSS', '<svg onload="window.__xss=\'prospect-cat\'">', 'Jundiaí', json_encode([['nota' => 5, 'texto' => '<img src=x onerror="window.__xss=\'prospect-review\'">ótimo']])]);
// Vendedores: V1 e V2 (leads já conferidos: a verificação em segundo plano não sai para a internet no teste), cada um com os próprios leads (os do V2 levam SEGREDO_V2) e uma venda do V2
$f['plano_basico'] = $ins("INSERT INTO planos (nome, valor) VALUES ('Plano Basico', 119.90)", []);
foreach (['V1', 'V2'] as $V) {
    $uid = $ins("INSERT INTO usuarios (nome, email, senha_hash, role) VALUES (?,?,?, 'vendedor')", ["Vendedor $V", strtolower($V) . "@teste.local", $senha]);
    $marca = $V === 'V2' ? 'SEGREDO_V2' : 'LEAD_V1';
    $l1 = $ins("INSERT INTO prospects (nome, categoria, cidade, whatsapp, status, origem_id, vendedor_id, pontuacao, verificado_em, wa_existe) VALUES (?,?,?,?, 'novo', ?, ?, 80, NOW(), true)", ["Barbearia $marca", 'Barbearia', 'Campinas', '5511988887' . ($V === 'V1' ? '001' : '002'), 'g:' . strtolower($V) . '-1', $uid]);
    $l2 = $ins("INSERT INTO prospects (nome, categoria, cidade, whatsapp, status, origem_id, vendedor_id, pontuacao, verificado_em, wa_existe) VALUES (?,?,?,?, 'negociando', ?, ?, 70, NOW(), true)", ["Pet $marca", 'Pet shop', 'Campinas', '5511988886' . ($V === 'V1' ? '001' : '002'), 'g:' . strtolower($V) . '-2', $uid]);
    $f[$V] = ['id' => $uid, 'email' => strtolower($V) . '@teste.local', 'lead_id' => $l1, 'lead2_id' => $l2];
}
$f['V2']['venda_id'] = $ins("INSERT INTO vendas_vendedor (vendedor_id, cliente_nome, valor_criacao, plano_id, valor_plano, comissao_pct, comissao) VALUES (?, 'Venda SEGREDO_V2', 800, ?, 69.90, 50, 400)", [$f['V2']['id'], $f['plano_basico']]);
@mkdir(__DIR__ . '/../resultados', 0755, true);
file_put_contents(__DIR__ . '/../resultados/fixtures.json', json_encode($f, JSON_PRETTY_PRINT));
echo "Fixtures criadas: admin, Empresa A ({$f['A']['empresa_id']}), Empresa B ({$f['B']['empresa_id']}).\n";
