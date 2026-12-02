-- ============================================================
-- ADICIONAL 54: JARVIS — espião de concorrentes (etapa 6). Só acrescenta; RLS ligado.
-- O Jarvis abre o site de cada concorrente uma vez por dia (com a mesma proteção do Analisador de Sites)
-- e procura notícias com o nome dele; avisa o que mudou (título, seções, preços, texto, notícias novas).
-- ============================================================
CREATE TABLE IF NOT EXISTS jarvis_concorrentes (
    id SERIAL PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    site TEXT,
    instagram VARCHAR(80),
    retrato TEXT,                 -- JSON da última leitura (título, descrição, seções, preços, notícias, hash do texto)
    mudancas TEXT,                -- JSON da última lista de mudanças encontradas
    verificado_em TIMESTAMP,
    mudou_em TIMESTAMP,
    ativo BOOLEAN NOT NULL DEFAULT true,
    criado_em TIMESTAMP DEFAULT NOW()
);
ALTER TABLE jarvis_concorrentes ENABLE ROW LEVEL SECURITY;
