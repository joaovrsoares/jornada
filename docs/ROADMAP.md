# Roadmap

Pendências, bugs conhecidos e próximos objetivos. Estado verificado em 2026-12-13.

> **Escopo de desenvolvimento**: o projeto está em desenvolvimento, não foi lançado e o único usuário é o próprio desenvolvedor na VPS de testes (código roda direto na `main`). Por isso não há runner de migrações, backup automatizado nem recuperação de senha nesta fase; migrações são aplicadas manualmente. Esses itens ficam para o roadmap de lançamento.

## Concluído no ciclo de 2026-12-01

- `display_errors=Off`/`log_errors=On`/`expose_php=Off` com handler global de exceções e página 500 amigável.
- Cookie de sessão `Secure` (nginx declara HTTPS; fallback por `X-Forwarded-Proto`).
- MariaDB e PHP-FPM restritos a 127.0.0.1.
- CSP com nonce por requisição, `script-src-attr 'none'` e cabeçalhos de segurança no nginx; `onclick` de impressão movido para `app.js`.
- Limite de tentativas de login (5 falhas/15 min por e-mail) com testes próprios (`tests/seguranca/run.php`).
- `viewport-fit=cover` nos layouts (corrige a safe-area do iOS).
- Ordem banco→arquivo nas exclusões e uploads, guarda de `tipo` em `excluirBatida`, horário inválido rejeitado, `mb_strlen` para nomes e piso por `criado_em` na semana/pendências.
- Acessibilidade: skip link, label do horário fora do `<label>`, `scope`/`caption` nas tabelas, labels na revisão da IA, `aria-live` no simulador, roles nos componentes e contraste de `faint`/`landing-muted`/`zinc-500`.
- CI com lint e três suítes de testes; `tests/dominio/run.php` com 88 verificações das regras de ponto.
- Refatoração do `RegistrarController` em `App\Dominio\Jornada` (regras), `App\Apresentacao\Ponto` (HTML) e `App\Repositorios\RegistrosPonto` (SQL/transações), com o controlador sem SQL nem HTML.
- Auditoria: `criado_em`/`atualizado_em`, tabela `registros_ponto_historico` com snapshots JSON e origem manual/IA, gravada na mesma transação; migração `20261201_auditoria.sql` aplicada.
- Feriados nacionais e móveis integrados à semana, pendências e calendário; histórico do dia visível na edição; conexão do banco alinhada a `America/Sao_Paulo` (`-03:00`).
- Calendário navegável por teclado (setas, Home/End, PageUp/PageDown, Escape), clique no dia do Meu mês abrindo a edição, fontes mínimas de 12px e foco automático no alerta de erro.
- Fila offline do PWA: registro pelo `offline.html` ou com o Registrar aberto, sincronização automática via `/registrar/offline` idempotente e aviso de conflitos com link para revisar o dia.
- Remoção das 72 fotos fictícias órfãs de `storage/comprovantes/2026-11/` (3,2 MB), após confirmar que nenhum registro as referenciava.
- Skills locais (`frontend-design`, `humanizer`) versionadas no repositório.
- Jornada direta (entrada + saída) e de até 6h sem intervalo, com previsão de encerramento e próximo ponto ajustados; sugestão de etapa da IA pelo horário do comprovante e carga do usuário.
- Calendário do Meu mês: folga, férias, atestado e feriado (manual ou automático) em cartão/linha compactos, sem horas trabalhadas nem batidas; feriado prevalece sobre fim de semana e é classificado por `Jornada::classificarDia`.
- **Ciclo de 2026-12-13 (Configurações de jornada, escalas e vigências)**: tabelas `configuracoes_jornada` e `configuracoes_jornada_historico` (migração `20261213_configuracoes_jornada.sql` aplicada); escalas `5x2`, `4x3`, `6x1` (fixa/alternada), `12x36` e `personalizada`; virada de meia-noite; formato explícito de 2 ou 4 marcações (com intervalo pré-assinalado opcional) integrado ao Registrar, Painel, Meu mês, Relatório/CSV, PWA offline e pipeline de IA; catálogo temporal da legislação trabalhista (EC nº 141/2026, Decreto nº 13.173/2026 e CLT) com alertas informativos; tela progressiva em Ajustes com simulador de 14 dias e histórico auditável; suíte `tests/jornada_config/run.php` com 82 verificações integrada à CI.

## Pendências técnicas (verificadas)

- **Documentação acadêmica desatualizada**: `documentação/diagnostico-pratic-iv.md` descreve o projeto na fase inicial ("apenas uma página de verificação") e com público de empresas/prefeitura — o produto hoje é de gestão pessoal de ponto. Atualizar antes de entregas do PRATIC IV.
- **Branches de feature locais já integradas**: `feature/ia-folha-ponto`, `feature/tema-claro-escuro`, `feature/landing-page`, `feature/drag-drop-upload`, `fix/sessao-pwa-ios` foram squash-mergeadas na `main` e preservadas; podem ser removidas. No `origin` há ramos por integrante (`joao`, `isaias`, `marcos`) cujo destino não está definido.
- **Testes de UI fora do repositório**: as auditorias mobile (Playwright) vivem em `/tmp/jornada-qa` e `/tmp/jornada-mobile`; não sobrevivem a reinstalações. Se a verificação mobile virar rotina, mover os scripts para o repo.
- **Arquivos auxiliares de macOS** (`.DS_Store`, `._*`) espalhados no diretório — ignorados pelo git, mas poluem o workspace.

## Limitações conhecidas

- **Leitura com IA sem E2E automatizado**: os 57 testes usam transporte falso; o fluxo completo depende de chave real do usuário e não é executado na suíte.
- **Instalação do PWA no Chrome/Android**: instalações por atalho podem cair no fallback de WebAPK com badge do Chrome e ícone incorreto — comportamento do navegador, não controlável pelo site; a orientação ao usuário é reinstalar via "Instalar aplicativo".
- **Tema escuro é preferência da conta**, não do dispositivo; usuários diferentes no mesmo aparelho veem temas diferentes.
- **Sessão de 30 dias** é global (todos os clientes), sem "lembrar-me" por dispositivo.

## Próximos objetivos

- **Análise de melhorias de 2026-12-01**: todas as pendências de desenvolvimento foram concluídas; resta apenas o roadmap de lançamento (seção "Antes de lançar").
- **Nenhum objetivo de curto prazo definido pelo usuário após o último push** (`b513275`). O ciclo recente terminou com: uploads por drag-and-drop, reorganização dos pontos no Painel/edição, sessão persistente do PWA e push para `origin/main`.
- **Contexto acadêmico (PRATIC IV)**: o repositório inclui a proposta de continuidade em `documentação/` (pequenas empresas e Prefeitura de Videira), mas o produto evoluiu para gestão pessoal de ponto — o alinhamento do escopo acadêmico com o sistema atual está pendente.
- **Histórico de sugestões não implementadas**: não foram registradas sugestões pendentes na sessão analisada; tudo que foi planejado e aprovado foi implementado ou corrigido em seguida.

## Antes de lançar (fora do escopo de desenvolvimento atual)

- Runner de migrações com tabela de controle; backup automatizado do banco e do storage com teste de restauração; recuperação de senha; revisão dos dados de teste; revisão dos limites de login para múltiplos usuários.

## Critérios de pronto (aplicados nas últimas entregas)

- `docker exec jornada php tests/ia/run.php`, `tests/seguranca/run.php`, `tests/dominio/run.php` e `tests/jornada_config/run.php` com 0 falhas; lint PHP limpo; CI verde; `git diff --check` limpo; serviço respondendo 200; CSS recompilado quando `resources/css/app.css` muda; service worker com nova `VERSAO` quando assets precacheados mudam.
