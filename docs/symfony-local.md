# Run the taxi dashboard with Symfony and DuckDB

The original job builds `data/serving/marts.duckdb`. The Symfony app in `symfony/` opens that file read-only with native PDO DuckDB. It serves the same three datasets as [the Python report](../pipeline/report.py), as a Twig dashboard at `/` and as JSON at `/api/dashboard`. A copy of the finished database is sufficient to serve both routes.

## Run locally

From the repository root, with PHP 8.5, Composer, and `ext-pdo_duckdb` installed:

~~~sh
composer install --working-dir=symfony
cd symfony
APP_ENV=dev symfony server:start --no-tls --port=18765
~~~

Open [the local dashboard](http://127.0.0.1:18765/). To serve a copy elsewhere, set `TAXI_MARTS_PATH` to its absolute path before starting the server. Production dependencies and their locked versions match [tmdb-php](https://github.com/survos/tmdb-php/tree/45f7822). The taxi app adds one development dependency, `symfony/web-profiler-bundle`.

## Inspect the DuckDB queries

Open the dashboard and click **DuckDB** in the Symfony toolbar. The panel lists the SQL sent to native PDO, elapsed milliseconds for execution and fetching, and the number of rows returned. The same panel is available for JSON requests through the `X-Debug-Token-Link` response header or the [local profiler](http://127.0.0.1:18765/_profiler/). For serving and timing the dashboard without profiling, start the server with `APP_ENV=prod`.

## Produce the input

If you already have the finished marts file, you can start Symfony immediately. Otherwise use the [original pipeline setup](../README.md) and run a published month. On the configured Linux host, from the root:

~~~sh
./run.sh 2026-06
~~~

This calls the existing [fetch.sh](../pipeline/fetch.sh) for the TLC Parquet download and [job.sh](../pipeline/job.sh) for the ingest, dbt build and reference report. The fetch script expects GNU `stat`. On macOS, run it in a Linux container with `pipeline/` and `data/raw/` mounted at sibling paths, or put Homebrew coreutils’ `libexec/gnubin` on `PATH`. Finish the writer job before opening its output from another process.

## Verify the dashboard

With the Python job's `site/index.html` and corresponding marts file present, run from the root:

~~~sh
php symfony/tests/compare-report.php
~~~

The check issues requests through the Symfony kernel. It compares every monthly and hourly count with the data embedded in the Python report and every ranked zone's revenue to the cent. It also renders the Twig page. Symfony queries only materialized marts, with external file access and extension loading disabled.

On this Mac, the June 2026 reference run used PostgreSQL 19.0 for the Python catalog. Ingest wrote 3,837,231 rows. After the [staging filters](../transform/models/staging/stg_trips.sql), both dashboards reported **3,647,543 trips**. All 168 weekday/hour counts and ten ranked zone revenues matched. JFK Airport led at **$11,488,885.98**.

Using Symfony 8.2.0, PHP-FPM 8.5.13, pdo_duckdb 2.0.1.0 and DuckDB 2.0.1, median local HTTP latency in production mode over 20 sequential requests per route after warm-up was **29.0 ms** for HTML and **28.7 ms** for JSON. These timings cover serving the finished June file. Ingestion and mart construction run separately.

## Where to move the boundary next

PHP now owns the report. The next replaceable step is building the marts into a separate DuckDB file and comparing their results against this reference. Keep the shell downloader for both implementations. The Iceberg writer and the choice of lake format can be evaluated separately.
