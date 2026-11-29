<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/assets/brand/logo-jornada-dark.svg">
    <img src="public/assets/brand/logo-jornada.svg" alt="Jornada" height="56">
  </picture>
</p>

<p align="center">
  Organize sua jornada de trabalho!
</p>

<img src="public/assets/brand/screenshot.png" alt="O Painel do sistema Jornada">

O Jornada mantém um histórico de todos os pontos que você bate durante o dia, com a foto dos comprovantes, para que você possa comparar com o espelho do RH no final do mês.

Você pode testar o Jornada em <a href="https://jornada.joaovrsoares.dev/">jornada.joaovrsoares.dev</a>. No celular, também é possível adicionar à tela inicial como aplicativo.

### Execução
Para executar e desenvolver, é necessário o Docker e o Docker Compose.<br>
Windows: `winget install --id Docker.DockerDesktop`<br>
macOS: `brew install --cask docker docker-compose docker-desktop`<br>

Com o Docker instalado, crie o arquivo de configuração local e rode o build:
```bash
git clone https://github.com/joaovrsoares/jornada.git && cd jornada
cp .env.example .env.local
# No Windows: copy .env.example .env.local
# Leia como configurar o .env abaixo
docker compose -f compose.dev.yaml up --build -d --remove-orphans
```

O sistema lê **somente** `.env.local`. O `.env.example` é um modelo versionado; nunca coloque a chave real nele. O arquivo `.env.local` fica fora do Git.

Para acessar o banco de dados, utilizar o seguinte comando:
```bash
docker compose -f compose.dev.yaml exec app mariadb -u jornada -pjornada_dev jornada
```

### Navegação

- **Painel**: visão do dia, semana e pendências.
- **Registrar**: batidas do dia e lançamento de ocorrências.
- **Meu mês**: calendário operacional e relatório mensal (confronto, impressão e exportação) em abas.

### Leitura com IA

No **Registrar**, ao anexar a foto de um comprovante de ponto, a IA lê a data e o horário impressos na imagem e preenche automaticamente o lançamento.

Em **Meu mês**, você também pode anexar a foto do seu espelho mensal, comprovante de férias, atestado, folga, feriado, falta - a IA entende tudo e te deixa conferir antes de lançar.

### Atualização de bancos existentes

Se o banco já existia antes desta versão, aplique uma vez:

```bash
docker compose -f compose.dev.yaml exec -T app \
  mariadb -u jornada -pjornada_dev jornada < docker/db/migrations/20261127_add_tipo_ferias.sql
docker compose -f compose.dev.yaml exec -T app \
  mariadb -u jornada -pjornada_dev jornada < docker/db/migrations/002_tema_usuario.sql
```

Instalações novas já usam o `docker/db/init.sql` atualizado e não precisam desses comandos.

### Configuração (.env)

O sistema lê **somente** `.env.local`. Copie o modelo e preencha os valores básicos:

```bash
cp .env.example .env.local
```

**Banco de dados**

| Variável | Para que serve |
| --- | --- |
| `DB_HOST` | Endereço do MariaDB (`127.0.0.1` no container local). |
| `DB_PORT` | Porta do banco (`3306`). |
| `DB_DATABASE` | Nome do banco. |
| `DB_USERNAME` | Usuário da aplicação. |
| `DB_PASSWORD` | Senha do usuário. |
| `DB_ROOT_PASSWORD` | Senha do root, usada apenas na primeira inicialização do banco. |

**Leitura com IA**

| Variável | Para que serve |
| --- | --- |
| `AI_WIRE` | Formato da API: `openai` (Chat Completions) ou `anthropic` (Messages). |
| `AI_ENDPOINT` | URL completa do endpoint do provedor. |
| `AI_MODEL` | Nome do modelo que o provedor deve usar. |
| `AI_API_KEY` | Chave da API do provedor. |

Não há provedor, endpoint ou modelo padrão: esses quatro valores precisam ser informados para ativar a leitura com IA. Use um modelo com suporte a visão quando for enviar imagens.

As demais opções de IA (limites de upload, tokens, timeout, PDF etc.) têm padrões em `config/ia.php` e só precisam ser alteradas se você quiser ajustar o comportamento.

A integração não usa Composer, framework PHP ou SDK. Para PDFs e XLSX, o container usa apenas
`poppler-utils` (PDF → texto/imagem) e a extensão nativa `zip` (leitura de XLSX). O fluxo nunca envia
dados ao provedor sem o aviso na tela, e não mantém o arquivo original após o processamento.

Testes determinísticos da leitura:

```bash
docker exec jornada php tests/ia/run.php
```
