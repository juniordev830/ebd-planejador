# Cronograma simples pela entrada padrão

O comando original também pode receber a lista de blocos de outro programa, sem arquivo intermediário.

## Critérios de aceitação

- `php main.php MINUTOS -` lê a lista de blocos da entrada padrão e produz o mesmo JSON do modo de arquivo.
- O limite é de 2.000.000 bytes, contando o BOM UTF-8 opcional. Acima disso, ou se o documento não for uma lista válida, o programa termina com código 2, escreve a mensagem em stderr e deixa stdout vazio.
- O modo de arquivo continua aceitando as mesmas entradas e produzindo a mesma saída.
