<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Laravel's own tables (users, sessions, cache, jobs, migrations…) are created without row-level
 * security. On Supabase, the public data API answers anyone holding the browser's publishable key,
 * so every table in this schema gets RLS with no policies: only this API's direct connection can
 * read or write. Tables added later must enable RLS in their own migration.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $tables = DB::select('select tablename from pg_tables where schemaname = current_schema()');

        foreach ($tables as $table) {
            DB::statement(sprintf('alter table %s enable row level security', DB::getQueryGrammar()->wrapTable($table->tablename)));
        }
    }

    /**
     * Reverse the migrations. RLS stays on: switching it off would expose the tables.
     */
    public function down(): void
    {
        //
    }
};
