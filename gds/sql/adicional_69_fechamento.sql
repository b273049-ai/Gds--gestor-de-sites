-- ============================================================
-- 69 · SISTEMA DE FECHAMENTO DA PROSPECÇÃO (2026-12-16)
-- A leitura das conversas mostrou: muita "resposta" era robô de atendimento, áudio ficava sem leitura,
-- ninguém recebia preço e o funil marcava "fechado" sem pagamento.
-- Só colunas novas (aditivo). Nenhuma tabela nova.
-- ============================================================
-- Tipo de cada mensagem que chega: pessoa | robo | audio | midia
ALTER TABLE prospect_conversa ADD COLUMN IF NOT EXISTS tipo VARCHAR(12);
-- Primeira resposta de uma PESSOA (respondeu_em continua existindo, mas o funil verdadeiro usa humano_em)
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS humano_em TIMESTAMP;
-- Última vez que só um robô respondeu, e quantas tentativas o anti-robô já fez
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS robo_em TIMESTAMP;
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS robo_tentativas INT NOT NULL DEFAULT 0;
-- Situação estratégica lida da conversa (pediu_preco, decisor, ja_tem_app, vou_pensar…) e quando foi lida
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS situacao VARCHAR(30);
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS situacao_em TIMESTAMP;
-- Estratégia usada na última mensagem (para o Cérebro medir qual funciona)
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS estrategia VARCHAR(40);
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS estrategia_em TIMESTAMP;
-- Quando o preço oficial foi enviado e o link de aceite que foi junto
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS preco_enviado_em TIMESTAMP;
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS proposta_token VARCHAR(40);
-- Reclassificação do histórico: guarda o status anterior (reversível)
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS status_antes VARCHAR(20);
-- Teste grátis de 7 dias: até quando o site fica no ar sem pagamento
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS teste_ate TIMESTAMP;
CREATE INDEX IF NOT EXISTS idx_prospects_situacao ON prospects (situacao) WHERE situacao IS NOT NULL;
