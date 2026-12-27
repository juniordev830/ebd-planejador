# EBD Planejador: guia técnico

## Escopo real

Ferramenta PHP de organização de aulas com exportações Markdown, CSV e JSON; não interpreta conteúdo bíblico.

## Arquivos relacionados

`main.php`, `planner.php`, `src/Planner.php`, `tests/test_planner.php`, `tests/test_insights.php`.

## Procedimento de validação

`php -l main.php`; `php main.php --self-test`; `php tests/test_planner.php`; `php tests/test_insights.php`.

Se algo não puder ser executado, registrar como pendente, sem afirmar sucesso. Preservar resultados reais de CI vinculados aos commits relevantes.

## Casos para revisão

Aula acima do tempo disponível, etapa sem aplicação, série com datas duplicadas, semana ISO e intervalo entre aulas; verificar escape de conteúdo não confiável nas saídas.

## Próxima evolução

Manter textos bíblicos ou conteúdo de editoras fora dos exemplos, salvo material devidamente licenciado. Ampliar testes de plano semanal antes de integrar calendário.

## Para submeter uma mudança

- [ ] Especificar problema e comportamento esperado.
- [ ] Anexar evidência de teste ou reprodução real.
- [ ] Revisar acessibilidade, privacidade e licenças quando aplicável.
- [ ] Submeter em branch separada e revisar antes de merge.

## Integração bíblica local (adc-de-fuc-ebd)

- Conferir que o `src/BibleData.php` é exclusivamente leitor e não faz chamadas HTTP.
- Executar `php tests/test_bible_data.php` para cobrir traduções, referências abreviadas e acentuadas, CSV incompatível, exportação JSON e Markdown, travessia de diretórios, JSON inválido e versículos duplicados.
- Os testes criam um corpus **sintético** em pasta temporária e não distribuem textos de traduções protegidas.
- Em uso local, instalar uma tradução somente após verificar seus termos com `bash scripts/instalar-base-biblica.sh ACF11`; não rodar esse instalador dentro do CI.
- Executar `php planner.php examples/aula-completa.json --biblia-dir=data/bible-data --traducao=ACF11 --format=markdown` após instalar os arquivos.
- Sem `--biblia-dir`, a CLI anterior deve manter exatamente seu comportamento; séries e CSV não utilizam a base.
- Não versionar `data/bible-data/` nem incorporar documentos sem licença no repositório do planejador.

### Exportação Markdown literal

Use campos fictícios com imagens e links Markdown, delimitadores de tabela, barras invertidas e entidades HTML. Confirme na CLI e nas respostas Markdown/aluno da API que ficam escapados, preservando o conteúdo textual. JSON e CSV não usam esse escape Markdown. Renderizadores externos podem aplicar autolinks.

### Diagnósticos da CLI

Verifique opções desconhecidas ou repetidas e formatos inválidos com valores fictícios que contenham sequências de controle. A CLI deve retornar código 2, manter stdout vazio, não reproduzir o valor rejeitado em stderr e preservar os bytes do arquivo.

- Testar campos com somente espaços/marcas/formatos e controles direcionais ou separadores Unicode: a validação recusa antes de gerar JSON, CSV ou Markdown, sem reproduzir conteúdo reservado em diagnósticos. Letras RTL, acentos combinados e emojis válidos continuam aceitos.

### Seleção de projeções HTTP e privacidade

Execute `composer test` em `laravel/` com o lock instalado e aulas fictícias.
Confira `formato=aluno` sem referências exclusivas de intervalos, e
`resumo=1` com somente contagens/minutos, inclusive ausência dos marcadores
fictícios e datas. Confirme que seletores duplicados, arrays, escapes inválidos
e nomes incorretos não escolhem a saída completa: HTTP 422 sem eco de dados.
Uma série inválida ainda falha em modo agregado, e data repetida não é
reproduzida no erro. Verifique `Cache-Control: private, no-store` nos retornos
dos endpoints. A entrada completa ainda é enviada ao servidor: não trate a
projeção reduzida como anonimização.
