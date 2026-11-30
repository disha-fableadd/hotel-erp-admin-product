<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use App\Services\BillingAnchorService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Tests\TestCase;

class BillingAnchorPlanTest extends TestCase
{
    protected BillingAnchorService $billingAnchorService;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'app.key' => 'base64:' . base64_encode(str_repeat('t', 32)),
            'tenant.api_url' => 'http://127.0.0.1:8000/api/tenant',
            'tenant.secret' => 'test-secret',
        ]);
        DB::purge('sqlite');
        DB::statement('PRAGMA foreign_keys = OFF;');

        // Users table
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->string('role')->default('admin');
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->unsignedBigInteger('plan_id')->nullable();
                $table->timestamps();
            });
        }

        // Plans and Plan features
        (require database_path('migrations/2026_10_27_120000_create_plans_and_features_table.php'))->up();
        (require database_path('migrations/2026_11_27_130000_add_billing_anchor_day_to_plans_table.php'))->up();

        $this->billingAnchorService = app(BillingAnchorService::class);
    }

    public function test_month_end_clamping_for_anchor_day_31(): void
    {
        // Jan 31 + 1 month should clamp to Feb 28 in non-leap year (e.g. 2026)
        $jan31 = Carbon::parse('2026-01-31');
        $febDate = $this->billingAnchorService->stepForwardOneCycle($jan31, 31, 'month');
        $this->assertEquals('2026-02-28', $febDate->toDateString());

        // Stepping another month from Feb 28 with anchor 31 should restore day 31 in March
        $marDate = $this->billingAnchorService->stepForwardOneCycle($febDate, 31, 'month');
        $this->assertEquals('2026-03-31', $marDate->toDateString());

        // Stepping another month to April should clamp to April 30
        $aprDate = $this->billingAnchorService->stepForwardOneCycle($marDate, 31, 'month');
        $this->assertEquals('2026-04-30', $aprDate->toDateString());
    }

    public function test_overdue_cycles_calculation_stepping(): void
    {
        // End date 2026-09-15, today evaluated as 2026-11-20
        // Anchor day is 15
        // Step 1: 2026-09-15 -> 2026-10-15 (<= 2026-11-20, overdue #1)
        // Step 2: 2026-10-15 -> 2026-11-15 (<= 2026-11-20, overdue #2)
        // Step 3: 2026-11-15 -> 2026-12-15 (> 2026-11-20, current active cycle)
        // Expected: totalCycles = 3, overdueCycles = 2, suggested_end_date = 2026-12-15
        $plan = Plan::create([
            'name' => 'Monthly Catchup Hotel Plan',
            'start_date' => '2026-08-15',
            'end_date' => '2026-09-15',
            'billing_anchor_day' => 15,
            'duration' => 'month',
            'price' => 1000,
            'renewal_price' => 1000,
            'is_active' => 1,
        ]);

        $schedule = $this->billingAnchorService->calculateRenewalSchedule($plan, Carbon::parse('2026-11-20'));

        $this->assertEquals(3, $schedule['total_cycles']);
        $this->assertEquals(2, $schedule['overdue_cycles']);
        $this->assertEquals(1, $schedule['current_cycles']);
        $this->assertEquals('2026-12-15', $schedule['suggested_end_date']);
        $this->assertEquals(3000.0, $schedule['expected_base_amount']);
    }

    public function test_on_time_renewal_cycle_calculation(): void
    {
        // Client expired Nov 15, renewing Nov 20 (within 1 cycle ending Dec 15)
        $plan = Plan::create([
            'name' => 'On Time Hotel Plan',
            'start_date' => '2026-10-15',
            'end_date' => '2026-11-15',
            'billing_anchor_day' => 15,
            'duration' => 'month',
            'price' => 1000,
            'renewal_price' => 1000,
            'is_active' => 1,
        ]);

        $schedule = $this->billingAnchorService->calculateRenewalSchedule($plan, Carbon::parse('2026-11-20'));

        $this->assertEquals(1, $schedule['total_cycles']);
        $this->assertEquals(0, $schedule['overdue_cycles']);
        $this->assertEquals('2026-12-15', $schedule['suggested_end_date']);
        $this->assertEquals(1000.0, $schedule['expected_base_amount']);
    }

    public function test_api_get_plan_by_id_returns_renewal_schedule(): void
    {
        $this->withoutMiddleware();

        $plan = Plan::create([
            'name' => 'API Schedule Test Plan',
            'start_date' => '2026-08-15',
            'end_date' => '2026-09-15',
            'billing_anchor_day' => 15,
            'duration' => 'month',
            'price' => 1000,
            'renewal_price' => 1000,
            'is_active' => 1,
        ]);

        $response = $this->getJson("/api/getPlanById/{$plan->id}");

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
            ]);

        $this->assertEquals(15, $response->json('plan.billing_anchor_day'));
        $this->assertArrayHasKey('renewal_schedule', $response->json());
        $this->assertEquals(15, $response->json('renewal_schedule.billing_anchor_day'));
        $this->assertArrayHasKey('total_cycles', $response->json('renewal_schedule'));
        $this->assertArrayHasKey('suggested_end_date', $response->json('renewal_schedule'));
    }

    public function test_verify_razorpay_payment_preserves_start_date_and_anchor(): void
    {
        $this->withoutMiddleware();

        $plan = Plan::create([
            'name' => 'Preserve Anchor Plan',
            'start_date' => '2026-08-15',
            'end_date' => '2026-09-15',
            'billing_anchor_day' => 15,
            'duration' => 'month',
            'price' => 1000,
            'renewal_price' => 1000,
            'is_active' => 1,
        ]);

        $admin = User::create([
            'name' => 'Hotel Admin',
            'email' => 'admin@hotel.com',
            'role' => 'admin',
            'plan_id' => $plan->id,
        ]);

        $this->actingAs($admin, 'web');

        // Mock Super Admin verification response
        Http::fake([
            '*/api/razorpay/verify-payment' => Http::response(['success' => true, 'message' => 'Verified'], 200),
        ]);

        $payload = [
            'razorpay_order_id' => 'order_123',
            'razorpay_payment_id' => 'pay_123',
            'razorpay_signature' => 'sig_123',
            'payment_type' => 'renewal',
            'amount' => 3000,
            'billing_cycle' => 'month',
        ];

        $response = $this->postJson('/plans/razorpay/verify', $payload);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $plan->refresh();

        // Invariant: start_date MUST NOT change!
        $this->assertEquals('2026-08-15', Carbon::parse($plan->start_date)->toDateString());
        // Anchor day MUST remain 15
        $this->assertEquals(15, $plan->billing_anchor_day);
        // Expiry date extended with month-end clamping preserving anchor day 15
        $this->assertGreaterThan('2026-09-15', Carbon::parse($plan->end_date)->toDateString());
        $this->assertEquals(15, (int) Carbon::parse($plan->end_date)->day);
    }

    public function test_myplan_view_compiles_cleanly(): void
    {
        $compiler = app('blade.compiler');
        $templatePath = resource_path('views/plans/myplan.blade.php');
        $this->assertFileExists($templatePath);
        $compiled = $compiler->compileString(file_get_contents($templatePath));
        $this->assertNotEmpty($compiled);

        // Verify compiled PHP has valid syntax
        $tmpFile = tempnam(sys_get_temp_dir(), 'blade_test_');
        file_put_contents($tmpFile, $compiled);
        exec('php -l ' . escapeshellarg($tmpFile), $output, $returnCode);
        @unlink($tmpFile);

        $this->assertEquals(0, $returnCode, 'myplan.blade.php compiled with syntax errors: ' . implode("\n", $output));
    }
}
