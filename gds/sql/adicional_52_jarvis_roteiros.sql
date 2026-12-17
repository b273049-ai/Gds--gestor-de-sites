-- ============================================================
-- ADICIONAL 52: JARVIS — roteiros (etapa 3). Só acrescenta; RLS ligado.
-- Roteiro completo (ganchos, cenas com tempo, legenda, hashtags, capa, textos na tela, áudio sugerido),
-- feito por modelo (sem IA) ou pela IA; o dono aprova e ele entra pronto no plano de marketing.
-- ============================================================
CREATE TABLE IF NOT EXISTS jarvis_roteiros (
    id SERIAL PRIMARY KEY,
    tema TEXT NOT NULL,
    formato VARCHAR(12) NOT NULL,              -- reels | carrossel | stories | youtube
    duracao VARCHAR(10),
    trend_id INT,
    conteudo TEXT NOT NULL,                    -- JSON do pacote completo
    fonte VARCHAR(10) NOT NULL DEFAULT 'regra',-- regra (modelo, sem IA) | ia
    status VARCHAR(12) NOT NULL DEFAULT 'rascunho', -- rascunho | aprovado | recusado
    marketing_item_id INT,
    criado_em TIMESTAMP DEFAULT NOW(),
    atualizado_em TIMESTAMP DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_jarvis_roteiros_criado ON jarvis_roteiros (criado_em DESC);
ALTER TABLE jarvis_roteiros ENABLE ROW LEVEL SECURITY;
