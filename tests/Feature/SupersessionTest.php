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

    public function test_pc_branching_and_mutual_cliques_do_not_ping_pong(): void
    {
        CCode::create(['code' => 'C21', 'description' => 'Alternative', 'status_description' => 'Alternative Available']);
        CCode::create(['code' => 'C22', 'description' => 'Replaced', 'status_description' => 'Replaced']);

        // PC branching family: A2701800009 -> A2701800109 (C22) and A270180010995 (C21),
        // with mutual C21 between A2701800109 <-> A270180010995.
        Supersession::create(['from_part' => 'A2701800009', 'to_part' => 'A2701800109', 'code' => 'C22', 'qty0' => 1, 'qty1' => 1, 'source' => 'IIDI_PC', 'concat' => 'FILTER ELEMENT']);
        Supersession::create(['from_part' => 'A2701800009', 'to_part' => 'A270180010995', 'code' => 'C21', 'qty0' => 1, 'qty1' => 1, 'source' => 'IIDI_PC', 'concat' => 'FILTER ELEMENT']);
        Supersession::create(['from_part' => 'A2701800109', 'to_part' => 'A270180010995', 'code' => 'C21', 'qty0' => 1, 'qty1' => 1, 'source' => 'IIDI_PC']);
        Supersession::create(['from_part' => 'A270180010995', 'to_part' => 'A2701800109', 'code' => 'C21', 'qty0' => 1, 'qty1' => 1, 'source' => 'IIDI_PC']);

        // Mutual C22 clique: MUT001 <-> MUT002
        Supersession::create(['from_part' => 'MUT001', 'to_part' => 'MUT002', 'code' => 'C22', 'qty0' => 1, 'qty1' => 1, 'source' => 'IIDI_PC']);
        Supersession::create(['from_part' => 'MUT002', 'to_part' => 'MUT001', 'code' => 'C22', 'qty0' => 1, 'qty1' => 1, 'source' => 'IIDI_PC']);

        // Uncoded orphan reference: ORPHAN1 -> ORPHAN2 (code = null)
        Supersession::create(['from_part' => 'ORPHAN1', 'to_part' => 'ORPHAN2', 'code' => null, 'qty0' => 1, 'qty1' => 1, 'source' => 'IIDI_PC']);

        Sanctum::actingAs($this->user, ['read:supersessions']);

        $old = $this->getJson('/api/v2/supersessions/A2701800009')->assertStatus(200);
        $old->assertJsonPath('data.latest_pn', 'A2701800109')
            ->assertJsonPath('data.is_latest', false)
            ->assertJsonPath('data.catalog', 'PC (IIDI)');
        $oldFamily = collect($old->json('data.family'));
        $this->assertNotNull($oldFamily->firstWhere('part', 'A2701800109'));
        $this->assertNotNull($oldFamily->firstWhere('part', 'A270180010995'));

        $latest = $this->getJson('/api/v2/supersessions/A2701800109')->assertStatus(200);
        $latest->assertJsonPath('data.is_latest', true)
            ->assertJsonPath('data.latest_pn', 'A2701800109')
            ->assertJsonPath('data.catalog', 'PC (IIDI)');
        $latestFamily = collect($latest->json('data.family'));
        $this->assertSame('alternative', $latestFamily->firstWhere('part', 'A270180010995')['relation']);
        $this->assertTrue($latestFamily->firstWhere('part', 'A270180010995')['can_substitute_for_stock']);
        $this->assertSame('predecessor', $latestFamily->firstWhere('part', 'A2701800009')['relation']);

        $mut = $this->getJson('/api/v2/supersessions/MUT001')->assertStatus(200);
        $mut->assertJsonPath('data.is_latest', true)
            ->assertJsonPath('data.latest_pn', 'MUT001');
        $mutAlt = collect($mut->json('data.family'))->firstWhere('part', 'MUT002');
        $this->assertSame('alternative', $mutAlt['relation']);
        $this->assertTrue($mutAlt['can_substitute_for_stock']);

        $orphan = $this->getJson('/api/v2/supersessions/ORPHAN1')->assertStatus(200);
        $orphan->assertJsonPath('data.is_latest', true)
            ->assertJsonPath('data.latest_pn', 'ORPHAN1');
        $orphanRef = collect($orphan->json('data.family'))->firstWhere('part', 'ORPHAN2');
        $this->assertSame('reference', $orphanRef['relation']);
        $this->assertSame('unknown', $orphanRef['interchangeability']);
        $this->assertFalse($orphanRef['can_substitute_for_stock']);
    }

    public function test_scoped_replace_preserves_other_catalog(): void
    {
        Supersession::create(['from_part' => 'CVOLD1', 'to_part' => 'CVNEW1', 'code' => 'C22', 'source' => 'DTAG']);
        Supersession::create(['from_part' => 'PCOLD1', 'to_part' => 'PCNEW1', 'code' => 'C22', 'source' => 'IIDI_PC']);

        $job = new \App\Jobs\ImportSupersessionsJob('/tmp/nonexistent.xlsb');

        // Replacing PC must leave all CV rows intact.
        $deletedPc = $job->deleteCatalogRows('pc');
        $this->assertSame(1, $deletedPc);
        $this->assertDatabaseHas('supersessions', ['from_part' => 'CVOLD1', 'source' => 'DTAG']);
        $this->assertDatabaseMissing('supersessions', ['from_part' => 'PCOLD1', 'source' => 'IIDI_PC']);

        // Re-insert PC row and verify replacing CV leaves PC intact.
        Supersession::create(['from_part' => 'PCOLD2', 'to_part' => 'PCNEW2', 'code' => 'C22', 'source' => 'IIDI_PC']);
        $job->deleteCatalogRows('cv');
        $this->assertDatabaseMissing('supersessions', ['from_part' => 'CVOLD1', 'source' => 'DTAG']);
        $this->assertDatabaseHas('supersessions', ['from_part' => 'PCOLD2', 'source' => 'IIDI_PC']);
    }

    public function test_atomic_csv_replace_aborts_cleanly_on_empty_or_invalid_csv(): void
    {
        Supersession::create(['from_part' => 'CVKEEP1', 'to_part' => 'CVKEEP2', 'code' => 'C22', 'source' => 'DTAG']);
        Supersession::create(['from_part' => 'PCKEEP1', 'to_part' => 'PCKEEP2', 'code' => 'C22', 'source' => 'IIDI_PC']);

        $job = new \App\Jobs\ImportSupersessionsJob('/tmp/nonexistent.xlsb');

        // Header-only CSV (0 data rows) must throw and preserve both CV and PC rows.
        $emptyCsv = tempnam(sys_get_temp_dir(), 'sup_empty_');
        file_put_contents($emptyCsv, "FromPart,ToPart,Code,Source\n");
        try {
            $job->replaceCatalogFromCsv($emptyCsv, 'pc');
            $this->fail('Expected RuntimeException for empty CSV');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('No valid rows', $e->getMessage());
        }
        $this->assertDatabaseHas('supersessions', ['from_part' => 'CVKEEP1', 'source' => 'DTAG']);
        $this->assertDatabaseHas('supersessions', ['from_part' => 'PCKEEP1', 'source' => 'IIDI_PC']);

        // Valid PC CSV replaces only PC while keeping CV intact.
        $validCsv = tempnam(sys_get_temp_dir(), 'sup_valid_');
        file_put_contents($validCsv, "FromPart,ToPart,Code,Concat,Qty0,Qty1,Len,Validity,Source,Input\nPC NEW 1,PC NEW 2,C21,TEST PART,1,1,7,Valid,IIDI_PC,batch.xlsb\n");
        $count = $job->replaceCatalogFromCsv($validCsv, 'pc');
        $this->assertSame(1, $count);
        $this->assertDatabaseHas('supersessions', ['from_part' => 'CVKEEP1', 'source' => 'DTAG']);
        $this->assertDatabaseMissing('supersessions', ['from_part' => 'PCKEEP1', 'source' => 'IIDI_PC']);
        $this->assertDatabaseHas('supersessions', ['from_part' => 'PCNEW1', 'to_part' => 'PCNEW2', 'source' => 'IIDI_PC']);
    }
}
