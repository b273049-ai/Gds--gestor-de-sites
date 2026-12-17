-- ============================================================
-- 66 · INDICAÇÕES ENTRE CLIENTES DO GDS (Sessão 10 decisão 19 · Sessão 11 cartão 23 — 2026-12-15)
-- • indica_validacao: resultado da checagem quando a indicação chega
--   ('valida' | 'autoindicacao' | 'ja_cliente' | 'ja_prospect'). Só 'valida' gera prêmio.
-- • indica_premiado_em: quando o prêmio (+1 mês para quem indicou) foi dado. Garante prêmio único
--   e só depois do PRIMEIRO pagamento confirmado do indicado (não basta virar cliente).
-- • Indicações antigas já fechadas contam como premiadas (a regra antiga premiava ao virar cliente).
-- Não confundir com o "indique" de cada empresa para os clientes dela (clube/cupons): isto é do GDS.
-- Aditivo e idempotente; nenhuma tabela nova.
-- ============================================================
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS indica_validacao VARCHAR(20);
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS indica_premiado_em TIMESTAMPTZ;
UPDATE prospects SET indica_validacao = 'valida' WHERE indicado_por IS NOT NULL AND indica_validacao IS NULL;
UPDATE prospects SET indica_premiado_em = COALESCE(atualizado_em, NOW()) WHERE indicado_por IS NOT NULL AND status = 'fechado' AND indica_premiado_em IS NULL;
CREATE INDEX IF NOT EXISTS idx_prospects_indicado_por ON prospects (indicado_por) WHERE indicado_por IS NOT NULL;
