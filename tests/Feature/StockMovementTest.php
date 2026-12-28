<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\UpdateSessionActivity;
use App\Models\StockMonthlyBalance;
use App\Models\StockOutboundLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockMovementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin']);
        $this->withoutMiddleware(UpdateSessionActivity::class);
    }

    private function seedStock(): void
    {
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-09', 'warehouse' => 'B',
            'part_code' => 'P-001', 'description' => 'BRAKE PAD', 'qty' => 10,
            'sale_price' => 1500, 'cost_price' => 1000,
        ]);
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-09', 'warehouse' => 'B',
            'part_code' => 'P-002', 'description' => 'OIL FILTER', 'qty' => 5,
            'sale_price' => 800, 'cost_price' => 500,
        ]);
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-10', 'warehouse' => 'B',
            'part_code' => 'P-001', 'description' => 'BRAKE PAD', 'qty' => 7,
            'sale_price' => 1500, 'cost_price' => 1000,
        ]);
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-10', 'warehouse' => 'B',
            'part_code' => 'P-002', 'description' => 'OIL FILTER', 'qty' => 9,
            'sale_price' => 800, 'cost_price' => 500,
        ]);
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-10', 'warehouse' => 'A',
            'part_code' => 'P-003', 'description' => 'SEALING RING', 'qty' => 2,
            'sale_price' => 3000, 'cost_price' => 2000,
        ]);

        StockOutboundLine::create([
            'source' => 'HRMSBY PC', 'invoice_no' => 'INV-100', 'invoice_date' => '2026-10-15',
            'doc_date' => '2026-10-15', 'job_no' => 'WIP-77', 'voucher_no' => 'V-77',
            'part_code' => 'P-001', 'description' => 'BRAKE PAD', 'qty' => 3,
            'price_unit' => 1500, 'discount' => 10, 'fifo_cost' => 3000,
        ]);
        StockOutboundLine::create([
            'source' => 'HRMSBY PC', 'invoice_no' => 'INV-099', 'invoice_date' => '2026-09-30',
            'doc_date' => '2026-09-30', 'job_no' => 'WIP-66', 'voucher_no' => 'V-66',
            'part_code' => 'P-001', 'description' => 'BRAKE PAD', 'qty' => 1,
            'price_unit' => 1500, 'discount' => 0, 'fifo_cost' => 1000,
        ]);
    }

    public function test_stock_movement_requires_login(): void
    {
        $this->get('/stock-movement')->assertRedirect('/login');
    }

    public function test_stock_movement_page_shows_empty_state_without_archive(): void
    {
        $response = $this->actingAs($this->user)->get('/stock-movement');

        $response->assertStatus(200)
            ->assertSee('No stock archive data imported yet')
            ->assertSee('Stock Movement');
    }

    public function test_stock_movement_page_lists_opening_movement_closing_and_summary(): void
    {
        $this->seedStock();

        $response = $this->actingAs($this->user)->get('/stock-movement?source=HRMSBY+PC&period=2026-10&warehouse=B');

        $response->assertStatus(200)
            ->assertSee('Monthly Stock Movement')
            ->assertSee('P-001')
            ->assertSee('BRAKE PAD')
            ->assertSee('P-002')
            ->assertDontSee('P-003')
            ->assertSee('-3,00')
            ->assertSee('+4,00')
            ->assertSee('7,00')
            ->assertSee('9,00')
            ->assertSee('Rp 11.500')
            ->assertSee('16,00');
    }

    public function test_stock_movement_search_and_warehouse_filters(): void
    {
        $this->seedStock();

        $this->actingAs($this->user)
            ->get('/stock-movement?source=HRMSBY+PC&period=2026-10&search=BRAKE')
            ->assertStatus(200)
            ->assertSee('P-001')
            ->assertDontSee('P-002');

        $this->actingAs($this->user)
            ->get('/stock-movement?source=HRMSBY+PC&period=2026-10&warehouse=A')
            ->assertStatus(200)
            ->assertSee('P-003')
            ->assertDontSee('P-001');
    }

    public function test_stock_movement_part_detail_shows_outbound_and_history(): void
    {
        $this->seedStock();

        $url = route('stock-movement.part', [
            'source' => 'HRMSBY PC', 'period' => '2026-10', 'warehouse' => 'B', 'part_code' => 'P-001',
        ]);

        $response = $this->actingAs($this->user)->get($url);

        $response->assertStatus(200)
            ->assertSee('Outbound Documents')
            ->assertSee('INV-100')
            ->assertSee('WIP-77')
            ->assertSee('4.050')
            ->assertSee('3.000')
            ->assertDontSee('INV-099')
            ->assertSee('Monthly Balance History')
            ->assertSee('Sep 2026')
            ->assertSee('Oct 2026');
    }

    public function test_dashboard_navigation_contains_stock_movement_menu(): void
    {
        $this->actingAs($this->user)->get('/')
            ->assertStatus(200)
            ->assertSee(route('stock-movement.index'), false)
            ->assertSee('Stock Movement');
    }

    public function test_sold_out_part_remains_visible_in_index_and_detail(): void
    {
        // P-SOLD has 10 in Sep 2026 and sells out (no row) in Oct 2026.
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-09', 'warehouse' => 'B',
            'part_code' => 'P-SOLD', 'description' => 'GASKET SOLD OUT', 'qty' => 10,
            'sale_price' => 2000, 'cost_price' => 1000,
        ]);
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-10', 'warehouse' => 'B',
            'part_code' => 'P-ACTIVE', 'description' => 'ACTIVE FILTER', 'qty' => 3,
            'sale_price' => 1000, 'cost_price' => 500,
        ]);
        StockOutboundLine::create([
            'source' => 'HRMSBY PC', 'invoice_no' => 'INV-SOLD', 'invoice_date' => '2026-10-12',
            'doc_date' => '2026-10-12', 'job_no' => 'WIP-88', 'voucher_no' => 'V-88',
            'part_code' => 'P-SOLD', 'description' => 'GASKET SOLD OUT', 'qty' => 10,
            'price_unit' => 2000, 'discount' => 0, 'fifo_cost' => 10000,
        ]);

        // Index in Oct 2026 must still list P-SOLD with Opening 10, Movement -10, Closing 0, and Parts Listed = 2.
        $this->actingAs($this->user)
            ->get('/stock-movement?source=HRMSBY+PC&period=2026-10&warehouse=B')
            ->assertStatus(200)
            ->assertSee('P-SOLD')
            ->assertSee('GASKET SOLD OUT')
            ->assertSee('P-ACTIVE')
            ->assertSee('10,00')
            ->assertSee('-10,00')
            ->assertSee('0,00')
            ->assertSee('Rp 1.500');

        // Detail page in Oct 2026 must show Opening 10, Movement -10, Closing 0 and INV-SOLD.
        $detailUrl = route('stock-movement.part', [
            'source' => 'HRMSBY PC', 'period' => '2026-10', 'warehouse' => 'B', 'part_code' => 'P-SOLD',
        ]);
        $this->actingAs($this->user)->get($detailUrl)
            ->assertStatus(200)
            ->assertSee('Oct 2026')
            ->assertSee('10,00')
            ->assertSee('-10,00')
            ->assertSee('0,00')
            ->assertSee('INV-SOLD')
            ->assertSee('Gudang AL');
    }

    public function test_part_detail_opening_uses_immediate_previous_period_across_zero_gap(): void
    {
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-06', 'warehouse' => 'B',
            'part_code' => 'P-GAP', 'description' => 'GAP PART', 'qty' => 5,
            'sale_price' => 1000, 'cost_price' => 600,
        ]);
        // Another part keeps 2026-07 as an imported period while P-GAP is absent (qty = 0).
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-07', 'warehouse' => 'B',
            'part_code' => 'P-OTHER', 'description' => 'OTHER PART', 'qty' => 1,
            'sale_price' => 1000, 'cost_price' => 500,
        ]);
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-08', 'warehouse' => 'B',
            'part_code' => 'P-GAP', 'description' => 'GAP PART', 'qty' => 8,
            'sale_price' => 1000, 'cost_price' => 600,
        ]);

        $url = route('stock-movement.part', [
            'source' => 'HRMSBY PC', 'period' => '2026-08', 'warehouse' => 'B', 'part_code' => 'P-GAP',
        ]);

        $response = $this->actingAs($this->user)->get($url)->assertStatus(200);
        $selected = $response->viewData('selected');
        $this->assertSame(0.0, $selected['opening_qty']);
        $this->assertSame(8.0, $selected['closing_qty']);
        $this->assertSame(8.0, $selected['movement_qty']);

        $historyByPeriod = collect($response->viewData('historyRows'))->keyBy('period');
        $this->assertSame(5.0, $historyByPeriod['2026-07']['opening_qty']);
        $this->assertSame(0.0, $historyByPeriod['2026-07']['closing_qty']);
        $this->assertSame(-5.0, $historyByPeriod['2026-07']['movement_qty']);
    }

    public function test_outbound_period_uses_doc_date_before_invoice_date(): void
    {
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-09', 'warehouse' => 'B',
            'part_code' => 'P-DATE', 'description' => 'DATE TEST PART', 'qty' => 5,
            'sale_price' => 1000, 'cost_price' => 500,
        ]);
        StockMonthlyBalance::create([
            'source' => 'HRMSBY PC', 'period' => '2026-10', 'warehouse' => 'B',
            'part_code' => 'P-DATE', 'description' => 'DATE TEST PART', 'qty' => 4,
            'sale_price' => 1000, 'cost_price' => 500,
        ]);
        $line = StockOutboundLine::create([
            'source' => 'HRMSBY PC', 'invoice_no' => 'INV-CROSS', 'invoice_date' => '2026-09-30',
            'doc_date' => '2026-10-02', 'job_no' => 'WIP-11', 'voucher_no' => 'V-11',
            'part_code' => 'P-DATE', 'description' => 'DATE TEST PART', 'qty' => 1,
            'price_unit' => 1000, 'discount' => 0, 'fifo_cost' => 500,
        ]);

        $this->assertSame('2026-10', $line->period);

        $this->actingAs($this->user)->get(route('stock-movement.part', [
            'source' => 'HRMSBY PC', 'period' => '2026-10', 'warehouse' => 'B', 'part_code' => 'P-DATE',
        ]))->assertStatus(200)->assertSee('INV-CROSS');

        $this->actingAs($this->user)->get(route('stock-movement.part', [
            'source' => 'HRMSBY PC', 'period' => '2026-09', 'warehouse' => 'B', 'part_code' => 'P-DATE',
        ]))->assertStatus(200)->assertDontSee('INV-CROSS');
    }
}
