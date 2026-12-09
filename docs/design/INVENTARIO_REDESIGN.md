# Inventário do redesign visual do GDS

Gerado na auditoria de 2026-12-09. Estado: **Pendente** = visual antigo; **1ª versão** = redesenhada, aguardando aprovação; **Aprovada** = o dono aprovou.

Todas as telas dos três painéis carregam `assets/css/style.css` por `painel_head()` (exceções marcadas). Por isso o redesign começa pelo design system global: ele muda as ~70 telas de uma vez; depois cada tela recebe a sua composição.

## Onda 1 — base global (2026-12-09, publicada)
- **Design system** em `assets/css/style.css` (tokens no `:root` + camada "DESIGN SYSTEM GDS" no fim): preto profundo `#04070e`, superfícies de vidro escuro com borda luminosa fina, azul `#3d74ff`/`#2f62e8`, azul-gelo `#9fd0ff` nos destaques, ciano `#4cc3ff` no lugar do roxo antigo. Vale para as ~70 telas dos três painéis.
- **Barra superior** em todas as telas (`painel_topo()` em `includes/ui.php`, chamada no fim de cada `_sidebar.php`): onde você está, busca **Ctrl+K**, estado do sistema (só admin), atalho do Jarvis (admin e vendedor) e menu da conta.
- **Paleta de comandos** (`gds-app.js`): montada a partir do menu do próprio papel, então nunca mostra tela de outro papel (teste `design` em `tests/funcional.cjs`).
- **Cérebro ao vivo**: núcleo central em canvas (esfera de rede com órbitas), inspirado nas referências "JARVIS AI Core" e "Data Observability" de `docs/design/referencias/` — não é cópia delas. O comportamento sai do estado real: `ocioso`, `executando` (pulsos correndo pelas ligações), `aprendendo` (memória atualizada há menos de 15 min), `aguardando` (âmbar), `erro` (falha há menos de 1 h), `parado` (pausa/emergência, sem movimento). Com "reduzir movimento", quadro parado.
- Validação: funcional 56/56, segurança 41/41 (ambiente limpo), axe sem violações em admin/empresa/vendedor a 390 e 1366 px.

| Tela | Área | Linhas | Estilo local (inline / `<style>`) | Estado anterior | Redesign | Funções preservadas | Testes | Validação visual |
|---|---|---|---|---|---|---|---|---|
| Cérebro (11 seções) (`admin/cerebro.php`) | Admin | 334 | 13 / 0 | Antigo | 1ª versão (aguarda aprovação) | — | — | — |
| Inteligência comercial (`admin/comercial.php`) | Admin | 469 | 12 / 1 | Antigo | Pendente | — | — | — |
| Configurações e integrações (`admin/configuracoes.php`) | Admin | 387 | 15 / 0 | Antigo | Pendente | — | — | — |
| Diagnóstico (`admin/diagnostico.php`) | Admin | 73 | 1 / 0 | Antigo | Pendente | — | — | — |
| Domínios (`admin/dominios.php`) | Admin | 118 | 4 / 0 | Antigo | Pendente | — | — | — |
| Editar empresa (`admin/empresa_editar.php`) | Admin | 114 | 4 / 0 | Antigo | Pendente | — | — | — |
| Empresas (lista) (`admin/empresas.php`) | Admin | 168 | 1 / 0 | Antigo | Pendente | — | — | — |
| Financeiro / assinaturas (`admin/financeiro.php`) | Admin | 117 | 1 / 0 | Antigo | Pendente | — | — | — |
| admin/ia_criador_site.php (`admin/ia_criador_site.php`) | Admin | 6 | 0 / 0 | Só redireciona (sem tela) | — | — | — | — |
| admin/ia_endpoint.php (`admin/ia_endpoint.php`) | Admin | 63 | 0 / 0 | API / ação sem tela | — | — | — | — |
| Estúdio IA (editor por conversa) — usa includes/estudio_ui.php (`admin/ia_estudio.php`) | Admin | 20 | 0 / 0 | Antigo | Pendente | — | — | — |
| admin/ia_estudio_api.php (`admin/ia_estudio_api.php`) | Admin | 10 | 0 / 0 | API / ação sem tela | — | — | — | — |
| Dashboard do admin (`admin/index.php`) | Admin | 175 | 7 / 1 | Antigo | Pendente | — | — | — |
| Jarvis (conversa, voz, roteiros, ações, radar) (`admin/jarvis.php`) | Admin | 632 | 115 / 2 | Antigo | Pendente | — | — | — |
| Painel do Jarvis (`admin/jarvis_painel.php`) | Admin | 244 | 3 / 1 | Antigo | Pendente | — | — | — |
| Ligações (`admin/ligacoes.php`) | Admin | 468 | 26 / 1 | Antigo | Pendente | — | — | — |
| Marketing com IA (`admin/marketing.php`) | Admin | 963 | 3 / 1 | Antigo | Pendente | — | — | — |
| admin/mp_gerar_cobranca.php (`admin/mp_gerar_cobranca.php`) | Admin | 51 | 5 / 0 | API / ação sem tela | — | — | — | — |
| Planos (`admin/planos.php`) | Admin | 79 | 2 / 0 | Antigo | Pendente | — | — | — |
| Prospecção (a maior tela: 1.366 linhas) (`admin/prospeccao.php`) | Admin | 1366 | 29 / 1 | Antigo | Pendente | — | — | — |
| admin/redes_conectar.php (`admin/redes_conectar.php`) | Admin | 40 | 0 / 0 | API / ação sem tela | — | — | — | — |
| Relatórios (`admin/relatorios.php`) | Admin | 83 | 5 / 0 | Antigo | Pendente | — | — | — |
| Segmentos (ramos) (`admin/segmentos.php`) | Admin | 161 | 8 / 0 | Antigo | Pendente | — | — | — |
| Blocos do site (`admin/site_blocos.php`) | Admin | 99 | 1 / 0 | Antigo | Pendente | — | — | — |
| Editor do site (`admin/site_editor.php`) | Admin | 165 | 16 / 0 | Antigo | Pendente | — | — | — |
| Site da empresa (central) (`admin/site_hub.php`) | Admin | 79 | 4 / 0 | Antigo | Pendente | — | — | — |
| Layout do site (`admin/site_layout.php`) | Admin | 116 | 4 / 0 | Antigo | Pendente | — | — | — |
| Recursos do site (`admin/site_recursos.php`) | Admin | 31 | 0 / 0 | Antigo | Pendente | — | — | — |
| admin/site_wizard.php (`admin/site_wizard.php`) | Admin | 6 | 0 / 0 | Só redireciona (sem tela) | — | — | — | — |
| Templates (`admin/templates.php`) | Admin | 71 | 2 / 0 | Antigo | Pendente | — | — | — |
| Vendedores (`admin/vendedores.php`) | Admin | 199 | 9 / 1 | Antigo | Pendente | — | — | — |
| WhatsApp da plataforma (`admin/whatsapp.php`) | Admin | 376 | 29 / 0 | Antigo | Pendente | — | — | — |
| Acompanhar pedido (`empresa/acompanhar.php`) | Empresa | 62 | 1 / 1 | Antigo | Pendente | — | — | — |
| Agenda (`empresa/agenda.php`) | Empresa | 261 | 10 / 0 | Antigo | Pendente | — | — | — |
| Assinatura / plano (`empresa/assinatura.php`) | Empresa | 46 | 4 / 0 | Antigo | Pendente | — | — | — |
| Avaliações (`empresa/avaliacoes.php`) | Empresa | 88 | 2 / 0 | Antigo | Pendente | — | — | — |
| empresa/blocos.php (`empresa/blocos.php`) | Empresa | 5 | 0 / 0 | Só redireciona (sem tela) | — | — | — | — |
| Caixa (`empresa/caixa.php`) | Empresa | 257 | 12 / 1 | Antigo | Pendente | — | — | — |
| Clientes (`empresa/clientes.php`) | Empresa | 301 | 16 / 1 | Antigo | Pendente | — | — | — |
| Clube de fidelidade (`empresa/clube.php`) | Empresa | 138 | 4 / 0 | Antigo | Pendente | — | — | — |
| empresa/comanda_imprimir.php (`empresa/comanda_imprimir.php`) | Empresa | 64 | 2 / 1 | Impressão em papel (fica clara) | Pendente (ajuste leve) | — | — | — |
| Configurações (`empresa/configuracoes.php`) | Empresa | 368 | 14 / 0 | Antigo | Pendente | — | — | — |
| Cupons (`empresa/cupons.php`) | Empresa | 75 | 1 / 0 | Antigo | Pendente | — | — | — |
| Desempenho (`empresa/desempenho.php`) | Empresa | 163 | 4 / 0 | Antigo | Pendente | — | — | — |
| Domínio próprio (`empresa/dominio.php`) | Empresa | 134 | 11 / 0 | Antigo | Pendente | — | — | — |
| Entregas (`empresa/entregas.php`) | Empresa | 151 | 13 / 1 | Antigo | Pendente | — | — | — |
| Gestor de pedidos (`empresa/gestor.php`) | Empresa | 319 | 4 / 1 | Antigo | Pendente | — | — | — |
| Assistente IA (`empresa/ia_assistente.php`) | Empresa | 5 | 0 / 0 | Antigo | Pendente | — | — | — |
| Criador de site (IA) (`empresa/ia_criador_site.php`) | Empresa | 5 | 0 / 0 | Antigo | Pendente | — | — | — |
| Estúdio IA (editor por conversa) (`empresa/ia_estudio.php`) | Empresa | 17 | 0 / 0 | Antigo | Pendente | — | — | — |
| empresa/ia_estudio_api.php (`empresa/ia_estudio_api.php`) | Empresa | 10 | 0 / 0 | API / ação sem tela | — | — | — | — |
| Imóveis (`empresa/imoveis.php`) | Empresa | 237 | 8 / 1 | Antigo | Pendente | — | — | — |
| Dashboard da empresa (`empresa/index.php`) | Empresa | 257 | 15 / 2 | Antigo | Pendente | — | — | — |
| empresa/layout.php (`empresa/layout.php`) | Empresa | 5 | 0 / 0 | Só redireciona (sem tela) | — | — | — | — |
| Leads / orçamentos (`empresa/leads.php`) | Empresa | 195 | 4 / 1 | Antigo | Pendente | — | — | — |
| Mesas (`empresa/mesas.php`) | Empresa | 57 | 2 / 1 | Antigo | Pendente | — | — | — |
| Meu site (`empresa/meu_site.php`) | Empresa | 29 | 2 / 0 | Antigo | Pendente | — | — | — |
| PDV (`empresa/pdv.php`) | Empresa | 363 | 13 / 1 | Antigo | Pendente | — | — | — |
| empresa/pedido_imprimir.php (`empresa/pedido_imprimir.php`) | Empresa | 70 | 5 / 1 | Impressão em papel (fica clara) | Pendente (ajuste leve) | — | — | — |
| Pedidos (`empresa/pedidos.php`) | Empresa | 379 | 9 / 2 | Antigo | Pendente | — | — | — |
| Equipe (`empresa/profissionais.php`) | Empresa | 92 | 5 / 0 | Antigo | Pendente | — | — | — |
| Rastreio de entregas (`empresa/rastreio.php`) | Empresa | 429 | 12 / 0 | Antigo | Pendente | — | — | — |
| Recursos do plano (`empresa/recursos.php`) | Empresa | 30 | 0 / 0 | Antigo | Pendente | — | — | — |
| Restaurante (`empresa/restaurante.php`) | Empresa | 111 | 2 / 1 | Antigo | Pendente | — | — | — |
| Catálogo / serviços (`empresa/servicos.php`) | Empresa | 389 | 7 / 1 | Antigo | Pendente | — | — | — |
| Treinos (`empresa/treinos.php`) | Empresa | 96 | 3 / 1 | Antigo | Pendente | — | — | — |
| Vales-presente (`empresa/vales.php`) | Empresa | 62 | 4 / 0 | Antigo | Pendente | — | — | — |
| WhatsApp (`empresa/whatsapp.php`) | Empresa | 323 | 11 / 0 | Antigo | Pendente | — | — | — |
| Apresentar ao cliente (`vendedor/apresentar.php`) | Vendedor | 228 | 1 / 1 | Antigo | Pendente | — | — | — |
| Início do vendedor (`vendedor/index.php`) | Vendedor | 159 | 2 / 1 | Antigo | Pendente | — | — | — |
| Jarvis do vendedor (`vendedor/jarvis.php`) | Vendedor | 69 | 0 / 1 | Antigo | Pendente | — | — | — |
| Kit de vendas (`vendedor/kit.php`) | Vendedor | 249 | 8 / 1 | Antigo | Pendente | — | — | — |
| Leads do vendedor (`vendedor/leads.php`) | Vendedor | 258 | 6 / 1 | Antigo | Pendente | — | — | — |
| Proposta (`vendedor/proposta.php`) | Vendedor | 117 | 0 / 1 | Antigo | Pendente | — | — | — |

## Fora dos painéis

| Tela | Situação |
|---|---|
| `login.php`, `esqueci_senha.php`, `recuperar_acesso.php`, `redefinir_senha.php`, `install.php` | Usam o visual do painel. Entram no redesign. |
| `site/proposta.php` (proposta enviada ao lead) | Decisão do dono: entra ou não. |
| `site/index.php`, `site/previa.php` e demais `site/*` (sites das empresas e prévias) | Fora do escopo: cada site tem a identidade da empresa (skill `padrao-gds`). |
| Componentes compartilhados: `includes/ui.php` (cabeçalho e ícones), `*/_sidebar.php`, `includes/estudio_ui.php` (Estúdio IA), `assets/css/style.css` | Base do design system. |
