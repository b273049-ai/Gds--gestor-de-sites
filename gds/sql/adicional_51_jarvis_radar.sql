-- ============================================================
-- ADICIONAL 51: JARVIS — radar de tendências (etapa 2). Só acrescenta; RLS ligado.
-- Cada coleta grava os itens do dia (fonte, região, nicho, pontos calculados por regras, sem IA).
-- ============================================================
CREATE TABLE IF NOT EXISTS jarvis_trends (
    id SERIAL PRIMARY KEY,
    dia DATE NOT NULL DEFAULT CURRENT_DATE,
    fonte VARCHAR(20) NOT NULL,                 -- trends | noticias | hn | youtube
    regiao VARCHAR(5) NOT NULL DEFAULT 'BR',
    titulo TEXT NOT NULL,
    termo VARCHAR(200) NOT NULL,                -- título normalizado (para juntar o mesmo assunto entre fontes)
    link TEXT,
    nicho VARCHAR(40),
    volume INT NOT NULL DEFAULT 0,              -- buscas aproximadas, pontos, visualizações (conforme a fonte)
    pontos INT NOT NULL DEFAULT 0,              -- nota final do ranking por regras
    ideia TEXT,
    criado_em TIMESTAMP DEFAULT NOW(),
    UNIQUE (dia, fonte, termo)
);
CREATE INDEX IF NOT EXISTS idx_jarvis_trends_dia ON jarvis_trends (dia DESC, pontos DESC);
ALTER TABLE jarvis_trends ENABLE ROW LEVEL SECURITY;
