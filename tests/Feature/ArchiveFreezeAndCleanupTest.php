<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\UpdateSessionActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ArchiveFreezeAndCleanupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->withoutMiddleware(UpdateSessionActivity::class);
    }

    public function test_archive_write_routes_are_blocked_when_frozen(): void
    {
        config(['archive.frozen' => true]);

        $this->actingAs($this->admin)
            ->postJson('/import/history')
            ->assertStatus(403)
            ->assertJsonPath('error', 'archive_frozen');

        $this->actingAs($this->admin)
            ->postJson('/import/smart-sync')
            ->assertStatus(403)
            ->assertJsonPath('error', 'archive_frozen');

        $this->actingAs($this->admin)
            ->postJson('/settings/empty-database', ['confirm' => 'yes'])
            ->assertStatus(403)
            ->assertJsonPath('error', 'archive_frozen');
    }

    public function test_import_and_settings_pages_show_frozen_banner(): void
    {
        config(['archive.frozen' => true]);

        $this->actingAs($this->admin)
            ->get('/import')
            ->assertStatus(200)
            ->assertSee('Pre-Odoo Archive Frozen', false)
            ->assertSee('Part Supersessions (XLSB)', false);

        $this->actingAs($this->admin)
            ->get('/settings')
            ->assertStatus(200)
            ->assertSee('Empty Database Locked', false)
            ->assertDontSee('journal entries', false);
    }

    public function test_removed_a2_sync_routes_return_404(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        $this->postJson('/api/v1/sync/confirm')->assertStatus(404);
        $this->getJson('/api/v1/master/customers')->assertStatus(404);
        $this->actingAs($this->admin)->get('/odoo-export')->assertStatus(404);
        $this->actingAs($this->admin)->post('/admin/settings/odoo/test')->assertStatus(404);
    }

    public function test_health_endpoints_expose_archive_frozen_flag(): void
    {
        $this->getJson('/api/health')
            ->assertStatus(200)
            ->assertJsonPath('archive_frozen', true);

        $this->getJson('/api/health/full')
            ->assertStatus(200)
            ->assertJsonPath('archive_frozen', true)
            ->assertJsonStructure([
                'custom_labour_codes_count',
                'supersessions_count',
                'supersessions_cv_count',
                'supersessions_pc_count',
                'c_codes_count',
                'stock_monthly_balances_count',
                'stock_outbound_lines_count',
            ]);
    }
}
