-- ============================================================
-- ADICIONAL 55: "Manter conectado neste aparelho" (app de Android e celular). Só acrescenta; RLS ligado.
-- Cada aparelho guarda um cookie "seletor.validador". No banco fica só o seletor e o HASH do validador
-- (quem ler o banco não consegue entrar). O validador muda a cada uso; sair, trocar a senha ou desativar
-- o usuário apaga os tokens.
-- ============================================================
CREATE TABLE IF NOT EXISTS sessoes_lembradas (
    id SERIAL PRIMARY KEY,
    usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    seletor VARCHAR(32) NOT NULL UNIQUE,
    validador_hash CHAR(64) NOT NULL,
    aparelho VARCHAR(160),
    expira_em TIMESTAMP NOT NULL,
    usado_em TIMESTAMP,
    criado_em TIMESTAMP DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_sessoes_lembradas_usuario ON sessoes_lembradas(usuario_id);
ALTER TABLE sessoes_lembradas ENABLE ROW LEVEL SECURITY;
