<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\UpdateSessionActivity;
use App\Models\CustomLabourCode;
use App\Models\LabourCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomLabourCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'user']);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->withoutMiddleware(UpdateSessionActivity::class);
    }

    public function test_read_only_token_cannot_create_custom_labour_code(): void
    {
        Sanctum::actingAs($this->user, ['read:labour-codes']);

        $this->postJson('/api/v2/labour-codes/custom', [
            'chassis' => 'WDD1680001A123456',
            'code' => 'CUST-01',
            'description' => 'Custom inspection',
            'time_hours' => 1.25,
        ])->assertStatus(403);
    }

    public function test_write_token_creates_custom_code_for_exact_6_char_prefix_and_search_merges_both(): void
    {
        LabourCode::create([
            'model_prefix' => 'WDD168',
            'group_name' => '00 - Maintenance',
            'labour_key' => '000200',
            'code' => '200',
            'description' => 'Official oil service',
            'time_hours' => 1.0,
        ]);

        Sanctum::actingAs($this->user, ['read:labour-codes', 'write:labour-codes']);

        $create = $this->postJson('/api/v2/labour-codes/custom', [
            'chassis' => 'wdd-1680001A999999',
            'code' => 'cust-99',
            'description' => 'Custom bracket fabrication',
            'time_hours' => 2.5,
            'created_by_name' => 'Budi Advisor',
            'odoo_job_card_ref' => 'JC/2026/0042',
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('data.model_prefix', 'WDD168')
            ->assertJsonPath('data.code', 'CUST-99')
            ->assertJsonPath('data.is_custom', true)
            ->assertJsonPath('data.source', 'odoo')
            ->assertJsonPath('data.odoo_job_card_ref', 'JC/2026/0042');

        // Duplicate rejected
        $this->postJson('/api/v2/labour-codes/custom', [
            'chassis' => 'WDD1680001A999999',
            'code' => 'CUST-99',
            'description' => 'Duplicate test',
            'time_hours' => 1.0,
        ])->assertStatus(422)->assertJsonPath('error', 'duplicate_code');

        // Duplicate against official code rejected
        $this->postJson('/api/v2/labour-codes/custom', [
            'chassis' => 'WDD1680001A999999',
            'code' => '200',
            'description' => 'Shadows official',
            'time_hours' => 1.0,
        ])->assertStatus(422)->assertJsonPath('error', 'duplicate_code');

        // Merged API search returns both official and custom
        $search = $this->getJson('/api/v2/labour-codes?chassis=WDD16899999999999');
        $search->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $rows = collect($search->json('data'));
        $this->assertTrue($rows->firstWhere('code', 'CUST-99')['is_custom']);
        $this->assertFalse($rows->firstWhere('code', '200')['is_custom']);

        // Other prefix must NOT see it
        $this->getJson('/api/v2/labour-codes?chassis=WDD1690001A999999')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        // Web API merged search also returns both
        $this->actingAs($this->user)
            ->getJson('/web-api/labour-codes?chassis_number=WDD1680001A111111')
            ->assertStatus(200)
            ->assertJsonPath('total_results', 2)
            ->assertJsonPath('custom_count', 1);

        // Soft-delete via API removes it from search while retaining row
        $customId = (int) $create->json('data.id');
        $this->deleteJson("/api/v2/labour-codes/custom/{$customId}")->assertStatus(200);
        $this->assertSoftDeleted('custom_labour_codes', ['id' => $customId]);

        $this->getJson('/api/v2/labour-codes?chassis=WDD16899999999999')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_web_ui_create_and_admin_delete_custom_code(): void
    {
        $res = $this->actingAs($this->user)->postJson('/web-api/labour-codes/custom', [
            'chassis' => 'WMX1903792A029371',
            'code' => 'WEB-01',
            'description' => 'Web custom job',
            'time_hours' => 0.75,
        ]);
        $res->assertStatus(201);
        $id = (int) $res->json('data.id');

        $this->actingAs($this->user)
            ->deleteJson("/web-api/labour-codes/custom/{$id}")
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->deleteJson("/web-api/labour-codes/custom/{$id}")
            ->assertStatus(200);

        $this->assertNotNull(CustomLabourCode::withTrashed()->find($id)?->deleted_at);
    }
}
