-- ============================================================
-- INTELIGÊNCIA COMERCIAL (migração 48; a 47 é a do atendimento do direct) — só acrescenta
--   • prospects: nota da IA (lead score), análise do site e pesquisa profunda
--   • comercial_propostas: propostas geradas para os leads, com link público e "vista em"
--   • comercial_prompts: biblioteca de prompts do dono da plataforma
-- ============================================================
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS score_ia SMALLINT;
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS score_ia_motivo TEXT;
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS score_ia_em TIMESTAMP;
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS analise_site TEXT;
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS analise_site_em TIMESTAMP;
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS pesquisa_ia TEXT;
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS pesquisa_ia_em TIMESTAMP;

CREATE TABLE IF NOT EXISTS comercial_propostas (
    id SERIAL PRIMARY KEY,
    prospect_id INT REFERENCES prospects(id) ON DELETE SET NULL,
    token VARCHAR(40) NOT NULL UNIQUE,
    titulo VARCHAR(200) NOT NULL,
    conteudo TEXT NOT NULL,          -- JSON com as seções da proposta
    plano_id INT,
    valor NUMERIC(10,2),
    criado_em TIMESTAMP DEFAULT NOW(),
    vista_em TIMESTAMP,
    vistas INT DEFAULT 0,
    aceita_em TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_comercial_propostas_prospect ON comercial_propostas (prospect_id);

CREATE TABLE IF NOT EXISTS comercial_prompts (
    id SERIAL PRIMARY KEY,
    titulo VARCHAR(120) NOT NULL,
    categoria VARCHAR(40) NOT NULL DEFAULT 'Geral',
    texto TEXT NOT NULL,
    usos INT DEFAULT 0,
    criado_em TIMESTAMP DEFAULT NOW()
);
