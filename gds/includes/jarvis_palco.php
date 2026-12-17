<?php
// Palco de voz do Jarvis (núcleo, legenda, cartões, registro, tela de ativação).
// Usado pelo Jarvis do dono (admin/jarvis.php) e pelo do vendedor (vendedor/jarvis.php).
// Espera: $p (jarvis_perfil), $hud (lista [rótulo, valor, detalhe]), $jvzChips (pedidos rápidos), $jvzStatus (texto da barra).
if (!function_exists('e')) { http_response_code(404); exit; }
?>
    <section class="jvz" id="jvz" data-estado="parado" aria-label="Conversa por voz com <?= e($p['nome']) ?>">
        <div class="jvz-topo">
            <div class="jvz-status"><span class="pt" aria-hidden="true"></span><span>ONLINE</span><span class="ia"><?= e($jvzStatus) ?></span></div>
            <div class="jvz-ferr">
                <button class="jvz-ico" type="button" id="jvzVoz" aria-pressed="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6 9H2v6h4l5 4V5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14"/></svg><span class="rot">Voz</span><span class="sr-only"> (resposta falada)</span></button>
                <button class="jvz-ico" type="button" id="jvzContinua" aria-pressed="false" title="Depois de responder, ele já volta a ouvir"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 2l4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14M7 22l-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/></svg><span class="rot">Conversa contínua</span></button>
                <button class="jvz-ico" type="button" id="jvzRegistroBt" aria-expanded="false" aria-controls="jvzRegistro"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg><span class="rot">Registro</span><span class="sr-only"> da conversa</span></button>
                <button class="jvz-ico" type="button" id="jvzTela" title="Tela cheia"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3"/></svg><span class="sr-only">Tela cheia</span></button>
            </div>
        </div>
        <div class="jvz-palco">
            <div class="jvz-lado esq" id="jvzEsq">
                <div class="jvz-painel"><h3>AGORA</h3><div class="jvz-num"><?php foreach ($hud as [$r, $v, $sub]): ?><div><small><?= e($r) ?></small><strong><?= e((string)$v) ?></strong><span><?= e($sub) ?></span></div><?php endforeach; ?></div></div>
            </div>
            <div class="jvz-centro">
                <button class="jvz-nucleo" type="button" id="jvzNucleo" aria-label="Tocar para falar com <?= e($p['nome']) ?>"><canvas id="jvzOnda" aria-hidden="true"></canvas><i class="r1"></i><i class="r2"></i><i class="r3"></i><i class="r4"></i><b></b></button>
                <p class="jvz-nome"><?= e(mb_strtoupper($p['nome'])) ?></p>
                <div class="jvz-estado" id="jvzEstado" aria-live="polite">EM ESPERA</div>
                <div class="jvz-legenda">
                    <div class="jvz-voce" id="jvzVoce"></div>
                    <div class="jvz-resp" id="jvzResp" aria-live="polite"></div>
                    <div class="jvz-acao" id="jvzAcao" hidden><button type="button" id="jvzSim">Sim</button><button type="button" class="nao" id="jvzNao">Agora não</button></div>
                </div>
            </div>
            <div class="jvz-lado dir" id="jvzDir" aria-live="polite"></div>
        </div>
        <form class="jvz-base" id="jvzForm" autocomplete="off">
            <div class="jvz-chips" aria-label="Pedidos rápidos">
                <?php foreach ($jvzChips as $c): ?><button type="button" data-cmd="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?>
            </div>
            <div class="jvz-linha">
                <div class="jvz-digitar"><label class="sr-only" for="jvzTexto">Escreva para <?= e($p['nome']) ?></label>
                    <input id="jvzTexto" maxlength="2000" placeholder="Ou escreva aqui…" enterkeyhint="send">
                    <button class="jvz-ico" type="submit" title="Enviar"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg><span class="sr-only">Enviar</span></button></div>
                <button class="jvz-mic" type="button" id="jvzMic" aria-pressed="false"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v5M8 22h8"/></svg><span class="sr-only">Falar com <?= e($p['nome']) ?></span></button>
                <div class="jvz-dica">Segure <kbd>espaço</kbd> para falar · <kbd>Esc</kbd> interrompe</div>
            </div>
        </form>
        <aside class="jvz-registro" id="jvzRegistro" aria-label="Registro da conversa">
            <header><h2>REGISTRO</h2><button class="jvz-ico" type="button" id="jvzFechar"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg><span class="sr-only">Fechar registro</span></button></header>
            <div class="jvz-msgs" id="jvzMsgs"></div>
            <div class="jvz-opcoes">
                <label>Voz do <?= e($p['nome']) ?> neste aparelho<select id="jvzVozes"><option value="">Automática</option></select></label>
                <label class="chk"><input type="checkbox" id="jvzAcordar"> Chamar dizendo "<?= e($p['nome']) ?>" (escuta enquanto esta tela estiver aberta)</label>
                <form method="post" onsubmit="return confirm('Apagar toda a conversa?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="limpar_conversa"><button class="jvz-limpar" type="submit">Apagar a conversa</button></form>
            </div>
        </aside>
        <div class="jvz-ativar" id="jvzAtivar">
            <div class="caixa">
                <div class="jvz-boot" id="jvzBoot" aria-hidden="true"></div>
                <button class="jvz-ligar" type="button" id="jvzLigar">Ativar <?= e($p['nome']) ?></button>
                <p>Ele te cumprimenta, conta o que importa hoje e conversa por voz.</p>
                <button class="jvz-silencio" type="button" id="jvzMudo">Entrar sem som</button>
            </div>
        </div>
    </section>
