<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            // Same value as the Supabase Auth user id (auth.users.id).
            $table->uuid('id')->primary();
            $table->string('display_name', 80)->nullable();
            $table->char('currency', 3)->default('PHP');
            $table->timestamps();
        });

        // On Supabase, block the public data API (which the browser's anon key can reach).
        // With RLS on and no policies, only this API's direct connection can read or write.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table profiles enable row level security');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
