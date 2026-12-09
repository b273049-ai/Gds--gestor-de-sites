-- ============================================================
-- 63 · PREÇO DEFINIDO PELO DONO PARA CADA LEAD (missão central, Etapa 5)
-- Decisão do dono (2026-12-08): o preço é escolhido por ele para cada cliente. A IA só informa o valor gravado
-- aqui; sem valor no lead, ela não fala de preço e avisa o dono. Desconto sem autorização: 0%.
-- Só colunas novas (aditivo); a tabela prospects já tem RLS.
-- ============================================================
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS preco_criacao NUMERIC(10,2);
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS preco_mensal NUMERIC(10,2);
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS preco_obs VARCHAR(160);
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS preco_definido_em TIMESTAMPTZ;
