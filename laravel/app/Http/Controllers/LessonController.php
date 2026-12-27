<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use Ebd\Planner;
use Ebd\SeriesInsights;
use Illuminate\Http\Request;

final class LessonController
{
    public function plan(Request $request)
    {
        return $this->withPayload($request, function (\stdClass $document) use ($request) {
            $format = self::queryChoice($request, 'formato', 'json', ['json', 'markdown', 'csv', 'aluno']);
            $plan = Planner::build(Planner::jsonLesson($document));
            if ($format === 'json') return response()->json($plan);
            $body = match ($format) {
                'csv' => Planner::csv($plan),
                'aluno' => Planner::studentHandout($plan),
                default => Planner::markdown($plan),
            };
            return response($body, 200, [
                'Content-Type' => ($format === 'csv' ? 'text/csv' : 'text/markdown') . '; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="aula.' . ($format === 'csv' ? 'csv' : 'md') . '"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        });
    }

    public function series(Request $request)
    {
        return $this->withPayload($request, function (\stdClass $document) use ($request) {
            $summaryOnly = self::queryChoice($request, 'resumo', '0', ['0', '1']) === '1';
            $lessons = $document->aulas ?? null;
            if (!is_array($lessons)) throw new \InvalidArgumentException('Informe a lista aulas.');
            foreach ($lessons as $lesson) {
                if (!$lesson instanceof \stdClass) throw new \InvalidArgumentException('Cada aula deve ser um objeto JSON.');
            }
            $lessons = array_map([Planner::class, 'jsonLesson'], $lessons);
            return response()->json(SeriesInsights::summarize($lessons, $summaryOnly));
        });
    }

    /** Both endpoints permit at most one explicit scalar query selector.
     * Inspect the original query: PHP may discard duplicate keys or normalize
     * malformed names before the request query bag is populated. A typo must
     * not silently choose the more detailed default projection.
     */
    private static function queryChoice(Request $request, string $name, string $default, array $choices): string
    {
        $raw = $request->server->get('QUERY_STRING', '');
        if ($raw === '') return $default;
        if (!is_string($raw) || strlen($raw) > 4096 || str_contains($raw, '&') ||
            preg_match('/%(?![0-9A-Fa-f]{2})/', $raw)) {
            throw new \InvalidArgumentException('Parâmetros de consulta inválidos.');
        }
        $parts = explode('=', $raw, 2);
        if (count($parts) !== 2 || urldecode($parts[0]) !== $name ||
            !in_array($value = urldecode($parts[1]), $choices, true)) {
            throw new \InvalidArgumentException('Parâmetros de consulta inválidos.');
        }
        return $value;
    }

    private function withPayload(Request $request, callable $action)
    {
        if (!$request->isJson()) {
            $response = response()->json(['erro' => 'Envie application/json.'], 415);
        } elseif (strlen($request->getContent()) > 262144) {
            $response = response()->json(['erro' => 'Corpo acima de 256 KiB.'], 413);
        } else {
            try {
                $payload = json_decode($request->getContent(), false, 64, JSON_THROW_ON_ERROR);
                if (!$payload instanceof \stdClass) throw new \InvalidArgumentException('Envie um objeto JSON.');
                $response = $action($payload);
            } catch (\InvalidArgumentException | \JsonException $error) {
                $response = response()->json(['erro' => $error->getMessage()], 422);
            }
        }
        // The caller's lesson data may contain private notes. Neither the
        // full plan nor a reduced projection belongs in intermediary caches.
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
