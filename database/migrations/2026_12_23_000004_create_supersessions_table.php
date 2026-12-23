<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supersessions', function (Blueprint $table) {
            $table->id();
            $table->string('from_part', 100)->index();
            $table->string('to_part', 100)->index();
            $table->string('code', 50)->nullable()->index();
            $table->string('concat', 255)->nullable();
            $table->integer('qty0')->nullable();
            $table->integer('qty1')->nullable();
            $table->integer('len')->nullable();
            $table->string('validity', 100)->nullable();
            $table->string('source', 100)->nullable();
            $table->string('input', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supersessions');
    }
};
