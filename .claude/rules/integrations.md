# Regras de integrações externas do GDS

- Chave de integração fica em `configuracoes` (via Admin → Configurações, com `campo_segredo()` mascarado) ou em `config/local.php`. Nunca no código, no Git, no HTML ou em log. Nunca peça ao dono para colar segredo no chat.
- Toda URL base de API externa pode ser trocada por variável `GDS_*_BASE_URL` (para simulador local). Integração nova segue o mesmo padrão.
- Chamada externa tem timeout (`CURLOPT_TIMEOUT`), trata erro com mensagem amigável e não trava a página. O trabalho longo vai para `cron.php` ou para depois da resposta.
- Webhook de entrada: assinatura ou segredo com `hash_equals`, e a operação é **reconferida na fonte** (ex.: status e valor do pagamento na API do Mercado Pago).
- Token da empresa (Mercado Pago, Z-API) fica na linha da empresa e só aparece para ela mesma; nunca para outra empresa nem no site público.
- Permissão mínima: use o token de produção só onde precisa; os testes usam simuladores ou endereços inválidos (`tests/ambiente/env.sh`).
- Credencial que vazou (Git, log, chat) é sinalizada ao dono para **rotação**. Não basta apagar.
- IA: o conteúdo enviado ao modelo pode carregar dado não confiável (avaliações do Google, nome do negócio). A saída da IA é tratada como não confiável: escape ao exibir, passe por `ia_pos_processar_html()` e isole com `gds_csp_site()` ou sandbox.
