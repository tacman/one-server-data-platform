# Run Symfony beside the Python taxi pipeline

**First result:** one Symfony console command reads the same committed Iceberg snapshot as dbt, calculates trips and revenue per month, and prints the answers and elapsed time. Python keeps running the complete reference pipeline. All new PHP code goes in `symfony/`, with the exact composer.json and composer.lock from [tmdb-php](https://github.com/survos/tmdb-php/tree/45f7822).

## 1. Get a reference result

Run [the existing job](../pipeline/job.sh) for one published month, such as June 2026. Keep its fetcher, Polars/PyIceberg writer, PostgreSQL catalog, dbt models, zone CSV and report. The local comparison uses one PostgreSQL 19 catalog for both sides. Point the Python job at a dedicated database on the existing `survos_postgres19` through a local Compose override and leave upstream's PostgreSQL 17 service definition available for reproducing the original setup. Keep the password in local configuration.

Capture the exact `metadata_location` that the job passes to dbt, the raw-file checksum, and the rows from `mart_monthly`. The warehouse contains absolute file paths. Give the PHP runner read access to the same data at the same path as Python (`/platform/data` in the upstream container). Leave the upstream marts file and site to their existing writer.

## 2. Run the same query from PHP

Proposed entry point, from the sibling directory:

~~~sh
php bin/console taxi:monthly --metadata="$METADATA_LOCATION"
~~~

Use native PDO DuckDB to load the Iceberg extension and query `iceberg_scan` at that explicit metadata location. Apply the exact [staging filters](../transform/models/staging/stg_trips.sql) and [monthly aggregation](../transform/models/marts/mart_monthly.sql). Return all six monthly columns, plus a separate elapsed-time measurement. Keep the scan, grouping and sums in DuckDB. PHP receives one result row per month. This first command needs neither its own ingestion nor its own copy of the trip rows.

Compare counts exactly and numeric aggregates at a declared floating-point tolerance. Then run the same command for the author's 12-month interval. Record first and repeat query times on the same snapshot. Compare equivalent queries on the same machine and keep ingest, dbt startup and report rendering separate from query time. Use matching DuckDB thread, memory and spill limits for both runs.

## 3. Decide after measuring

If the monthly result agrees, add the zone dimension, daily zone fact and hourly mart in `symfony/var/marts.duckdb`. Reuse the source SQL and its six tests. Compare the three dashboard datasets to the Python outputs. A Twig page or a PHP ingestion experiment can follow if either answers a question the comparison raises.

The author's published baseline is **47,106,693 trips**, 770 MB of raw Parquet and 35.4 seconds for the full backfill from downloaded files to dashboard on their machine. Those are reference numbers. The local taxi pipeline has yet to be timed. [Upstream measurements](../README.md#measured-numbers)

**Verified locally:** PostgreSQL 19.0 is running on port 5432. PHP 8.5.13 exposes both PDO drivers. Its native DuckDB 2.0.1 engine loaded `iceberg`, `avro` and `httpfs` in an isolated extension directory. The Symfony dependencies resolve to the same lockfile used for the TMDB app.
