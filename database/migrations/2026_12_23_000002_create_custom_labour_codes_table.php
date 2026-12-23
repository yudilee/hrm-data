<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_labour_codes', function (Blueprint $table) {
            $table->id();
            $table->string('model_prefix', 10)->index();
            $table->string('group_name', 255)->default('99 - Custom');
            $table->string('labour_key', 50)->nullable();
            $table->string('code', 100);
            $table->text('description');
            $table->decimal('time_hours', 8, 2)->default(0);
            $table->unsignedBigInteger('created_by_user_id')->nullable()->index();
            $table->string('created_by_name', 150)->nullable();
            $table->string('source', 20)->default('hrm');
            $table->string('odoo_job_card_ref', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['model_prefix', 'code'], 'clc_prefix_code_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_labour_codes');
    }
};
