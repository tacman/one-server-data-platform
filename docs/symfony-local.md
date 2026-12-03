# Run the taxi dashboard with Symfony and DuckDB

PHP can build and serve this dashboard using just the TLC Parquet files, the zone CSV and native PDO DuckDB. The Symfony command reuses the original staging filters and four dbt mart queries. The web app serves a Twig dashboard at `/` and JSON at `/api/dashboard`.

## Run locally

From the repository root with PHP 8.5, Composer and `ext-pdo_duckdb` installed:

~~~sh
composer install --working-dir=symfony
pipeline/fetch.sh 2026-06
php symfony/bin/console taxi:build
cd symfony
APP_ENV=dev symfony server:start --no-tls --port=18765
~~~

The command rebuilds from **all** local monthly Parquet files in `data/raw/`. For each file it keeps pickups within that file’s calendar month. It writes the four aggregate tables into a fresh database and renames it to `symfony/var/serving/marts.duckdb` after the connection closes. A failed build leaves the previously served file available.

Open [the local dashboard](http://127.0.0.1:18765/). The dashboard selects the Symfony-built file when present and otherwise opens the original Python-built `data/serving/marts.duckdb`. Set `TAXI_MARTS_PATH` before starting the web server to select a particular snapshot. Both routes use read-only connections. Production Composer dependencies match [tmdb-php](https://github.com/survos/tmdb-php/tree/45f7822), with one extra development dependency for the profiler.

## Inspect the DuckDB queries

Open the dashboard and click **DuckDB** in the Symfony toolbar. The panel lists the SQL sent to native PDO, elapsed milliseconds for execution and fetching, and the number of rows returned. The same panel is available for JSON requests through the `X-Debug-Token-Link` response header or the [local profiler](http://127.0.0.1:18765/_profiler/). For serving and timing the dashboard without profiling, start the server with `APP_ENV=prod`.

## Compare the two builds

Run [the original pipeline](../README.md#quick-start) over the same months to create its reference database and `site/index.html`. Then run:

~~~sh
php symfony/tests/compare-marts.php
TAXI_MARTS_PATH="$PWD/symfony/var/serving/marts.duckdb" php symfony/tests/compare-report.php
~~~

The first check compares the schema, row count, NULLs and every value in all four marts, in business-key order. For DOUBLE columns it allows an absolute error of `max(1e-10, abs(reference) * 1e-12)` for changes in floating-point aggregation order. The second compares the three dashboard datasets to the Python report, including ranked revenues to the cent, and renders the Twig page.

## One-server measurement

The test used the author's twelve months, **August 2025 through July 2026**, on one Apple M4 Pro machine. All times start with the 12 Parquet files already downloaded. The native builds used four DuckDB threads and a 1,500 MB DuckDB memory limit. The Python pipeline used the local PostgreSQL 19 catalog.

| Build | Elapsed | Memory measurement | Final database |
| --- | ---: | ---: | ---: |
| Native Symfony/PDO on macOS, three full rebuilds | 2.74–3.04 s command wall time (median 2.92 s) | 818 MiB highest process RSS | 3.76 MiB |
| Same Symfony build in an ARM64 Linux container, 2 CPUs and 2 GiB RAM | 4.84 s inside the build command | 634.5 MiB cgroup peak | 3.76 MiB |
| Original Python job on macOS, fresh catalog schema and warehouse | 23.05 s command wall time | 2.08 GiB maximum RSS reported by macOS time, separate from PostgreSQL | 4.26 MiB |

The Linux container had swapping and networking disabled for the run. The Python job includes monthly Iceberg writes, dbt materialization and tests, and static page rendering. The Symfony timer covers direct Parquet-to-marts construction. Its web page renders on request.

The downloads occupied **769.84 MiB**. The Python job wrote **755.28 MiB** of additional Iceberg warehouse files. Both implementations applied the same filters to **47,106,693 in-month trips**, producing **44,495,818 dashboard trips**. The comparison passed for 265 zone rows, 87,857 daily zone rows, 12 monthly rows and 168 hourly rows. The largest observed floating-point difference was about $0.000006. All three dashboard datasets agreed.

To repeat the annual build on a fresh checkout with Bash or zsh:

~~~sh
for month in 2025-{08,09,10,11,12} 2026-{01,02,03,04,05,06,07}; do
    pipeline/fetch.sh "$month" || exit 1
done
time php symfony/bin/console taxi:build
~~~

For the smaller June 2026 check, 62.43 MiB of Parquet yielded 3,647,543 dashboard trips. The Symfony file was 1.26 MiB and the Python file 1.51 MiB. The four marts and all dashboard checks passed for this month independently.
