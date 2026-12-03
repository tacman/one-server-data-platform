<?php

use App\Kernel;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__).'/vendor/autoload.php';

// Use the report the reference job actually rendered as an independent fixture.
$html = file_get_contents(dirname(__DIR__, 2).'/site/index.html');
preg_match_all('/vegaEmbed\("#c\d+", (.*?)\);<\/script>/s', $html, $matches);
$charts = [];
foreach ($matches[1] as $spec) {
    $chart = json_decode($spec, true, flags: JSON_THROW_ON_ERROR);
    $charts[$chart['title']] = $chart['data']['values'];
}

$kernel = new Kernel('test', false);
$request = Request::create('/api/dashboard');
$response = $kernel->handle($request, catch: false);
$kernel->terminate($request, $response);
if (!$response->isOk()) {
    throw new RuntimeException('The Symfony dashboard endpoint failed.');
}
$data = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);

foreach ([
    'monthly' => 'Trips per month',
    'hourly' => 'Trips by hour and weekday',
    'zones' => 'Top 10 pickup zones by revenue',
] as $key => $title) {
    $expected = $charts[$title] ?? throw new RuntimeException("Missing reference chart: $title");
    $actual = $data[$key];
    if ($key === 'monthly') {
        usort($expected, fn ($a, $b) => $a['month'] <=> $b['month']);
    } elseif ($key === 'hourly') {
        usort($expected, fn ($a, $b) => [$a['weekday'], $a['hour']] <=> [$b['weekday'], $b['hour']]);
    } else {
        // The source sums floating-point amounts. Compare the displayed currency to cents.
        $zoneAndCents = fn ($row) => [$row['zone'], (int) round($row['revenue'] * 100)];
        $expected = array_map($zoneAndCents, $expected);
        $actual = array_map($zoneAndCents, $actual);
    }
    if ($actual !== $expected) {
        throw new RuntimeException("Different data for $title");
    }
    printf("PASS  %s (%d rows)\n", $title, count($actual));
}

$request = Request::create('/');
$response = $kernel->handle($request, catch: false);
$kernel->terminate($request, $response);
if (!$response->isOk() || !str_contains($response->getContent(), 'Trips by hour and weekday')) {
    throw new RuntimeException('The Twig dashboard failed to render.');
}
echo "PASS  Symfony dashboard renders\n";
