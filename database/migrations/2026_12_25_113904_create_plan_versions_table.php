<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('plan_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft');
            $table->string('display_name', 120);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('monthly_price_idr')->nullable();
            $table->unsignedBigInteger('yearly_price_idr')->nullable();
            $table->json('module_codes');
            $table->json('entitlements');
            $table->json('limits');
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->string('cta_label')->default('Pilih paket');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('sellable_at')->nullable();
            $table->unique(['plan_id', 'version']);
            $table->index(['sellable_at', 'sort_order']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_versions');
    }
};
