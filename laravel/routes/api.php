<?php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Ebd\Planner;

Route::post('/aulas/planejar', function (Request $request) {
    if (!$request->isJson()) {
        return response()->json(['erro' => 'Envie application/json.'], 415);
    }
    if (strlen($request->getContent()) > 262144) {
        return response()->json(['erro' => 'Corpo acima de 256 KiB.'], 413);
    }
    try {
        $lesson = json_decode($request->getContent(), true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($lesson) || array_is_list($lesson)) {
            throw new InvalidArgumentException('Envie um objeto de aula.');
        }
        $plan = Planner::build($lesson);
        return response()->json($plan);
    } catch (InvalidArgumentException | JsonException $error) {
        return response()->json(['erro' => $error->getMessage()], 422);
    }
});
