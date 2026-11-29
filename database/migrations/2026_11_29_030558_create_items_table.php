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
        Schema::create('items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->string('brand', 120);
            $table->string('name', 160);
            $table->string('category', 60);
            $table->string('color', 60)->nullable();
            $table->string('size', 30)->nullable();
            $table->unsignedInteger('bought_price_cents');
            $table->unsignedInteger('asking_price_cents');
            $table->unsignedInteger('sold_price_cents')->nullable();
            $table->string('status', 10)->default('draft');
            $table->timestamp('sold_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'created_at']);
        });

        // On Supabase, block the public data API (which the browser's anon key can reach).
        // With RLS on and no policies, only this API's direct connection can read or write.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table items enable row level security');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
