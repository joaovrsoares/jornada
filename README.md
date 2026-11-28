![Jornada](public/assets/brand/og-jornada.png)<br>
Um projeto em desenvolvimento para auxiliar na organização do ponto pessoal, controlando os horários de entrada e saída, horas extras, faltas e banco de horas.<br>
O Jornada está disponível em [https://jornada.joaovrsoares.dev/](https://jornada.joaovrsoares.dev/).

### Execução
Para executar e desenvolver, é necessário o Docker e o Docker Compose.<br>
Windows: `winget install --id Docker.DockerDesktop`<br>
macOS: `brew install --cask docker docker-compose docker-desktop`<br>

Com o Docker instalado, crie o arquivo de configuração local e rode o build:
```bash
git clone https://github.com/joaovrsoares/jornada.git && cd jornada
cp .env.example .env.local
# No Windows: copy .env.example .env.local
# Edite .env.local com os dados do banco e a chave da IA.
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

A rota antiga `/relatorios` redireciona para `Meu mês → Relatório`. A exportação continua em `/relatorios/exportar`.

### Leitura com IA

No **Registrar**, ao anexar a foto de um comprovante de ponto, a IA lê a data e o horário impressos na imagem e
preenche automaticamente o lançamento. O nome do arquivo não é usado como fonte de data: a extração vem apenas
do conteúdo da foto. A data exibida, o calendário e a URL de navegação são atualizados para a data detectada;
o usuário confere os campos e clica em **Bater ponto**. A foto também fica anexada ao registro.


A rota `/ia/importar` é a **Leitura com IA**. Ela aceita PDF (texto ou escaneado), imagens JPG/PNG/WebP, CSV, TSV, TXT, JSON e XLSX.
O arquivo é lido pelo provedor de IA configurado, os dias são revisados pelo usuário e só depois podem ser
comparados com o Jornada ou incluídos no sistema. A mesma tela tem os modos **Folha de ponto** e **Atestado ou férias**. Nenhum ponto é gravado sem revisão e confirmação.

A leitura também reconhece **feriado, falta, folga e atestado**. Esses dias podem ser importados sem horários:
o tipo é exibido e editável na revisão, comparado com o Jornada e gravado no registro.

O calendário é usado para desconsiderar sábados e domingos sem batidas (exceto feriado/atestado/férias), e
um dia com pelo menos uma batida nunca é tratado como falta, mesmo que a folha esteja marcada assim. Folgas
antigas de fim de semana, sem horários e sem comprovantes, são removidas no momento da importação do mês.

Ao atualizar um dia existente, o comprovante é removido apenas quando o horário daquele campo realmente muda.
Se o mesmo horário apenas troca de campo (por exemplo, Entrada no Jornada e Retorno no espelho), a foto é
remanejada para o campo correto em vez de ser apagada.

A IA também interpreta documentos de ocorrência:

- **Atestado médico**: usa a data de assinatura/emissão e a quantidade de dias; o dia da assinatura conta como
  o primeiro e os fins de semana do período entram como **Atestado**. PDFs com texto de atestado são lidos
  diretamente, mesmo que tenham poucos horários.
- Se o documento for de uma única pessoa e o nome não bater exatamente com o cadastro, o período é extraído
  com um aviso para conferência.
- **Férias**: usa o período informado (início/fim ou quantidade de dias); fins de semana entram como **Férias**.

O tipo `ferias` foi adicionado ao banco. Em um banco existente, aplique
`docker/db/migrations/20261127_add_tipo_ferias.sql` uma vez; instalações novas já usam o `init.sql` atualizado.

### Configuração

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
| `AI_WIRE` | Tipo da API: `openai` (Chat Completions) ou `anthropic` (Messages). |
| `AI_API_KEY` | Chave da API do provedor. |

Com `AI_WIRE=openai`, o padrão é `https://api.deepseek.com/chat/completions` e o modelo `deepseek-flash`. Com `AI_WIRE=anthropic`, o padrão é a API da Anthropic e o modelo `claude-3-5-sonnet-latest`. Para usar outro provedor ou modelo, defina também `AI_ENDPOINT` e `AI_MODEL` no `.env.local`; ambos são opcionais.

As demais opções de IA (limites de upload, tokens, timeout, PDF etc.) têm padrões em `config/ia.php` e só precisam ser alteradas se você quiser ajustar o comportamento.

A integração não usa Composer, framework PHP ou SDK. Para PDFs e XLSX, o container usa apenas
`poppler-utils` (PDF → texto/imagem) e a extensão nativa `zip` (leitura de XLSX). O fluxo nunca envia
dados ao provedor sem o aviso na tela, e não mantém o arquivo original após o processamento.

Testes determinísticos da leitura:

```bash
docker exec jornada php tests/ia/run.php
```
