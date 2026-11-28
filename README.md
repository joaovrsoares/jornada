![Jornada](public/assets/brand/og-jornada.png)<br>
Um projeto em desenvolvimento para auxiliar na organização do ponto pessoal, controlando os horários de entrada e saída, horas extras, faltas e banco de horas.<br>
O Jornada está disponível em [https://jornada.joaovrsoares.dev/](https://jornada.joaovrsoares.dev/).

### Execução
Para executar e desenvolver, é necessário o Docker e o Docker Compose.<br>
Windows: `winget install --id Docker.DockerDesktop`<br>
macOS: `brew install --cask docker docker-compose docker-desktop`<br>

Com o docker instalado, é só rodar o build:
```bash
git clone https://github.com/joaovrsoares/jornada.git && cd jornada
docker compose -f compose.dev.yaml up --build -d --remove-orphans
```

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

Configuração em `.env`:

```dotenv
AI_ENABLED=true
AI_WIRE=openai
AI_ENDPOINT=https://api.deepseek.com/chat/completions
AI_MODEL=deepseek-flash
AI_API_KEY=
AI_MAX_TOKENS=8000
AI_TIMEOUT=75
AI_MAX_PDF_TEXT_PAGES=10
AI_MAX_PDF_IMAGE_PAGES=3
AI_MAX_UPLOAD_MB=10
AI_MAX_TEXT_CHARS=200000
AI_RATE_LIMIT_PER_HOUR=5
AI_JSON_MODE=true
AI_DISABLE_THINKING=true
AI_ANTHROPIC_VERSION=2023-06-01
AI_PDF_DPI=150
```

- `AI_WIRE=openai`: formato Chat Completions (`image_url` para imagens).
- `AI_WIRE=anthropic`: formato Messages (`image`/base64).
- `AI_JSON_MODE=true`: pede resposta JSON no formato OpenAI; use `false` se o provedor não aceitar esse parâmetro.
- `AI_DISABLE_THINKING=true`: desativa o modo de raciocínio do DeepSeek (recomendado para extração). Use `false` em provedores que não aceitam o campo `thinking`.
- Use um modelo com suporte a visão quando enviar imagens.
- A chave real fica em `.env.local` (ignorado pelo Git) ou em variável de ambiente; não deve ser versionada.

A integração não usa Composer, framework PHP ou SDK. Para PDFs e XLSX, o container usa apenas
`poppler-utils` (PDF → texto/imagem) e a extensão nativa `zip` (leitura de XLSX). O fluxo nunca envia
dados ao provedor sem o aviso na tela, e não mantém o arquivo original após o processamento.

Testes determinísticos da leitura:

```bash
docker exec jornada php tests/ia/run.php
```
