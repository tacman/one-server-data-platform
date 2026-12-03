<?php

namespace App;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\DataCollector\DataCollector;

final class DuckDbCollector extends DataCollector
{
    private array $queries = [];

    public function record(string $sql, float $milliseconds, ?int $rows): void
    {
        $this->queries[] = ['sql' => $sql, 'ms' => $milliseconds, 'rows' => $rows];
    }

    public function collect(Request $request, Response $response, ?\Throwable $exception = null): void
    {
        $this->data = $this->queries;
        $this->queries = [];
    }

    public function getQueries(): array
    {
        return $this->data;
    }

    public function getName(): string
    {
        return 'duckdb';
    }

    public function reset(): void
    {
        parent::reset();
        $this->queries = [];
    }
}
