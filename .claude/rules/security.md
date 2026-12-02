# Regras de segurança do GDS (permanentes)

Valem para toda mudança em `gds/`. Origem: auditoria de 2026-12 (`docs/auditoria/`).

1. **Autorização sempre no servidor.** Toda tela ou API do painel começa com `exigir_login('admin'|'empresa')`, que confere sessão, papel, usuário ativo, empresa não suspensa e CSRF. Menu escondido, botão desabilitado ou validação em JavaScript **não são** proteção.
2. **CSRF:** formulário do painel leva `csrf_campo()`; fetch manda `csrf_token` (o padrão é `FormData` com o meta `csrf-token`); link que muda dado leva `csrf_qs()` e o nome do parâmetro entra em `GDS_ACOES_GET`.
3. **Saída escapada:** todo dado do banco, do visitante, do Google ou da IA sai com `e()` no HTML, com `json_encode(..., JSON_HEX_TAG|JSON_HEX_AMP)` dentro de `<script>`, e com `textContent` (não `innerHTML`) no JS. A exceção é HTML gerado de propósito pela plataforma.
4. **Entrada:** limite de tamanho (`mb_substr`), tipo (`(int)`, `valor_decimal`, `cor_hex_valida`, `url_valida_ou_vazia`) e listas de permitidos (`in_array(..., true)`). Nome de coluna ou tabela nunca vem do usuário sem lista fixa.
5. **SQL só com `prepare`/`execute`.** O que for interpolado precisa ser `(int)` ou constante.
6. **Mesma origem:** os sites das empresas ficam em `sitegestor.com/slug`, a mesma origem do painel.
   - Página que mostra conteúdo autoral da empresa ou da IA chama `gds_csp_site()` antes de imprimir.
   - Prévia dentro do painel usa `site/preview.php` (sandbox) e iframe com `sandbox` **sem** `allow-same-origin`.
   - Nunca acesse `contentDocument` de prévia; converse por `postMessage` e trate o que chega como dado.
7. **Segredos:** nunca no HTML ou JS, nunca no Git, nunca em log (`error_log` sem token, chave nem senha). Chaves de integração ficam em `configuracoes` (Admin → Configurações, mascaradas) ou em `config/local.php`. Ao exibir, use `mascarar()`.
8. **Uploads:** o servidor decide a extensão pelo conteúdo (`getimagesize`, assinatura), o nome é aleatório e o arquivo vai para `img_ia_pasta()`. Nunca use a extensão nem o nome enviados.
9. **URL externa buscada pelo servidor** (analisador de sites, fotos, webhooks de saída): valide contra endereço interno, inclusive em cada redirecionamento (veja `com_url_valida()` em `includes/comercial.php`).
10. **Erros:** em produção `display_errors=0`. Mensagem técnica só para o admin. Nunca mostre SQL, caminho ou pilha para visitante ou empresa.
11. **Nunca declare seguro sem teste:** mudança em autenticação, autorização, API, upload ou isolamento roda `node tests/seguranca.cjs` (veja `testing.md`).
