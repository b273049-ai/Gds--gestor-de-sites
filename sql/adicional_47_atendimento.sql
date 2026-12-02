-- ============================================================
-- ADICIONAL 47: "Respostas do direct" (atendimento automático das redes sociais).
-- RECONSTRUÍDO na auditoria de 2026-12 a partir da estrutura real do banco de produção:
-- o arquivo original foi publicado direto no servidor e nunca entrou no Git, então uma
-- instalação nova parava nesta migração. Só acrescenta (IF NOT EXISTS) — seguro de repetir.
-- ============================================================
CREATE TABLE IF NOT EXISTS marketing_respostas (
    id SERIAL PRIMARY KEY,
    palavra TEXT NOT NULL UNIQUE,
    respostas JSONB NOT NULL DEFAULT '[]'::jsonb,
    ativo BOOLEAN NOT NULL DEFAULT true,
    criado_em TIMESTAMPTZ DEFAULT now()
);
ALTER TABLE marketing_leads ADD COLUMN IF NOT EXISTS opt_out BOOLEAN NOT NULL DEFAULT false;
ALTER TABLE marketing_leads ADD COLUMN IF NOT EXISTS ultima_resposta TEXT;
ALTER TABLE marketing_respostas ENABLE ROW LEVEL SECURITY;
