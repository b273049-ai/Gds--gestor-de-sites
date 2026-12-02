# Variáveis do ambiente de TESTES (banco local descartável). Sem segredos reais.
export GDS_DB_HOST=/tmp GDS_DB_PORT=5434 GDS_DB_NAME=gds_teste GDS_DB_USER=postgres GDS_DB_PASS=
export GDS_DB_SSLMODE=disable GDS_DEBUG=1 GDS_CACHE=0 GDS_TESTE_PORTA=8090
# IAs e APIs externas nunca são chamadas de verdade nos testes
export GDS_GEMINI_BASE_URL=http://127.0.0.1:9 GDS_ANTHROPIC_BASE_URL=http://127.0.0.1:9 GDS_MP_BASE_URL=http://127.0.0.1:9
