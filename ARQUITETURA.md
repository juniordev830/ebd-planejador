# Arquitetura — EBD Planejador

## Objetivo

Planejar aulas de Escola Bíblica Dominical com referências, cronograma, materiais, saídas para professor e aluno e integração **opcional** com uma base bíblica offline.

## Estado atual

CLI funcional em **PHP 8.3+**, sem Composer, banco de dados ou framework. A API complementar Laravel usa Composer, mas não depende de banco de dados.

| Camada | Arquivo | Responsabilidade |
| --- | --- | --- |
| Interface legada | `main.php` | Planejamento simples compatível |
| Interface principal | `planner.php` | Importação de aulas em JSON e exportação |
| Domínio | `src/Planner.php` | Validação, cronograma, resumos e relatórios |
| Séries | `src/SeriesInsights.php` | Consolidação completa ou agregada, calendário civil ISO, carga por semana |
| API opcional | `laravel/app/Http/Controllers/LessonController.php` | Limites JSON, seletor explícito, saída no-store e reutilização do domínio |
| Adaptador externo | `src/BibleData.php` | Leitura de um corpus local sem rede |
| Testes | `tests/` | Casos de domínio, CLI e integração |
| Dados opcionais | `data/bible-data/` | Checkout local da base importada, ignorado pelo Git |

## Integração dos projetos

- **Origem dos dados:** `juniordev830/adc-de-fuc-ebd`, com tradução organizada em `bolls/<traducao>/<livro>/<capitulo>.json`.
- **Aplicação de destino:** `juniordev830/ebd-planejador`, com novo adaptador `BibleData`.
- **Instalação:** script opcional de sparse checkout de uma tradução. O repositório do planejador não inclui os arquivos bíblicos nem modifica o repositório importado.
- **Contrato:** referência `Fp 4:4-6`, diretório local e código da tradução retornam uma lista de versículos. O leitor valida referências e conteúdo de arquivos.
- **Compatibilidade:** sem `--biblia-dir` o planejador mantém a experiência anterior. Com a opção, produz `textos_biblicos` no JSON e uma seção de leituras nos roteiros Markdown e student.
- **Licença:** como o corpus importado não informa licença, os dados não foram copiados para o histórico do planejador.

## Próximos passos possíveis

Separar o parser de referências por idiomas; considerar um índice de livros e disponibilidade de traduções; implementar integração web se houver necessidade real. Qualquer publicação de texto bíblico deve respeitar a licença da edição utilizada.

## API Laravel complementar

Planejamento, materiais para alunos e resumo de séries de aulas. A agregação semanal e o intervalo entre aulas usam datas civis em UTC apenas para aritmética de calendário; não convertem horário de aula nem dependem do fuso do servidor. Consulte [a arquitetura e o contrato da API](laravel/README.md). O domínio e a interface original foram preservados. Os seletores de projeção são validados a partir da query original, recusando nomes desconhecidos e duplicatas. As respostas dos endpoints são no-store; `resumo=1` aplica a mesma projeção reduzida da CLI. A API não autentica usuários e se destina ao ambiente local confiável.
