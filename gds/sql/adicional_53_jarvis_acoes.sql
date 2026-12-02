-- ============================================================
-- ADICIONAL 53: JARVIS — ações com aprovação (etapa 4). Só acrescenta; RLS ligado.
-- O Jarvis sugere (cobrar, chamar lead quente, ajudar cliente em risco, lembrar de publicar o site);
-- o dono aprova (pode editar a mensagem) e só então ele envia.
-- ============================================================
CREATE TABLE IF NOT EXISTS jarvis_acoes (
    id SERIAL PRIMARY KEY,
    chave VARCHAR(80) NOT NULL UNIQUE,         -- evita sugerir a mesma coisa de novo (tipo:ref:período)
    tipo VARCHAR(20) NOT NULL,                 -- cobranca | lead | risco | rascunho
    titulo TEXT NOT NULL,
    alvo_nome VARCHAR(200),
    telefone VARCHAR(20),
    mensagem TEXT,
    link TEXT,                                 -- tela do painel relacionada
    ref_id INT,
    status VARCHAR(12) NOT NULL DEFAULT 'aguardando', -- aguardando | executada | manual | recusada | erro
    resultado TEXT,
    criado_em TIMESTAMP DEFAULT NOW(),
    decidido_em TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_jarvis_acoes_status ON jarvis_acoes (status, criado_em DESC);
ALTER TABLE jarvis_acoes ENABLE ROW LEVEL SECURITY;
