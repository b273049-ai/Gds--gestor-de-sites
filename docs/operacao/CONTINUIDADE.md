# Ponto de retomada da missão de conclusão (GDS)

Atualizado em 2026-12-15. Serve para uma próxima sessão continuar sem repetir trabalho.

## Feito e publicado
- Branch de trabalho: `claude/platform-analysis-improvements-4icwxs`.
- Commits da 1ª rodada: eba3a6a, 5c105f9, a1dbd17, 87a6e8a e c7d6dbd. Cobriram reconciliação, sessão, pisos,
  Mercado Pago, piloto, ciclo, funil, risco do Jarvis e docs.
- 2ª rodada (adendo com autorização ampla):
  - backup diário do banco: 19c3f1c;
  - oferta dentro dos pisos e painel da fila do WhatsApp: 4a78743;
  - régua testada, saúde central no Diagnóstico e documentação: commit seguinte.
- Produção:
  - banco na versão 65;
  - `prosp_oferta` corrigida (SQL e reversão em `docs/auditoria/HISTORICO_DE_CORRECOES.md`);
  - os arquivos de cada commit enviados pela regra 11.

- 3ª rodada (missão mestra, 2026-12-15): WhatsApp (classificação das quedas, conector 1.6.0 com disjuntor, lote
  pequeno ao religar), `api/saude.php` para monitor externo, conciliação por categoria e estados financeiros,
  risco único e registro completo das aprovações (migração 67), pesquisa de satisfação desligada (migração 68).
  Mapa: `docs/operacao/MAPA_ARQUITETURA.md`.
- 4ª rodada (ciclo 2 da missão mestra, 2026-12-15): lucro conhecido e imposto (`financeiro_rentabilidade.php`),
  comissão liberada só com recebimento, Painel central no Dashboard (`painel_central.php`), correção do funil que
  ignorava despesas, testes de concorrência e ensaio de RTO sintético (`tests/ambiente/ensaio_rto.sh`). Sem migração.

## Pendências (com motivo)
| Item | Estado | O que falta |
|---|---|---|
| Mercado Pago | PREPARADO, AGUARDANDO CREDENCIAL | O dono cola `mercadopago_access_token` e `mp_webhook_secret` em Admin → Configurações |
| Cópia do backup fora da hospedagem | PENDENTE (dono) | Baixar 1 por semana em Admin → Backup do banco |
| RTO real | PARCIAL | Ensaio sintético com volume de produção: 6,3 s técnicos (local). Falta restaurar uma cópia **real** (dono) num Postgres local |
| Alíquota de imposto e despesas | PENDENTE (dono) | Sem elas o lucro aparece como "dados insuficientes" |
| Indicações da plataforma (GDS indica GDS) | IMPLEMENTADO, TESTADO LOCALMENTE | Migração 66: antifraude (autoindicação, já cliente, já prospect) e +1 mês só no 1º pagamento confirmado, uma vez |
| Onboarding/checklist de implantação do cliente | IMPLEMENTADO | Fila do ciclo (Cérebro → Vendas) mostra o que falta por cliente; Relatórios → Ciclo de vida mostra os estágios |
| Conciliação das 7 cobranças vencidas | BLOQUEADO (dono) | Financeiro → "Conciliar": marcar pago o que foi recebido por fora, cancelar o que não será cobrado |
| Conector do WhatsApp instável | PENDENTE (dono) | 8 quedas reais/24 h (o resto eram religações de segundos). Instalar o conector 1.6.0 (zip em `entregas/`) e estabilizar o aparelho |
| Monitor externo do cron | PENDENTE (dono) | Cadastrar `https://sitegestor.com/api/saude.php` num monitor grátis (UptimeRobot) |
| Pesquisa de satisfação | PRONTA, DESLIGADA | O dono liga em Relatórios depois de ver a demonstração |
| LTV e churn com histórico | PARCIAL | O funil mostra MRR e estornos; churn e LTV dependem de meses de dados |
| Arquivos `*bak47*` no servidor | PENDENTE | Avaliar e apagar só com cópia segura |

## Como verificar
```bash
tests/ambiente/subir.sh && source tests/ambiente/env.sh
php tests/unidade.php        # 117/117 em 2026-12-15 (missão mestra)
node tests/seguranca.cjs     # 45/45
node tests/funcional.cjs     # 65/65 (rode num ambiente recém-criado: a suíte não é idempotente)
```

Matriz das Sessões 10 e 11 (60 compromissos): `docs/operacao/MATRIZ_SESSOES_10_11.md`.
