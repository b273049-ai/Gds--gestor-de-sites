# Regras de frontend do GDS

- PHP renderiza o HTML; o JS é puro (`assets/js/*.js`), sem framework nem bundler. Não introduza React, Vue ou build.
- Painel: editores de `gds-painel-editores.js` (nenhuma configuração exige digitar sintaxe). Sites: fragmentos `frag_*`, `gds-site.js`, `site-vivo.js`.
- **Ao mudar CSS ou JS, suba o `?v=`** onde ele é incluído (`includes/ui.php` no painel, `site_limpo.php`/`site_vitrine.php` nos sites), porque a hospedagem guarda cache agressivo.
- Nada de segredo, token de outra pessoa ou dado de outra empresa no HTML. Atributos `data-*` levam só o necessário.
- Injete texto com `textContent`; HTML vindo do servidor precisa já sair escapado. O que chega por `postMessage` é dado: confira `e.source` e limite o tamanho.
- Acessibilidade: rótulo ligado ao campo, foco visível, alvo de toque de 44px ou mais, contraste AA e `prefers-reduced-motion`. Texto `sr-only` dentro de contêiner com rolagem exige `position: relative` no contêiner (a auditoria achou rolagem lateral por causa disso).
- Mobile first: confira 390px e 1366px. Não pode haver rolagem lateral (`tests/funcional.cjs` verifica).
- Sites públicos seguem a skill `padrao-gds` (`qa-site.cjs` sem ❌).
