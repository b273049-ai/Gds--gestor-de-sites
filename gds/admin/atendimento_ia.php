<?php
require_once __DIR__ . '/../includes/auth.php';
exigir_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'config') {
        set_config('mkt_orcamento_ia', ($_POST['orcamento_ia'] ?? '0') === '1' ? '1' : '0');
        set_config('mkt_dm_ia', ($_POST['dm_ia'] ?? '0') === '1' ? '1' : '0');
        set_config('mkt_resp_publica', ($_POST['resp_publica'] ?? '0') === '1' ? '1' : '0');
        flash('sucesso', 'Configurações salvas.');
    } elseif ($acao === 'palavra') {
        $palavra = mb_strtolower(trim(mb_substr((string)($_POST['palavra'] ?? ''), 0, 60)));
        $vars = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($_POST['respostas'] ?? '')))));
        if ($palavra === '' || !$vars) {
            flash('erro', 'Informe a palavra e pelo menos uma resposta.');
        } else {
            $pdo->prepare("INSERT INTO marketing_respostas (palavra, respostas, ativo) VALUES (?, ?::jsonb, true)
                ON CONFLICT (palavra) DO UPDATE SET respostas = EXCLUDED.respostas, ativo = true")
                ->execute([$palavra, json_encode($vars, JSON_UNESCAPED_UNICODE)]);
            flash('sucesso', 'Palavra "' . $palavra . '" salva com ' . count($vars) . ' resposta(s).');
        }
    } elseif ($acao === 'excluir') {
        $pdo->prepare("DELETE FROM marketing_respostas WHERE id=?")->execute([(int)($_POST['id'] ?? 0)]);
        flash('sucesso', 'Palavra removida.');
    }
    header('Location: atendimento_ia.php'); exit;
}

$palavras = $pdo->query("SELECT id, palavra, respostas FROM marketing_respostas ORDER BY palavra")->fetchAll();
$orcIa = get_config('mkt_orcamento_ia', '0') === '1';
$dmIa = get_config('mkt_dm_ia', '1') === '1';
$respPub = get_config('mkt_resp_publica', '1') === '1';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Respostas do direct - GDS Admin') ?></head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header"><div><h1>Respostas do direct</h1>
        <p class="subtitulo">Quando alguém comentar a palavra-chave do vídeo, o direct responde com uma destas mensagens (sorteia entre as variações, para não ficar repetitivo).</p></div></div>
    <?= flash_render() ?>

    <section class="form-box largo">
        <h3>Como a IA se comporta</h3>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="config">
            <label><input type="checkbox" name="dm_ia" value="1" <?= $dmIa ? 'checked' : '' ?>> A IA conversa no direct quando a mensagem não é uma palavra-chave nem uma resposta simples (obrigado, oi, ok, não quero)</label><br><br>
            <label><input type="checkbox" name="orcamento_ia" value="1" <?= $orcIa ? 'checked' : '' ?>> A IA pode responder sobre valor / orçamento</label>
            <p class="dica">Desligado (recomendado): quem pergunta valor recebe uma resposta pronta, sem número, e você é avisado para mandar a proposta. Ligado: a IA responde usando só o preço que você cadastrou em Marketing.</p>
            <label><input type="checkbox" name="resp_publica" value="1" <?= $respPub ? 'checked' : '' ?>> Responder também no comentário ("Te chamei no direct!")</label><br><br>
            <button type="submit">Salvar</button>
        </form>
        <p class="dica">O provedor da IA (Claude, Groq, Cerebras, Gemini...) e a IA reserva ficam em <a href="configuracoes.php">Configurações → Inteligência Artificial</a>.</p>
    </section>

    <section class="form-box largo">
        <h3>Palavras-chave dos vídeos</h3>
        <p class="dica">Uma resposta por linha. Use {nome} (@ da pessoa), {isca} (a sua oferta, em Marketing) e {whats} (o link do seu WhatsApp).</p>
        <?php foreach ($palavras as $p): $vs = json_decode((string)$p['respostas'], true) ?: []; ?>
        <form method="post" style="margin-bottom:18px"><?= csrf_campo() ?><input type="hidden" name="acao" value="palavra">
            <input type="text" name="palavra" value="<?= e($p['palavra']) ?>" maxlength="60" style="max-width:260px">
            <textarea name="respostas" rows="<?= max(4, count($vs) * 2) ?>" style="width:100%;margin-top:6px"><?= e(implode("\n", $vs)) ?></textarea>
            <button type="submit">Salvar</button>
            <button type="submit" name="acao" value="excluir" onclick="return confirm('Remover esta palavra?')">Remover</button>
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        </form>
        <?php endforeach; ?>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="palavra">
            <h4>Nova palavra</h4>
            <input type="text" name="palavra" placeholder="ex.: site, quero, agendar" maxlength="60" style="max-width:260px">
            <textarea name="respostas" rows="4" style="width:100%;margin-top:6px" placeholder="Oi, {nome}! {isca} Me conta qual é o seu negócio. WhatsApp: {whats}"></textarea>
            <button type="submit">Adicionar</button>
        </form>
    </section>
</main>
</div>
</body>
</html>
