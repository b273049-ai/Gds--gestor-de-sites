-- ============================================================
-- 64 · PISOS COMERCIAIS E EXCEÇÕES AUTORIZADAS (missão definitiva, fase C — 2026-12-15)
-- Decisão do dono: criação de site ≥ R$ 1.000 e mensalidade ≥ R$ 100 para NOVOS clientes.
-- Os pisos ficam no código (includes/comercial_pisos.php). Abaixo do piso só com uma exceção
-- registrada aqui pelo admin: quem autorizou, quando, piso, valor anterior, valor novo e motivo.
-- Clientes atuais não são tocados. Aditivo e idempotente; tabela nova já nasce com RLS.
-- ============================================================
CREATE TABLE IF NOT EXISTS comercial_excecoes_preco (
    id SERIAL PRIMARY KEY,
    tipo VARCHAR(10) NOT NULL CHECK (tipo IN ('criacao', 'mensal')),
    prospect_id INT REFERENCES prospects(id) ON DELETE SET NULL,
    valor_piso NUMERIC(10,2) NOT NULL,
    valor_anterior NUMERIC(10,2),
    valor_novo NUMERIC(10,2) NOT NULL,
    motivo VARCHAR(300) NOT NULL,
    autor_id INT REFERENCES usuarios(id) ON DELETE SET NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    expira_em TIMESTAMPTZ NOT NULL DEFAULT (NOW() + INTERVAL '30 days'),
    revogada_em TIMESTAMPTZ
);
CREATE INDEX IF NOT EXISTS idx_excecoes_preco_prospect ON comercial_excecoes_preco (prospect_id, tipo);
ALTER TABLE comercial_excecoes_preco ENABLE ROW LEVEL SECURITY;
