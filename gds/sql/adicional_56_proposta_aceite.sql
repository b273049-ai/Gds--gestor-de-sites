-- ============================================================
-- ADICIONAL 56: proposta vira contrato simples (Jarvis etapa 7). Só acrescenta colunas.
-- No aceite fica registrado quem aceitou (nome e CPF/CNPJ opcionais), quando, de onde (IP e navegador) e
-- uma cópia dos termos exatamente como estavam naquele momento.
-- ============================================================
ALTER TABLE comercial_propostas ADD COLUMN IF NOT EXISTS aceite_nome VARCHAR(120);
ALTER TABLE comercial_propostas ADD COLUMN IF NOT EXISTS aceite_doc VARCHAR(20);
ALTER TABLE comercial_propostas ADD COLUMN IF NOT EXISTS aceite_ip VARCHAR(45);
ALTER TABLE comercial_propostas ADD COLUMN IF NOT EXISTS aceite_agente VARCHAR(200);
ALTER TABLE comercial_propostas ADD COLUMN IF NOT EXISTS termos TEXT;
