<?php
// ============================================================
// API DO ENGENHEIRO (missão central, Etapa 6)
// Quem chama: o Claude Code agendado do dono (o "engenheiro"). Ele lê as tarefas de engenharia que o Cérebro
// abriu, corrige num branch, roda os testes e relata. PUBLICAR só depois do OK do dono (decisão de 2026-12-08):
//   nova ──pegar──▶ em_andamento ──relatar──▶ aguardando_aprovacao ──(dono autoriza na tela)──▶ nova (publicar autorizado)
//   nova (autorizada) ──pegar──▶ em_andamento ──publicado──▶ concluida
// O engenheiro NÃO aprova nada, NÃO mexe em tarefa de outro destino, NÃO muda controles, limites nem a própria chave.
// Autenticação: cabeçalho X-GDS-Chave com a chave gerada em Admin → Cérebro → Controles (guardada só como hash).
// Parada de emergência ou Cérebro pausado: responde 423 e não entrega nada.
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/migracoes.php';
require_once __DIR__ . '/../includes/cerebro.php';
require_once __DIR__ . '/../includes/cerebro_nucleo.php';
require_once __DIR__ . '/../includes/engenheiro_conselheiro.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function eng_resp($cod, $dados) { http_response_code($cod); echo json_encode($dados, JSON_UNESCAPED_UNICODE); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') eng_resp(405, ['ok' => false, 'erro' => 'Use POST.']);
gds_garantir_schema();
$hash = (string)get_config('engenheiro_chave_hash', '');
$enviada = (string)($_SERVER['HTTP_X_GDS_CHAVE'] ?? '');
if ($hash === '' || $enviada === '' || !hash_equals($hash, hash('sha256', $enviada))) eng_resp(403, ['ok' => false, 'erro' => 'Chave inválida.']);
if (!nucleo_pronto()) eng_resp(503, ['ok' => false, 'erro' => 'Banco sem a central do Cérebro (migração 61).']);
if (cerebro_emergencia() || cerebro_pausado()) eng_resp(423, ['ok' => false, 'erro' => 'Cérebro pausado ou parada de emergência: nada a fazer agora.']);
// 1 MB: o site entregue pelo engenheiro (base64) é o maior corpo aceito
$dados = json_decode((string)file_get_contents('php://input', false, null, 0, 1024 * 1024), true);
if (!is_array($dados)) eng_resp(400, ['ok' => false, 'erro' => 'JSON inválido.']);
set_config('engenheiro_ultimo', (string)time());

$acao = (string)($dados['acao'] ?? '');
$id = (int)($dados['id'] ?? 0);
$txt = fn($k, $max) => mb_substr(trim(strip_tags((string)($dados[$k] ?? ''))), 0, $max);
// Só tarefas do engenheiro (destino fixo): o id de outra tarefa nunca é tocado
$tarefa = function ($id) {
    return cerebro_q("SELECT * FROM cerebro_tarefas WHERE id=? AND destino='engenheiro'", [(int)$id])[0] ?? null;
};
$autorizada = fn($t) => $t['estado'] === 'nova' && is_array($r = json_decode((string)$t['resultado'], true)) && !empty($r['branch']);

try {
    switch ($acao) {
        case 'listar':
            $l = cerebro_q("SELECT id, tipo, titulo, area, prioridade, estado, dados, resultado, tentativas, criado_em FROM cerebro_tarefas
                WHERE destino='engenheiro' AND estado IN ('nova','em_andamento','aguardando_aprovacao') ORDER BY prioridade DESC, id LIMIT 20");
            eng_resp(200, ['ok' => true, 'tarefas' => array_map(fn($t) => [
                'id' => (int)$t['id'], 'tipo' => $t['tipo'], 'titulo' => $t['titulo'], 'area' => $t['area'], 'prioridade' => (int)$t['prioridade'], 'estado' => $t['estado'],
                'publicar_autorizado' => $autorizada($t), 'dados' => json_decode((string)$t['dados'], true), 'relato' => json_decode((string)$t['resultado'], true),
                'tentativas' => (int)$t['tentativas'], 'criada_em' => $t['criado_em']], $l),
                'regras' => 'Corrija num branch engenheiro/<algo> (nunca main, master ou branch de publicação), rode tests/seguranca.cjs e tests/funcional.cjs e relate. Publique só tarefa com publicar_autorizado=true. Tarefa tipo "site": pegar → site_dados → monte o HTML pelo Padrão GDS → site_entregar (fica como prévia para o dono aprovar; não use relatar).']);
        case 'situacao':
            eng_resp(200, ['ok' => true, 'situacao' => eng_situacao()]);
        case 'dicas':
            eng_resp(200, ['ok' => true] + eng_receber_dicas($dados['dicas'] ?? []));
        case 'site_dados':
        case 'site_entregar':
            $t = $tarefa($id);
            if (!$t || $t['tipo'] !== 'site' || $t['estado'] !== 'em_andamento') eng_resp(409, ['ok' => false, 'erro' => 'Pegue uma tarefa de site antes.']);
            if ($acao === 'site_dados') { $sd = eng_site_dados($t); eng_resp($sd ? 200 : 404, $sd ? ['ok' => true, 'site' => $sd] : ['ok' => false, 'erro' => 'Empresa do pedido não existe mais.']); }
            $html = base64_decode((string)($dados['html_b64'] ?? ''), true);
            if ($html === false || $html === '') eng_resp(400, ['ok' => false, 'erro' => 'Mande o HTML em html_b64 (base64).']);
            $r = eng_site_entregar($t, $html, (string)($dados['resumo'] ?? ''));
            eng_resp($r['ok'] ? 200 : 400, $r);
        case 'pegar':
            $t = $tarefa($id);
            if (!$t || $t['estado'] !== 'nova') eng_resp(409, ['ok' => false, 'erro' => 'Tarefa não está livre.']);
            if (!cerebro_tarefa_mudar($id, ['nova'], 'em_andamento', 'engenheiro', $autorizada($t) ? 'Publicando (autorizado pelo dono).' : 'Engenheiro começou.')) eng_resp(409, ['ok' => false, 'erro' => 'Outro processo pegou antes.']);
            $pdo->prepare("UPDATE cerebro_tarefas SET travada_ate = NOW() + INTERVAL '3 hours' WHERE id=?")->execute([$id]);
            eng_resp(200, ['ok' => true, 'publicar_autorizado' => $autorizada($t)]);
        case 'relatar':
            $t = $tarefa($id);
            if (!$t || $t['estado'] !== 'em_andamento') eng_resp(409, ['ok' => false, 'erro' => 'Pegue a tarefa antes de relatar.']);
            $branch = $txt('branch', 120);
            // Só branch próprio do engenheiro: um push em main, master ou no branch de trabalho publica sozinho na Hostinger
            // (.github/workflows/hostinger.yml), o que pularia o OK do dono
            if (!preg_match('#^engenheiro/[A-Za-z0-9._-][A-Za-z0-9._/-]{0,100}$#', $branch) || str_contains($branch, '..')) eng_resp(400, ['ok' => false, 'erro' => 'Use um branch que comece com engenheiro/ (main, master e os branches de publicação são proibidos).']);
            $testes = is_array($dados['testes'] ?? null) ? array_slice(array_map(fn($v) => mb_substr((string)$v, 0, 80), $dados['testes']), 0, 6, true) : [];
            if (!$testes) eng_resp(400, ['ok' => false, 'erro' => 'Informe o resultado real dos testes (seguranca e funcional).']);
            $relato = ['branch' => $branch, 'commit' => preg_match('/^[0-9a-f]{7,40}$/', $c = $txt('commit', 40)) ? $c : '', 'resumo' => $txt('resumo', 2000),
                'testes' => $testes, 'arquivos' => array_slice(array_map(fn($f) => mb_substr((string)$f, 0, 160), (array)($dados['arquivos'] ?? [])), 0, 40), 'relatado_em' => date('c')];
            cerebro_tarefa_mudar($id, ['em_andamento'], 'aguardando_aprovacao', 'engenheiro', 'Correção pronta no branch ' . $branch . '. Esperando o OK do dono para publicar.', ['resultado' => $relato, 'evidencia' => 'Testes: ' . json_encode($testes, JSON_UNESCAPED_UNICODE)]);
            eng_resp(200, ['ok' => true, 'estado' => 'aguardando_aprovacao']);
        case 'publicado':
            $t = $tarefa($id);
            $r = json_decode((string)($t['resultado'] ?? ''), true);
            if (!$t || $t['estado'] !== 'em_andamento' || empty($r['branch'])) eng_resp(409, ['ok' => false, 'erro' => 'Só uma tarefa autorizada pelo dono e pega para publicar pode ser marcada como publicada.']);
            $aut = cerebro_q("SELECT 1 FROM cerebro_tarefa_log WHERE tarefa_id=? AND de='aguardando_aprovacao' AND para='nova' AND ator='dono' LIMIT 1", [$id]);
            if (!$aut) eng_resp(403, ['ok' => false, 'erro' => 'O dono não autorizou publicar.']);
            $r['publicado_em'] = date('c'); $r['publicacao'] = $txt('evidencia', 1000);
            cerebro_tarefa_mudar($id, ['em_andamento'], 'concluida', 'engenheiro', 'Publicado.', ['resultado' => $r, 'evidencia' => $r['publicacao']]);
            eng_resp(200, ['ok' => true, 'estado' => 'concluida']);
        case 'falhar':
            $t = $tarefa($id);
            if (!$t || $t['estado'] !== 'em_andamento') eng_resp(409, ['ok' => false, 'erro' => 'A tarefa não está em andamento.']);
            cerebro_tarefa_falhar($id, $txt('erro', 1000) ?: 'Falhou sem detalhe.', 'engenheiro');
            eng_resp(200, ['ok' => true]);
        default:
            eng_resp(400, ['ok' => false, 'erro' => 'Ação desconhecida.']);
    }
} catch (Throwable $e) {
    error_log('GDS engenheiro: ' . $e->getMessage());
    eng_resp(500, ['ok' => false, 'erro' => 'Erro interno.']);
}
