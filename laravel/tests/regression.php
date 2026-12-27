<?php
declare(strict_types=1);
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

putenv('CACHE_STORE=array');
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
set_exception_handler(function (Throwable $error): void { fwrite(STDERR, (string) $error); exit(1); });
$checks = 0;
function http(string $method, string $uri, int $status, ?string $body = null, ?callable $verify = null, array $server = []) {
    global $kernel, $checks;
    $request = Request::create($uri, $method, [], [], [], $server + ['HTTP_ACCEPT'=>'application/json', 'CONTENT_TYPE'=>'application/json'], $body);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    if ($response->getStatusCode() !== $status || ($verify && !$verify($response))) {
        throw new RuntimeException("$method $uri: expected $status, got ".$response->getStatusCode().' '.$response->getContent());
    }
    $checks++;
    return $response;
}
function payload($response): array { return json_decode($response->getContent(), true, 64, JSON_THROW_ON_ERROR); }

use Ebd\Planner;
use Ebd\SeriesInsights;
$lesson = json_decode(file_get_contents(__DIR__.'/../../examples/aula-completa.json'), true, 64, JSON_THROW_ON_ERROR);
$body = json_encode($lesson, JSON_THROW_ON_ERROR);
http('POST','/api/aulas/planejar',200,$body,fn ($r) => payload($r) === Planner::build($lesson) && str_contains($r->headers->get('Cache-Control'), 'no-store'));
foreach (['markdown','csv','aluno'] as $format) {
    $expected = match ($format) { 'csv'=>Planner::csv(Planner::build($lesson)), 'aluno'=>Planner::studentHandout(Planner::build($lesson)), default=>Planner::markdown(Planner::build($lesson)) };
    http('POST','/api/aulas/planejar?formato='.$format,200,$body,fn ($r) => $r->getContent() === $expected && $r->headers->get('X-Content-Type-Options') === 'nosniff' && str_contains($r->headers->get('Cache-Control'), 'no-store'));
}
$literalLesson = $lesson;
$literalLesson['titulo'] = '![imagem](https://fixture.invalid/p.png)';
$literalLesson['blocos'][0]['titulo'] = '[clique](https://fixture.invalid)';
foreach (['markdown', 'aluno'] as $format) {
    http('POST', '/api/aulas/planejar?formato='.$format, 200,
        json_encode($literalLesson, JSON_THROW_ON_ERROR),
        fn ($r) => str_contains($r->getContent(), '\!\[imagem\]\(')
            && str_contains($r->getContent(), '\[clique\]\(')
            && !str_contains($r->getContent(), '![imagem](')
            && !str_contains($r->getContent(), '[clique]('));
}
foreach (["\u{200B}", "\u{0301}\u{FE0F}", "RESERVADO\u{202E}", "RESERVADO\u{2028}"] as $bad) {
    $invalid = $lesson;
    $invalid['titulo'] = $bad;
    $invalidBody = json_encode($invalid, JSON_THROW_ON_ERROR);
    http('POST','/api/aulas/planejar',422,$invalidBody,
        fn ($r) => !str_contains($r->getContent(), 'RESERVADO'));
    http('POST','/api/series/resumo',422,json_encode(['aulas'=>[$invalid]], JSON_THROW_ON_ERROR),
        fn ($r) => !str_contains($r->getContent(), 'RESERVADO'));
}
$intervalLesson = $lesson;
$intervalLesson['blocos'][0]['tipo'] = 'intervalo';
$intervalLesson['blocos'][0]['referencia'] = 'Referência reservada fictícia';
$intervalBody = json_encode($intervalLesson, JSON_THROW_ON_ERROR);
http('POST','/api/aulas/planejar?formato=aluno',200,$intervalBody,
    fn ($r) => !str_contains($r->getContent(), 'Referência reservada fictícia'));
http('POST','/api/aulas/planejar?formato=markdown',200,$intervalBody,
    fn ($r) => str_contains($r->getContent(), 'Referência reservada fictícia'));
// A malformed or repeated format selector must never fall back to a
// teacher-facing response when the caller was requesting the student version.
foreach ([
    'format=aluno', 'formato=aluno&formato=markdown', 'formato=aluno&%66ormato=json',
    'formato%00=aluno', '%20formato=aluno', 'formato=aluno&', 'formato', 'formato=%ZZ',
    'formato=aluno&' . str_repeat('x', 4096),
] as $query) {
    http('POST', '/api/aulas/planejar?' . $query, 422, $intervalBody,
        fn ($r) => payload($r) === ['erro' => 'Parâmetros de consulta inválidos.']
            && str_contains($r->headers->get('Cache-Control'), 'no-store')
            && !str_contains($r->getContent(), 'Referência reservada fictícia'));
}
http('POST', '/api/aulas/planejar?%66ormato=aluno', 200, $intervalBody,
    fn ($r) => !str_contains($r->getContent(), 'Referência reservada fictícia')
        && str_contains($r->headers->get('Cache-Control'), 'no-store'));
$privateLesson = $lesson;
$privateLesson['titulo'] = 'Título reservado fictício';
$privateLesson['data'] = '2027-01-03';
$privateLesson['blocos'][0]['referencia'] = 'Referência reservada fictícia';
$privateLesson['blocos'][0]['materiais'] = ['Material reservado fictício'];
$privateSeries = json_encode(['aulas' => [$privateLesson]], JSON_THROW_ON_ERROR);
http('POST', '/api/series/resumo?resumo=1', 200, $privateSeries,
    fn ($r) => payload($r) === SeriesInsights::summarize([$privateLesson], true)
        && !str_contains($r->getContent(), 'reservado')
        && !str_contains($r->getContent(), '2027-01-03')
        && str_contains($r->headers->get('Cache-Control'), 'no-store'));
http('POST', '/api/series/resumo?resumo=0', 200, $privateSeries,
    fn ($r) => payload($r) === SeriesInsights::summarize([$privateLesson])
        && str_contains($r->headers->get('Cache-Control'), 'no-store'));
foreach (['resum=1', 'resumo=1&resumo=0', 'resumo[]=1', 'resumo=01', 'resumo=', 'resumo=%ZZ'] as $query) {
    http('POST', '/api/series/resumo?' . $query, 422, $privateSeries,
        fn ($r) => payload($r) === ['erro' => 'Parâmetros de consulta inválidos.']
            && str_contains($r->headers->get('Cache-Control'), 'no-store'));
}
// A reduced projection still validates each lesson rather than counting invalid data.
http('POST', '/api/series/resumo?resumo=1', 422, '{"aulas":[{}]}',
    fn ($r) => str_contains($r->headers->get('Cache-Control'), 'no-store'));
http('POST', '/api/series/resumo?resumo=1', 422,
    json_encode(['aulas' => [$privateLesson, $privateLesson]], JSON_THROW_ON_ERROR),
    fn ($r) => !str_contains($r->getContent(), '2027-01-03')
        && str_contains(payload($r)['erro'], 'Data repetida'));
Cache::store('array')->flush();
http('POST','/api/aulas/planejar?formato[]=csv',422,$body);
http('POST','/api/aulas/planejar?formato=html',422,$body);
http('POST','/api/aulas/planejar',415,$body,fn ($r) => str_contains($r->headers->get('Cache-Control'), 'no-store'),['CONTENT_TYPE'=>'text/plain']);
http('POST','/api/aulas/planejar',422,'[]');
http('POST','/api/series/resumo',200,json_encode(['aulas'=>[$lesson]], JSON_THROW_ON_ERROR),fn ($r) => payload($r) === SeriesInsights::summarize([$lesson]));
$civilA = $lesson;
$civilA['data'] = '2011-12-30';
$civilB = $lesson;
$civilB['data'] = '2011-12-31';
$timezone = date_default_timezone_get();
try {
    date_default_timezone_set('Pacific/Apia');
    http('POST','/api/series/resumo',200,json_encode(['aulas'=>[$civilA,$civilB]], JSON_THROW_ON_ERROR),
        function ($r) use ($lesson) {
            $report = payload($r);
            $planned = array_sum(array_column($lesson['blocos'], 'minutos'));
            return $report['intervalos_entre_aulas'][0]['dias'] === 1
                && $report['planejamento_por_semana']['2011-W52'] === [
                    'aulas' => 2, 'minutos_totais' => 2 * $lesson['duracao'],
                    'minutos_planejados' => 2 * $planned,
                    'minutos_livres' => 2 * ($lesson['duracao'] - $planned),
                ];
        });
} finally {
    date_default_timezone_set($timezone);
}
http('POST','/api/series/resumo',422,json_encode(['aulas'=>[$lesson,$lesson]], JSON_THROW_ON_ERROR));
http('POST','/api/series/resumo',422,'{"aulas":[]}');
http('POST','/api/series/resumo',422,json_encode(['aulas'=>(object)[0=>$lesson]], JSON_THROW_ON_ERROR));
http('POST','/api/series/resumo',422,json_encode(['aulas'=>[[]]], JSON_THROW_ON_ERROR));
http('POST','/api/series/resumo',413,str_repeat(' ',262145),fn ($r) => str_contains($r->headers->get('Cache-Control'), 'no-store'));
// JSON objects with numeric keys must never be confused with arrays.
foreach (['blocos', 'materiais'] as $field) {
    $invalid = $lesson;
    if ($field === 'blocos') {
        $invalid['blocos'] = (object)$invalid['blocos'];
    } else {
        $invalid['blocos'][0]['materiais'] = (object)['Material fictício'];
    }
    http('POST','/api/aulas/planejar',422,json_encode($invalid, JSON_THROW_ON_ERROR));
    http('POST','/api/series/resumo',422,json_encode(['aulas'=>[$invalid]], JSON_THROW_ON_ERROR));
}
$probe = '/api/aulas/planejar'; $probeStatus = 405;
// GET method rejection does not run route middleware. Probe the POST route below.
Cache::store('array')->flush();
for ($i = 0; $i < 60; $i++) http('POST','/api/aulas/planejar',200,$body);
http('POST','/api/aulas/planejar',429,$body,fn ($r) => $r->headers->has('Retry-After'));
http('GET','/up',200);
http('PUT','/storage/probe',404);
echo "API regression checks passed: $checks\n";
