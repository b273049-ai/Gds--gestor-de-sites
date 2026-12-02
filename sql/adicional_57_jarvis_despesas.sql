-- ============================================================
-- ADICIONAL 57: despesas da plataforma (Jarvis etapa 8 — Dinheiro). Só cria tabela nova.
-- Despesa avulsa ("gastei 50 de anúncio") ou custo fixo mensal (Hostinger, Supabase, domínio),
-- que conta todo mês a partir da data até ser desligado.
-- ============================================================
CREATE TABLE IF NOT EXISTS jarvis_despesas (
    id SERIAL PRIMARY KEY,
    descricao VARCHAR(160) NOT NULL,
    categoria VARCHAR(20) NOT NULL DEFAULT 'outros',   -- hospedagem | ia | anuncio | ferramentas | outros
    valor NUMERIC(10,2) NOT NULL CHECK (valor >= 0),
    data DATE NOT NULL DEFAULT CURRENT_DATE,
    fixa BOOLEAN NOT NULL DEFAULT FALSE,               -- custo fixo mensal
    ativa BOOLEAN NOT NULL DEFAULT TRUE,               -- custo fixo desligado deixa de contar dali em diante
    encerrada_em DATE,
    origem VARCHAR(10) NOT NULL DEFAULT 'painel',      -- painel | conversa | whatsapp
    criado_em TIMESTAMP NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_jarvis_despesas_data ON jarvis_despesas (data);
ALTER TABLE jarvis_despesas ENABLE ROW LEVEL SECURITY;
