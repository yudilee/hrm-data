<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\UpdateSessionActivity;
use App\Models\CCode;
use App\Models\Supersession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupersessionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin']);
        $this->withoutMiddleware(UpdateSessionActivity::class);

        CCode::create(['code' => '21', 'description' => 'Two-way', 'status_description' => 'Two-way interchangeable']);
        CCode::create(['code' => '11', 'description' => 'One-way', 'status_description' => 'One-way forward supersede']);

        // Chain: A100 -> A200 (2-way) -> A300 (1-way)
        Supersession::create(['from_part' => 'A100000', 'to_part' => 'A200000', 'code' => '21', 'qty0' => 1, 'qty1' => 1]);
        Supersession::create(['from_part' => 'A200000', 'to_part' => 'A300000', 'code' => '11', 'qty0' => 1, 'qty1' => 2]);
        // Cycle safety: C1 -> C2 -> C1
        Supersession::create(['from_part' => 'CYC0001', 'to_part' => 'CYC0002', 'code' => '21', 'qty0' => 1, 'qty1' => 1]);
        Supersession::create(['from_part' => 'CYC0002', 'to_part' => 'CYC0001', 'code' => '21', 'qty0' => 1, 'qty1' => 1]);
        // Prefix normalization case: stored without leading Q/X
        Supersession::create(['from_part' => 'Q2100214', 'to_part' => 'Q2100259', 'code' => '21', 'qty0' => 1, 'qty1' => 1]);
    }

    public function test_api_returns_full_family_and_stops_on_cycles(): void
    {
        Sanctum::actingAs($this->user, ['read:supersessions']);

        $res = $this->getJson('/api/v2/supersessions/A200000');
        $res->assertStatus(200)
            ->assertJsonPath('data.latest_pn', 'A300000')
            ->assertJsonPath('data.is_latest', false)
            ->assertJsonPath('data.predecessors.0', 'A100000')
            ->assertHeader('Cache-Control', 'max-age=3600, private');

        $family = collect($res->json('data.family'));
        $this->assertEquals(3, $family->count());
        $this->assertTrue($family->firstWhere('part', 'A100000')['can_substitute_for_stock']);

        // Cycle terminates cleanly without infinite loop
        $cycle = $this->getJson('/api/v2/supersessions/CYC0001');
        $cycle->assertStatus(200)
            ->assertJsonPath('data.found', true);
        $this->assertLessThanOrEqual(2, count($cycle->json('data.chain')));

        // Odoo X-prefix normalization matches Q2100214
        $prefixed = $this->getJson('/api/v2/supersessions/XQ2100214');
        $prefixed->assertStatus(200)
            ->assertJsonPath('data.matched_as', 'prefix_normalized')
            ->assertJsonPath('data.resolved_pn', 'Q2100214')
            ->assertJsonPath('data.latest_pn', 'Q2100259');
    }

    public function test_batch_and_autocomplete_api_and_web_view(): void
    {
        Sanctum::actingAs($this->user, ['read:supersessions']);

        $this->postJson('/api/v2/supersessions/batch', [
            'part_numbers' => ['A100000', 'NOTEXIST99'],
        ])
            ->assertStatus(200)
            ->assertJsonPath('count', 2)
            ->assertJsonPath('data.0.latest_pn', 'A300000')
            ->assertJsonPath('data.1.found', false);

        $this->getJson('/api/v2/supersessions/autocomplete?q=A1')
            ->assertStatus(200)
            ->assertJsonPath('data.0', 'A100000');

        $this->actingAs($this->user)
            ->get('/supersessions/search?part_number=A100000')
            ->assertStatus(200)
            ->assertSee('A300000', false)
            ->assertSee('Part Supersession Lookup', false);
    }

    public function test_token_without_read_supersessions_ability_is_forbidden(): void
    {
        Sanctum::actingAs($this->user, ['read:labour-codes']);

        $this->getJson('/api/v2/supersessions/A100000')->assertStatus(403);
    }
}
