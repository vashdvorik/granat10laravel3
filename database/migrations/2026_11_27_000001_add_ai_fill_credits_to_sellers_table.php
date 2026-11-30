<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Заполнить с помощью ИИ»: купленные заполнения магазина и сколько бесплатных он уже потратил.
 * Бесплатные выдаются каждому магазину один раз (их число задаёт администратор), поэтому храним
 * только расход: доступно = купленные + max(0, бесплатных − потрачено бесплатных).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sellers', 'ai_fill_credits')) {
            return;
        }

        Schema::table('sellers', function (Blueprint $table): void {
            $table->unsignedInteger('ai_fill_credits')->default(0);
            $table->unsignedSmallInteger('ai_fill_trial_used')->default(0);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sellers', 'ai_fill_credits')) {
            return;
        }

        Schema::table('sellers', function (Blueprint $table): void {
            $table->dropColumn(['ai_fill_credits', 'ai_fill_trial_used']);
        });
    }
};
