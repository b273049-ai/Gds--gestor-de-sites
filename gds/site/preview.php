<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/site_render.php';

// Autenticação: admin vê qualquer empresa, a empresa só vê a própria
if (empty($_SESSION['usuario_id'])) { http_response_code(403); echo 'Acesso negado.'; exit; }
$empresaIdSolicitada = (int)($_GET['empresa_id'] ?? 0);
if (($_SESSION['role'] ?? '') !== 'admin' && (int)($_SESSION['empresa_id'] ?? 0) !== $empresaIdSolicitada) {
    http_response_code(403); echo 'Acesso negado.'; exit;
}
// Isolamento: a prévia roda com origem opaca (sandbox), então um script do site não alcança a tela do
// painel que a mostra. O Estúdio IA conversa com ela só por postMessage (seleção de elemento abaixo).
gds_csp_site(true);
session_write_close(); // a pré-visualização não precisa travar a sessão (o Estúdio IA faz chamadas longas em paralelo)

$modo = ($_GET['modo'] ?? 'template') === 'ia' ? 'ia' : 'template';

gds_garantir_schema();
$empresa = site_buscar_empresa('e.id = ?', $empresaIdSolicitada);
if (!$empresa) { echo 'Empresa não encontrada.'; exit; }

// Versão do histórico (ex.: site entregue pelo engenheiro esperando aprovação): mostra sem aplicar
$versaoId = (int)($_GET['versao_id'] ?? 0);
if ($versaoId > 0) {
    $v = $pdo->prepare("SELECT html FROM site_versoes WHERE id = ? AND empresa_id = ?");
    $v->execute([$versaoId, $empresaIdSolicitada]);
    $vh = $v->fetchColumn();
    if ($vh === false) { echo 'Versão não encontrada.'; exit; }
    $empresa['html_gerado'] = $vh; $modo = 'ia';
}
$dados = site_carregar_dados($empresa);
$estado = site_estado_vazio();

require_once __DIR__ . '/../includes/site_extras.php';
if ($modo === 'ia') {
    if (empty($empresa['html_gerado'])) {
        echo '<p style="font-family:sans-serif;padding:40px;text-align:center;color:#666;">Nenhum site gerado por IA ainda. Abra o Estúdio IA, descreva o negócio e clique em "Gerar meu site".</p>';
        exit;
    }
    $html = site_extras_aplicar(site_render_ia($empresa, $dados, $estado, true), $empresa, $dados['modo'] ?? '');
} else {
    $html = site_extras_aplicar(site_render_template($empresa, $dados, $estado, true), $empresa, $dados['modo'] ?? '');
}
echo preg_replace('#</body>#i', str_replace(['\\', '$'], ['\\\\', '\\$'], preview_script_selecao()) . '</body>', $html, 1);

// "Selecionar elemento" do Estúdio IA: o painel pede por postMessage e a prévia devolve a descrição do
// elemento clicado (só texto; o painel trata como dado, nunca como HTML).
function preview_script_selecao() {
    return <<<'JS'
<script>(function(){var lig=false,st=document.createElement('style');
st.textContent='html.gds-selecionando *{cursor:crosshair!important}html.gds-selecionando [data-gds-hover]{outline:2px dashed #8b5cf6!important;outline-offset:2px}[data-gds-sel]{outline:3px solid #8b5cf6!important;outline-offset:2px}';
document.head.appendChild(st);
function limpa(a){[].forEach.call(document.querySelectorAll('['+a+']'),function(x){x.removeAttribute(a);});}
addEventListener('message',function(e){if(e.source!==parent||!e.data||e.data.gds!=='selecao')return;lig=!!e.data.ligar;document.documentElement.classList.toggle('gds-selecionando',lig);if(e.data.limpar)limpa('data-gds-sel');});
document.addEventListener('mouseover',function(e){if(!lig)return;limpa('data-gds-hover');e.target.setAttribute('data-gds-hover','1');},true);
document.addEventListener('click',function(e){if(!lig)return;e.preventDefault();e.stopPropagation();var el=e.target;el.removeAttribute('data-gds-hover');
var sec=el.closest('section,header,footer,[data-page]'),comp=el.closest('.gds-c'),h=sec&&sec.querySelector('h1,h2,h3');
limpa('data-gds-sel');el.setAttribute('data-gds-sel','1');lig=false;document.documentElement.classList.remove('gds-selecionando');
parent.postMessage({gds:'elemento',elemento:{tag:el.tagName.toLowerCase(),id:el.id||'',classes:(el.getAttribute('class')||'').replace('gds-selecionando',''),texto:(el.innerText||'').trim().replace(/\s+/g,' ').slice(0,200),
html:el.outerHTML.replace(/ data-gds-(hover|sel)="1"/g,'').slice(0,1500),secao:sec?((sec.id||(sec.dataset&&sec.dataset.page)||'')+(h?' "'+h.innerText.trim().slice(0,60)+'"':'')):'',componente:comp?(comp.id||comp.className).slice(0,60):''}},'*');},true);})();</script>
JS;
}
