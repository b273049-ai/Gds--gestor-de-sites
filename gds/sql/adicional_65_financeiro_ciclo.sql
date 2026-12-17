-- ============================================================
-- 65 · CICLO FINANCEIRO CONFIÁVEL (missão definitiva, fase D — 2026-12-15)
-- • pagamentos_eventos: histórico financeiro e idempotência (o mesmo aviso do Mercado Pago nunca é
--   processado duas vezes; cobrança emitida ≠ dinheiro recebido).
-- • pagamentos_assinaturas ganha o id do pagamento no Mercado Pago (único: um pagamento quita uma
--   cobrança só), o valor realmente pago e a data de estorno (estornado não conta como recebido).
-- • O evento "pagamento" do Cérebro já vem do gatilho cerebro_pagamentos (migração 59): não duplicado aqui.
-- Aditivo e idempotente; tabela nova com RLS.
-- ============================================================
CREATE TABLE IF NOT EXISTS pagamentos_eventos (
    id SERIAL PRIMARY KEY,
    pagamento_id INT REFERENCES pagamentos_assinaturas(id) ON DELETE SET NULL,
    empresa_id INT REFERENCES empresas(id) ON DELETE CASCADE,
    tipo VARCHAR(30) NOT NULL,
    chave VARCHAR(120),
    valor NUMERIC(10,2),
    valor_pago NUMERIC(10,2),
    mp_status VARCHAR(30),
    detalhe VARCHAR(300),
    criado_em TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_pagamentos_eventos_chave ON pagamentos_eventos (chave) WHERE chave IS NOT NULL;
CREATE INDEX IF NOT EXISTS idx_pagamentos_eventos_pag ON pagamentos_eventos (pagamento_id, criado_em);
CREATE INDEX IF NOT EXISTS idx_pagamentos_eventos_empresa ON pagamentos_eventos (empresa_id, criado_em);
ALTER TABLE pagamentos_eventos ENABLE ROW LEVEL SECURITY;

ALTER TABLE pagamentos_assinaturas ADD COLUMN IF NOT EXISTS mp_payment_id VARCHAR(40);
ALTER TABLE pagamentos_assinaturas ADD COLUMN IF NOT EXISTS valor_pago NUMERIC(10,2);
ALTER TABLE pagamentos_assinaturas ADD COLUMN IF NOT EXISTS estornado_em TIMESTAMPTZ;
CREATE UNIQUE INDEX IF NOT EXISTS uq_pagamentos_mp_payment ON pagamentos_assinaturas (mp_payment_id) WHERE mp_payment_id IS NOT NULL;
