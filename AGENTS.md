# AGENTS.md — Instruções permanentes do Jornada

Sistema pessoal de controle de ponto de trabalho: PHP 8.4 **puro** (sem Composer/frameworks PHP — requisito acadêmico do PRATIC IV), Tailwind CSS v4, MariaDB, PWA e leitura de folhas/comprovantes com IA. Código, comentários e UI em português (pt-BR). Repositório: `github.com/joaovrsoares/jornada`; produção em `https://jornada.joaovrsoares.dev`.

## Regras permanentes

1. Antes de iniciar qualquer tarefa, consulte este arquivo e os documentos relevantes ao escopo solicitado (ver referências abaixo).
2. Não releia indiscriminadamente arquivos nem reinvestigue decisões já documentadas em `docs/`.
3. Consulte o código-fonte apenas para confirmar detalhes ou implementar alterações.
4. Atualize `docs/PROJECT_STATE.md`, `docs/DECISIONS.md` e `docs/ROADMAP.md` quando houver mudanças relevantes.
5. Ao finalizar cada tarefa, registre o que foi efetivamente alterado, os testes executados e as eventuais pendências.
6. Nunca trate hipóteses como fatos nem assuma que uma implementação foi concluída sem verificá-la no código.
7. Evite gerar documentação redundante e manter informações obsoletas.

## Contexto essencial

- **Stack**: PHP 8.4 + MariaDB (PDO) + Nginx + Tailwind CSS v4, tudo num único container (`jornada`) sob supervisord. Sem Composer, sem SDKs externos; chamadas HTTP via cURL nativo; `poppler-utils` e a extensão `zip` são os únicos recursos adicionais para PDF/XLSX.
- **Configuração**: o sistema lê **somente** `.env.local` (gitignored); `.env.example` é o modelo versionado. Nunca commit chaves reais.
- **Fuso horário**: `America/Sao_Paulo` (definido em `public/index.php`).
- **Segurança**: CSRF obrigatório em todos os POSTs (validado no bootstrap); senhas com `password_hash/verify`; sessão de 30 dias persistida em `storage/sessoes` (volume); fotos salvas em `storage/comprovantes/`.
- **Banco**: tabelas `usuarios`, `registros_ponto` e `registros_ponto_historico` (auditoria); schema em `docker/db/init.sql`; migrações para bancos existentes em `docker/db/migrations/`.
- **Dados reais**: nunca altere registros reais de usuários em testes; fixtures pessoais (`tests/ia/*.jpeg|pdf`, incluindo o espelho real) são gitignored e jamais devem ser commitados.
- **Git**: branches de feature → squash merge na `main` → push para `origin/main`. Commits em pt-BR no estilo conventional (`feat`, `fix`, `refactor`, `test`, `chore`, `style`, `docs`).
- **Escopo atual**: projeto em desenvolvimento, não lançado; único usuário é o próprio desenvolvedor na VPS de testes. Migrações são aplicadas manualmente; não implementar runner de migrações, backup automatizado nem recuperação de senha sem pedido explícito (estão no roadmap de lançamento).

## Comandos úteis

```bash
docker compose -f compose.dev.yaml up --build -d          # subir/reconstruir o container
docker compose -f compose.dev.yaml exec app mariadb -u jornada -pjornada_dev jornada   # banco
docker exec jornada php tests/ia/run.php                  # testes de IA (55 verificações)
docker exec jornada php tests/seguranca/run.php           # testes de segurança (17 verificações)
docker exec jornada php tests/dominio/run.php             # testes de domínio (cálculos e regras de ponto)
# CSS: /usr/local/bin/tailwindcss -i resources/css/app.css -o public/assets/css/app.css --minify (dentro do container; no host: /tmp/tailwindcss)
# Lint: php -l em app/ config/ public/ routes/ tests/
```

## Referências

- `README.md` — uso, configuração do `.env.local` e instruções para quem clonar.
- `docs/ARCHITECTURE.md` — organização técnica do sistema.
- `docs/PROJECT_STATE.md` — o que está efetivamente implementado (verificado).
- `docs/DECISIONS.md` — decisões técnicas, justificativas e alternativas descartadas.
- `docs/ROADMAP.md` — pendências, bugs conhecidos e próximos objetivos.
- `documentação/` — material acadêmico do PRATIC IV (histórico). **Atenção**: `diagnostico-pratic-iv.md` está desatualizado em relação ao sistema atual.
- `skills/` — skills locais de apoio versionadas (`frontend-design`, `humanizer`).
