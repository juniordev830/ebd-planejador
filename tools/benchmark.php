<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Planner.php';
require_once __DIR__ . '/../src/SeriesInsights.php';
use Ebd\SeriesInsights;
foreach ([1, 10, 52] as $size) {
    $lesson = ['titulo'=>'Fictícia','duracao'=>80,'blocos'=>array_fill(0, 80, ['titulo'=>'Etapa','minutos'=>1])];
    $lessons = array_fill(0, $size, $lesson);
    $times = [];
    for ($i=0; $i<4; $i++) {
        $start = hrtime(true);
        $result = SeriesInsights::summarize($lessons);
        $times[] = (hrtime(true)-$start) / 1_000_000;
    }
    array_shift($times); sort($times);
    printf("%d aulas x 80 blocos: %.3f ms\n", $size, $times[1]);
}
