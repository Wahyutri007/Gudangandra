<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');
        $database = $app['config']->get('database.connections.'.$connection.'.database');
        if ($connection === 'sqlite' && $database !== ':memory:') throw new \RuntimeException('Tests require SQLite :memory:.');
        if ($connection !== 'sqlite' && !preg_match('/_(test|qa)$/D', (string) $database)) throw new \RuntimeException('Tests refuse any database without a _test or _qa suffix.');
        return $app;
    }
}
