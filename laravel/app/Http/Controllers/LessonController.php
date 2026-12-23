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
        return $this->withPayload($request, function (array $payload) use ($request) {
            $format = $request->query('formato', 'json');
            if (!is_string($format) || !in_array($format, ['json', 'markdown', 'csv', 'aluno'], true)) {
                throw new \InvalidArgumentException('Formato inválido.');
            }
            $plan = Planner::build($payload);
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
        return $this->withPayload($request, function (array $payload, \stdClass $document) {
            $lessons = $document->aulas ?? null;
            if (!is_array($lessons)) throw new \InvalidArgumentException('Informe a lista aulas.');
            foreach ($lessons as $lesson) {
                if (!$lesson instanceof \stdClass) throw new \InvalidArgumentException('Cada aula deve ser um objeto JSON.');
            }
            $lessons = $payload['aulas'];
            return response()->json(SeriesInsights::summarize($lessons));
        });
    }

    private function withPayload(Request $request, callable $action)
    {
        if (!$request->isJson()) return response()->json(['erro' => 'Envie application/json.'], 415);
        if (strlen($request->getContent()) > 262144) return response()->json(['erro' => 'Corpo acima de 256 KiB.'], 413);
        try {
            $payload = json_decode($request->getContent(), false, 64, JSON_THROW_ON_ERROR);
            if (!$payload instanceof \stdClass) throw new \InvalidArgumentException('Envie um objeto JSON.');
            return $action(json_decode($request->getContent(), true, 64, JSON_THROW_ON_ERROR), $payload);
        } catch (\InvalidArgumentException | \JsonException $error) {
            return response()->json(['erro' => $error->getMessage()], 422);
        }
    }
}
