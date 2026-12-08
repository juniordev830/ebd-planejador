# Preservar tipos JSON no planejamento

- Na CLI completa, cada aula e cada bloco deve ser objeto JSON. `blocos` deve ser lista JSON, em aula única e nas aulas de uma série.
- `materiais` continua opcional. Lista vazia, campo ausente e `null` mantêm o comportamento anterior; objetos JSON (inclusive `{}` ou com chaves numéricas) não são listas.
- Entrada malformada termina com código 2, sem saída em stdout. Arquivo e stdin usam a mesma validação, antes do planejamento, relatório ou consulta opcional de textos.
- A saída de entradas válidas e a API PHP de arrays permanecem iguais. Não há alteração na interface original ou no acervo.
