-- Missão Mestra (2026-12-15): toda aprovação guarda o registro completo
-- (solicitante = origem, ação = tipo, motivo = descricao, dados = antes/depois, data = criado_em,
--  + risco, quem decidiu, quando decidiu e o resultado). Só colunas novas; nada é apagado.
ALTER TABLE cerebro_mudancas ADD COLUMN IF NOT EXISTS risco VARCHAR(10);
ALTER TABLE cerebro_mudancas ADD COLUMN IF NOT EXISTS decidido_em TIMESTAMPTZ;
ALTER TABLE cerebro_mudancas ADD COLUMN IF NOT EXISTS decidido_por VARCHAR(80);
ALTER TABLE cerebro_mudancas ADD COLUMN IF NOT EXISTS resultado VARCHAR(300);
