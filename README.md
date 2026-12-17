# EBD Planejador

**Navegação** · [Requisitos](#requisitos) · [Uso rápido](#uso-rápido) · [Diagnóstico de uma série de aulas](#diagnóstico-de-uma-série-de-aulas) · [Código e estudo](docs/ENGENHARIA_REVERSA.md)

Ferramenta local e sem dependências externas para organizar aulas de Escola Bíblica Dominical, distribuir minutos, preparar materiais e exportar roteiros. **Não baixa nem reproduz conteúdo licenciado de revistas.** Os exemplos são autorais.

## Arquitetura e GitDiagram

<!-- gitdiagram:inicio -->
[![GitDiagram — arquitetura interativa](https://gitdiagram.com/juniordev830/ebd-planejador/diagram.png)](https://gitdiagram.com/juniordev830/ebd-planejador)

[Explorar arquitetura interativa no GitDiagram](https://gitdiagram.com/juniordev830/ebd-planejador). A imagem acompanha a versão gerada no serviço; o Mermaid abaixo mantém um mapa local versionado.
<!-- gitdiagram:fim -->

```mermaid
%%{init: {"theme":"base","themeVariables":{"primaryTextColor":"#17243b","lineColor":"#8a72aa","edgeLabelBackground":"#f4f0fa","tertiaryTextColor":"#17243b"},"flowchart":{"curve":"basis","nodeSpacing":24,"rankSpacing":36}}}%%
flowchart TD
    subgraph A["ENTRADAS"]
      Input["Arquivo JSON ou stdin"]
      Input --> Legacy["CLI original · main.php"]
      Input --> CLI["CLI ampliada · planner.php"]
    end
    subgraph B["PLANEJAMENTO"]
      CLI --> Planner["Domínio · src/Planner.php"]
      Planner --> Lesson["Validação e cronograma"]
      Planner --> Series["Diagnóstico de série"]
    end
    subgraph C["SAÍDAS"]
      Legacy --> Schedule["Cronograma"]
      Lesson --> Formats["JSON · Markdown · Student · CSV"]
      Series --> Insights["Calendário ou diagnóstico"]
    end
    classDef blue fill:#e5edff,stroke:#7893c0,color:#17243b
    classDef green fill:#e1f2e8,stroke:#6a9c80,color:#17243b
    classDef peach fill:#faeadb,stroke:#b18b67,color:#17243b
    classDef rose fill:#f6e2ee,stroke:#b483a4,color:#17243b
    class Input,Legacy,CLI blue
    class Planner,Lesson,Series green
    class Schedule,Formats,Insights peach
    style A fill:#dce7fa,stroke:#7893c0,color:#17243b
    style B fill:#dceee5,stroke:#6a9c80,color:#17243b
    style C fill:#f5e6d9,stroke:#b18b67,color:#17243b
```

## Requisitos

PHP 8.3 ou superior. O planejamento funciona sem Composer, banco de dados ou acesso à internet.

## Uso rápido

A interface original continua funcionando, sem quebra de compatibilidade:

```sh
php main.php 90 examples/aula.json
php main.php 90 - < examples/aula.json
php main.php --self-test
```

A interface original (`main.php`) aceita uma lista JSON de blocos de até 2 MB, em arquivo
local ou pela entrada padrão com `-`. Os dois modos produzem o mesmo cronograma.
Para aulas com mais detalhes, use `planner.php`.

A nova interface trabalha com objetos completos de aula:

```sh
php planner.php examples/aula-completa.json
php planner.php examples/aula-completa.json --format=markdown
php planner.php examples/aula-completa.json --format=student
php planner.php examples/aula-completa.json --format=csv
```

Para uma série de aulas, passe uma lista JSON de objetos, não um objeto com chaves numéricas. Para uma aula única, passe um objeto JSON.

Dentro da aula, `blocos` precisa ser uma lista JSON de objetos.
`materiais`, quando não for `null`, precisa ser uma lista JSON.
Objetos com chaves numéricas não substituem essas listas.
Veja os [critérios](docs/specs/listas-json-na-aula.md).

```sh
php planner.php examples/serie.json --series
php planner.php examples/serie.json --series --format=csv
php planner.php examples/serie.json --series --insights
```

O CSV da série gera uma linha por aula, na ordem do arquivo, com data, título,
turma, início, fim e duração. Aulas sem data continuam no relatório, com data em
branco. Use esse formato para compartilhar o calendário sem notas internas.
O modo `--insights` continua disponível apenas em JSON.

Use `-` no lugar do arquivo para ler o JSON da entrada padrão, sem criar
um arquivo intermediário. O mesmo limite de 2 MB e as mesmas opções se aplicam:

```sh
php planner.php - --format=student < examples/aula-completa.json
php planner.php - --series --insights < examples/serie.json
```

A saída é enviada para stdout; para salvar um arquivo, redirecione explicitamente: `php planner.php examples/aula-completa.json --format=markdown > roteiro.md`. O programa não escreve em arquivos por conta própria.


## Diagnóstico de uma série de aulas

Use `--series --insights` para um relatório JSON consolidado com duração total, tempo efetivamente planejado, minutos livres, minutos por tipo de bloco, materiais/referências sem duplicidade e identificação das aulas sem aplicação ou conclusão.

```sh
php planner.php examples/serie.json --series --insights
```

A análise reutiliza a validação de cada aula e rejeita datas duplicadas. Não interpreta textos bíblicos nem acessa conteúdo de editoras. O resultado serve ao professor para revisar o planejamento; a ausência de aplicação ou conclusão é um **sinal de revisão**, não uma avaliação pedagógica automática.

## Modelo de entrada

`titulo` (texto), `duracao` (minutos inteiros, de 1 a 480) e `blocos` (lista não vazia) são obrigatórios. São opcionais: `inicio` (HH:MM, padrão 09:00), `data` (AAAA-MM-DD), `turma` e `objetivo`.

Cada bloco precisa de `titulo` e `minutos` (inteiro positivo). Também aceita `tipo`, `referencia`, `descricao` e `materiais` (lista de textos). Os tipos permitidos são `introducao`, `estudo`, `dinamica`, `aplicacao`, `conclusao` e `intervalo`. O tipo padrão é `estudo`.

A validação rejeita aulas que ultrapassem o horário disponível ou a meia-noite, datas inexistentes, campos de tipos incorretos, textos com caracteres de controle e listas de materiais inválidas. A série recusa datas duplicadas quando informadas. Não há interpretação automática do texto bíblico.

## Saídas

- **JSON:** dados estruturados, horários absolutos e relativos, contagem de minutos por tipo, referências, materiais e alertas de planejamento.
- **Markdown:** roteiro do professor, com tabela de horários, orientações, checklist e alertas.
- **Student:** resumo para alunos com objetivo, etapas e referências; omite as notas internas e os materiais de preparação.
- **CSV:** tabela de horários compatível com planilhas; campos iniciados por caracteres de fórmula são neutralizados.

A função pura `Ebd\Planner::build()` pode ser chamada em outros sistemas PHP sem depender da CLI. `Ebd\Planner::series()` consolida até 52 aulas. Nenhuma exportação executa código recebido nos dados.

## Testes

```sh
php -l main.php
php -l planner.php
php -l src/Planner.php
php -l tests/test_planner.php
php main.php --self-test
php tests/test_planner.php
php tests/test_insights.php
```

A suíte inclui 26 cenários de domínio, entrada inválida, exportações, segurança de CSV e CLI, além do teste original. O GitHub Actions executa a mesma verificação em pushes e PRs.

## Organização

```text
main.php                 Interface original compatível
planner.php              Nova CLI
src/Planner.php          Serviço de domínio e exportadores
tests/test_planner.php   Testes sem dependências externas
examples/                Entradas fictícias e autorais
.github/workflows/ci.yml Validação automatizada
```

## Integração opcional com a base bíblica importada

O planejador agora pode consultar versículos do repositório [adc-de-fuc-ebd](https://github.com/juniordev830/adc-de-fuc-ebd), que armazena textos em `bolls/TRADUCAO/LIVRO/CAPITULO.json`. O código da integração pertence a este repositório; o corpus extenso permanece na origem, sem duplicação de arquivos grandes ou publicação acidental de traduções.

Para instalar localmente uma tradução e utilizá-la no mesmo projeto de EBD (necessita de Git e internet **somente na instalação**):

```sh
bash scripts/instalar-base-biblica.sh ACF11
php planner.php examples/aula-completa.json --biblia-dir=data/bible-data --traducao=ACF11 --format=markdown
```

Também funciona com `--format=json` (chave adicional `textos_biblicos`) e `--format=student`, preservando o planejamento existente. As referências aceitas incluem nomes completos e abreviações como `João 3:16`, `Fp 4:4-6`, `Sl 23` e `1 Co 12:12`. A tradução deve corresponder a um diretório disponível em `bolls/`. A consulta ocorre **offline**, depois de a base estar instalada.

Para trabalhar sem usar o instalador, clone o repositório importado em `data/bible-data/` ou informe seu caminho com `--biblia-dir=/caminho/para/adc-de-fuc-ebd`. A pasta local `data/bible-data/` está no `.gitignore`.

**Permissão necessária:** a origem `adc-de-fuc-ebd` está privada no GitHub. A instalação automatizada exige uma conta autorizada e Git autenticado (por exemplo, via Git Credential Manager ou GitHub CLI). Ter apenas o endereço do repositório não concede acesso. Não inclua tokens, credenciais ou conteúdo de traduções protegidas no código ou em commits.

**Integridade da consulta:** o leitor valida a estrutura de todos os versículos do capítulo antes de aplicar o intervalo solicitado, escapa HTML/Markdown na exportação e rejeita caminhos simbólicos que desviem para outra tradução.

**Limitações:** a consulta permite uma aula por execução, não séries ou CSV; referências devem indicar um capítulo com versículo(s) opcional(is), e capítulos inexistentes falham com mensagem clara. O arquivo externo é lido em modo somente leitura, com limites de tamanho e validação de estrutura. O planejador continua funcionando completamente sem a base instalada.

**Licenciamento:** o repositório importado não declara uma licença. Ter acesso ao código-fonte não autoriza automaticamente a redistribuição de seus textos ou traduções. Não publique cópias dos dados sem verificar os direitos. Os testes usam apenas trechos sintéticos criados para o projeto.

## Limites

O aplicativo organiza informações fornecidas pelo professor; não valida teologicamente as referências, não oferece login, banco de dados, calendário compartilhado ou edição web. Os textos de exemplo não representam material oficial da CPAD. A arquitetura futura está em `ARQUITETURA.md`.

### Calendário semanal e intervalos entre aulas

O relatório `--series --insights` agora inclui `minutos_por_semana` (semanas ISO no formato `AAAA-WSS`), `intervalos_entre_aulas` e `pausas_acima_14_dias`. O cálculo ordena cronologicamente apenas as aulas com data e preserva o número original de cada aula; intervalos de **mais de 14 dias** são apontados para revisão do calendário. Aulas sem data continuam no planejamento, mas não produzem datas inventadas. Isso não substitui a escolha pedagógica do professor.

## Limites de entrada da CLI

O comando `planner.php` aceita arquivos JSON de aula ou série de até 2 MB
(2.000.000 bytes, incluindo o BOM UTF-8 opcional). A CLI lê no máximo um byte
além desse limite para detectar arquivos maiores antes de decodificar o JSON.
Opções repetidas, inclusive com valores diferentes, são rejeitadas com código 2.

## Documentação de desenvolvimento

O [guia de validação e evolução](docs/GUIA_DE_VALIDACAO.md) registra o estado atual, os testes e os próximos incrementos deste projeto.

## Código e roteiro de estudo

Como separar observações sobre a aula do conteúdo bíblico da fonte ao gerar o material do aluno? O [guia de engenharia reversa](docs/ENGENHARIA_REVERSA.md) reúne o mapa dos módulos e uma pergunta técnica baseada no projeto.

Mantido por [João Junior](https://github.com/juniordev830).

## Integração Laravel 13

Planejamento, materiais para alunos e resumo de séries de aulas. [Instalação, endpoints, autenticação e testes](laravel/README.md). A disponibilidade na branch principal depende da aprovação do PR desta integração.
