<?php
// ============================================================
// VIGIA DO CRON (missão central, Etapa 8)
// O cron não consegue avisar que ele mesmo parou. Quem confere é outra entrada que roda sozinha: o Conector do
// WhatsApp (consulta o site a cada poucos segundos) e as telas do admin. Se o cron não roda há CRON_VIGIA_MIN
// minutos, avisa o dono no WhatsApp (no máximo uma vez por hora) e abre uma tarefa no Cérebro.
// Quando o cron volta, o próprio cron.php avisa (cron_vigia_voltou).
// Honestidade: o aviso só sai se houver um canal de WhatsApp funcionando; sem conector, fica só a tarefa e o aviso
// na tela.
// ============================================================
require_once __DIR__ . '/whatsapp.php';
const CRON_VIGIA_MIN = 20;
const CRON_VIGIA_REPETIR_MIN = 60;

function cron_vigia_estado() {
    $u = json_decode((string)get_config('cron_ultimo', ''), true);
    if (!is_array($u) || empty($u['quando'])) return null; // nunca rodou aqui (instalação nova): nada para comparar
    $int = json_decode((string)get_config('cron_interrompido', ''), true);
    return ['min' => (int)floor((time() - (int)$u['quando']) / 60), 'ultimo' => $u,
        'interrompido' => is_array($int) && (int)($int['quando'] ?? 0) > (int)$u['quando'] ? $int : null];
}

function cron_vigia_avisar_dono($texto) {
    $numero = get_config('mkt_whatsapp', '') ?: get_config('prosp_whatsapp_alerta', '');
    if ($numero === '' || !function_exists('wa_remetente')) return false;
    $rem = wa_remetente(['wa_modo' => 'plataforma']);
    if (!$rem) return false;
    try { return (bool)(wa_enviar_agora($rem, $numero, $texto, ['evento' => 'alerta_cron'])['ok'] ?? false); } catch (Throwable $e) { return false; }
}

// Chamado pelo conector e pelas telas do admin. Barato: uma leitura de configuração quando está tudo bem.
function cron_vigia() {
    try {
        $e = cron_vigia_estado();
        if (!$e || $e['min'] < CRON_VIGIA_MIN) return null;
        global $pdo;
        // Trava atômica: só uma requisição por hora grava o horário do aviso e envia (o conector chama em paralelo)
        $agora = time();
        $st = $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES ('cron_alerta_em', ?)
            ON CONFLICT (chave) DO UPDATE SET valor = EXCLUDED.valor
            WHERE configuracoes.valor !~ '^[0-9]+$' OR configuracoes.valor::bigint < ? RETURNING chave");
        $st->execute([(string)$agora, $agora - CRON_VIGIA_REPETIR_MIN * 60]);
        if (!$st->fetchColumn()) return 'ja_avisado';
        $onde = $e['interrompido'] ? ' A última execução parou no meio, depois de "' . mb_substr((string)$e['interrompido']['depois_de'], 0, 40) . '".' : '';
        $texto = "⚠️ GDS: a rotina automática (cron) não roda há {$e['min']} minutos; deveria rodar a cada 5.{$onde}\n"
            . "Enquanto isso ficam parados: lembretes, cobranças, prospecção automática e o aprendizado do Cérebro.\n"
            . "Confira na Hostinger: Avançado → Cron Jobs.\n(Aviso automático do assistente virtual do GDS. Repito em 1 hora se continuar.)";
        $enviou = cron_vigia_avisar_dono($texto);
        require_once __DIR__ . '/cerebro_nucleo.php';
        cerebro_tarefa_criar('saude_plataforma', "O cron não roda há {$e['min']} minutos: conferir Avançado → Cron Jobs na Hostinger.",
            ['destino' => 'dono', 'area' => 'operacao', 'chave' => 'cron_parado', 'origem' => 'sistema', 'ajuste' => 30]);
        try { $pdo->prepare("INSERT INTO jarvis_historico (acao, detalhe, status) VALUES ('vigia', ?, ?)")
            ->execute(["Cron parado há {$e['min']} min" . ($enviou ? ': dono avisado no WhatsApp.' : ': sem WhatsApp disponível, só tarefa.'), $enviou ? 'feito' : 'erro']); } catch (Throwable $x) {}
        return $enviou ? 'avisou' : 'sem_canal';
    } catch (Throwable $x) {
        error_log('GDS vigia do cron: ' . mb_substr($x->getMessage(), 0, 200));
        return null;
    }
}

// Chamado no fim do cron.php: se havia aviso de parada em aberto, diz que voltou e fecha a tarefa
function cron_vigia_voltou() {
    $em = (string)get_config('cron_alerta_em', '');
    if (!preg_match('/^\d+$/', $em)) return false;
    set_config('cron_alerta_em', '');
    cron_vigia_avisar_dono('✅ GDS: a rotina automática (cron) voltou a rodar. (Aviso automático do assistente virtual do GDS.)');
    try {
        require_once __DIR__ . '/cerebro_nucleo.php';
        if (nucleo_pronto()) foreach (cerebro_q("SELECT id FROM cerebro_tarefas WHERE chave='cron_parado' AND estado IN ('nova','aguardando_aprovacao','pausada')") as $t)
            cerebro_tarefa_mudar((int)$t['id'], ['nova', 'aguardando_aprovacao', 'pausada'], 'concluida', 'sistema', 'O cron voltou a rodar.');
    } catch (Throwable $x) {}
    return true;
}
