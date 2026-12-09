-- ============================================================
-- 61 · CÉREBRO + JARVIS: FUNDAÇÃO (missão central, Etapa 3)
-- Fila única de tarefas entre Cérebro, Jarvis, engenheiro (Claude Code) e dono, com estados, trava contra
-- execução dupla, retentativas e registro de cada passagem; memória de conhecimento compartilhada, versionada,
-- com confiança, fonte e validade; latência da IA por provedor.
-- Só operações aditivas e idempotentes. Toda tabela nova com RLS (o PHP conecta como dono e ignora o RLS;
-- a API pública do Supabase fica fechada).
-- ============================================================

-- Memória compartilhada (Cérebro e Jarvis leem e escrevem aqui). empresa_id preenchido = conhecimento de UM cliente
-- (nunca misturado com outro); NULL = conhecimento da plataforma/negócio do dono.
CREATE TABLE IF NOT EXISTS cerebro_conhecimento (
    id SERIAL PRIMARY KEY,
    chave VARCHAR(160) NOT NULL UNIQUE,              -- evita duplicata (texto normalizado ou origem:id)
    categoria VARCHAR(20) NOT NULL DEFAULT 'geral',  -- comercial | produto | engenharia | seguranca | cliente | operacao | preferencia | geral
    tipo VARCHAR(12) NOT NULL DEFAULT 'hipotese',    -- fato | hipotese | conclusao | preferencia | procedimento | limitacao | decisao | erro
    texto TEXT NOT NULL,
    fonte TEXT,                                      -- de onde veio (consulta, tela, conversa, teste)
    confianca SMALLINT NOT NULL DEFAULT 50,          -- 0 a 100
    origem VARCHAR(12) NOT NULL DEFAULT 'cerebro',   -- dono | jarvis | cerebro | engenheiro
    status VARCHAR(10) NOT NULL DEFAULT 'ativo',     -- ativo | revisar | expirado
    versao INT NOT NULL DEFAULT 1,
    valido_ate DATE,
    empresa_id INT REFERENCES empresas(id) ON DELETE CASCADE,
    usos INT NOT NULL DEFAULT 0,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    atualizado_em TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_cerebro_conh_status ON cerebro_conhecimento (status, categoria, confianca DESC);
CREATE INDEX IF NOT EXISTS idx_cerebro_conh_empresa ON cerebro_conhecimento (empresa_id);
ALTER TABLE cerebro_conhecimento ENABLE ROW LEVEL SECURITY;

-- Cada mudança de um conhecimento guarda a versão anterior (correção, revisão, expiração, recuperação)
CREATE TABLE IF NOT EXISTS cerebro_conhecimento_versoes (
    id SERIAL PRIMARY KEY,
    conhecimento_id INT NOT NULL REFERENCES cerebro_conhecimento(id) ON DELETE CASCADE,
    versao INT NOT NULL,
    texto TEXT NOT NULL,
    tipo VARCHAR(12),
    confianca SMALLINT,
    status VARCHAR(10),
    fonte TEXT,
    motivo VARCHAR(300),
    autor VARCHAR(12),
    criado_em TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_cerebro_conh_versoes ON cerebro_conhecimento_versoes (conhecimento_id, versao DESC);
ALTER TABLE cerebro_conhecimento_versoes ENABLE ROW LEVEL SECURITY;

-- Fila única de tarefas
CREATE TABLE IF NOT EXISTS cerebro_tarefas (
    id SERIAL PRIMARY KEY,
    chave VARCHAR(160),                              -- mesma chave aberta = mesma tarefa (sem duplicar)
    tipo VARCHAR(40) NOT NULL,
    titulo VARCHAR(300) NOT NULL,
    origem VARCHAR(12) NOT NULL DEFAULT 'cerebro',   -- cerebro | jarvis | dono | engenheiro
    destino VARCHAR(12) NOT NULL DEFAULT 'jarvis',   -- jarvis | cerebro | engenheiro | dono
    area VARCHAR(12) NOT NULL DEFAULT 'operacao',    -- seguranca | dados | clientes | financeiro | comercial | produto | aprendizado | operacao
    prioridade SMALLINT NOT NULL DEFAULT 50,         -- 0 a 100 (segurança e dados sempre na frente)
    estado VARCHAR(22) NOT NULL DEFAULT 'nova',      -- nova | em_andamento | aguardando_aprovacao | pausada | concluida | falhou | cancelada
    dados JSONB,
    resultado JSONB,
    evidencia TEXT,
    erro TEXT,
    tentativas SMALLINT NOT NULL DEFAULT 0,
    max_tentativas SMALLINT NOT NULL DEFAULT 3,
    travada_ate TIMESTAMPTZ,                         -- quem pegou tem até aqui; depois volta para a fila
    tentar_apos TIMESTAMPTZ,                         -- espera entre retentativas
    pai_id INT REFERENCES cerebro_tarefas(id) ON DELETE SET NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    atualizado_em TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    concluida_em TIMESTAMPTZ
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_cerebro_tarefas_chave_aberta ON cerebro_tarefas (chave)
    WHERE estado IN ('nova', 'em_andamento', 'aguardando_aprovacao', 'pausada');
CREATE INDEX IF NOT EXISTS idx_cerebro_tarefas_fila ON cerebro_tarefas (destino, estado, prioridade DESC, id);
ALTER TABLE cerebro_tarefas ENABLE ROW LEVEL SECURITY;

-- Linha do tempo de cada tarefa (quem mudou, de qual estado para qual, por quê)
CREATE TABLE IF NOT EXISTS cerebro_tarefa_log (
    id BIGSERIAL PRIMARY KEY,
    tarefa_id INT NOT NULL REFERENCES cerebro_tarefas(id) ON DELETE CASCADE,
    de VARCHAR(22),
    para VARCHAR(22) NOT NULL,
    ator VARCHAR(12) NOT NULL DEFAULT 'sistema',
    nota TEXT,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_cerebro_tarefa_log ON cerebro_tarefa_log (tarefa_id, id);
CREATE INDEX IF NOT EXISTS idx_cerebro_tarefa_log_data ON cerebro_tarefa_log (criado_em DESC);
ALTER TABLE cerebro_tarefa_log ENABLE ROW LEVEL SECURITY;

-- Latência da IA por provedor (soma em ms; média = ms_total / chamadas)
ALTER TABLE ia_uso ADD COLUMN IF NOT EXISTS ms_total BIGINT NOT NULL DEFAULT 0;
