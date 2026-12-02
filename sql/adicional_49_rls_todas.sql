-- ============================================================
-- ADICIONAL 49 (SEGURANÇA, auditoria 2026-12): RLS em TODAS as tabelas do schema public.
-- A migração 11 ligou o RLS só nas tabelas que existiam na época; as criadas depois
-- (prospects, whatsapp_mensagens, entregadores, wa_ponte, marketing_*, comercial_* …)
-- ficaram abertas para a API REST do Supabase com a chave pública "anon".
-- O GDS em PHP conecta como "postgres" (dono das tabelas), que ignora o RLS: nada muda no site.
-- Sem FORCE (o dono continua passando). Sem políticas = anon/authenticated não leem nem gravam.
-- Toda tabela nova DEVE ter o RLS ligado (regra em .claude/rules/database.md) — esta migração
-- pode ser repetida sem risco.
-- ============================================================
DO $$
DECLARE t record;
BEGIN
    FOR t IN SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p') AND NOT c.relrowsecurity
    LOOP
        BEGIN
            EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY', t.relname);
        EXCEPTION WHEN insufficient_privilege THEN
            RAISE NOTICE 'Sem permissão para ligar RLS em %', t.relname;
        END;
    END LOOP;
END $$;
