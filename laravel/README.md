# ebd-planejador — API Laravel 13

Planejamento, materiais para alunos e resumo de séries de aulas.

## Instalar e executar

Requer PHP 8.3 ou 8.4, extensões do Laravel e Composer 2. A dependência é `laravel/framework:^13.0`; o `composer.lock` registra a resolução revisada. A aplicação PHP original continua independente.

```sh
cd laravel
composer install --no-interaction --prefer-dist
composer validate --no-check-publish
composer audit
php artisan route:list --json
composer test
php artisan serve --host=127.0.0.1 --port=8000
```

Copie `.env.example` para `.env` somente em instalação nova. Não versione esse arquivo nem segredos. `CACHE_STORE=file` é o padrão para manter o contador de requisições entre chamadas. O diretório `storage/framework/cache/data` precisa ser gravável. `CACHE_STORE=array` é reservado aos testes em processo único; ele não limita chamadas entre processos web.

## Contrato HTTP

| Método | Rota | Uso |
|---|---|---|
| POST | `/api/aulas/planejar` | Objeto da aula; retorna plano JSON |
| POST | `/api/aulas/planejar?formato=markdown` | Roteiro do professor |
| POST | `/api/aulas/planejar?formato=aluno` | Material sem as descrições reservadas ao professor |
| POST | `/api/aulas/planejar?formato=csv` | Cronograma CSV com proteção de fórmulas |
| POST | `/api/series/resumo` | `{"aulas":[...]}`; resumo de 1 a 52 aulas |
| POST | `/api/series/resumo?resumo=1` | Somente contagens e minutos; valida todas as aulas |

`LessonController` chama `Ebd\Planner` e `Ebd\SeriesInsights`, preservando regras de datas, duração, tipos, materiais e referências. Entradas JSON têm limite de 256 KiB; datas duplicadas e séries vazias são rejeitadas. Nenhuma aula é gravada no servidor. O resumo mantém `minutos_por_semana` e acrescenta `planejamento_por_semana`: quantidade de aulas, minutos totais, planejados e livres por semana ISO. Aulas sem data ficam apenas nos totais gerais; cálculos civis independem do fuso do servidor.

Cada rota aceita apenas seu seletor de consulta: `formato=json|markdown|csv|aluno`
na primeira, `resumo=0|1` na segunda. O padrão completo continua disponível
quando não há consulta (`json` e `0`). Nomes desconhecidos ou repetidos,
valor não declarado, notação de array, escapes inválidos, segmentos extras e
consultas acima de 4.096 bytes retornam 422 sem eco dos valores. A API
valida a query original, não o mapa que o PHP pode normalizar.

`resumo=1` reutiliza a projeção `--summary-only` da CLI: omite títulos,
datas, referências, materiais, índices de aulas e avisos individuais,
mas preserva totais e contagens. Uma entrada inválida não gera totais;
a data repetida é reportada pelo número da aula, sem repetir a data.
A projeção reduz a saída, não anonimiza a entrada: o corpo HTTP contém
as aulas completas e mesmo as contagens podem revelar atividade.
As respostas produzidas pelos endpoints incluem `Cache-Control: private, no-store`;
isso não substitui isolamento do servidor, proteção do transporte nem
revisão do que se compartilha.

Exemplo: `curl -H 'Content-Type: application/json' --data-binary @../examples/aula-completa.json http://127.0.0.1:8000/api/aulas/planejar`.


## Arquitetura e limites

`bootstrap/app.php` registra rotas, respostas JSON de erro e limite de 60 chamadas por minuto por IP. Respostas 429 incluem `Retry-After`. `config/filesystems.php` desativa rotas de upload/download desnecessárias. As rotas desta API não usam Eloquent, sessões, filas, banco ou armazenamento de uploads, pois essas funções não são necessárias ao escopo. As classes do domínio são reutilizadas por autoload do Composer, sem copiar regras.

Entradas inválidas retornam 422, formato não suportado 415 e corpos acima do limite 413 nos endpoints JSON. Erros inesperados não devem expor stack traces: mantenha `APP_DEBUG=false`. Não há CORS personalizado para integrar uma SPA pública. Use o servidor em loopback; publicação exige uma decisão separada sobre identidade de usuários, autorização, TLS, proxy confiável e operação.

## Verificação

`composer test` executa smoke tests e regressões diretamente pelo kernel HTTP. As regressões cobrem casos válidos e inválidos, proteção de saída, recusa de seletores ambíguos, projeção agregada e cabeçalho no-store, limites, 429 e ausência das rotas de armazenamento. Exceções do executor encerram o processo com código 1. O workflow `Laravel API` instala dependências pelo lock, executa auditoria, lista rotas e roda os testes em PHP 8.3 e 8.4. A suíte original da raiz continua no workflow existente.

O bootstrap mínimo usa um executor HTTP independente; `composer test` é o comando de teste deste módulo. Não há PHPUnit nem comando `artisan test` instalado aqui.

O Composer resolve as dependências com `config.platform.php=8.3.0` para manter o lock instalável em PHP 8.3 e 8.4. Não use `--ignore-platform-reqs` para contornar incompatibilidades.

Em `/api/series/resumo`, `aulas` deve ser uma lista JSON de objetos. Objetos com chaves numéricas não substituem listas; o formato inválido retorna HTTP 422.

A aula única e cada aula de uma série usam a mesma validação de formas JSON da CLI: `blocos` deve ser lista de objetos, e `materiais`, quando não nulo, deve ser lista. Chaves numéricas em objetos não substituem listas; o erro retorna 422.
