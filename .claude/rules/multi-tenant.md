# Regras de isolamento entre empresas (multi-tenant)

O GDS isola as empresas **na aplicação**: cada consulta do painel da empresa filtra pela empresa da sessão. Não existe RLS por empresa (o PHP conecta como `postgres`). Portanto:

1. Toda consulta do painel da empresa que lê, muda ou apaga registro de empresa tem `AND empresa_id = ?` com `empresa_id_atual()`. Isso inclui subconsultas e UPDATEs feitos depois de um SELECT que já conferiu o dono.
2. ID que chega do navegador (`servico_id`, `cliente_id`, `?excluir=`, JSON de itens…) é conferido antes de usar: `SELECT ... WHERE id=? AND empresa_id=?`. Itens de pedido e comanda só valem se estiverem no catálogo da empresa (padrão `$porId[$id]` do PDV).
3. Inserção usa o `empresa_id` da sessão (painel) ou da empresa do site (`site_processar_post`), **nunca** um valor do formulário.
4. Arquivos ficam por empresa (`uploads/empresas/<id>/`, `uploads/cardapio/<id>/`), e só se apaga arquivo que começa com o prefixo da própria empresa.
5. Cache de página é por empresa (`gds_cache_invalidar($empresaId)`).
6. Prévia: `site/preview.php` deixa a empresa ver só a própria (`empresa_id` da sessão) e roda em sandbox.
7. A sessão perde a validade quando o usuário é desativado ou a empresa suspensa (`gds_sessao_ainda_valida`). Não remova essa checagem.
8. **Teste obrigatório:** toda tela ou ação nova do painel da empresa passa pela varredura de `tests/seguranca.cjs` (Empresa A com IDs da Empresa B, GET de ação e POST manipulado). Se a tela usar parâmetro novo, acrescente o nome em `idsB` ou `corpos` na varredura.
