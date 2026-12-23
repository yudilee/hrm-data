<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MasterCustomer;
use App\Models\MasterVehicle;
use App\Models\ServiceHistory;
use App\Models\ServiceHistoryLabour;
use App\Models\ServiceHistoryPart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PreOdooArchivePhaseATest extends TestCase
{
    use RefreshDatabase;

    private function history(array $attrs = []): ServiceHistory
    {
        return ServiceHistory::create(array_merge([
            'CJOBN' => 'JO-'.uniqid(),
            'CINVN' => 'INV-'.uniqid(),
            'CHASN' => 'CHASSIS-'.uniqid(),
            'CNPOL' => 'B 1234 XY',
            'CCUST' => '12345',
            'ENAME' => 'TEST CUSTOMER',
            'source' => 'HRMSBY PC',
            'DRECV' => '2026-01-02',
            'DINVN' => '2026-01-03',
        ], $attrs));
    }

    public function test_link_history_skips_placeholder_ccust_even_if_legacy_mapping_exists(): void
    {
        $vehicle = MasterVehicle::factory()->create(['chassis_no' => 'CHASSIS-PLACEHOLDER-TEST']);
        $customer = MasterCustomer::factory()->create([
            'legacy_mappings' => [
                ['branch' => 'HRMSBY PC', 'magic' => 'C9999999'],
                ['branch' => 'HRMSBY PC', 'magic' => '12345'],
            ],
        ]);

        $placeholder = $this->history([
            'CJOBN' => 'JO-PH-1',
            'CINVN' => 'INV-PH-1',
            'CHASN' => $vehicle->chassis_no,
            'CCUST' => 'C9999999',
            'customer_id' => null,
            'vehicle_id' => null,
        ]);
        $normal = $this->history([
            'CJOBN' => 'JO-NM-1',
            'CINVN' => 'INV-NM-1',
            'CHASN' => $vehicle->chassis_no,
            'CCUST' => '12345',
            'customer_id' => null,
            'vehicle_id' => null,
        ]);

        $this->artisan('rts:link-history')->assertExitCode(0);

        $this->assertNull($placeholder->fresh()->customer_id);
        $this->assertSame($vehicle->id, $placeholder->fresh()->vehicle_id);
        $this->assertSame($customer->id, $normal->fresh()->customer_id);
    }

    public function test_clean_placeholder_links_is_dry_run_by_default_and_apply_cleans_only_placeholders(): void
    {
        $customer = MasterCustomer::factory()->create([
            'legacy_mappings' => [
                ['branch' => 'HRMSBY PC', 'magic' => 'C9999999'],
                ['branch' => 'HRMSBY PC', 'magic' => '12345'],
            ],
            'sources' => ['HRMSBY PC'],
        ]);

        $placeholderLinked = $this->history([
            'CJOBN' => 'JO-CL-1', 'CINVN' => 'INV-CL-1', 'CCUST' => 'C9999999',
            'customer_id' => $customer->id,
        ]);
        $placeholderUnlinked = $this->history([
            'CJOBN' => 'JO-CL-2', 'CINVN' => 'INV-CL-2', 'CCUST' => 'W9999998',
            'customer_id' => null,
        ]);
        $normalLinked = $this->history([
            'CJOBN' => 'JO-CL-3', 'CINVN' => 'INV-CL-3', 'CCUST' => '12345',
            'customer_id' => $customer->id,
        ]);

        $this->artisan('rts:clean-placeholder-links')
            ->expectsOutputToContain('DRY-RUN MODE')
            ->assertExitCode(0);

        $this->assertSame($customer->id, $placeholderLinked->fresh()->customer_id);
        $this->assertCount(2, $customer->fresh()->legacy_mappings);

        $this->artisan('rts:clean-placeholder-links --apply')
            ->expectsOutputToContain('APPLY MODE')
            ->assertExitCode(0);

        $this->assertNull($placeholderLinked->fresh()->customer_id);
        $this->assertNull($placeholderUnlinked->fresh()->customer_id);
        $this->assertSame($customer->id, $normalLinked->fresh()->customer_id);

        $fresh = $customer->fresh();
        $this->assertSame([['branch' => 'HRMSBY PC', 'magic' => '12345']], $fresh->legacy_mappings);
        $this->assertSame(['HRMSBY PC'], $fresh->sources);
    }

    public function test_recover_ghosts_does_not_create_customer_for_placeholder_ccust(): void
    {
        $orphan = $this->history([
            'CJOBN' => 'JO-RG-1',
            'CINVN' => 'INV-RG-1',
            'CHASN' => 'CHASSIS-RG-1',
            'CCUST' => 'W9999998',
            'ENAME' => 'WALK IN CUSTOMER',
            'customer_id' => null,
        ]);

        $this->artisan('rts:recover-ghosts')->assertExitCode(0);

        $this->assertDatabaseCount('master_customers', 0);
        $this->assertNull($orphan->fresh()->customer_id);
    }

    public function test_service_history_has_pre_odoo_defaults_and_health_endpoint_reports_archive_metadata(): void
    {
        $this->history([
            'CJOBN' => 'JO-H-1',
            'CINVN' => 'INV-H-1',
            'DRECV' => null,
            'DINVN' => '2026-10-31',
        ]);

        DB::table('backup_logs')->insert([
            'filename' => 'backup.sql.gz',
            'path' => '/tmp/backup.sql.gz',
            'disk' => 'local',
            'size' => 100,
            'created_at' => '2026-10-31 02:00:00',
            'updated_at' => '2026-10-31 02:00:00',
        ]);

        $history = ServiceHistory::where('CJOBN', 'JO-H-1')->firstOrFail();
        $this->assertSame('dms_foxpro', $history->origin);
        $this->assertTrue($history->is_pre_odoo);

        $this->getJson('/api/health/full')
            ->assertOk()
            ->assertJsonPath('archive_cutover_date', '2026-11-01')
            ->assertJsonPath('archive_end_date', '2026-10-31')
            ->assertJsonPath('service_history_count', 1)
            ->assertJsonPath('service_history_max_date', '2026-10-31');

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('archive_cutover_date', '2026-11-01')
            ->assertJsonMissingPath('service_history_count')
            ->assertJsonMissingPath('last_backup_at');
    }

    public function test_audit_shared_ccust_flags_codes_with_many_names_and_excludes_placeholders(): void
    {
        $customer = MasterCustomer::factory()->create();

        foreach (['ALPHA', 'BETA', 'GAMMA'] as $i => $name) {
            $this->history([
                'CJOBN' => "JO-SH-{$i}",
                'CINVN' => "INV-SH-{$i}",
                'CCUST' => 'B0300017',
                'ENAME' => $name,
                'customer_id' => $customer->id,
            ]);
        }

        $this->history([
            'CJOBN' => 'JO-SH-PH',
            'CINVN' => 'INV-SH-PH',
            'CCUST' => 'C9999999',
            'ENAME' => 'WALK IN',
            'customer_id' => null,
        ]);

        $this->artisan('rts:audit-shared-ccust --limit=5')
            ->expectsOutputToContain('B0300017')
            ->expectsOutputToContain('READ-ONLY AUDIT')
            ->assertExitCode(0);
    }

    public function test_pre_odoo_history_endpoint_returns_archive_metadata_and_visit_details(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['read:vehicles']);

        $chassis = 'WDB1234561A000001';
        $vehicle = MasterVehicle::factory()->create([
            'chassis_no' => $chassis,
            'registration_no' => 'B 1234 XYZ',
            'last_service_date' => '2026-10-31',
        ]);

        $history = $this->history([
            'CJOBN' => 'JO-API-1',
            'CINVN' => 'INV-API-1',
            'CHASN' => $chassis,
            'vehicle_id' => $vehicle->id,
            'DRECV' => null,
            'DINVN' => '2026-10-31',
            'AMTRS' => 123.45,
        ]);

        ServiceHistoryLabour::create([
            'service_history_id' => $history->id,
            'CJOBN' => 'JO-API-1',
            'CINVN' => 'INV-API-1',
            'CDJOB' => 'L-01',
            'EMJOB' => 'Engine tune up',
            'QHOUR' => 1.5,
            'TAKEN' => 1.5,
            'NET' => 75000,
        ]);

        ServiceHistoryPart::create([
            'service_history_id' => $history->id,
            'CJOBN' => 'JO-API-1',
            'CINVN' => 'INV-API-1',
            'CPART' => 'P-01',
            'EDESC' => 'Oil filter',
            'QRECV' => 2,
            'ASPPRC' => 50000,
            'AFIFO' => 45000,
            'ADISCG' => 0,
        ]);

        $this->getJson('/api/v2/vehicles/'.strtolower($chassis).'/pre-odoo-history')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.vehicle.chassis_no', $chassis)
            ->assertJsonPath('data.vehicle.last_service_date', '2026-10-31')
            ->assertJsonPath('data.archive.origin', 'dms_foxpro')
            ->assertJsonPath('data.archive.is_pre_odoo', true)
            ->assertJsonPath('data.archive.data_as_of', '2026-10-31')
            ->assertJsonPath('data.archive.cutover_date', '2026-11-01')
            ->assertJsonPath('data.visits.0.invoice_no', 'INV-API-1')
            ->assertJsonPath('data.visits.0.date_received', null)
            ->assertJsonPath('data.visits.0.effective_date', '2026-10-31')
            ->assertJsonPath('data.visits.0.origin', 'dms_foxpro')
            ->assertJsonPath('data.visits.0.labours.0.code', 'L-01')
            ->assertJsonPath('data.visits.0.parts.0.part_no', 'P-01')
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v2/vehicles/UNKNOWN-CHASSIS/pre-odoo-history')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'not_found');
    }
}
