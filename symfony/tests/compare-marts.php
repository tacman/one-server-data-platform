<?php

// Compare the two producers independently of the HTTP dashboard's three projections.
$root = dirname(__DIR__, 2);
$connect = static fn (string $file) => new PDO('duckdb:'.$file, options: [
    PDO::DUCKDB_ATTR_CONFIG => ['access_mode' => 'READ_ONLY', 'enable_external_access' => 'false'],
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$reference = $connect($root.'/data/serving/marts.duckdb');
$candidate = $connect(dirname(__DIR__).'/var/serving/marts.duckdb');

foreach ([
    'dim_zones' => 'zone_id',
    'fct_daily_zone' => 'trip_date, borough, zone',
    'mart_monthly' => 'month',
    'mart_hourly' => 'weekday, hour',
] as $table => $keys) {
    $schemaQuery = "DESCRIBE $table";
    $schema = $reference->query($schemaQuery)->fetchAll();
    if ($schema !== $candidate->query($schemaQuery)->fetchAll()) {
        throw new RuntimeException("Schema differs for $table");
    }
    $types = array_column($schema, 'column_type', 'column_name');
    $query = "SELECT * FROM $table ORDER BY $keys";
    $left = $reference->query($query);
    $right = $candidate->query($query);
    $count = 0;
    $maxDelta = 0.0;

    while (($expected = $left->fetch()) !== false) {
        $actual = $right->fetch();
        if ($actual === false) {
            throw new RuntimeException("$table is missing rows after row $count");
        }
        ++$count;
        foreach ($expected as $column => $value) {
            if ($value === $actual[$column]) {
                continue;
            }
            if ($types[$column] === 'DOUBLE' && $value !== null && $actual[$column] !== null) {
                $delta = abs($value - $actual[$column]);
                $maxDelta = max($maxDelta, $delta);
                // Parallel aggregation can change the order of floating-point additions.
                if ($delta <= max(1e-10, 1e-12 * abs($value))) {
                    continue;
                }
            }
            throw new RuntimeException(sprintf('%s row %d, %s: expected %s, got %s',
                $table, $count, $column, var_export($value, true), var_export($actual[$column], true)));
        }
    }
    if ($right->fetch() !== false) {
        throw new RuntimeException("$table has extra rows");
    }
    printf("PASS  %-15s %5d rows, %d columns, max absolute delta %.3g\n", $table, $count, count($types), $maxDelta);
}
