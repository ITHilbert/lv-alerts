<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Postfach des Kanals `datenbank`: offene Meldungen, bis ein Empfänger sie abholt. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts_postfach', function (Blueprint $table): void {
            $table->id();
            $table->string('projekt');
            $table->string('umgebung', 50);
            $table->string('quelle', 20);
            $table->string('titel', 500);
            $table->text('text');
            $table->string('fingerabdruck', 191);
            $table->timestamp('zugestellt_am')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['zugestellt_am', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts_postfach');
    }
};
