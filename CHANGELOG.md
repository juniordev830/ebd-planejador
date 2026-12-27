# Histórico

## Não lançado
- API Laravel rejeita seletores desconhecidos ou duplicados, oferece `resumo=1` com a mesma projeção agregada da CLI e usa `Cache-Control: private, no-store` nas respostas dos endpoints. Erro de data repetida informa a aula sem eco da data.
- Pacote fonte recusa arquivos vinculados, alterações detectadas e membros acima de 2 MiB; ZIP criado com acesso privado no POSIX.
- Diagnósticos de opções e formatos inválidos não reproduzem o valor rejeitado.
- Adiciona resumo de série somente com contagens e minutos, omitindo referências, materiais, títulos e datas individuais.
- Atualiza Carbon para 3.17.0 no lock da API Laravel, corrigindo os avisos GHSA-5cvh-686p-h46c e GHSA-3hfg-7jjg-93f8.
- O diagnóstico de séries detalha aulas, minutos reservados, planejados e livres por semana ISO. Intervalos de datas civis independem do fuso do ambiente.
- O roteiro do aluno omite referências exclusivas de intervalos, inclusive na consulta bíblica local.

## 0.1.0
- CLI e API passam pela mesma validação de estruturas JSON; objetos numéricos não substituem listas de blocos ou materiais.
- Rejeita controles de terminal C0/C1 e DEL no domínio sem alterar Unicode comum.
- Reforça a proteção CSV contra marcadores após BOM e formas de largura inteira.
- Valida pacote fonte determinístico e independente.
