-- ============================================================
-- ADICIONAL 50: JARVIS (Admin → Jarvis) — etapa 1: conversa, memória, histórico e uso de IA.
-- Só acrescenta. RLS ligado em todas (regra do projeto: nada aberto na API pública do Supabase).
-- O perfil (nome do assistente, como chama o dono, personalidade, voz, IA) fica em configuracoes.jarvis_perfil.
-- ============================================================
CREATE TABLE IF NOT EXISTS jarvis_mensagens (
    id SERIAL PRIMARY KEY,
    papel VARCHAR(10) NOT NULL CHECK (papel IN ('dono', 'jarvis')),
    texto TEXT NOT NULL,
    fonte VARCHAR(10) NOT NULL DEFAULT 'regra',      -- regra (sem IA) | ia | sistema
    intencao VARCHAR(40),
    dados TEXT,                                       -- JSON dos cartões mostrados com a resposta
    criado_em TIMESTAMP DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_jarvis_mensagens_criado ON jarvis_mensagens (criado_em DESC);

CREATE TABLE IF NOT EXISTS jarvis_memoria (
    id SERIAL PRIMARY KEY,
    tipo VARCHAR(20) NOT NULL DEFAULT 'fato',         -- fato | preferencia | regra
    texto TEXT NOT NULL,
    origem VARCHAR(20) NOT NULL DEFAULT 'conversa',
    criado_em TIMESTAMP DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS jarvis_historico (
    id SERIAL PRIMARY KEY,
    acao VARCHAR(60) NOT NULL,
    detalhe TEXT,
    status VARCHAR(20) NOT NULL DEFAULT 'feito',      -- feito | aguardando | recusado | desfeito | erro
    criado_em TIMESTAMP DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_jarvis_historico_criado ON jarvis_historico (criado_em DESC);

CREATE TABLE IF NOT EXISTS jarvis_uso_ia (
    dia DATE PRIMARY KEY,
    chamadas INT NOT NULL DEFAULT 0
);

ALTER TABLE jarvis_mensagens ENABLE ROW LEVEL SECURITY;
ALTER TABLE jarvis_memoria ENABLE ROW LEVEL SECURITY;
ALTER TABLE jarvis_historico ENABLE ROW LEVEL SECURITY;
ALTER TABLE jarvis_uso_ia ENABLE ROW LEVEL SECURITY;
