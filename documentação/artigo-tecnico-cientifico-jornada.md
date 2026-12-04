# Jornada: sistema web para registro, conferência e auditoria da jornada de trabalho

**Marcos Vinicius Dutra; Isaias Morais; João Vitor Soares da Rosa**
**Componentes curriculares:** Engenharia de Software, Banco de Dados II e Programação II
**Versão analisada:** `main`, commit `741ea27`, consultada em 03 de dezembro de 2026

## Resumo

O Jornada é um sistema web para registro pessoal da jornada de trabalho, criado para centralizar batidas, ocorrências, comprovantes e conferência mensal em um único ambiente. A solução permite cadastrar usuários, registrar até quatro horários por dia, anexar fotos dos comprovantes, acompanhar o calendário e o saldo de horas, exportar relatórios e importar folhas de ponto com apoio de leitura por inteligência artificial. O projeto foi desenvolvido em PHP 8.4 puro, com arquitetura MVC própria, MariaDB acessado por PDO, Nginx, Docker, Tailwind CSS e recursos de Progressive Web App. Este artigo apresenta o problema, os objetivos, a metodologia, a arquitetura, a modelagem orientada a objetos, a persistência de dados e as funcionalidades efetivamente implementadas. Também são discutidas as práticas de segurança, auditoria, testes automatizados e as limitações que permanecem para a evolução do sistema.

**Palavras-chave:** controle de ponto; PHP; orientação a objetos; PDO; MariaDB; Progressive Web App.

## 1 Introdução

O controle da jornada de trabalho envolve registrar horários, intervalos, ocorrências e comprovantes ao longo de vários dias. Quando essas informações ficam distribuídas em anotações, planilhas, fotografias ou sistemas diferentes, a conferência do mês se torna mais trabalhosa e aumenta o risco de divergências entre o registro pessoal e o espelho utilizado pelo setor de Recursos Humanos.

O Jornada foi desenvolvido para enfrentar esse problema a partir de uma aplicação acessível pelo navegador e também instalável como PWA. O sistema mantém um histórico por dia, permite consultar a semana e o mês, calcula minutos trabalhados e saldo, preserva comprovantes e oferece uma forma de comparar uma folha externa com os dados já lançados. O foco atual é a gestão pessoal da jornada; a expansão para múltiplos contextos organizacionais permanece como possibilidade futura.

O trabalho articula Engenharia de Software, Banco de Dados II e Programação II. A primeira disciplina contribui para a organização de requisitos, arquitetura, segurança e evolução. Banco de Dados II aparece na definição do esquema relacional, nas restrições de integridade, nas consultas parametrizadas, nas operações CRUD e nas transações. Programação II é evidenciada pela aplicação de encapsulamento, herança, abstração, interfaces, polimorfismo e separação de responsabilidades em PHP.

## 2 Objetivos

### 2.1 Objetivo geral

Desenvolver um sistema web que permita registrar, consultar, conferir e auditar a jornada pessoal de trabalho com segurança, persistência relacional e suporte a uso em dispositivos móveis.

### 2.2 Objetivos específicos

- Permitir cadastro, autenticação e gerenciamento básico da conta do usuário.
- Registrar quatro momentos do dia: entrada, saída para intervalo, retorno do intervalo e saída.
- Armazenar ocorrências como falta, folga, férias, feriado e atestado.
- Calcular duração, saldo e pendências a partir das regras do domínio.
- Disponibilizar calendário mensal, relatório, impressão e exportação em CSV.
- Associar fotos aos horários e permitir consulta autenticada dos comprovantes.
- Oferecer leitura assistida por IA para folhas, documentos e fotos de comprovantes, sempre com revisão antes da gravação.
- Manter histórico das alterações com origem, ação e snapshots dos dados.
- Permitir registro temporário sem conexão e sincronização posterior pelo PWA.

## 3 Metodologia

O desenvolvimento foi conduzido de forma incremental, partindo do domínio do controle de ponto e evoluindo a aplicação em ciclos de implementação, revisão e testes. O trabalho considerou o roteiro orientativo do Projeto Final de Programação II e os artefatos de Engenharia de Software produzidos pela equipe. A análise desta versão foi feita por inspeção do código-fonte, do esquema SQL, da documentação técnica, das rotas, das views e dos testes versionados.

Primeiro, foram identificados os fluxos principais: autenticar, registrar o dia, corrigir uma batida, consultar o mês, conferir pendências e importar uma folha. Em seguida, as responsabilidades foram separadas entre bootstrap, roteamento, controladores, domínio, apresentação, repositórios e serviços. A persistência foi implementada em MariaDB com PDO, usando consultas preparadas, chaves, restrições, transações e uma tabela de auditoria.

A validação foi organizada em três conjuntos de testes PHP: regras puras de domínio em `tests/dominio/run.php`, leitura e normalização de arquivos em `tests/ia/run.php` e requisitos de segurança em `tests/seguranca/run.php`. O repositório também possui workflow de integração contínua para lint e execução dessas suítes. Ainda não há uma suíte de testes de interface automatizada dentro do repositório nem registro de validação formal com uma organização externa.

## 4 Arquitetura e modelagem

### 4.1 Arquitetura da aplicação

O Jornada usa uma arquitetura MVC própria, sem framework PHP ou Composer. O ciclo começa em `public/index.php`, que define o fuso horário, inicializa a sessão, carrega o autoloader, configura segurança e registra as rotas. `routes/web.php` associa método HTTP e caminho aos controladores. Os controladores validam a requisição e coordenam o domínio, os repositórios e as views.

```text
Navegador ou PWA
        |
        v
public/index.php -> Router -> Controllers -> Domínio / Serviços
                                      |              |
                                      v              v
                                   Views       Repositórios -> PDO -> MariaDB
                                      |
                                      v
                              HTML, CSS e JavaScript
```

As principais camadas são:

| Camada | Responsabilidade | Exemplos |
| --- | --- | --- |
| Entrada e infraestrutura | Inicialização, sessão, ambiente, roteamento e segurança | `public/index.php`, `app/Core`, `routes/web.php` |
| Controladores | Receber ações HTTP, validar entradas e escolher respostas | `app/Controllers` |
| Domínio | Concentrar regras puras de horários, saldo, calendário e feriados | `app/Dominio/Jornada.php`, `Feriados.php` |
| Apresentação | Produzir rótulos, badges, ícones e células relacionadas ao ponto | `app/Apresentacao/Ponto.php` |
| Repositórios | Executar SQL, CRUD, transações e auditoria | `app/Repositorios` |
| Serviços | Implementar relatórios, armazenamento, temas, IA e limites de uso | `app/Services` |
| Interface | Renderizar telas e comportamento no navegador | `app/Views`, `public/assets`, `public/sw.js` |

### 4.2 Orientação a objetos em PHP

O encapsulamento aparece na combinação de propriedades `private`, `protected` e `readonly` com métodos públicos que expõem apenas as operações necessárias. `App\Dominio\Jornada` mantém as regras de cálculo dentro de métodos próprios, enquanto `App\Repositorios\RegistrosPonto` impede que o SQL seja espalhado pelos controladores. `App\Core\Database` também encapsula a criação e a configuração da conexão PDO.

A herança é usada para compartilhar comportamento comum. `App\Core\Controller` é uma classe abstrata com os métodos protegidos `view()` e `redirect()`. Os controladores de autenticação, painel, jornada e configurações herdam essa base. No fluxo de IA, `IaBaseController` estende `Controller` e `IaImportacaoController` e `IaComprovanteController` reutilizam a configuração e o tratamento de erros dessa classe intermediária.

O polimorfismo é demonstrado pelo contrato `App\Services\Ia\ProvedorVisao`. `ProvedorOpenAi` e `ProvedorAnthropic` implementam o mesmo método `extrair()`, mas formatam a requisição de acordo com seus respectivos protocolos. `ProvedorFactory` seleciona a implementação em tempo de execução. Da mesma forma, `TransporteHttp` permite que `TransporteCurl` seja substituído por `TransporteFake` nos testes, sem alterar os extratores.

A abstração está nas interfaces e nas fronteiras de serviço. `ExtratorFolha` depende de `ProvedorVisao`, e `ClienteProvedor` depende de `TransporteHttp`, não de uma implementação concreta. Isso reduz o acoplamento e torna possível testar o pipeline com respostas simuladas. Nenhum trait é necessário no estado atual; a equipe optou por interfaces, herança e composição, que atendem melhor às responsabilidades existentes.

Os relacionamentos podem ser observados da seguinte forma:

- **Associação:** `IaImportacaoController` usa `ProcessadorArquivo`, `NormalizadorFolha`, `ComparadorFolha` e `ImportadorFolha` para completar um fluxo de importação.
- **Composição:** `RegistrosPonto` cria e mantém um `HistoricoPonto` para gravar a auditoria junto com as alterações persistidas.
- **Agregação por dependência:** `ExtratorFolha` recebe um provedor que pode ser OpenAI, Anthropic ou um fake de teste; o serviço agrega essa colaboração sem conhecer sua implementação concreta.

### 4.3 Modelagem de dados e Banco de Dados II

O banco possui três tabelas centrais. `usuarios` armazena identidade, e-mail, hash da senha, carga diária, tolerância, tema e data de criação. `registros_ponto` possui uma linha por usuário e data, quatro horários, quatro referências de foto, tipo de ocorrência, observação e carimbos de criação e atualização. `registros_ponto_historico` registra o antes e o depois em JSON, a origem da operação e a ação realizada.

O relacionamento entre `usuarios` e `registros_ponto` é de um para muitos, com chave estrangeira e exclusão em cascata. A mesma regra vale para o histórico. A restrição `UNIQUE (usuario_id, data)` garante um registro diário por usuário e permite que o repositório utilize `INSERT ... ON DUPLICATE KEY UPDATE` para salvar ou atualizar o dia. O uso de `utf8mb4` preserva nomes e textos em português.

As operações de inclusão, consulta, atualização e exclusão aparecem em `RegistrosPonto`: `salvarDia`, `salvarOcorrencia`, `buscarDoDia`, `listarDoUsuario`, `atualizarTipo`, `definirBatidaNula`, `removerFotoDoCampo` e `excluirPorId`. As consultas usam parâmetros nomeados e a conexão PDO desativa prepared statements emulados. Alterações importantes abrem transação, gravam o registro e o histórico e confirmam apenas quando o conjunto termina com sucesso; em exceção, o `rollBack()` evita uma atualização parcial.

Esse desenho atende aos requisitos de integridade do domínio e deixa explícitas decisões importantes. O histórico não possui chave estrangeira para o registro de ponto, pois precisa sobreviver à exclusão do registro. O vínculo com o usuário permanece protegido por chave estrangeira. Os arquivos de foto são tratados em coordenação com a gravação do banco, reduzindo o risco de referências quebradas.

## 5 Tecnologias e ferramentas

| Recurso | Uso no projeto |
| --- | --- |
| PHP 8.4 | Linguagem do backend, domínio, controladores e serviços |
| MariaDB | Persistência relacional e integridade dos dados |
| PDO | Acesso parametrizado ao banco e transações |
| Nginx e PHP-FPM | Servir a aplicação web e processar PHP |
| Docker | Reproduzir o ambiente de execução e desenvolvimento |
| Tailwind CSS v4 | Construção visual da interface |
| JavaScript | Interações, acessibilidade, tema, drag-and-drop e fila offline |
| Service Worker e Web App Manifest | Recursos de PWA e suporte a uso sem conexão |
| cURL nativo | Comunicação HTTP com provedores de IA, sem SDK externo |
| Poppler e extensão `zip` | Processamento local de PDFs e leitura de XLSX |
| GitHub Actions | Lint e execução das suítes de teste |

O projeto deliberadamente não usa framework PHP nem SDK de IA. As chaves e configurações sensíveis ficam em `.env.local`, ignorado pelo Git; o repositório contém apenas `.env.example` como modelo.

## 6 Funcionalidades implementadas

### 6.1 Conta, painel e registro diário

O usuário pode criar uma conta, entrar, sair, alterar dados básicos, escolher o tema e alterar a senha. A autenticação usa `password_hash`, regeneração de sessão no login, cookie HTTP-only e proteção contra CSRF em todos os envios POST. O painel apresenta a situação do dia, a semana, o resumo mensal e pendências.

Em **Registrar**, o usuário informa as quatro batidas do dia, pode usar o horário atual, anexar comprovantes e registrar ocorrências. A tela de edição permite corrigir um horário, excluir uma batida específica, remover uma foto e consultar o histórico do dia. O sistema valida o formato de data e hora antes de aplicar a regra de negócio.

### 6.2 Calendário, relatório e exportação

**Meu mês** reúne calendário e relatório. O calendário identifica dias normais, faltas, folgas, férias, atestados e feriados. O relatório apresenta os registros e permite impressão e exportação CSV com separador `;` e BOM UTF-8. O serviço `RelatorioMensal` concentra a montagem do resultado mensal para evitar duplicação entre telas.

### 6.3 Comprovantes, importação e IA

As fotos dos comprovantes são armazenadas fora da área pública e acessadas por rota autenticada. O fluxo de IA aceita folha em PDF, CSV, JSON, TXT ou XLSX, além de fotos de comprovantes. O `ProcessadorArquivo` extrai texto de PDFs quando possível, converte XLSX localmente e prepara imagens. Depois, o extrator devolve dados estruturados, o normalizador valida datas, horários, tipos e períodos, e o usuário revisa os avisos antes de comparar ou incluir.

A inclusão pela IA é transacional e pede confirmação quando pode sobrescrever dias ou remover fotos. O fluxo aceita dois formatos de provedor por configuração, OpenAI e Anthropic, por meio de uma interface comum. O sistema também consegue ler a data e o horário de uma foto individual de comprovante.

### 6.4 PWA, acessibilidade e uso offline

O projeto possui manifest, ícones, service worker, tela offline e instruções de instalação por plataforma. Se a conexão cair durante o registro, o navegador coloca a batida em uma fila no `localStorage`; quando a conexão volta, a fila envia os dados para `/registrar/offline`. O endpoint é idempotente e informa conflitos quando o horário local diverge do horário já salvo.

A interface inclui skip link, foco em mensagens de erro, labels, tabelas com cabeçalhos semânticos, calendário navegável por teclado e suporte a tema claro, escuro ou do sistema. Essas decisões conectam a implementação técnica com usabilidade e acessibilidade.

## 7 Resultados, limitações e perspectivas

O resultado é uma aplicação funcional com fluxo completo de registro, consulta, alteração, exclusão, relatório, auditoria e importação assistida. A separação entre domínio, apresentação e persistência permite testar regras sem banco e reduz a responsabilidade dos controladores. As transações e a tabela de histórico tornam as alterações rastreáveis e evitam que o banco confirme apenas parte de uma operação.

O repositório possui testes determinísticos para domínio, IA e segurança, além de lint PHP no workflow de integração contínua. A leitura real por IA depende de uma chave e de um provedor configurados localmente, e a interface ainda não possui uma suíte E2E versionada. O projeto está em desenvolvimento e não deve ser apresentado como produto lançado ou validado formalmente por uma organização externa.

Como próximos passos, destacam-se a criação de um runner de migrações, backup e restauração automatizados, recuperação de senha, revisão do fluxo de multiusuário, testes automatizados de interface, validação com usuários reais e revisão dos limites de login para uma implantação com mais contas. Também é possível evoluir a auditoria para consultas administrativas e ampliar integrações sem comprometer o núcleo PHP puro.

## 8 Considerações finais

O Jornada demonstra a integração entre análise de um problema cotidiano, modelagem orientada a objetos, persistência relacional e desenvolvimento web. As regras do ponto ficam no domínio, o SQL fica nos repositórios, os controladores coordenam requisições e as interfaces permitem substituir provedores e transportes. No banco, chaves, unicidade, prepared statements e transações apoiam a integridade; na aplicação, autenticação, CSRF, CSP, controle de sessão e auditoria apoiam a segurança.

A versão analisada já supera a etapa de protótipo inicial e oferece um fluxo utilizável de ponta a ponta, mas mantém limites claros de maturidade. O principal resultado acadêmico é a correspondência verificável entre o que o roteiro solicita e o que existe no código: os pilares da POO aparecem em classes e interfaces identificáveis, o CRUD está concentrado no repositório, o banco possui scripts versionados e a documentação registra a arquitetura, as decisões e os próximos objetivos.

## Referências

UNOESC. **Roteiro Orientativo: Projeto Final e Artigo Técnico-Científico - Programação II**. Campus de Videira, documento fornecido para orientação da atividade.

JORNADA. **Repositório do projeto**. GitHub: <https://github.com/joaovrsoares/jornada/tree/main>. Versão analisada: commit `741ea27`.

JORNADA. **Arquitetura do Jornada**. Documento técnico do próprio repositório, `docs/ARCHITECTURE.md`.

JORNADA. **Estado do projeto**. Documento técnico do próprio repositório, `docs/PROJECT_STATE.md`.

JORNADA. **Decisões técnicas**. Documento técnico do próprio repositório, `docs/DECISIONS.md`.
