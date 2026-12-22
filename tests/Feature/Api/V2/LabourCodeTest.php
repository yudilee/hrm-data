<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V2;

use App\Models\LabourCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LabourCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();

        LabourCode::create([
            'model_prefix' => 'WMX190',
            'group_name' => '91 - Seats',
            'labour_key' => '911921',
            'code' => '911921',
            'description' => 'Seat repair',
            'time_hours' => 1.50,
        ]);
    }

    public function test_health_endpoints_return_ok(): void
    {
        $this->getJson('/api/health')
            ->assertStatus(200)
            ->assertJsonPath('status', 'ok');

        $this->getJson('/api/health/full')
            ->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'connected');
    }

    public function test_labour_codes_filter_with_franchise_does_not_500(): void
    {
        Sanctum::actingAs($this->user, ['read:labour-codes']);

        $response = $this->getJson('/api/v2/labour-codes?group_code=91&chassis=WMX1903792A029371&search=1921&franchise=3602');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.model_prefix', 'WMX190')
            ->assertJsonPath('data.0.code', '911921');
    }

    public function test_labour_codes_support_prefix_and_group_code_filters(): void
    {
        Sanctum::actingAs($this->user, ['read:labour-codes']);

        $this->getJson('/api/v2/labour-codes?prefix=wmx190&group_code[]=91&search=Seat')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v2/labour-codes?prefix=WDB999')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
