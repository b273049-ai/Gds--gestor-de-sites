# Pendências da auditoria

| Prioridade | Item | Por que não foi feito | O que é preciso |
|---|---|---|---|
| **Alta** | Publicar as correções V-02, V-03, V-04, V-06, V-08 e a correção de rolagem do painel na Hostinger | A missão pediu "não publique automaticamente / não modifique produção durante a auditoria" | Autorização do dono. Depois: `curl -sI` para conferir se o CDN `hcdn` mantém o CSP do PHP (`frame-ancestors`, `connect-src`, `sandbox`) |
| **Alta** | Separar as origens do painel e dos sites (ex.: `painel.sitegestor.com`) | Mudança de arquitetura e DNS (fora do escopo de correção controlada) | Decisão do dono. Hoje o isolamento depende de cabeçalhos CSP e COOP |
| **Alta** | Antes de ligar `ia_estudio_empresas=1` (empresas editando o próprio HTML) | Depende da publicação acima | Confirmar os cabeçalhos em produção e rodar `tests/seguranca.cjs` |
| Média | Trazer para o Git o PHP da função "Respostas do direct" (`admin/atendimento_ia.php`, `includes/atendimento_respostas.php`, `includes/redes_sociais.php` do servidor) e revisar a segurança | Código existe só no servidor | Ler pelo conector da Hostinger (os PHP podem ser lidos), comparar e fazer o commit |
| Média | Conferir o histórico de chamadas da API REST do Supabase anterior a 24 h (exploração do V-01) | A ferramenta de logs só alcança 24 h | Painel do Supabase → Logs → API (filtrar pela chave `anon`) |
| Média | Desligar o schema `public` na API REST do Supabase (o GDS não usa a API) | Mudança de configuração do projeto | Supabase → Settings → API → Exposed schemas (autorização do dono) |
| Média | Revisar e apagar as 29 tabelas antigas de produção (`configuracoes_admin`, `integracoes`, `equipe_admin`, `gds_*`…) | DROP ou DELETE em produção exige autorização; o conteúdo não foi lido | Autorização. Agora estão fechadas por RLS |
| Média | Configurar `plataforma_url=https://sitegestor.com` em Admin → Configurações | Mudança de dado de produção | O dono configura (1 campo) |
| Baixa | Apagar o protótipo React `src/` (com a chave `anon`) | Remoção de pasta do repositório: decisão do dono | Autorização |
| Baixa | Logout por POST com CSRF (V-10) | Exige mudar todos os links de "Sair" | Próxima rodada |
| Baixa | Guardar o hash do token de redefinição e derrubar as outras sessões ao trocar a senha (V-11) | Exige migração e coluna `sessao_versao` | Próxima rodada |
| Baixa | `ws` (via Baileys) com alerta HIGH de negação de serviço no `whatsapp-conector` | O conector é cliente (conecta no WhatsApp); a correção depende de nova versão do Baileys | Atualizar o Baileys quando sair versão com `ws` corrigido |
| Baixa | Rodar OWASP ZAP contra o ambiente local | Não instalado nesta rodada (custo e benefício) | `docker run zaproxy` contra `127.0.0.1:8090` |
| Baixa | Testes de ponta a ponta de pagamento (Mercado Pago) e WhatsApp | Exigem credenciais de teste do MP e um número de WhatsApp | Usuários de teste do MP (skill `mercadopago:mp-test-setup`) |
