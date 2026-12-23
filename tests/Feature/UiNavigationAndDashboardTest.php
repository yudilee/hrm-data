<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\UpdateSessionActivity;
use App\Models\MasterCustomer;
use App\Models\MasterVehicle;
use App\Models\ServiceHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UiNavigationAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin']);
        $this->withoutMiddleware(UpdateSessionActivity::class);
    }

    public function test_login_defaults_to_light_theme(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200)
            ->assertSee("localStorage.getItem('theme') || 'light'", false)
            ->assertSee('HRM Master Data Hub', false)
            ->assertSee('Sign In to Workspace', false)
            ->assertSee('Archive &amp; API v2 Online', false)
            ->assertSee('window.Alpine.start()', false);
    }

    public function test_dashboard_renders_executive_archive_hero_and_clickable_kpis(): void
    {
        $response = $this->actingAs($this->user)->get('/');

        $response->assertStatus(200)
            ->assertSee('Pre-Odoo Archive', false)
            ->assertSee('Pre-Odoo Branch Coverage', false)
            ->assertSee('Malili', false)
            ->assertSee(route('service-history.index'), false)
            ->assertSee(route('master-vehicles.index'), false)
            ->assertSee(route('master-customers.index'), false)
            ->assertSee(route('labour-search'), false)
            ->assertSee('Mobile Bottom Navigation', false)
            ->assertSee('1. Overview &amp; Lookup', false)
            ->assertSee('2. Master Archive', false);
    }

    public function test_service_history_page_renders_breadcrumb_and_cross_links(): void
    {
        $response = $this->actingAs($this->user)->get('/service-history?chasn=WDD17604423456789');

        $response->assertStatus(200)
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('View Vehicle Profile', false)
            ->assertSee('Lookup RTS Labour Codes', false)
            ->assertSee('Pre-Odoo Archive', false);
    }

    public function test_vehicle_and_customer_profiles_include_cross_menu_links_and_no_dead_buttons(): void
    {
        $customer = MasterCustomer::factory()->create(['name' => 'PT Hartono Test']);
        $vehicle = MasterVehicle::factory()->create([
            'chassis_no' => 'W1N2546476L0005465',
            'registration_no' => 'L 1234 HM',
            'primary_customer_id' => $customer->id,
        ]);

        $this->actingAs($this->user)
            ->get(route('master-vehicles.show', $vehicle->id))
            ->assertStatus(200)
            ->assertSee('Open Full Service History', false)
            ->assertSee('service-history?chasn=W1N2546476L0005465', false)
            ->assertSee('labour-search?chassis=W1N2546476L0005465', false);

        $this->actingAs($this->user)
            ->get(route('master-customers.show', $customer->id))
            ->assertStatus(200)
            ->assertDontSee('Register New Vehicle', false)
            ->assertDontSee('Edit Profile', false)
            ->assertSee('Pre-Odoo Archive Record', false)
            ->assertSee('service-history?chasn=W1N2546476L0005465', false)
            ->assertSee('labour-search?chassis=W1N2546476L0005465', false);
    }

    public function test_global_search_returns_chassis_and_invoice_date(): void
    {
        $vehicle = MasterVehicle::factory()->create([
            'chassis_no' => 'WDD17604429999999',
            'registration_no' => 'B 9999 XY',
        ]);

        ServiceHistory::create([
            'CJOBN' => 'JOB-001',
            'CINVN' => 'INV-GLOBAL-99',
            'CHASN' => $vehicle->chassis_no,
            'CNPOL' => $vehicle->registration_no,
            'vehicle_id' => $vehicle->id,
            'DINVN' => '2026-10-15',
            'DRECV' => null,
            'source' => 'HRMSBY PC',
        ]);

        $response = $this->actingAs($this->user)->getJson('/api/global-search?q=INV-GLOBAL-99');

        $response->assertStatus(200)
            ->assertJsonPath('histories.0.CHASN', 'WDD17604429999999')
            ->assertJsonPath('histories.0.DINVN', '2026-10-15T00:00:00.000000Z');
    }

    public function test_master_customers_orders_unnamed_last_falls_back_to_company_and_filters_named_only(): void
    {
        MasterCustomer::factory()->create([
            'name' => null,
            'company_name' => null,
            'email' => 'stub@example.com',
        ]);
        MasterCustomer::factory()->create([
            'name' => null,
            'company_name' => 'PT Nusantara Fleet',
            'email' => 'fleet@example.com',
        ]);
        MasterCustomer::factory()->create([
            'name' => 'Andi Wijaya',
            'company_name' => null,
            'email' => 'andi@example.com',
        ]);

        $response = $this->actingAs($this->user)->get('/master-customers');
        $response->assertStatus(200)
            ->assertSeeInOrder(['Andi Wijaya', 'PT Nusantara Fleet', '(No Name)'], false);

        $filtered = $this->actingAs($this->user)->get('/master-customers?named_only=1');
        $filtered->assertStatus(200)
            ->assertSee('Andi Wijaya', false)
            ->assertSee('PT Nusantara Fleet', false)
            ->assertDontSee('stub@example.com', false);
    }
}
