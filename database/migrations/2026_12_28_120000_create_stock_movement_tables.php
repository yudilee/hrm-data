<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_monthly_balances', function (Blueprint $table) {
            $table->id();
            $table->string('source', 40)->comment('DMS source, e.g. HRMSBY PC');
            $table->string('period', 7)->comment('YYYY-MM from etstYYMM.dbf');
            $table->string('warehouse', 10)->default('')->comment('DMS AL gudang');
            $table->string('part_code', 80);
            $table->string('description', 255)->nullable();
            $table->decimal('qty', 16, 3)->default(0);
            $table->decimal('sale_price', 18, 2)->default(0);
            $table->decimal('cost_price', 18, 4)->default(0);
            $table->string('line_class', 10)->nullable();

            $table->unique(['source', 'period', 'warehouse', 'part_code'], 'stock_monthly_balance_unique');
            $table->index(['source', 'period', 'warehouse'], 'stock_monthly_balance_lookup');
            $table->index('part_code', 'stock_monthly_balance_part');
        });

        Schema::create('stock_outbound_lines', function (Blueprint $table) {
            $table->id();
            $table->string('source', 40);
            $table->string('invoice_no', 30)->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('doc_date')->nullable()->comment('DVCHR document date');
            $table->string('period', 7)->nullable()->comment('YYYY-MM from COALESCE(doc_date, invoice_date)');
            $table->string('job_no', 20)->nullable()->comment('CJOBN WIP');
            $table->string('voucher_no', 30)->nullable()->comment('CVCHR voucher');
            $table->string('part_code', 80);
            $table->string('description', 255)->nullable();
            $table->decimal('qty', 16, 3)->default(0);
            $table->decimal('price_unit', 18, 2)->default(0);
            $table->decimal('discount', 8, 2)->default(0);
            $table->decimal('fifo_cost', 18, 2)->default(0)->comment('AFIFO total FIFO cost');

            $table->index(['source', 'period'], 'stock_outbound_period_idx');
            $table->index(['source', 'part_code', 'period'], 'stock_outbound_part_period_idx');
            $table->index(['source', 'doc_date'], 'stock_outbound_date_idx');
            $table->index(['source', 'part_code'], 'stock_outbound_part_idx');
            $table->index(['source', 'invoice_no'], 'stock_outbound_invoice_idx');
            $table->index(['source', 'job_no'], 'stock_outbound_job_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_outbound_lines');
        Schema::dropIfExists('stock_monthly_balances');
    }
};
