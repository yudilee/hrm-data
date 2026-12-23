<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V2;

use App\Models\LabourCode;
use App\Models\MasterVehicle;
use App\Models\ServiceHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OdooContractTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'user']);
    }

    public function test_labour_codes_contract_preserves_fields_expected_by_odoo(): void
    {
        LabourCode::create([
            'model_prefix' => 'WDD168',
            'group_name' => '00 - Maintenance',
            'labour_key' => '000200',
            'code' => '200',
            'description' => 'Maintenance service',
            'time_hours' => 1.5,
        ]);

        Sanctum::actingAs($this->user, ['read:labour-codes']);

        $response = $this->getJson('/api/v2/labour-codes?chassis=WDD1680001A123456&per_page=10');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [[
                    'id',
                    'model_prefix',
                    'code',
                    'labour_key',
                    'description',
                    'group_name',
                    'time_hours',
                    'is_custom',
                    'source',
                ]],
                'links',
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    }

    public function test_pre_odoo_history_contract_preserves_fields_expected_by_odoo(): void
    {
        $vehicle = MasterVehicle::factory()->create([
            'chassis_no' => 'W1N2546476L0005465',
            'registration_no' => 'L 1234 HM',
        ]);

        ServiceHistory::create([
            'CJOBN' => 'JOB-100',
            'CINVN' => 'INV-100',
            'CHASN' => $vehicle->chassis_no,
            'CNPOL' => $vehicle->registration_no,
            'vehicle_id' => $vehicle->id,
            'DINVN' => '2026-10-20',
            'DRECV' => null,
            'EKMPOS' => 35000,
            'source' => 'HRMSBY PC',
            'origin' => 'dms_foxpro',
            'is_pre_odoo' => true,
        ]);

        Sanctum::actingAs($this->user, ['read:vehicles']);

        $response = $this->getJson('/api/v2/vehicles/W1N2546476L0005465/pre-odoo-history?per_page=5&page=1');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'archive' => ['origin', 'is_pre_odoo', 'data_as_of', 'cutover_date'],
                    'vehicle' => ['id', 'chassis_no', 'registration_no'],
                    'visits' => [[
                        'invoice_no',
                        'plate_no',
                        'date_received',
                        'effective_date',
                        'date_invoiced',
                        'km_pos',
                        'branch',
                        'amount',
                        'labours',
                        'parts',
                    ]],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    }
}
