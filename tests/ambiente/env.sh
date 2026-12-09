# Variáveis do ambiente de TESTES (banco local descartável). Sem segredos reais.
export GDS_DB_HOST=/tmp GDS_DB_PORT=5434 GDS_DB_NAME=gds_teste GDS_DB_USER=postgres GDS_DB_PASS=
export GDS_DB_SSLMODE=disable GDS_DEBUG=1 GDS_CACHE=0 GDS_TESTE_PORTA=8090
# IAs e APIs externas nunca são chamadas de verdade nos testes
export GDS_GEMINI_BASE_URL=http://127.0.0.1:9 GDS_ANTHROPIC_BASE_URL=http://127.0.0.1:9 GDS_MP_BASE_URL=http://127.0.0.1:9
export GDS_POLLINATIONS_BASE_URL=http://127.0.0.1:9 GDS_POLLINATIONS_GEN_URL=http://127.0.0.1:9
# Fontes do radar do Jarvis apontam para o simulador local (tests/ambiente/mock_fontes.cjs)
export GDS_TRENDS_BASE_URL=http://127.0.0.1:8095 GDS_GNEWS_BASE_URL=http://127.0.0.1:8095 GDS_HN_BASE_URL=http://127.0.0.1:8095 GDS_YT_BASE_URL=http://127.0.0.1:8095
export GDS_WIKI_BASE_URL=http://127.0.0.1:8095 GDS_METEO_BASE_URL=http://127.0.0.1:8095 GDS_GEO_BASE_URL=http://127.0.0.1:8095 GDS_COTACAO_BASE_URL=http://127.0.0.1:8095
