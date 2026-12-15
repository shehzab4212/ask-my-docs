<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MySQL's FULLTEXT index only sees committed rows, so tests that search it
 * cannot run inside a transaction. On MySQL these tests commit their data and
 * empty the tables afterwards; on other databases they use transactions.
 */
trait CommitsForFullTextSearch
{
    use RefreshDatabase;

    /**
     * @return array<int, string|null>
     */
    protected function connectionsToTransact(): array
    {
        return $this->usesFullTextIndex() ? [] : [config('database.default')];
    }

    protected function tearDown(): void
    {
        if (isset($this->app) && $this->usesFullTextIndex()) {
            Schema::withoutForeignKeyConstraints(function (): void {
                foreach (['questions', 'chunks', 'documents'] as $table) {
                    DB::table($table)->truncate();
                }
            });
        }

        parent::tearDown();
    }

    private function usesFullTextIndex(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
}
