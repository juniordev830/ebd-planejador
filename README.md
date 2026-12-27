# EBD Planejador

**Navegação** · [Requisitos](#requisitos) · [Uso rápido](#uso-rápido) · [Diagnóstico de uma série de aulas](#diagnóstico-de-uma-série-de-aulas) · [Código e estudo](docs/ENGENHARIA_REVERSA.md)

Versão **0.1.0** — ferramenta local e sem dependências externas (CLI) para organizar aulas de Escola Bíblica Dominical, distribuir minutos, preparar materiais e exportar roteiros. **Não baixa nem reproduz conteúdo licenciado de revistas.** Os exemplos são autorais.

## Mapa da arquitetura

<!-- mapa-arquitetura: referencia-2026-12-17 -->

A CLI [`planner.php`](planner.php) e a [API Laravel opcional](laravel/README.md) reutilizam o domínio PHP. A CLI também pode consultar uma base bíblica local. A entrada legada [`main.php`](main.php) tem fluxo próprio e não está no mapa.

```mermaid
flowchart TD
  subgraph MAPA["Fluxo do projeto"]
    A("JSON da aula ou série<br/>examples/aula.json")
    B("CLI principal e erros discretos<br/>planner.php")
    C("API Laravel · seletores estritos e no-store<br/>laravel/app/Http/Controllers/LessonController.php")
    D("Forma JSON, plano e cronograma<br/>src/Planner.php")
    E("Diagnóstico, carga semanal ISO e totais<br/>src/SeriesInsights.php")
    F("Base bíblica local opcional<br/>src/BibleData.php")
    G("JSON, Markdown ou CSV<br/>saídas")
    H("Fontes autorizadas<br/>tools/package_source.py")
    I("ZIP fonte privado no POSIX")
    H -->|"verifica e coleta"| I
    A -->|"alimenta"| B
    B -->|"planeja com"| D
    C -->|"planeja com"| D
    B -->|"consulta diagnóstico em"| E
    C -->|"resume séries completas ou agregadas"| E
    E -->|"reutiliza"| D
    B -->|"busca passagens em"| F
    D -->|"formata; aluno exclui intervalos"| G
    F -->|"enriquece com referências visíveis na CLI"| G
    E -->|"gera resumo JSON"| G
  end
  classDef card fill:#f1f3ff,stroke:#8b80ad,color:#222440
  classDef output fill:#e6f4ea,stroke:#82a993,color:#20362b
  class A,B,C,D,E,F,H card
  class G,I output
  style MAPA fill:#e4e8fb,stroke:#9b8cba,color:#232642
```

Na [API Laravel](laravel/README.md), `POST /api/series/resumo` exige uma lista JSON de objetos no campo `aulas`. A CLI e a API compartilham a validação de listas de blocos e materiais; objetos com índices numéricos e outras estruturas inválidas retornam HTTP 422 na API. Os seletores de consulta são estritos: um nome repetido ou incorreto não retorna silenciosamente uma projeção mais detalhada. Respostas geradas pelos dois endpoints incluem `Cache-Control: private, no-store`.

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

O resumo contém `minutos_por_semana` (duração reservada, como antes) e
`planejamento_por_semana`, com quantidade de aulas, minutos totais,
minutos já distribuídos entre os blocos (inclusive intervalos) e minutos
livres por semana ISO. Aulas sem data entram nos totais gerais, mas não são
atribuídas a uma semana. Semanas e distâncias entre datas civis não dependem
do fuso horário configurado no computador. O campo novo permite identificar
semanas que ainda precisam de preparação sem confundir tempo livre com aula
não agendada.

Para compartilhar só o volume de planejamento, sem títulos, datas, materiais,
referências, índices de aulas ou avisos individuais, use:

```sh
php planner.php examples/serie.json --series --insights --summary-only
```

A saída JSON contém quantidade de aulas, minutos totais, planejados e livres,
minutos agrupados por tipo e quantidades de aulas sem aplicação, sem conclusão
e com avisos. A opção exige `--series --insights`; mantém a validação completa
e não altera a origem. As contagens ainda podem revelar atividade, portanto
não garantem anonimato. Na API Laravel, `POST /api/series/resumo?resumo=1` aplica a mesma projeção agregada; sem seletor ou com `resumo=0`, mantém o resumo completo anterior. O corpo de entrada ainda inclui os dados completos: use apenas o servidor local confiável.

A análise reutiliza a validação de cada aula e rejeita datas duplicadas. Não interpreta textos bíblicos nem acessa conteúdo de editoras. O resultado serve ao professor para revisar o planejamento; a ausência de aplicação ou conclusão é um **sinal de revisão**, não uma avaliação pedagógica automática.

## Modelo de entrada

`titulo` (texto), `duracao` (minutos inteiros, de 1 a 480) e `blocos` (lista não vazia) são obrigatórios. São opcionais: `inicio` (HH:MM, padrão 09:00), `data` (AAAA-MM-DD), `turma` e `objetivo`.

Cada bloco precisa de `titulo` e `minutos` (inteiro positivo). Também aceita `tipo`, `referencia`, `descricao` e `materiais` (lista de textos). Os tipos permitidos são `introducao`, `estudo`, `dinamica`, `aplicacao`, `conclusao` e `intervalo`. O tipo padrão é `estudo`.

A validação rejeita aulas que ultrapassem o horário disponível ou a meia-noite, datas inexistentes, campos de tipos incorretos, textos com caracteres de controle (inclusive controles direcionais Unicode e separadores U+2028/U+2029), campos sem conteúdo gráfico e listas de materiais inválidas. A série recusa datas duplicadas quando informadas. Não há interpretação automática do texto bíblico.

## Saídas

- **JSON:** dados estruturados, horários absolutos e relativos, contagem de minutos por tipo, referências, materiais e alertas de planejamento.
- **Markdown:** roteiro do professor, com tabela de horários, orientações, checklist e alertas. Campos textuais também são exportados como texto literal: imagens e links explícitos fornecidos no JSON não viram sintaxe Markdown ativa. O mesmo vale para o roteiro do aluno. Renderizadores podem criar links automáticos a partir de URLs visíveis; não use dados privados nesses campos quando compartilhar a saída.
- **Student:** resumo para alunos com objetivo, etapas e referências; omite as notas internas, os materiais de preparação e as referências exclusivas de intervalos (inclusive na consulta bíblica opcional). Referências compartilhadas com etapas visíveis permanecem.
- **CSV:** tabela de horários compatível com planilhas; campos iniciados por caracteres de fórmula, inclusive após BOM e variantes de largura inteira, são neutralizados. Importadores podem variar: importe campos não confiáveis como texto.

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

A suíte inclui 38 cenários de domínio, entrada inválida, exportações, segurança de CSV e CLI, além do teste original. O GitHub Actions executa a mesma verificação em pushes e PRs.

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
Opções repetidas, inclusive com valores diferentes, são rejeitadas com código 2. Argumentos desconhecidos e formatos inválidos produzem diagnósticos genéricos, sem reproduzir o valor informado nem inserir controles de terminal na saída de erro.

## Documentação de desenvolvimento

O [guia de validação e evolução](docs/GUIA_DE_VALIDACAO.md) registra o estado atual, os testes e os próximos incrementos deste projeto.

## Código e roteiro de estudo

Como separar observações sobre a aula do conteúdo bíblico da fonte ao gerar o material do aluno? O [guia de engenharia reversa](docs/ENGENHARIA_REVERSA.md) reúne o mapa dos módulos e uma pergunta técnica baseada no projeto.

Mantido por [João Junior](https://github.com/juniordev830).

## Integração Laravel 13

Planejamento, materiais para alunos e resumo de séries de aulas. [Instalação, endpoints, limites de segurança e testes](laravel/README.md). A API está disponível neste código-fonte; não é serviço publicado.

## Pacote fonte e desempenho local

Com PHP 8.3+ e Python 3:

```sh
python3 tools/package_source.py
python3 tools/verify_source.py
php tools/benchmark.php
```

O ZIP contém somente uma lista explícita de fontes, documentação, exemplos
autorais, testes e o lock Composer da API opcional. Não inclui dependências
instaladas, corpus bíblico, segredos ou aulas pessoais. O verificador compara
duas gerações idênticas e repete as suítes da CLI e a consulta de exemplo
após extração independente; a API é validada separadamente pelo CI com o
lock. O empacotador recusa fontes vinculadas, não regulares, alterações
detectadas durante a leitura e arquivos acima de 2 MiB, inclusive se crescerem
durante a leitura. O ZIP é criado exclusivamente com acesso privado no POSIX
(modo 0600 ou mais restritivo); permissões Windows dependem do ambiente.
A comparação de metadados não garante snapshot atômico; use diretórios
confiáveis e descarte um ZIP incompleto caso uma escrita falhe. Destinos
existentes não são sobrescritos. Para reverter, use uma
cópia do commit anterior, preservando os arquivos de aula originais.
Veja [o histórico](CHANGELOG.md).

Medição local em Linux/PHP 8.4.27, uma rodada de aquecimento e mediana
de três medições do diagnóstico em memória, dados fictícios: 1, 10 e 52
aulas com 80 blocos cada, respectivamente 0,116 / 1,241 / 7,452 ms.
Não inclui leitura, exportação, rede ou Laravel; não representa SLA.

A licença autoral não está definida. O pacote é para validação privada do
mantenedor, sem autorização documentada de redistribuição comercial.
A base bíblica opcional não foi incluída nem acessada. A API local não
oferece autenticação, autorização, TLS ou isolamento entre usuários; não
exponha o servidor sem resolver esses requisitos.
