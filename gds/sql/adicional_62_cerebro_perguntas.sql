-- ============================================================
-- 62 · CÉREBRO: INVESTIGAÇÕES (missão central, Etapa 4)
-- Perguntas que o Cérebro gera a partir de dados reais e responde com evidência. Uma pergunta só é gerada quando
-- há dado suficiente para respondê-la; a mesma pergunta não se repete no mesmo período (chave única); sem dado
-- suficiente, ela fica "sem_dados" e não vira conhecimento. Só operações aditivas; RLS ligado.
-- ============================================================
CREATE TABLE IF NOT EXISTS cerebro_perguntas (
    id SERIAL PRIMARY KEY,
    chave VARCHAR(160) NOT NULL UNIQUE,              -- assunto + período (ex.: funil:segmento:barbearia:2026-W50)
    assunto VARCHAR(120) NOT NULL,                   -- assunto sem o período: liga as respostas ao mesmo conhecimento
    area VARCHAR(12) NOT NULL,                       -- geral | comercial | interna
    texto VARCHAR(400) NOT NULL,
    investigador VARCHAR(40) NOT NULL,               -- função de uma lista fechada que responde com dados
    params JSONB,
    prioridade SMALLINT NOT NULL DEFAULT 50,
    estado VARCHAR(12) NOT NULL DEFAULT 'aberta',    -- aberta | respondida | sem_dados | falhou | descartada
    resposta TEXT,
    evidencia TEXT,
    amostra INT,
    confianca SMALLINT,
    conclusao VARCHAR(12),                           -- fato | hipotese | conclusao
    conhecimento_id INT REFERENCES cerebro_conhecimento(id) ON DELETE SET NULL,
    tentativas SMALLINT NOT NULL DEFAULT 0,
    criada_em TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    respondida_em TIMESTAMPTZ
);
CREATE INDEX IF NOT EXISTS idx_cerebro_perguntas_fila ON cerebro_perguntas (estado, prioridade DESC, id);
CREATE INDEX IF NOT EXISTS idx_cerebro_perguntas_dia ON cerebro_perguntas (criada_em DESC);
CREATE INDEX IF NOT EXISTS idx_cerebro_perguntas_assunto ON cerebro_perguntas (assunto, id DESC);
ALTER TABLE cerebro_perguntas ENABLE ROW LEVEL SECURITY;
