<?php

namespace App;

use PDO;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Twig\Environment;

final class Dashboard
{
    public function __construct(
        private readonly Environment $twig,
        private readonly ?DuckDbCollector $collector = null,
    ) {
    }

    public function page(): Response
    {
        $data = $this->readMarts();
        $hours = [];
        foreach ($data['hourly'] as $row) {
            $hours[$row['hour']][$row['weekday']] = $row['trips'];
        }

        return new Response($this->twig->render('dashboard.html.twig', [
            'monthly' => $data['monthly'],
            'hours' => $hours,
            'zones' => $data['zones'],
        ]));
    }

    public function data(): JsonResponse
    {
        return new JsonResponse($this->readMarts());
    }

    private function readMarts(): array
    {
        $file = getenv('TAXI_MARTS_PATH') ?: (is_file(BuildMarts::FILE)
            ? BuildMarts::FILE
            : dirname(__DIR__, 2).'/data/serving/marts.duckdb');
        if (!is_file($file)) {
            throw new ServiceUnavailableHttpException(null, 'Run the taxi pipeline to produce marts.duckdb.');
        }

        $db = new PDO('duckdb:'.$file, options: [
            PDO::DUCKDB_ATTR_CONFIG => [
                'access_mode' => 'READ_ONLY',
                'enable_external_access' => 'false',
                'autoload_known_extensions' => 'false',
                'autoinstall_known_extensions' => 'false',
            ],
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        return [
            'monthly' => $this->select($db, "SELECT strftime(month, '%Y-%m') AS month, trips FROM mart_monthly ORDER BY month"),
            'hourly' => $this->select($db, 'SELECT weekday, hour, trips FROM mart_hourly ORDER BY weekday, hour'),
            'zones' => $this->select($db, 'SELECT zone, sum(revenue) AS revenue FROM fct_daily_zone
                WHERE zone IS NOT NULL GROUP BY zone ORDER BY revenue DESC, zone LIMIT 10'),
        ];
    }

    private function select(PDO $db, string $sql): array
    {
        $start = hrtime(true);
        try {
            $rows = $db->query($sql)->fetchAll();
            return $rows;
        } finally {
            $this->collector?->record($sql, (hrtime(true) - $start) / 1e6, isset($rows) ? count($rows) : null);
        }
    }
}
