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
-- Palavras-chave iniciais (as mesmas que a versão do servidor cadastrou em produção em 26/11/2026).
-- ON CONFLICT DO NOTHING: nunca sobrescreve o que o dono editou em Admin → Respostas do direct.
INSERT INTO marketing_respostas (palavra, respostas) VALUES
('google', '["Oi, {nome}! 😊 Vi seu comentário no vídeo. {isca} Me conta: qual é o seu negócio? Se preferir, chama direto no WhatsApp: {whats}", "E aí, {nome}! 🙌 Que bom que você comentou! {isca} Qual é o seu ramo? Pode me chamar no WhatsApp também: {whats}", "Olá, {nome}! Recebi o seu comentário 👀 {isca} Me diz o que você faz que eu te mostro como fica. WhatsApp: {whats}"]'::jsonb),
('quero muito', '["Oi, {nome}! 🔥 Adorei o seu interesse! {isca} Qual é o seu negócio? Se quiser agilizar, me chama no WhatsApp: {whats}", "Fala, {nome}! 🚀 Bora então! {isca} Me conta o seu ramo. Atalho pelo WhatsApp: {whats}", "Opa, {nome}! Que bom ver esse interesse 🙌 {isca} Qual é o seu negócio? WhatsApp: {whats}"]'::jsonb)
ON CONFLICT (palavra) DO NOTHING;
