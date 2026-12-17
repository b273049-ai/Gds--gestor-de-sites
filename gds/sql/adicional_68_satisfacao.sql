-- ============================================================
-- 68 · PESQUISA DE SATISFAÇÃO DOS CLIENTES DO GDS (Missão Mestra, 2026-12-15)
-- Convite com código secreto (12 bytes aleatórios em hexadecimal) para o dono de cada empresa responder de 0 a 10.
-- Começa DESLIGADA (configuracoes.sat_ligada = '0'): nenhum convite sai antes de o admin ligar.
-- Nota baixa (0–6) vira sinal de risco de cancelamento na Inteligência.
-- ============================================================
CREATE TABLE IF NOT EXISTS satisfacao_respostas (
    id SERIAL PRIMARY KEY,
    empresa_id INT NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    token VARCHAR(40) NOT NULL UNIQUE,
    nota SMALLINT CHECK (nota BETWEEN 0 AND 10),
    comentario VARCHAR(500),
    enviado_em TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    respondido_em TIMESTAMPTZ
);
CREATE INDEX IF NOT EXISTS idx_satisfacao_empresa ON satisfacao_respostas (empresa_id);
ALTER TABLE satisfacao_respostas ENABLE ROW LEVEL SECURITY;
