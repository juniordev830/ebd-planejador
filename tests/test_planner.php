<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Planner.php';

use Ebd\Planner;

function lesson(array $changes = []): array
{
    return array_replace([
        'titulo' => 'Alegria em Filipenses',
        'turma' => 'Jovens',
        'data' => '2026-11-08',
        'inicio' => '09:30',
        'duracao' => 90,
        'objetivo' => 'Compreender a alegria cristã.',
        'blocos' => [
            [
                'titulo' => 'Abertura',
                'tipo' => 'introducao',
                'minutos' => 10,
                'referencia' => 'Fp 4:4',
                'materiais' => ['Quadro', 'Bíblia'],
            ],
            [
                'titulo' => 'Estudo bíblico',
                'tipo' => 'estudo',
                'minutos' => 60,
                'referencia' => 'Fp 3:7-9',
                'descricao' => 'Notas reservadas ao professor',
                'materiais' => ['Bíblia', 'Projetor'],
            ],
            [
                'titulo' => 'Aplicação',
                'tipo' => 'aplicacao',
                'minutos' => 15,
            ],
            [
                'titulo' => 'Conclusão',
                'tipo' => 'conclusao',
                'minutos' => 5,
            ],
        ],
    ], $changes);
}

function same(mixed $expected, mixed $actual, string $label = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            "$label esperado=" . var_export($expected, true) . ' obtido=' . var_export($actual, true)
        );
    }
}

function truth(bool $value, string $label): void
{
    if (!$value) {
        throw new RuntimeException($label);
    }
}

function rejects(callable $callback, string $part = ''): void
{
    try {
        $callback();
    } catch (InvalidArgumentException $error) {
        if ($part !== '' && !str_contains($error->getMessage(), $part)) {
            throw new RuntimeException('Mensagem inesperada: ' . $error->getMessage());
        }
        return;
    }
    throw new RuntimeException('Esperada InvalidArgumentException');
}

function runCli(array $args, ?string $input = null, string $entry = 'planner.php'): array
{
    $command = array_merge([PHP_BINARY, __DIR__ . '/../' . $entry], $args);
    $inputStream = $input === null ? null : fopen('php://temp', 'w+b');
    if ($inputStream !== null) {
        if ($inputStream === false || fwrite($inputStream, $input) !== strlen($input) || !rewind($inputStream)) {
            throw new RuntimeException('Não foi possível preparar a entrada da CLI');
        }
    }
    $process = proc_open(
        array_map('strval', $command),
        [0 => $inputStream ?? ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (is_resource($inputStream)) {
        fclose($inputStream);
    }
    if (!is_resource($process)) {
        throw new RuntimeException('Não foi possível iniciar a CLI');
    }
    if (isset($pipes[0])) {
        fclose($pipes[0]);
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), $stdout, $stderr];
}

$tests = [
    'rejects invisible and direction control text before reports' => function (): void {
        $sample = ['titulo' => 'Aula fictícia', 'duracao' => 30, 'blocos' => [
            ['titulo' => 'Etapa fictícia', 'minutos' => 30],
        ]];
        foreach (["\u{200B}", "\u{0301}\u{FE0F}", "\u{2060}\u{00AD}",
            "RESERVADO\u{202E}", "RESERVADO\u{2066}", "RESERVADO\u{061C}",
            "RESERVADO\u{2028}", "RESERVADO\u{2029}"] as $bad) {
            $invalid = array_replace($sample, ['titulo' => $bad]);
            rejects(fn () => Planner::build($invalid), 'titulo');
            foreach (['json', 'markdown', 'student', 'csv'] as $format) {
                [$code, $out, $error] = runCli(['-', '--format=' . $format], json_encode($invalid, JSON_THROW_ON_ERROR));
                same(2, $code);
                same('', $out);
                truth(!str_contains($error, 'RESERVADO'), 'Diagnóstico expôs texto reservado');
            }
            $invalid = $sample;
            $invalid['blocos'][0]['materiais'] = [$bad];
            rejects(fn () => Planner::build($invalid), 'materiais');
        }
        $valid = array_replace($sample, ['titulo' => "A\u{0301} العربية 👩‍🏫"]);
        same($valid['titulo'], Planner::build($valid)['aula']['titulo']);
    },
    'cli distinguishes JSON structures inside individual and series lessons' => function (): void {
        $block = ['titulo' => 'Bloco fictício', 'minutos' => 15];
        $sample = ['titulo' => 'Aula fictícia', 'duracao' => 30, 'blocos' => [$block]];
        $invalid = [
            [['blocos' => (object) [$block]] + $sample, 'blocos'],
            [['blocos' => [[$block]]] + $sample, 'blocos[0]'],
            [['blocos' => [['materiais' => (object) []] + $block]] + $sample, 'materiais'],
            [['blocos' => [['materiais' => (object) ['Quadro inventado']] + $block]] + $sample, 'materiais'],
        ];
        foreach ($invalid as [$malformed, $field]) {
            foreach ([[['-'], $malformed], [['-', '--series', '--insights'], [$malformed]]] as [$args, $body]) {
                [$code, $out, $error] = runCli($args, json_encode($body, JSON_THROW_ON_ERROR));
                same(2, $code, $field);
                same('', $out);
                truth(str_contains($error, $field), 'Campo inválido não indicado: ' . $error);
            }
        }
        [$code, $out, $error] = runCli(['-', '--series'], json_encode([[]], JSON_THROW_ON_ERROR));
        same(2, $code);
        same('', $out);
        truth(str_contains($error, 'objeto'), 'Tipo de aula em série deve ser indicado');

        foreach ([[], ['materiais' => null], ['materiais' => []], ['materiais' => ['Quadro inventado']]] as $optional) {
            $valid = ['blocos' => [$optional + $block]] + $sample;
            [$code, $out, $error] = runCli(['-'], json_encode($valid, JSON_THROW_ON_ERROR));
            same(0, $code, $error);
            $decoded = json_decode($out, true, 64, JSON_THROW_ON_ERROR);
            same($optional['materiais'] ?? [], $decoded['resumo']['materiais']);
        }
    },

    'build returns ordered times and available minutes' => function (): void {
        $plan = Planner::build(lesson());
        same('09:30', $plan['blocos'][0]['horario_inicio']);
        same('09:40', $plan['blocos'][1]['horario_inicio']);
        same('11:00', $plan['blocos'][3]['horario_fim']);
        same(0, $plan['resumo']['minutos_livres']);
        same(90, $plan['resumo']['minutos_planejados']);
        same(4, $plan['resumo']['blocos']);
        same([], $plan['avisos']);
    },
    'preserves ordered unique materials and references' => function (): void {
        $plan = Planner::build(lesson());
        same(['Quadro', 'Bíblia', 'Projetor'], $plan['resumo']['materiais']);
        same(['Fp 4:4', 'Fp 3:7-9'], $plan['resumo']['referencias']);
        same(['Quadro', 'Bíblia'], $plan['blocos'][0]['materiais']);
    },
    'warns when application conclusion and free time are missing' => function (): void {
        $plan = Planner::build(lesson([
            'blocos' => [['titulo' => 'Exposição', 'minutos' => 10]],
        ]));
        same(80, $plan['resumo']['minutos_livres']);
        same(3, count($plan['avisos']));
        same(10, $plan['resumo']['minutos_por_tipo']['estudo']);
    },
    'defaults start and optional fields' => function (): void {
        $plan = Planner::build([
            'titulo' => 'Lição', 'duracao' => 30,
            'blocos' => [['titulo' => 'Estudo', 'minutos' => 30]],
        ]);
        same('09:00', $plan['aula']['inicio']);
        same('09:30', $plan['aula']['fim']);
        same(null, $plan['aula']['data']);
        same('', $plan['aula']['turma']);
    },
    'rejects missing and blank title' => function (): void {
        rejects(fn () => Planner::build(lesson(['titulo' => '  '])), 'titulo');
        rejects(fn () => Planner::build(lesson(['titulo' => null])), 'titulo');
    },
    'rejects noninteger and excessive durations' => function (): void {
        foreach ([0, 481, '90', 90.5, true] as $duration) {
            rejects(fn () => Planner::build(lesson(['duracao' => $duration])), 'duracao');
        }
    },
    'rejects malformed or empty blocks' => function (): void {
        foreach ([[], 'x', [2 => ['titulo' => 'A', 'minutos' => 10]]] as $blocks) {
            rejects(fn () => Planner::build(lesson(['blocos' => $blocks])), 'blocos');
        }
    },
    'rejects malformed block types' => function (): void {
        rejects(fn () => Planner::build(lesson([
            'blocos' => [['titulo' => 'A', 'minutos' => 10, 'tipo' => 'hack']],
        ])), 'tipo');
    },
    'rejects invalid block duration' => function (): void {
        rejects(fn () => Planner::build(lesson([
            'blocos' => [['titulo' => 'A', 'minutos' => 0]],
        ])), 'minutos');
    },
    'rejects a schedule that exceeds the lesson duration' => function (): void {
        rejects(fn () => Planner::build(lesson(['duracao' => 80])), 'ultrapassa');
    },
    'rejects crossing midnight' => function (): void {
        rejects(fn () => Planner::build(lesson(['inicio' => '23:30'])), 'meia-noite');
    },
    'rejects invalid clock formats' => function (): void {
        foreach (['9:00', '24:00', '12:60', '00:00:00', 900] as $start) {
            rejects(fn () => Planner::build(lesson(['inicio' => $start])), 'inicio');
        }
    },
    'rejects nonexistent dates and accepts leap day' => function (): void {
        foreach (['2026-02-29', '2026-13-01', '2026-2-1'] as $date) {
            rejects(fn () => Planner::build(lesson(['data' => $date])), 'data');
        }
        same('2028-02-29', Planner::build(lesson(['data' => '2028-02-29']))['aula']['data']);
    },
    'rejects invalid material shapes' => function (): void {
        foreach (['Quadro', [''], [5]] as $materials) {
            rejects(fn () => Planner::build(lesson([
                'blocos' => [['titulo' => 'A', 'minutos' => 10, 'materiais' => $materials]],
            ])), 'materiais');
        }
    },
    'deduplicates materials within each block' => function (): void {
        $plan = Planner::build(lesson([
            'blocos' => [[
                'titulo' => 'A', 'minutos' => 10,
                'materiais' => ['Bíblia', 'Bíblia', 'Quadro'],
            ]],
        ]));
        same(['Bíblia', 'Quadro'], $plan['blocos'][0]['materiais']);
    },
    'rejects invalid utf8 and control characters' => function (): void {
        rejects(fn () => Planner::build(lesson(['titulo' => "\xFF"])), 'UTF-8');
        rejects(fn () => Planner::build(lesson(['titulo' => "A\x00B"])), 'inválido');
    },
    'rejects internal C1 and DEL controls and preserves ordinary Unicode' => function (): void {
        foreach (["A\u{009B}B", "A\x7FB", "A\u{0085}B", "\x00A"] as $title) {
            rejects(fn () => Planner::build(lesson(['titulo' => $title])), 'inválido');
        }
        same('Aula 🚲', Planner::build(lesson(['titulo' => 'Aula 🚲']))['aula']['titulo']);
    },
    'neutralizes BOM and fullwidth formula prefixes in CSV' => function (): void {
        $prefix = "\u{FEFF} ＝1+1";
        $plan = Planner::build(lesson(['blocos' => [
            ['titulo' => $prefix, 'minutos' => 10, 'referencia' => '＋2'],
        ]]));
        truth(str_contains(Planner::csv($plan), "'" . $prefix), 'BOM não neutralizado');
        truth(str_contains(Planner::csv($plan), "'＋2"), 'Marcador fullwidth não neutralizado');
        $series = Planner::series([lesson(['titulo' => $prefix])]);
        truth(str_contains(Planner::seriesCsv($series), "'" . $prefix), 'CSV série não neutralizado');
    },
    'series summarizes multiple lessons'  => function (): void {
        $course = Planner::series([
            lesson(),
            lesson(['data' => '2026-11-15', 'titulo' => 'Aula 2']),
        ]);
        same(2, $course['resumo']['quantidade']);
        same(180, $course['resumo']['minutos_totais']);
        same(['2026-11-08', '2026-11-15'], $course['resumo']['datas']);
    },
    'series rejects duplicate dates and invalid shape' => function (): void {
        rejects(fn () => Planner::series([lesson(), lesson()]), 'Data repetida');
        rejects(fn () => Planner::series([]), 'série');
        rejects(fn () => Planner::series([null]), 'Aula');
    },
    'markdown contains useful planning sections' => function (): void {
        $text = Planner::markdown(Planner::build(lesson()));
        truth(str_contains($text, '## Cronograma'), 'Tabela ausente');
        truth(str_contains($text, '## Materiais'), 'Checklist ausente');
        truth(str_contains($text, 'Notas reservadas'), 'Orientações ausentes');
        truth(str_contains($text, '09:30–09:40'), 'Horário ausente');
    },
    'markdown escapes raw html and table separators' => function (): void {
        $plan = Planner::build(lesson(['titulo' => '<script>|a']));
        $text = Planner::markdown($plan);
        truth(str_contains($text, '&lt;script&gt;\\|a'), 'Escape ausente');
        truth(!str_contains($text, '<script>'), 'HTML cru vazou');
    },
    'markdown lesson text cannot introduce images links or table cells' => function (): void {
        $fixture = '![foto](https://fixture.invalid/p.png) [clique](https://fixture.invalid) **ênfase** \\| &lt;b&gt;';
        $input = lesson(['titulo' => $fixture]);
        $input['blocos'][0]['titulo'] = $fixture;
        $input['blocos'][0]['referencia'] = $fixture;
        $input['blocos'][0]['descricao'] = $fixture;
        $plan = Planner::build($input);
        foreach (['markdown' => Planner::markdown($plan), 'student' => Planner::studentHandout($plan)] as $format => $output) {
            truth(!str_contains($output, '![foto]('), 'Imagem ativa em ' . $format);
            truth(!str_contains($output, '[clique]('), 'Link ativo em ' . $format);
            truth(str_contains($output, '\!\[foto\]\('), 'Imagem não neutralizada');
            truth(str_contains($output, '\*\*ênfase\*\*'), 'Formatação não neutralizada');
            truth(str_contains($output, str_repeat(chr(92), 3) . '|'), 'Barra e pipe não escapados');
            truth(str_contains($output, '&amp;lt;b&amp;gt;'), 'Entidade de entrada alterada');
            [$code, $cli, $error] = runCli(['-', '--format=' . $format], json_encode($input, JSON_THROW_ON_ERROR));
            same(0, $code, $error);
            same($output, $cli);
        }
    },
    'markdown standalone descriptions preserve literal list and heading markers' => function (): void {
        foreach (['# Heading' => '\# Heading', '---' => '\---', '+ item' => '\+ item', '1. item' => '1\. item', '~~texto~~' => '\~\~texto\~\~'] as $raw => $expected) {
            $input = lesson();
            $input['blocos'][0]['descricao'] = $raw;
            $plan = Planner::build($input);
            same($raw, $plan['blocos'][0]['descricao']);
            truth(str_contains(Planner::markdown($plan), "\n" . $expected . "\n"), 'Marcador não neutralizado');
        }
    },
    'student handout excludes private teacher notes' => function (): void {
        $text = Planner::studentHandout(Planner::build(lesson()));
        truth(str_contains($text, 'Fp 3:7-9'), 'Referência ausente');
        truth(!str_contains($text, 'Notas reservadas'), 'Notas privadas vazaram');
        truth(!str_contains($text, 'Projetor'), 'Material do professor vazou');
    },
    'student excludes interval reference while preserving shared references' => function (): void {
        $input = lesson();
        $input['blocos'][0]['tipo'] = 'intervalo';
        $input['blocos'][0]['referencia'] = 'Referência reservada fictícia';
        $input['blocos'][2]['tipo'] = 'intervalo';
        $input['blocos'][2]['referencia'] = 'Fp 3:7-9';
        $plan = Planner::build($input);
        $student = Planner::studentHandout($plan);
        truth(!str_contains($student, 'Referência reservada fictícia'), 'Referência de intervalo vazou');
        truth(str_contains($student, 'Fp 3:7-9'), 'Referência compartilhada perdida');
        truth(str_contains(Planner::markdown($plan), 'Referência reservada fictícia'), 'Roteiro do professor alterado');
        [$code, $out, $err] = runCli(['-', '--format=student'], json_encode($input, JSON_THROW_ON_ERROR));
        same(0, $code, $err);
        same($student, $out);
    },
    'csv quotes commas and blocks formula injection' => function (): void {
        $plan = Planner::build(lesson([
            'blocos' => [[
                'titulo' => '=HYPERLINK("bad")',
                'referencia' => '+1,2',
                'minutos' => 10,
            ]],
        ]));
        $csv = Planner::csv($plan);
        truth(str_contains($csv, "'=HYPERLINK"), 'Fórmula no título não neutralizada');
        truth(str_contains($csv, "'+1,2"), 'Fórmula na referência não neutralizada');
        $rows = array_map(static fn (string $line): array => str_getcsv($line, ',', '"', ''), array_filter(explode("\n", trim($csv))));
        same(2, count($rows));
        same(7, count($rows[1]));
    },
    'exports reject a non-plan argument' => function (): void {
        rejects(fn () => Planner::markdown([]), 'planejamento');
        rejects(fn () => Planner::studentHandout([]), 'planejamento');
        rejects(fn () => Planner::csv([]), 'planejamento');
    },
    'cli emits valid json and markdown' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'ebd');
        try {
            file_put_contents($file, json_encode(lesson(), JSON_THROW_ON_ERROR));
            [$code, $out] = runCli([$file]);
            same(0, $code);
            same(4, json_decode($out, true, 32, JSON_THROW_ON_ERROR)['resumo']['blocos']);
            [$code, $out] = runCli([$file, '--format=markdown']);
            same(0, $code);
            truth(str_contains($out, '## Cronograma'), 'Markdown ausente');
            [$code, $out] = runCli([$file, '--format=student']);
            same(0, $code);
            truth(!str_contains($out, 'Notas reservadas'), 'Vazamento na CLI');
            [$code, $out] = runCli([$file, '--format=csv']);
            same(0, $code);
            truth(str_contains($out, 'Ordem,Início'), 'Cabeçalho CSV ausente');
        } finally {
            unlink($file);
        }
    },
    'cli produces the same results from stdin and files' => function (): void {
        foreach ([
            ['aula-completa.json', ['--format=student']],
            ['serie.json', ['--series', '--insights']],
        ] as [$name, $options]) {
            $path = __DIR__ . '/../examples/' . $name;
            $document = file_get_contents($path);
            truth(is_string($document), 'Exemplo de teste ausente');
            $expected = runCli([$path, ...$options]);
            same(0, $expected[0], $expected[2]);
            same($expected, runCli(['-', ...$options], $document));
        }
    },
    'cli checks stdin encoding and size before writing any output' => function (): void {
        $document = "\xEF\xBB\xBF" . json_encode(lesson(), JSON_THROW_ON_ERROR);
        [$code, $out, $error] = runCli(['-'], str_pad($document, 2_000_000));
        same(0, $code, $error);
        same('Alegria em Filipenses', json_decode($out, true, 64, JSON_THROW_ON_ERROR)['aula']['titulo']);
        [$code, $out, $error] = runCli(['-'], str_pad($document, 2_000_001));
        same(2, $code);
        same('', $out);
        truth(str_contains($error, '2 MB'), 'Limite de entrada ausente');
        [$code, $out, $error] = runCli(['-'], '{');
        same(2, $code);
        same('', $out);
        truth(str_contains($error, 'Erro:'), 'Erro de JSON ausente');
    },
    'cli accepts UTF-8 BOM at the JSON byte limit and rejects a larger file' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'ebd');
        try {
            $json = "\xEF\xBB\xBF" . json_encode(lesson(), JSON_THROW_ON_ERROR);
            file_put_contents($file, str_pad($json, 2_000_000, ' '));
            [$code, $out] = runCli([$file]);
            same(0, $code);
            same(4, json_decode($out, true, 32, JSON_THROW_ON_ERROR)['resumo']['blocos']);

            file_put_contents($file, ' ', FILE_APPEND);
            [$code, $out, $error] = runCli([$file]);
            same(2, $code);
            same('', $out);
            truth(str_contains($error, '2 MB'), 'Limite de entrada ausente');
        } finally {
            unlink($file);
        }
    },
    'legacy cli enforces the same byte limit and expects a list' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'ebd');
        try {
            $json = "\xEF\xBB\xBF" . '[{"titulo":"Abertura","minutos":10}]';
            file_put_contents($file, str_pad($json, 2_000_000));
            [$code, $out, $error] = runCli(['45', $file], null, 'main.php');
            same(0, $code, $error);
            same(35, json_decode($out, true, 32, JSON_THROW_ON_ERROR)['minutos_livres']);
            file_put_contents($file, ' ', FILE_APPEND);
            [$code, $out, $error] = runCli(['45', $file], null, 'main.php');
            same(2, $code);
            same('', $out);
            truth(str_contains($error, '2 MB'), 'Limite ausente na CLI legada');
            file_put_contents($file, '{}');
            [$code, $out, $error] = runCli(['45', $file], null, 'main.php');
            same(2, $code);
            same('', $out);
            truth(str_contains($error, 'lista de blocos'), 'Objeto aceito como cronograma');
        } finally {
            unlink($file);
        }
    },
    'legacy cli accepts a bounded list from stdin' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'ebd');
        try {
            $document = "\xEF\xBB\xBF" . '[{"titulo":"Abertura","minutos":10}]';
            $exact = str_pad($document, 2_000_000);
            file_put_contents($file, $exact);
            $expected = runCli(['45', $file], null, 'main.php');
            same(0, $expected[0], $expected[2]);
            same($expected, runCli(['45', '-'], $exact, 'main.php'));

            foreach ([[$exact . ' ', '2 MB'], ['{}', 'lista de blocos'], ['[', 'Erro:']] as [$input, $message]) {
                [$code, $out, $error] = runCli(['45', '-'], $input, 'main.php');
                same(2, $code);
                same('', $out);
                truth(str_contains($error, $message), 'O diagnóstico não corresponde à entrada');
            }
        } finally {
            unlink($file);
        }
    },
    'cli rejects repeated options instead of choosing another format' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'ebd');
        try {
            file_put_contents($file, json_encode(lesson(), JSON_THROW_ON_ERROR));
            foreach ([['--format=markdown', '--format=json'], ['--series', '--series']] as $options) {
                [$code, $out, $error] = runCli([$file, ...$options]);
                same(2, $code);
                same('', $out);
                truth(str_contains($error, 'repetida'), 'Erro de parâmetro repetido ausente');
            }
        } finally {
            unlink($file);
        }
    },
    'cli distinguishes a lesson object from a series JSON list' => function (): void {
        $lessonJson = json_encode(lesson(), JSON_THROW_ON_ERROR);
        [$code, $out, $error] = runCli(['-', '--series'], '{"0":' . $lessonJson . '}');
        same(2, $code);
        same('', $out);
        truth(str_contains($error, 'lista JSON de aulas'), 'Formato da série não identificado');

        [$code, $out, $error] = runCli(['-'], '[' . $lessonJson . ']');
        same(2, $code);
        same('', $out);
        truth(str_contains($error, 'objeto JSON de aula'), 'Formato da aula não identificado');

        [$code, $out] = runCli(['-', '--series', '--insights'], " \n[" . $lessonJson . ']');
        same(0, $code);
        truth(is_array(json_decode($out, true, 32, JSON_THROW_ON_ERROR)), 'Relatório JSON inválido');
    },
    'cli rejects malformed options without exposing private text or terminal controls' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'ebd');
        try {
            $original = json_encode(lesson(), JSON_THROW_ON_ERROR);
            file_put_contents($file, $original);
            foreach ([
                ["--PRIVATE-FIXTURE\033[2J=abc", 'Opção desconhecida'],
                ["--format=PRIVATE-FIXTURE\033[2J", 'Formato inválido'],
                ["--format=json", "--format=PRIVATE-FIXTURE\033[2J", 'Opção repetida'],
            ] as $args) {
                $expected = array_pop($args);
                [$code, $out, $error] = runCli([$file, ...$args]);
                same(2, $code);
                same('', $out);
                truth(str_contains($error, $expected), 'Diagnóstico ausente');
                truth(!str_contains($error, 'PRIVATE-FIXTURE'), 'Diagnóstico expôs argumento reservado');
                truth(!str_contains($error, "\033"), 'Diagnóstico expôs controle de terminal');
            }
            same($original, file_get_contents($file));
        } finally {
            unlink($file);
        }
    },
    'cli validates malformed input and options' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'ebd');
        try {
            file_put_contents($file, '{');
            [$code, , $error] = runCli([$file]);
            same(2, $code);
            truth(str_contains($error, 'Erro:'), 'Erro amigável ausente');
            [$code] = runCli([$file, '--format=invalid']);
            same(2, $code);
            [$code] = runCli([$file, '--series', '--format=csv']);
            same(2, $code);
        } finally {
            unlink($file);
        }
    },
    'series CSV exports one row per lesson without teacher notes' => function (): void {
        $body = json_encode([
            lesson(['titulo' => '=Título fictício', 'turma' => 'Jovens, turma A']),
            lesson(['data' => null, 'turma' => null]),
        ], JSON_THROW_ON_ERROR);
        [$code, $out, $error] = runCli(['-', '--series', '--format=csv'], $body);
        same(0, $code, $error);
        $csv = fopen('php://temp', 'w+');
        fwrite($csv, $out);
        rewind($csv);
        try {
            same(['Data', 'Título', 'Turma', 'Início', 'Fim', 'Duração (min)'], fgetcsv($csv, 0, ',', '"', ''));
            same(['2026-11-08', "'=Título fictício", 'Jovens, turma A', '09:30', '11:00', '90'], fgetcsv($csv, 0, ',', '"', ''));
            same(['', 'Alegria em Filipenses', '', '09:30', '11:00', '90'], fgetcsv($csv, 0, ',', '"', ''));
            same(false, fgetcsv($csv, 0, ',', '"', ''));
        } finally {
            fclose($csv);
        }
    },
    'series CSV rejects duplicate dates and cannot be combined with insights' => function (): void {
        $body = json_encode([lesson(), lesson()], JSON_THROW_ON_ERROR);
        [$code, $out, $error] = runCli(['-', '--series', '--format=csv'], $body);
        same(2, $code);
        same('', $out);
        truth(str_contains($error, 'Data repetida'), $error);
        truth(!str_contains($error, '2026-11-08'), $error);
        [$code, $out, $error] = runCli(['-', '--series', '--insights', '--summary-only'], $body);
        same(2, $code);
        same('', $out);
        truth(str_contains($error, 'Data repetida') && !str_contains($error, '2026-11-08'), $error);
        [$code, $out, $error] = runCli(['-', '--series', '--insights', '--format=csv'], $body);
        same(2, $code);
        same('', $out);
        truth(str_contains($error, '--insights'), $error);
    },
    'cli supports series with independent lessons' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'ebd');
        try {
            file_put_contents($file, json_encode([
                lesson(), lesson(['data' => '2026-11-15']),
            ], JSON_THROW_ON_ERROR));
            [$code, $out] = runCli([$file, '--series']);
            same(0, $code);
            same(2, json_decode($out, true, 32, JSON_THROW_ON_ERROR)['resumo']['quantidade']);
        } finally {
            unlink($file);
        }
    },
];

$failed = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "[OK] $name\n";
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, "[FAIL] $name: " . $error->getMessage() . "\n");
    }
}
echo sprintf("%d testes; %d falhas\n", count($tests), $failed);
exit($failed === 0 ? 0 : 1);
