-- ============================================================
-- 58 · VENDEDORES (equipe de vendas do dono da plataforma)
-- Papel novo 'vendedor' no login, leads com dono (vendedor_id) e as vendas
-- de cada vendedor com a comissão (50% da taxa de criação, por padrão).
-- Só operações aditivas: a regra de papéis é ampliada (admin, empresa e vendedor),
-- nenhum dado é apagado.
-- ============================================================
DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'usuarios_role_check'
                   AND conrelid = 'public.usuarios'::regclass AND pg_get_constraintdef(oid) LIKE '%vendedor%') THEN
        ALTER TABLE usuarios DROP CONSTRAINT IF EXISTS usuarios_role_check;
        ALTER TABLE usuarios ADD CONSTRAINT usuarios_role_check CHECK (role IN ('admin', 'empresa', 'vendedor'));
    END IF;
END $$;

ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS telefone VARCHAR(20);
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS comissao_pct NUMERIC(5,2);      -- vazio = o padrão das configurações

ALTER TABLE prospects ADD COLUMN IF NOT EXISTS vendedor_id INT REFERENCES usuarios(id) ON DELETE SET NULL;
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS vendedor_em TIMESTAMP;
CREATE INDEX IF NOT EXISTS idx_prospects_vendedor ON prospects (vendedor_id, status);

CREATE TABLE IF NOT EXISTS vendas_vendedor (
    id SERIAL PRIMARY KEY,
    vendedor_id INT NOT NULL REFERENCES usuarios(id),
    prospect_id INT REFERENCES prospects(id) ON DELETE SET NULL,
    empresa_id INT REFERENCES empresas(id) ON DELETE SET NULL,
    cliente_nome VARCHAR(200) NOT NULL,
    valor_criacao NUMERIC(10,2) NOT NULL,
    plano_id INT REFERENCES planos(id) ON DELETE SET NULL,
    valor_plano NUMERIC(10,2),
    comissao_pct NUMERIC(5,2) NOT NULL,
    comissao NUMERIC(10,2) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'aguardando',   -- aguardando (cliente não pagou) | pago (comissão a receber) | comissao_paga | cancelada
    obs TEXT,
    criado_em TIMESTAMP DEFAULT NOW(),
    pago_em TIMESTAMP,
    comissao_paga_em TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_vendas_vendedor ON vendas_vendedor (vendedor_id, status, criado_em DESC);
ALTER TABLE vendas_vendedor ENABLE ROW LEVEL SECURITY;
