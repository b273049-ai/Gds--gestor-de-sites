# Testes automatizados do GDS

```bash
tests/ambiente/subir.sh     # Postgres local (porta 5434, banco gds_teste recriado) + PHP em 127.0.0.1:8090 + dados fictícios
node tests/seguranca.cjs    # 26 testes: auth, CSRF, multi-tenant A×B, XSS, isolamento dos sites, cabeçalhos, força bruta
node tests/funcional.cjs    # 14 testes: todas as telas sem erro de PHP, site e formulários, admin, Estúdio, responsivo
```

- Saída com código 1 se algum teste reprovar. Os resultados ficam em `tests/resultados/*.json` (fora do Git).
- **Só local:** `lib.cjs` recusa qualquer endereço que não seja `127.0.0.1`, e `semear.php` recusa qualquer banco que não seja `gds_teste`. As APIs externas (IA, Mercado Pago) apontam para um endereço inválido (`ambiente/env.sh`).
- `ambiente/router.php` reproduz as regras do `gds/.htaccess`, inclusive os bloqueios de `config/`, `includes/`, `sql/`, `.git`, `.md` e PHP em `uploads/`.
- Dados fictícios (`ambiente/semear.php`): admin, Empresa A (barbearia, agendamento), Empresa B (pizzaria, delivery, registros marcados `SEGREDO_B`), funcionário da A e um lead com XSS nos dados "do Google". Senha de todos: `Senha-Teste-123` (só no banco local).
- Para provar que um teste pega a falha, rode-o contra o código antigo (veja a skill `regression-testing`).
- Regras: `.claude/rules/testing.md`.
