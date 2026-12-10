<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $connection = config('database.default');
        $driver = config('database.connections.'.$connection.'.driver');
        $database = config('database.connections.'.$connection.'.database');
        $metadata = config('dataset_management.metadata_connection');
        if ($driver !== 'sqlite' || $database !== ':memory:') {
            throw new \RuntimeException('Fail-closed test guard: tests require an explicitly isolated SQLite connection.');
        }
        if ($metadata !== null && $metadata !== '' && $metadata !== $connection) {
            $metadataDriver = config('database.connections.'.$metadata.'.driver');
            if ($metadataDriver !== 'sqlite') throw new \RuntimeException('Fail-closed test guard: dataset metadata connection is not isolated SQLite.');
        }
    }
}
