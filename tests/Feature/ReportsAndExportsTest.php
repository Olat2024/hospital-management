<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\HospitalTestSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportsAndExportsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(HospitalTestSeeder::class);
        $this->seed(PermissionSeeder::class);

        $this->admin = User::where('email', 'admin@hospital.com')->firstOrFail();

        $this->patient = Patient::create([
            'hospital_id' => Hospital::default()->id,
            'mrn' => 'MRN-REP-0001',
            'first_name' => 'Tunde',
            'last_name' => 'Bakare',
            'dob' => '1988-05-12',
            'gender' => 'Male',
            'phone' => '08055551234',
            'address' => '12 Hospital Way',
        ]);
    }

    public function test_admin_can_view_reports_center(): void
    {
        $this->actingAs($this->admin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/Index')
                ->has('filters.from')
                ->has('filters.to')
                ->has('patients')
                ->has('appointments')
                ->has('billing')
                ->has('pharmacy')
                ->has('clinical')
                ->where('can.patients', true)
                ->where('can.billing', true)
                ->where('can.pharmacy', true)
                ->has('analytics.dailySeries')
                ->has('analytics.insights')
                ->has('analytics.healthScore')
            );
    }

    public function test_dashboard_includes_ai_operational_intelligence_and_trends(): void
    {
        $this->actingAs($this->admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Staff')
                ->has('intelligence.healthScore')
                ->has('intelligence.insights')
                ->has('intelligence.trends')
            );
    }

    public function test_reports_rejects_end_date_before_start_date(): void
    {
        $this->actingAs($this->admin)
            ->from(route('reports.index'))
            ->get(route('reports.index', [
                'from' => '2026-05-10',
                'to' => '2026-05-01',
            ]))
            ->assertSessionHasErrors('to');
    }

    public function test_authorized_users_can_download_csv_exports(): void
    {
        $hospital = Hospital::default();

        Medicine::create([
            'hospital_id' => $hospital->id,
            'name' => 'Amoxicillin',
            'strength' => '500mg',
            'dosage_form' => 'Capsule',
            'unit_price' => 250,
            'stock_quantity' => 40,
            'reorder_level' => 10,
            'is_active' => true,
        ]);

        $invoice = Invoice::create([
            'hospital_id' => $hospital->id,
            'patient_id' => $this->patient->id,
            'created_by' => $this->admin->id,
            'invoice_number' => 'INV-TEST-001',
            'status' => 'paid',
            'subtotal' => 5000,
            'discount' => 0,
            'tax' => 0,
            'total' => 5000,
            'amount_paid' => 5000,
            'issued_at' => now()->toDateString(),
        ]);

        $invoice->payments()->create([
            'recorded_by' => $this->admin->id,
            'amount' => 5000,
            'method' => 'cash',
            'reference' => 'RCP-001',
            'paid_at' => now(),
        ]);

        $patientsCsv = $this->actingAs($this->admin)->get(route('patients.export'));
        $patientsCsv->assertOk();
        $patientsCsv->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('MRN-REP-0001', $patientsCsv->streamedContent());

        $billingCsv = $this->actingAs($this->admin)->get(route('billing.export'));
        $billingCsv->assertOk();
        $this->assertStringContainsString('INV-TEST-001', $billingCsv->streamedContent());

        $pharmacyCsv = $this->actingAs($this->admin)->get(route('pharmacy.export'));
        $pharmacyCsv->assertOk();
        $this->assertStringContainsString('Amoxicillin', $pharmacyCsv->streamedContent());

        $paymentsCsv = $this->actingAs($this->admin)->get(route('reports.payments.export'));
        $paymentsCsv->assertOk();
        $this->assertStringContainsString('RCP-001', $paymentsCsv->streamedContent());
    }

    public function test_user_without_permissions_cannot_access_reports_or_exports(): void
    {
        $basicUser = User::factory()->create();

        $this->actingAs($basicUser)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($basicUser)->get(route('reports.payments.export'))->assertForbidden();
        $this->actingAs($basicUser)->get(route('patients.export'))->assertForbidden();
        $this->actingAs($basicUser)->get(route('billing.export'))->assertForbidden();
        $this->actingAs($basicUser)->get(route('pharmacy.export'))->assertForbidden();
    }
}
