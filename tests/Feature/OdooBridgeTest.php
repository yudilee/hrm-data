<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LabourCode;
use App\Models\MasterVehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OdooBridgeTest extends TestCase
{
    use RefreshDatabase;

    private string $sharedSecret = 'test-shared-secret';

    private string $webhookSecret = 'test-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.odoo.shared_secret', $this->sharedSecret);
        config()->set('services.odoo.webhook_secret', $this->webhookSecret);
        config()->set('services.odoo.allowed_callback_hosts', ['odoo.example.com']);
        config()->set('services.odoo.url_expiry_seconds', 300);
        config()->set('services.odoo.skew_tolerance_seconds', 30);
    }

    private function signParams(array $params): string
    {
        ksort($params);
        $canonical = implode('&', array_map(
            fn ($k, $v) => "{$k}={$v}",
            array_keys($params),
            array_values($params)
        ));

        return hash_hmac('sha256', $canonical, $this->sharedSecret);
    }

    public function test_signed_labour_select_get_issues_token_and_blocks_nonce_replay(): void
    {
        LabourCode::create([
            'model_prefix' => 'WDD176',
            'group_name' => '01 - Engine',
            'labour_key' => '010001',
            'code' => '010001',
            'description' => 'Inspect engine',
            'time_hours' => 0.50,
        ]);

        $params = [
            'job_order_id' => 'JO-123',
            'job_number' => 'JO-123',
            'chassis' => 'WDD17604423456789',
            'customer_name' => 'Test Customer',
            'callback_url' => 'https://odoo.example.com/rts/labour-callback',
            'nonce' => 'nonce-unique-1',
            'exp' => (string) (time() + 300),
        ];
        $params['sig'] = $this->signParams($params);

        $first = $this->get('/odoo/select-labour?'.http_build_query($params));
        $first->assertStatus(200)
            ->assertSee('name="launch_token"', false);

        $second = $this->get('/odoo/select-labour?'.http_build_query($params));
        $second->assertStatus(403);
    }

    public function test_labour_select_post_requires_valid_launch_token(): void
    {
        $code = LabourCode::create([
            'model_prefix' => 'WDD176',
            'group_name' => '01 - Engine',
            'labour_key' => '010002',
            'code' => '010002',
            'description' => 'Oil change',
            'time_hours' => 1.00,
        ]);

        $this->post('/odoo/select-labour', [
            'selected_codes' => [$code->id],
            'job_order_id' => 'FORGED',
            'callback_url' => 'https://evil.example.net/hook',
        ])->assertSessionHasErrors('launch_token');

        $this->post('/odoo/select-labour', [
            'launch_token' => 'invalid-token',
            'selected_codes' => [$code->id],
        ])->assertStatus(403);
    }

    public function test_labour_select_post_uses_cached_context_escapes_xss_and_is_single_use(): void
    {
        Http::fake([
            'https://odoo.example.com/*' => Http::response(['status' => 'ok'], 200),
        ]);

        $code = LabourCode::create([
            'model_prefix' => 'WDD176',
            'group_name' => '01 - Engine',
            'labour_key' => '010003',
            'code' => '010003',
            'description' => 'Tune up',
            'time_hours' => 2.00,
        ]);

        $xssJobOrderId = '<script>alert(1)</script>JO-99';
        $params = [
            'job_order_id' => $xssJobOrderId,
            'job_number' => 'JO-99',
            'chassis' => 'WDD17604423456789',
            'customer_name' => 'Test Customer',
            'callback_url' => 'https://odoo.example.com/rts/labour-callback',
            'nonce' => 'nonce-unique-2',
            'exp' => (string) (time() + 300),
        ];
        $params['sig'] = $this->signParams($params);

        $getResponse = $this->get('/odoo/select-labour?'.http_build_query($params));
        $getResponse->assertStatus(200);

        preg_match('/name="launch_token"\s+value="([^"]+)"/', $getResponse->getContent(), $matches);
        $this->assertNotEmpty($matches[1]);
        $launchToken = $matches[1];

        $postResponse = $this->post('/odoo/select-labour', [
            'launch_token' => $launchToken,
            'selected_codes' => [$code->id],
            // Attempted tampering — must be ignored
            'job_order_id' => 'TAMPERED',
            'callback_url' => 'https://evil.example.net/steal',
        ]);

        $postResponse->assertStatus(200)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;JO-99', false);

        Http::assertSent(function (HttpClientRequest $request) use ($xssJobOrderId) {
            $expectedSig = hash_hmac('sha256', $request->body(), $this->webhookSecret);
            $decoded = json_decode($request->body(), true);

            return $request->url() === 'https://odoo.example.com/rts/labour-callback'
                && $request->hasHeader('X-RTS-Signature', $expectedSig)
                && ($decoded['job_order_id'] ?? null) === $xssJobOrderId;
        });

        // Token must be single-use after success
        $this->post('/odoo/select-labour', [
            'launch_token' => $launchToken,
            'selected_codes' => [$code->id],
        ])->assertStatus(403);
    }

    public function test_labour_select_post_fails_closed_when_allowlist_empty(): void
    {
        Http::fake();
        config()->set('services.odoo.allowed_callback_hosts', []);

        $code = LabourCode::create([
            'model_prefix' => 'WDD176',
            'group_name' => '01 - Engine',
            'labour_key' => '010004',
            'code' => '010004',
            'description' => 'Brake check',
            'time_hours' => 0.75,
        ]);

        $token = 'test-launch-token-allowlist';
        Cache::put("odoo_labour_token:{$token}", [
            'job_order_id' => 'JO-403',
            'callback_url' => 'https://odoo.example.com/rts/labour-callback',
        ], now()->addMinutes(5));

        $this->post('/odoo/select-labour', [
            'launch_token' => $token,
            'selected_codes' => [$code->id],
        ])->assertStatus(403);

        Http::assertNothingSent();
    }

    public function test_service_history_export_requires_valid_token_and_uses_cached_chassis(): void
    {
        $vehicle = MasterVehicle::factory()->create([
            'chassis_no' => 'WDD17604423456789',
            'registration_no' => 'L 1234 AB',
            'description' => 'A 200',
        ]);
        MasterVehicle::factory()->create([
            'chassis_no' => 'WDD99999999999999',
            'registration_no' => 'B 9999 ZZ',
            'description' => 'OTHER CAR',
        ]);

        // Unauthenticated POST without token must fail
        $this->post('/odoo/service-history/export', [
            'chassis' => 'WDD99999999999999',
        ])->assertSessionHasErrors('export_token');

        // Signed GET returns export_token
        $params = [
            'chassis' => $vehicle->chassis_no,
            'nonce' => 'nonce-history-1',
            'exp' => (string) (time() + 300),
        ];
        $params['sig'] = $this->signParams($params);

        $getResponse = $this->get('/odoo/service-history?'.http_build_query($params));
        $getResponse->assertStatus(200)
            ->assertSee('name="export_token"', false)
            ->assertSee('Pre-Odoo Archive', false);

        preg_match('/name="export_token"\s+value="([^"]+)"/', $getResponse->getContent(), $matches);
        $this->assertNotEmpty($matches[1]);
        $exportToken = $matches[1];

        // POST with tampered chassis must still export the cached chassis
        $exportResponse = $this->post('/odoo/service-history/export', [
            'export_token' => $exportToken,
            'chassis' => 'WDD99999999999999',
        ]);

        $exportResponse->assertStatus(200)
            ->assertHeader('content-disposition');
        $this->assertStringContainsString(
            $vehicle->chassis_no,
            (string) $exportResponse->headers->get('content-disposition')
        );
        $this->assertStringContainsString(
            $vehicle->chassis_no,
            $exportResponse->streamedContent()
        );
    }
}
