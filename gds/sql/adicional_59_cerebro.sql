-- ============================================================
-- 59 · CÉREBRO DO GDS
-- Memória única de eventos (preenchida por gatilhos: pega qualquer caminho do código, inclusive os futuros),
-- uso e custo de IA por recurso, prompts versionados, objeções e registro das mudanças automáticas (com desfazer).
-- LGPD: os eventos guardam IDs, tipos e valores — nunca nome, telefone ou texto de mensagem.
-- Só operações aditivas e idempotentes. Toda tabela nova com RLS (a API pública do Supabase não lê nada daqui).
-- Um gatilho que falhar NUNCA derruba a operação original (EXCEPTION → segue a vida).
-- ============================================================

CREATE TABLE IF NOT EXISTS cerebro_eventos (
    id BIGSERIAL PRIMARY KEY,
    criado_em TIMESTAMP NOT NULL DEFAULT NOW(),
    tipo VARCHAR(30) NOT NULL,           -- lead_novo, msg_enviada, respondeu, intencao, previa_aberta, quer_site, optout,
                                         -- lead_status, proposta_enviada, proposta_vista, proposta_aceita, venda, pagamento,
                                         -- empresa_nova, empresa_status, cancelamento, agendamento, agendamento_cancelado,
                                         -- pedido, site_editado, jarvis_comando, venda_vendedor
    ator VARCHAR(12) NOT NULL DEFAULT 'sistema',   -- dono | vendedor | empresa | visitante | sistema
    empresa_id INT,
    prospect_id INT,
    vendedor_id INT,
    segmento_slug VARCHAR(80),
    valor NUMERIC(12,2),
    meta JSONB
);
CREATE INDEX IF NOT EXISTS idx_cerebro_eventos_tipo ON cerebro_eventos (tipo, criado_em);
CREATE INDEX IF NOT EXISTS idx_cerebro_eventos_prospect ON cerebro_eventos (prospect_id) WHERE prospect_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS idx_cerebro_eventos_empresa ON cerebro_eventos (empresa_id, criado_em) WHERE empresa_id IS NOT NULL;
ALTER TABLE cerebro_eventos ENABLE ROW LEVEL SECURITY;

-- Uso de IA por dia × recurso × provedor (tokens estimados pelo tamanho do texto; custo pelo preço configurado)
CREATE TABLE IF NOT EXISTS ia_uso (
    dia DATE NOT NULL DEFAULT CURRENT_DATE,
    recurso VARCHAR(60) NOT NULL,
    provedor VARCHAR(20) NOT NULL,
    chamadas INT NOT NULL DEFAULT 0,
    falhas INT NOT NULL DEFAULT 0,
    tokens_entrada BIGINT NOT NULL DEFAULT 0,
    tokens_saida BIGINT NOT NULL DEFAULT 0,
    custo_estimado NUMERIC(12,4) NOT NULL DEFAULT 0,
    PRIMARY KEY (dia, recurso, provedor)
);
ALTER TABLE ia_uso ENABLE ROW LEVEL SECURITY;

-- Prompts e textos versionados. Cada chave tem no máximo uma versão 'ativo' e uma em 'teste'.
CREATE TABLE IF NOT EXISTS cerebro_prompts (
    id SERIAL PRIMARY KEY,
    chave VARCHAR(60) NOT NULL,
    versao INT NOT NULL DEFAULT 1,
    texto TEXT NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'teste',     -- ativo | teste | arquivado
    origem VARCHAR(12) NOT NULL DEFAULT 'codigo',    -- codigo | dono | cerebro
    nota TEXT,
    criado_em TIMESTAMP NOT NULL DEFAULT NOW(),
    UNIQUE (chave, versao)
);
CREATE INDEX IF NOT EXISTS idx_cerebro_prompts_chave ON cerebro_prompts (chave, status);
ALTER TABLE cerebro_prompts ENABLE ROW LEVEL SECURITY;

-- Qual versão de texto cada lead recebeu (liga o texto ao resultado: respondeu, fechou, receita)
ALTER TABLE prospects ADD COLUMN IF NOT EXISTS msg_versao_id INT;

-- Objeções por ramo e a resposta que acompanhou quem fechou (sem dado pessoal: só a intenção e contagens)
CREATE TABLE IF NOT EXISTS cerebro_objecoes (
    id SERIAL PRIMARY KEY,
    segmento_slug VARCHAR(80) NOT NULL DEFAULT '',
    chave VARCHAR(30) NOT NULL,                     -- intenção (preco, ja_tenho, nao_preciso, sem_tempo, duvida…)
    ocorrencias INT NOT NULL DEFAULT 0,
    conversoes INT NOT NULL DEFAULT 0,
    resposta TEXT,                                   -- a resposta que o dono marcou como a que funciona
    atualizado_em TIMESTAMP NOT NULL DEFAULT NOW(),
    UNIQUE (segmento_slug, chave)
);
ALTER TABLE cerebro_objecoes ENABLE ROW LEVEL SECURITY;

-- Tudo o que o cérebro mudou sozinho (ou com o OK do dono), com o antes e o depois para desfazer
CREATE TABLE IF NOT EXISTS cerebro_mudancas (
    id SERIAL PRIMARY KEY,
    criado_em TIMESTAMP NOT NULL DEFAULT NOW(),
    origem VARCHAR(20) NOT NULL DEFAULT 'cerebro',   -- cerebro | dono
    tipo VARCHAR(30) NOT NULL,                       -- prompt_promovido | prompt_arquivado | config
    descricao TEXT NOT NULL,
    antes JSONB,
    depois JSONB,
    status VARCHAR(12) NOT NULL DEFAULT 'aplicada',  -- aplicada | desfeita
    desfeita_em TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_cerebro_mudancas_data ON cerebro_mudancas (criado_em DESC);
ALTER TABLE cerebro_mudancas ENABLE ROW LEVEL SECURITY;

-- ---------- gatilhos: cada tabela importante conta o que aconteceu ----------
CREATE OR REPLACE FUNCTION cerebro_seg_empresa(eid INT) RETURNS VARCHAR AS $f$
    SELECT s.slug FROM empresas e JOIN segmentos s ON s.id = e.segmento_id WHERE e.id = eid
$f$ LANGUAGE sql STABLE;

CREATE OR REPLACE FUNCTION cerebro_evt() RETURNS TRIGGER AS $f$
DECLARE
    ator_ VARCHAR(12);
BEGIN
    IF TG_TABLE_NAME = 'prospects' THEN
        ator_ := CASE WHEN NEW.vendedor_id IS NOT NULL THEN 'vendedor' ELSE 'dono' END;
        IF TG_OP = 'INSERT' THEN
            INSERT INTO cerebro_eventos (tipo, ator, prospect_id, vendedor_id, segmento_slug, meta)
            VALUES ('lead_novo', 'sistema', NEW.id, NEW.vendedor_id, NEW.segmento_slug, jsonb_build_object('pontos', NEW.pontuacao, 'fonte', NEW.fonte));
        ELSE
            IF COALESCE(NEW.passo, 0) > COALESCE(OLD.passo, 0) THEN
                INSERT INTO cerebro_eventos (tipo, ator, prospect_id, vendedor_id, segmento_slug, meta)
                VALUES ('msg_enviada', ator_, NEW.id, NEW.vendedor_id, NEW.segmento_slug,
                        jsonb_build_object('passo', NEW.passo, 'variante', NEW.variante, 'versao_id', NEW.msg_versao_id,
                                           'hora', EXTRACT(HOUR FROM NOW())::int, 'dow', EXTRACT(ISODOW FROM NOW())::int));
            END IF;
            IF OLD.respondeu_em IS NULL AND NEW.respondeu_em IS NOT NULL THEN
                INSERT INTO cerebro_eventos (tipo, ator, prospect_id, vendedor_id, segmento_slug, meta)
                VALUES ('respondeu', 'sistema', NEW.id, NEW.vendedor_id, NEW.segmento_slug, jsonb_build_object('variante', NEW.variante, 'versao_id', NEW.msg_versao_id));
            END IF;
            IF NEW.ia_intencao IS NOT NULL AND NEW.ia_intencao IS DISTINCT FROM OLD.ia_intencao THEN
                INSERT INTO cerebro_eventos (tipo, ator, prospect_id, vendedor_id, segmento_slug, meta)
                VALUES ('intencao', 'sistema', NEW.id, NEW.vendedor_id, NEW.segmento_slug, jsonb_build_object('intencao', left(NEW.ia_intencao, 30)));
            END IF;
            IF OLD.previa_aberta_em IS NULL AND NEW.previa_aberta_em IS NOT NULL THEN
                INSERT INTO cerebro_eventos (tipo, ator, prospect_id, vendedor_id, segmento_slug)
                VALUES ('previa_aberta', 'visitante', NEW.id, NEW.vendedor_id, NEW.segmento_slug);
            END IF;
            IF OLD.quer_site_em IS NULL AND NEW.quer_site_em IS NOT NULL THEN
                INSERT INTO cerebro_eventos (tipo, ator, prospect_id, vendedor_id, segmento_slug)
                VALUES ('quer_site', 'visitante', NEW.id, NEW.vendedor_id, NEW.segmento_slug);
            END IF;
            IF OLD.optout_em IS NULL AND NEW.optout_em IS NOT NULL THEN
                INSERT INTO cerebro_eventos (tipo, ator, prospect_id, vendedor_id, segmento_slug)
                VALUES ('optout', 'sistema', NEW.id, NEW.vendedor_id, NEW.segmento_slug);
            END IF;
            IF NEW.status IS DISTINCT FROM OLD.status THEN
                INSERT INTO cerebro_eventos (tipo, ator, prospect_id, vendedor_id, segmento_slug, meta)
                VALUES ('lead_status', ator_, NEW.id, NEW.vendedor_id, NEW.segmento_slug, jsonb_build_object('de', OLD.status, 'para', NEW.status));
            END IF;
            IF OLD.empresa_id IS NULL AND NEW.empresa_id IS NOT NULL THEN
                INSERT INTO cerebro_eventos (tipo, ator, empresa_id, prospect_id, vendedor_id, segmento_slug, meta)
                VALUES ('venda', ator_, NEW.empresa_id, NEW.id, NEW.vendedor_id, NEW.segmento_slug,
                        jsonb_build_object('variante', NEW.variante, 'versao_id', NEW.msg_versao_id, 'intencao', left(NEW.ia_intencao, 30)));
            END IF;
        END IF;
    ELSIF TG_TABLE_NAME = 'comercial_propostas' THEN
        IF TG_OP = 'INSERT' THEN
            INSERT INTO cerebro_eventos (tipo, ator, prospect_id, valor) VALUES ('proposta_enviada', 'dono', NEW.prospect_id, NEW.valor);
        ELSE
            IF OLD.vista_em IS NULL AND NEW.vista_em IS NOT NULL THEN
                INSERT INTO cerebro_eventos (tipo, ator, prospect_id, valor) VALUES ('proposta_vista', 'visitante', NEW.prospect_id, NEW.valor);
            END IF;
            IF OLD.aceita_em IS NULL AND NEW.aceita_em IS NOT NULL THEN
                INSERT INTO cerebro_eventos (tipo, ator, prospect_id, valor) VALUES ('proposta_aceita', 'visitante', NEW.prospect_id, NEW.valor);
            END IF;
        END IF;
    ELSIF TG_TABLE_NAME = 'pagamentos_assinaturas' THEN
        IF NEW.status = 'pago' AND (TG_OP = 'INSERT' OR OLD.status IS DISTINCT FROM 'pago') THEN
            INSERT INTO cerebro_eventos (tipo, ator, empresa_id, segmento_slug, valor, meta)
            VALUES ('pagamento', 'empresa', NEW.empresa_id, cerebro_seg_empresa(NEW.empresa_id), NEW.valor, jsonb_build_object('metodo', left(NEW.metodo, 30)));
        END IF;
    ELSIF TG_TABLE_NAME = 'empresas' THEN
        IF TG_OP = 'INSERT' THEN
            INSERT INTO cerebro_eventos (tipo, ator, empresa_id, segmento_slug) VALUES ('empresa_nova', 'dono', NEW.id, cerebro_seg_empresa(NEW.id));
        ELSIF NEW.status IS DISTINCT FROM OLD.status THEN
            INSERT INTO cerebro_eventos (tipo, ator, empresa_id, segmento_slug, meta)
            VALUES (CASE WHEN NEW.status = 'cancelado' THEN 'cancelamento' ELSE 'empresa_status' END, 'dono', NEW.id,
                    cerebro_seg_empresa(NEW.id), jsonb_build_object('de', OLD.status, 'para', NEW.status));
        END IF;
    ELSIF TG_TABLE_NAME = 'agendamentos' THEN
        IF TG_OP = 'INSERT' THEN
            INSERT INTO cerebro_eventos (tipo, ator, empresa_id, segmento_slug, valor, meta)
            VALUES ('agendamento', CASE WHEN NEW.origem = 'site' THEN 'visitante' ELSE 'empresa' END, NEW.empresa_id,
                    cerebro_seg_empresa(NEW.empresa_id), NEW.valor, jsonb_build_object('origem', left(NEW.origem, 30)));
        ELSIF NEW.status = 'cancelado' AND OLD.status IS DISTINCT FROM 'cancelado' THEN
            INSERT INTO cerebro_eventos (tipo, ator, empresa_id, segmento_slug, valor)
            VALUES ('agendamento_cancelado', 'sistema', NEW.empresa_id, cerebro_seg_empresa(NEW.empresa_id), NEW.valor);
        END IF;
    ELSIF TG_TABLE_NAME = 'pedidos' THEN
        INSERT INTO cerebro_eventos (tipo, ator, empresa_id, segmento_slug, valor, meta)
        VALUES ('pedido', CASE WHEN NEW.origem = 'site' THEN 'visitante' ELSE 'empresa' END, NEW.empresa_id,
                cerebro_seg_empresa(NEW.empresa_id), NEW.valor, jsonb_build_object('origem', left(NEW.origem, 30), 'tipo', left(NEW.tipo, 30)));
    ELSIF TG_TABLE_NAME = 'site_versoes' THEN
        INSERT INTO cerebro_eventos (tipo, ator, empresa_id, segmento_slug, meta)
        VALUES ('site_editado', CASE WHEN NEW.usuario_id IS NULL THEN 'sistema' ELSE 'empresa' END, NEW.empresa_id,
                cerebro_seg_empresa(NEW.empresa_id), jsonb_build_object('origem', left(NEW.origem, 30)));
    ELSIF TG_TABLE_NAME = 'jarvis_mensagens' THEN
        IF NEW.papel = 'dono' THEN
            INSERT INTO cerebro_eventos (tipo, ator, meta) VALUES ('jarvis_comando', 'dono', jsonb_build_object('fonte', left(NEW.fonte, 20)));
        END IF;
    ELSIF TG_TABLE_NAME = 'vendas_vendedor' THEN
        INSERT INTO cerebro_eventos (tipo, ator, empresa_id, prospect_id, vendedor_id, valor)
        VALUES ('venda_vendedor', 'vendedor', NEW.empresa_id, NEW.prospect_id, NEW.vendedor_id, NEW.valor_criacao);
    END IF;
    RETURN NEW;
EXCEPTION WHEN OTHERS THEN
    RETURN NEW;   -- o cérebro nunca atrapalha a operação de verdade
END
$f$ LANGUAGE plpgsql;

CREATE OR REPLACE TRIGGER cerebro_prospects AFTER INSERT OR UPDATE ON prospects FOR EACH ROW EXECUTE FUNCTION cerebro_evt();
CREATE OR REPLACE TRIGGER cerebro_propostas AFTER INSERT OR UPDATE ON comercial_propostas FOR EACH ROW EXECUTE FUNCTION cerebro_evt();
CREATE OR REPLACE TRIGGER cerebro_pagamentos AFTER INSERT OR UPDATE ON pagamentos_assinaturas FOR EACH ROW EXECUTE FUNCTION cerebro_evt();
CREATE OR REPLACE TRIGGER cerebro_empresas AFTER INSERT OR UPDATE OF status ON empresas FOR EACH ROW EXECUTE FUNCTION cerebro_evt();
CREATE OR REPLACE TRIGGER cerebro_agendamentos AFTER INSERT OR UPDATE OF status ON agendamentos FOR EACH ROW EXECUTE FUNCTION cerebro_evt();
CREATE OR REPLACE TRIGGER cerebro_pedidos AFTER INSERT ON pedidos FOR EACH ROW EXECUTE FUNCTION cerebro_evt();
CREATE OR REPLACE TRIGGER cerebro_site_versoes AFTER INSERT ON site_versoes FOR EACH ROW EXECUTE FUNCTION cerebro_evt();
CREATE OR REPLACE TRIGGER cerebro_jarvis AFTER INSERT ON jarvis_mensagens FOR EACH ROW EXECUTE FUNCTION cerebro_evt();
CREATE OR REPLACE TRIGGER cerebro_vendas_vendedor AFTER INSERT ON vendas_vendedor FOR EACH ROW EXECUTE FUNCTION cerebro_evt();
