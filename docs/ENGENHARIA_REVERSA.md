# Engenharia reversa e estudo — EBD Planejador

## Objetivo e fluxo

Planejamento de aulas de EBD e preparação de materiais. src/Planner.php constrói o roteiro e a série, BibleData.php separa a busca bíblica e SeriesInsights.php resume a programação.

**Tecnologias identificadas** · PHP, Shell.

**Revisão de referência** · `24e2ed39fb7e`.

## Mapa do código

| Caminho | Papel de leitura | Símbolos selecionados |
| --- | --- | --- |
| [main.php](../main.php) | Ponto de leitura para entrada ou composição | `plan` |
| [planner.php](../planner.php) | Implementação | `plannerCli` |
| [scripts/instalar-base-biblica.sh](../scripts/instalar-base-biblica.sh) | Implementação | — |
| [src/BibleData.php](../src/BibleData.php) | Implementação | `Ebd`, `BibleData`, `lookup`, `forLesson`, `markdown`, `bookKey`, `escapeMarkdown` |
| [src/Planner.php](../src/Planner.php) | Implementação | `Ebd`, `Planner`, `build`, `series`, `markdown`, `studentHandout`, `csv`, `safeCell`, `assertPlan` |
| [src/SeriesInsights.php](../src/SeriesInsights.php) | Implementação | `Ebd`, `SeriesInsights`, `summarize` |
| [LessonController.php](../laravel/app/Http/Controllers/LessonController.php) | API local | `plan`, `series`, `queryChoice`, `withPayload` |

## Configuração e referências

Referências existentes: [ARQUITETURA.md](../ARQUITETURA.md), [docs/GUIA_DE_VALIDACAO.md](GUIA_DE_VALIDACAO.md).

## Roteiro de estudo e desenvolvimento

1. Comece pelo fluxo descrito acima e localize seus pontos de entrada no mapa. Acompanhe uma entrada válida até a transformação ou a resposta.
2. Abra um teste relacionado ao fluxo e descreva qual regra ele protege. Compare o tratamento esperado para entradas válidas, inválidas e nos limites.
3. Ao adicionar uma regra, determine qual módulo controla o dado e cubra o caso nesse nível. Em seguida, confira o efeito no comando, na API ou na interface de entrada.

**Pergunta de entrevista**

Como separar observações sobre a aula do conteúdo bíblico da fonte ao gerar o material do aluno?

## Testes versionados

Arquivos para começar a leitura dos cenários de teste: [tests/test_bible_data.php](../tests/test_bible_data.php), [tests/test_insights.php](../tests/test_insights.php), [tests/test_planner.php](../tests/test_planner.php).

Os comandos e versões de runtime usados no CI ficam em [.github/workflows/ci.yml](../.github/workflows/ci.yml).

[Voltar ao README](../README.md).
