# Arquitetura do Jornada

Sistema web em **PHP 8.4 puro** (sem Composer/framework), com MVC próprio, PDO/MariaDB, Tailwind CSS v4, PWA e integração com IA via HTTP. Um único container Docker roda Nginx, PHP-FPM e MariaDB sob supervisord.

## Ciclo de requisição

1. `public/index.php` (bootstrap): define fuso `America/Sao_Paulo`, configura sessão persistente (cookie 30 dias, `gc_maxlifetime` 30 dias, arquivos em `storage/sessoes`), carrega o `Autoloader` e o `.env.local` (`App\Core\Env`).
2. Rotas públicas sem sessão: `/`, `/login`, `/cadastro`. Qualquer outra rota sem autenticação redireciona para `/login`.
3. Todo POST passa por `Csrf::exigir()` (token `_csrf` na sessão; falha → HTTP 419 com página amigável).
4. `Router::dispatch()` resolve método + caminho em `routes/web.php` e chama `[Controller, método]`.
5. `Controller::view()` renderiza a view dentro de um layout (`principal`, `autenticacao` ou `landing`), com flash messages em `$_SESSION['_flash']`.

## Estrutura de diretórios

| Pasta | Conteúdo |
| --- | --- |
| `app/Core/` | Autoloader, Router, Controller, Database (PDO singleton), Env, Auth, Csrf |
| `app/Controllers/` | Auth, Home, Jornada, Registrar, Relatorios, Configuracoes, IaBase, IaImportacao, IaComprovante |
| `app/Dominio/` | `Jornada` (horários, batidas, saldo, assistente, classificação), `Feriados` (nacionais + móveis), `ConfiguracaoJornada` (normalização/validação contratual), `EscalaTrabalho` (5x2, 4x3, 6x1 fixa/alternada, 12x36, personalizada e simulação), `ResolvedorConfiguracaoJornada` (vigência temporal e não-conflito), `ApuradorJornada` (apuração detalhada com virada de meia-noite e intervalo) e `LegislacaoTrabalhista` (marcos legais cronológicos da CF/CLT, EC 141/2026 e Decreto 13.173/2026) |
| `app/Apresentacao/` | `Ponto` — rótulos/badges, ícones SVG e células HTML |
| `app/Repositorios/` | `RegistrosPonto` (SQL e transações), `HistoricoPonto` (auditoria de registros), `ConfiguracoesJornada` (vigências temporais e cache por requisição) e `HistoricoConfiguracaoJornada` (auditoria das configurações) |
| `app/Services/` | `RelatorioMensal`, `ComprovanteStorage`, `Tema`, `CategoriasAjustes`, `Ia/` (pipeline de leitura) |
| `app/Views/` | Views por área + `layouts/` (principal, autenticacao, landing, identidade-visual, tema-inicial, cabecalho-mes, calendario-painel, cartao-dia, acoes-registro) |
| `config/` | `database.php` (lê `$_ENV`), `ia.php` (config de IA com defaults) |
| `routes/web.php` | Todas as rotas GET/POST |
| `public/` | `index.php`, `sw.js`, `offline.html`, `assets/` (css, js, brand) |
| `resources/css/app.css` | Fonte Tailwind; compilada para `public/assets/css/app.css` |
| `docker/` | Dockerfile PHP, nginx, supervisord, uploads.ini, entrypoint, `db/init.sql` + migrações |
| `storage/` | `comprovantes/` (fotos), `ia/` (limites, tmp), `sessoes/` — todos gitignored |
| `tests/` | `ia/` (leitura com IA; fixtures gitignored), `seguranca/` (login/CSP/HTTPS) e `dominio/` (regras de ponto) |
| `documentação/` | Material acadêmico do PRATIC IV (histórico) |

## Núcleo (`app/Core`)

- **Autoloader**: `App\` → `app/` via `spl_autoload_register`.
- **Auth**: sessão guarda só `usuario_id`; dados do usuário são recarregados do banco a cada requisição. `login()` regenera o id de sessão (anti-fixação). `contaLegada()/legadoDisponivel()` tratam a conta pré-multiusuário (sem e-mail/senha), adotável no primeiro cadastro.
- **Database**: PDO com exceções, `FETCH_ASSOC`, emulação desligada.
- **Csrf**: token por sessão (`random_bytes(32)`), validação com `hash_equals` no bootstrap.

## Rotas e controladores

- `/`, `/login`, `/cadastro` (Auth), `/logout` (POST).
- **Home**: `/` — landing pública quando deslogado (layout `landing`, cartão de exemplo dinâmico via `HomeController::exemploPonto()`); painel do dia/semana/mês/pendências quando logado.
- **Registrar**: `GET|POST /registrar`, `/registrar/ocorrencia`, `/registrar/excluir`, `/registrar/remover-foto`, `/registrar/excluir-batida`, `POST /registrar/offline` (sincronização idempotente da fila offline), `GET /comprovante` (foto com auth).
- **Meu mês**: `/jornada` (calendário + relatório em abas), `/jornada/editar` (edição do dia); `/relatorios` redireciona para `/jornada?aba=relatorio`; `/relatorios/exportar` gera CSV (`;`, BOM UTF-8, `espelho-ponto-{mes}.csv`).
- **IA**: `/ia/importar` (upload/processar), `/ia/revisar`, `/ia/comparar`, `/ia/incluir`, `/ia/descartar`, `/ia/comprovante` (JSON).
- **Configurações**: perfil (nome/sobrenome), **jornada e escalas** (escalas `5x2`, `4x3`, `6x1` fixa/alternada, `12x36` e `personalizada`, carga diária/semanal, formato de 2 ou 4 marcações, vigências históricas/futuras, simulador antes de salvar e auditoria; rotas `POST /configuracoes/jornada`, `/configuracoes/jornada/encerrar`, `/configuracoes/jornada/cancelar`), tema e senha; categorias em `CategoriasAjustes` (`perfil`, `jornada`, `aparencia`, `seguranca`, `aplicativo`, `sobre`).
- `RegistrarController` cuida apenas das ações HTTP de registro/edição (upload, validação de formulário e redirecionamentos). As regras puras ficam em `App\Dominio\Jornada` (batidas, minutos, saldo, assistente) e `App\Dominio\Feriados`, o SQL e a auditoria em `App\Repositorios\RegistrosPonto`, e os badges/ícones/células em `App\Apresentacao\Ponto`. A edição do dia exibe o histórico do dia (`_historico.php`).

## Pipeline de IA (`app/Services/Ia`)

```
upload → ProcessadorArquivo → ExtratorFolha | ExtratorComprovante → NormalizadorFolha
       → revisão em sessão (SessaoLeituraIa, TTL 30 min) → ComparadorFolha (leitura) | ImportadorFolha (escrita)
```

- **Transporte**: interface `TransporteHttp` + `TransporteCurl` (TLS, timeouts, gzip). `ClienteProvedor` padroniza envio/erros.
- **Provedores**: `ProvedorVisao` (interface) com `ProvedorOpenAi` (Chat Completions, `Authorization: Bearer`, imagens em data-URL) e `ProvedorAnthropic` (Messages, `x-api-key` + `anthropic-version`, imagens em blocos base64). `ProvedorFactory` escolhe pelo `AI_WIRE` (`openai|anthropic`). `ErroIa` = RuntimeException com detalhe técnico.
- **ProcessadorArquivo**: valida upload (MIME/tamanho), PDF com camada de texto → `pdftotext`; sem texto → `pdftoppm` (até 3 páginas); CSV/JSON/TXT como texto; XLSX convertido localmente (`LeitorXlsx`: `ZipArchive` + DOM, sharedStrings, datas seriais, limite 3 abas/1000 linhas/50 colunas); imagens → base64. Arquivos temporários em `storage/ia/tmp/`, limpeza recursiva.
- **DetectorPdf**: heurística de folha textual (≥120 chars, ≥1 data, ≥2 padrões de hora).
- **Extratores**: `ExtratorFolha` (folha de ponto; JSON via `RespostaJson`), `ExtratorComprovante` (foto de comprovante → data/hora). `ExpansorPeriodos` converte atestado/férias em períodos de dias (dias corridos). O endpoint `/ia/comprovante` ainda sugere a etapa (`campo_sugerido`) comparando o horário detectado com a entrada e a carga do usuário.
- **NormalizadorFolha**: valida datas (`checkdate`), deduplica, valida sequência de batidas (`RegistrarController::validarBatidas`), aplica regras de calendário (fim de semana sem batidas é ignorado; dia com qualquer batida não é falta) e anota `problemas` por linha.
- **ComparadorFolha**: somente leitura; compara dia a dia via `paraMinutos`, status `so_folha|so_jornada|divergente|igual`.
- **ImportadorFolha**: transação; insere/atualiza apenas dias revisados; `PlanoAtualizacaoDia` calcula diffs campo a campo — fotos de horários **inalterados** são preservadas, horários movidos entre campos têm a foto realocada e só fotos de campos realmente alterados são removidas (arquivos deletados após o commit).
- **LimiteUsoIa**: janela deslizante por usuário em arquivo com `flock` (default 5/h; falha de storage libera o uso).
- **Sessão de revisão**: dados em `$_SESSION['ia_folha']`, sem tabela própria; expira em 30 min (`SessaoLeituraIa`).
- Config em `config/ia.php` (`ConfiguracaoIa`): `enabled`, `wire`, `endpoint`, `model`, `api_key`, `anthropic_version`, `max_tokens` (8000), `timeout` (75 s — limite Cloudflare ~100 s), `max_pdf_text_pages` (10), `max_pdf_image_pages` (3), `max_upload_mb` (10), `max_text_chars` (200 k), `rate_limit_per_hour` (5), `pdf_dpi` (150), `json_mode` (true), `disable_thinking` (false). Sem provedor/modelo padrão: o usuário traz os seus.

## Modelo de dados

- `usuarios`: `id`, `nome`, `sobrenome`, `email` (único), `senha_hash`, `carga_diaria_minutos` (480), `tolerancia_minutos` (10), `tema` enum `sistema|claro|escuro`, `criado_em`. A conexão PDO ajusta a sessão para `-03:00`, alinhada a `America/Sao_Paulo`.
- `registros_ponto`: `id`, `usuario_id` (FK cascade), `data`, `tipo` enum `normal|atestado|ferias|folga|feriado|falta`, 4 horários (`entrada`, `saida_intervalo`, `retorno_intervalo`, `saida`), 4 colunas de foto, `observacao`, `criado_em` e `atualizado_em`; único `(usuario_id, data)`.
- `registros_ponto_historico`: trilha imutável com `usuario_id` (FK cascade), `registro_id`, `data`, `origem` (`manual|ia|sistema`), `acao` (`criado|atualizado|excluido`) e snapshots JSON `dados_antes`/`dados_depois`. É gravada na mesma transação da alteração pelo repositório e pelo `ImportadorFolha`.
- `configuracoes_jornada`: configurações pessoais de jornada com vigência temporal (`vigencia_inicio`, `vigencia_fim`, `status` `ativa|cancelada`), `tipo_escala` (`5x2|4x3|6x1|12x36|personalizada`), `formato_marcacao` (`com_intervalo|sem_intervalo`), `intervalo_previsto_minutos`, `intervalo_pre_assinalado`, cargas diária/semanal, horários previstos, `atravessa_meia_noite`, `tolerancia_minutos`, `trabalha_feriados`, `data_referencia_ciclo`, `detalhes_escala` (JSON), `acordo_coletivo_ref` e marcação de `corrigida_retroativamente`. As colunas `usuarios.carga_diaria_minutos` e `usuarios.tolerancia_minutos` permanecem sincronizadas com a vigência atual por compatibilidade.
- `configuracoes_jornada_historico`: trilha imutável das alterações de jornada (`criada`, `agendada`, `encerrada_automaticamente`, `encerrada_manualmente`, `atualizada_futura`, `cancelada_futura`, `corrigida_retroativamente`, `migracao_inicial`), com motivo e snapshots JSON `dados_antes`/`dados_depois`.
- `docker/db/init.sql` cria tudo; `docker/db/migrations/` (001 nome/sobrenome, 002 tema, 20261127 ferias, 20261201 auditoria, 20261213 configuracoes_jornada) serve para bancos pré-existentes.

## Front-end

- **Tailwind v4** com binário CLI embutido na imagem (`/usr/local/bin/tailwindcss`); fonte em `resources/css/app.css`, saída minificada em `public/assets/css/app.css`. Tokens via `@theme inline` mapeando classes (`canvas`, `surface`, `ink`, `accent`, `success`, `danger`…) para `var(--app-*)`; modo escuro via `.dark` (`@custom-variant dark`) + script inline anti-FOUC (`tema-inicial.php`).
- **Componentes CSS**: `.app-card`, `.app-field`, `.badge-*`, `.app-glass` (translucidez com `backdrop-filter: blur(18px) saturate(145%)` e 85% de opacidade, com fallback `@supports` e reset na impressão), margem inferior para a barra do iOS (`@supports (-webkit-touch-callout: none)`).
- **JS** (módulos simples, sem build): `app.js` (estado do calendário com navegação por teclado e roving tabindex, drag-and-drop genérico via `data-drop-zone` que dispara o `change` do input, diálogo de escolha Câmera vs. Galeria exclusivo para Android nos inputs `data-comprimir`), `ia-comprovante.js` (escaneia foto e preenche data/hora; emite `registrar-data-detectada`), `ia-folha.js`, `menu-perfil.js`, `tema.js` (auto-submit do tema via `requestSubmit`), `pwa.js` (detecção de plataforma e tutorial de instalação), `acessibilidade.js` (foco no primeiro alerta de erro) e `fila-ponto.js` (fila offline no `localStorage`, sincronização e conflitos).
- **Layouts**: `principal` (app logado: header com glass, dropdown de perfil, nav inferior mobile), `autenticacao` (login/cadastro), `landing` (pública).

## PWA

- `public/assets/brand/site.webmanifest`: nome `Jornada`, ícones any/maskable/monochrome com cache-bust `?v=20261129` (o Cloudflare servia ícones antigos), shortcuts para Registrar e Meu mês.
- `public/sw.js` (`VERSAO = jornada-pwa-v23`): navegação network-first com fallback para `offline.html`; assets cache-first com atualização em background; precache de CSS/JS/ícones/tema (incluindo `jornada-config.js`).
- `offline.html` é a tela de emergência: mostra a data no fuso de São Paulo, adapta os botões ao formato vigente (`2` ou `4` batidas salvo em `jornada.usuario`), permite enfileirar no `localStorage` e sincroniza ao voltar online.
- `pwa.js`: detecta Android → iOS/iPadOS (`maxTouchPoints > 1`) → Windows → macOS Safari → macOS Chrome → Linux → desconhecido; mostra "já instalado", botão de instalar ou tutorial (iOS/Safari: Adicionar à Tela de Início / Dock).
- Nginx serve `/sw.js`, `/offline.html` e o manifest com cache-control e MIME corretos.

## Armazenamento de arquivos

- Fotos: `storage/comprovantes/YYYY-MM/{usuario_id}_{data}_{campo}.{jpg|png|webp}`; validação por `getimagesize`, máx. 3 MB; HEIC rejeitado com mensagem amigável; remoção via `ComprovanteStorage` (caminhos relativos, sem path traversal).
- `storage/ia/` (tmp, limites) e `storage/sessoes/` criados pelo entrypoint com permissões para `www-data`.

## Docker e deploy

- **Imagem** (`docker/php/Dockerfile`): `php:8.4-fpm-alpine` + nginx, mariadb(-client), supervisor, curl, `poppler-utils`, `libzip-dev`; extensões `pdo_mysql` e `zip`; binário Tailwind v4.3.5 baixado na build.
- **Supervisord**: mariadb → php-fpm → nginx. **Entrypoint**: inicializa MariaDB na primeira subida (cria banco/usuários, roda `init.sql`) e prepara `storage/`.
- **PHP**: `uploads.ini` com `upload_max_filesize=12M`, `post_max_size=16M`, `max_execution_time=120`, `memory_limit=256M`. **Nginx**: `client_max_body_size 16m`, `fastcgi_read_timeout 120s`.
- **`compose.dev.yaml`**: container `jornada`, rede externa `docker_web` (alias `jornada`), **sem porta no host** (o 8080 conflitava com outro serviço), volume `jornada_db_data` para o MariaDB, `env_file: .env.local`.
- **Produção**: compose principal em `/srv/docker/docker-compose.yml` (Caddy, cloudflared, demais serviços); Caddy faz proxy de `jornada.joaovrsoares.dev` para `jornada:80`; entrada via Cloudflare Tunnel.

## Segurança

- Senhas com `password_hash`/`password_verify` + `password_needs_rehash` e verificação contra hash descartável (mitiga timing).
- Sessão: `use_strict_mode`, `use_only_cookies`, cookie `HttpOnly`/`SameSite=Lax`/`Secure` sob HTTPS, regeneração no login, 30 dias de vida com arquivos fora do `/tmp`.
- CSRF global; uploads restritos a imagens; exclusão de fotos confinada a `storage/comprovantes`; chave da IA apenas no `.env.local`.

## Testes

- `tests/ia/run.php`: 55 verificações determinísticas com `TransporteFake`/`ProvedorFake` cobrindo detector de PDF, extratores, normalizador, expansor de períodos, leitor XLSX, plano de atualização e provedores. Fixtures reais (fotos e PDFs) existem em `tests/ia/` mas são gitignored por conterem dados pessoais.
- `tests/seguranca/run.php`: 17 verificações do limite de tentativas de login, da CSP com nonce e da detecção de HTTPS atrás do proxy.
- `tests/dominio/run.php`: 88 verificações das regras base de ponto (datas e horários, validação de batidas, minutos trabalhados, saldo com tolerância, assistente do dia, dia direto de 6h, sugestão de etapa, mapa e classificação do calendário e feriados nacionais/móveis).
- `tests/jornada_config/run.php`: 82 verificações dos 12 cenários de escalas (`5x2`, `4x3`, `6x1` distribuída e alternada, `12x36`, `personalizada`), virada de meia-noite, formato 2 vs. 4 batidas, mudança no meio do mês, agendamentos futuros, consulta histórica, comparação com espelho, marcações incompletas, legislação trabalhista (EC 141/2026 e Decreto 13.173/2026) e auditoria transacional no MariaDB (com `rollBack()`).
- `.github/workflows/ci.yml`: lint de todos os arquivos PHP e execução das quatro suítes em PHP 8.4 (com a extensão `zip`).
