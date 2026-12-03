<?php

namespace App;

use PDO;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'taxi:build', description: 'Rebuild the four serving marts from every locally fetched TLC month')]
final class BuildMarts extends Command
{
    public const FILE = __DIR__.'/../var/serving/marts.duckdb';

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $root = dirname(__DIR__, 2);
        $files = glob($root.'/data/raw/yellow_tripdata_????-??.parquet');
        if (!$files) {
            throw new RuntimeException('Fetch a month with pipeline/fetch.sh YYYY-MM first.');
        }

        $directory = dirname(self::FILE);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException("Cannot create $directory");
        }

        $working = $directory.'/build-'.bin2hex(random_bytes(8)).'.duckdb';
        $start = hrtime(true);
        try {
            $this->build($working, $root, $files);
            if (!rename($working, self::FILE)) {
                throw new RuntimeException('Cannot publish the finished marts');
            }
        } finally {
            foreach ([$working, $working.'.wal'] as $scratch) {
                if (is_file($scratch)) {
                    unlink($scratch);
                }
            }
        }
        $output->writeln(sprintf('%d monthly file(s) → %s (%d bytes, %.2f s)',
            count($files), realpath(self::FILE), filesize(self::FILE), (hrtime(true) - $start) / 1e9));
        return Command::SUCCESS;
    }

    private function build(string $working, string $root, array $files): void
    {
        $db = new PDO('duckdb:'.$working, options: [PDO::DUCKDB_ATTR_CONFIG => [
            'threads' => '4',
            'memory_limit' => getenv('DUCKDB_MEMORY_LIMIT') ?: '1500MB',
            'max_temp_directory_size' => '20GB',
        ]]);

        $scans = [];
        foreach ($files as $file) {
            if (!preg_match('/^yellow_tripdata_(\d{4}-(?:0[1-9]|1[012]))\.parquet$/D', basename($file), $match)) {
                throw new RuntimeException("Invalid monthly filename: $file");
            }
            $monthStart = "TIMESTAMP '$match[1]-01'";
            $scans[] = 'SELECT * FROM read_parquet('.$db->quote($file).")
                WHERE tpep_pickup_datetime >= $monthStart
                  AND tpep_pickup_datetime < $monthStart + INTERVAL '1 month'";
        }
        $db->exec('CREATE TEMP VIEW monthly_files AS '.implode(' UNION ALL BY NAME ', $scans));
        $db->exec('CREATE TEMP VIEW normalized AS '.file_get_contents(dirname(__DIR__).'/sql/normalize.sql'));

        $models = $root.'/transform/models';
        $staging = file_get_contents($models.'/staging/stg_trips.sql');
        $staging = str_replace('iceberg_scan(\'{{ var("trips_metadata") }}\')', 'normalized', $staging);
        $db->exec('CREATE TEMP VIEW stg_trips AS '.$staging);

        $seed = $db->quote($root.'/transform/seeds/taxi_zone_lookup.csv');
        $db->exec("CREATE TEMP VIEW taxi_zone_lookup AS SELECT * FROM read_csv($seed, header = true,
            columns = {'LocationID': 'INTEGER', 'Borough': 'VARCHAR', 'Zone': 'VARCHAR', 'service_zone': 'VARCHAR'})");

        foreach (['dim_zones', 'fct_daily_zone', 'mart_monthly', 'mart_hourly'] as $table) {
            $model = file_get_contents("$models/marts/$table.sql");
            $sql = preg_replace("/{{ ref\('([a-z_]+)'\) }}/", '$1', $model);
            $db->exec("CREATE TABLE $table AS ".$sql);
        }
    }
}
