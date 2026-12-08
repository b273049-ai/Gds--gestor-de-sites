-- ============================================================
-- 60 · CÉREBRO: search_path fixo nas funções dos gatilhos
-- O alerta de segurança do Supabase (function_search_path_mutable) apontou que
-- cerebro_evt() e cerebro_seg_empresa() procuram tabelas pelo search_path de quem
-- chama. Fixar em public, pg_temp impede que outro esquema "sombreie" as tabelas.
-- Só operação aditiva: nada é apagado nem muda de comportamento.
-- ============================================================
ALTER FUNCTION cerebro_seg_empresa(INT) SET search_path = public, pg_temp;
ALTER FUNCTION cerebro_evt() SET search_path = public, pg_temp;
