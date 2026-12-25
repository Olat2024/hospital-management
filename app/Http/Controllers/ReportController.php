<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\AntenatalCard;
use App\Models\Appointment;
use App\Models\Hospital;
use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\PharmacyDispensation;
use App\Services\HospitalIntelligenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request, HospitalIntelligenceService $intelligence): Response
    {
        $user = $request->user();
        $hospital = Hospital::default();

        abort_unless(
            $user->canAny(['hospital.view', 'billing.view', 'patients.view', 'pharmacy.view', 'appointments.view', 'admissions.view', 'antenatal.view']),
            403
        );

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $fromDate = $validated['from'] ?? today()->subDays(29)->toDateString();
        $toDate = $validated['to'] ?? today()->toDateString();

        if ($toDate < $fromDate) {
            throw ValidationException::withMessages([
                'to' => 'The end date must be on or after the start date.',
            ]);
        }

        $from = Carbon::parse($fromDate)->startOfDay();
        $to = Carbon::parse($toDate)->endOfDay();

        $canPatients = $user->can('patients.view');
        $canAppointments = $user->can('appointments.view');
        $canBilling = $user->can('billing.view');
        $canPharmacy = $user->can('pharmacy.view');
        $canAdmissions = $user->can('admissions.view');
        $canAnc = $user->can('antenatal.view');

        $patientSummary = $canPatients ? [
            'total' => Patient::where('hospital_id', $hospital->id)->count(),
            'registeredInPeriod' => Patient::where('hospital_id', $hospital->id)->whereBetween('created_at', [$from, $to])->count(),
            'female' => Patient::where('hospital_id', $hospital->id)->where('gender', 'Female')->count(),
            'male' => Patient::where('hospital_id', $hospital->id)->where('gender', 'Male')->count(),
            'emsFlagged' => Patient::where('hospital_id', $hospital->id)->where('is_ems_patient', true)->count(),
        ] : null;

        $appointmentSummary = $canAppointments ? [
            'inPeriod' => Appointment::where('hospital_id', $hospital->id)->whereBetween('scheduled_at', [$from, $to])->count(),
            'completed' => Appointment::where('hospital_id', $hospital->id)->whereBetween('scheduled_at', [$from, $to])->where('status', 'completed')->count(),
            'cancelled' => Appointment::where('hospital_id', $hospital->id)->whereBetween('scheduled_at', [$from, $to])->where('status', 'cancelled')->count(),
            'noShow' => Appointment::where('hospital_id', $hospital->id)->whereBetween('scheduled_at', [$from, $to])->where('status', 'no_show')->count(),
        ] : null;

        $billingSummary = null;
        if ($canBilling) {
            $invoiceAgg = Invoice::where('hospital_id', $hospital->id)
                ->where('status', '!=', 'void')
                ->whereBetween('issued_at', [$fromDate, $toDate])
                ->selectRaw('COUNT(*) as count, COALESCE(SUM(total), 0) as billed')
                ->first();

            $collected = Payment::whereHas('invoice', fn ($q) => $q->where('hospital_id', $hospital->id))
                ->whereBetween('paid_at', [$from, $to])
                ->sum('amount');

            $outstanding = Invoice::where('hospital_id', $hospital->id)
                ->whereIn('status', ['unpaid', 'partial'])
                ->selectRaw('COALESCE(SUM(total - amount_paid), 0) as balance')
                ->value('balance');

            $billingSummary = [
                'invoicesIssued' => (int) ($invoiceAgg->count ?? 0),
                'totalBilled' => (float) ($invoiceAgg->billed ?? 0),
                'collectedInPeriod' => (float) $collected,
                'totalOutstanding' => (float) $outstanding,
            ];
        }

        $pharmacySummary = null;
        if ($canPharmacy) {
            $medAgg = Medicine::where('hospital_id', $hospital->id)
                ->where('is_active', true)
                ->selectRaw('
                    COUNT(*) as active_skus,
                    COALESCE(SUM(stock_quantity), 0) as total_units,
                    COALESCE(SUM(stock_quantity * unit_price), 0) as stock_value,
                    SUM(CASE WHEN stock_quantity <= reorder_level THEN 1 ELSE 0 END) as low_stock
                ')
                ->first();

            $dispensedCount = PharmacyDispensation::whereHas('medicalRecord.patient', fn ($q) => $q->where('hospital_id', $hospital->id))
                ->whereBetween('dispensed_at', [$from, $to])
                ->count();

            $pharmacySummary = [
                'activeSkus' => (int) ($medAgg->active_skus ?? 0),
                'totalUnits' => (int) ($medAgg->total_units ?? 0),
                'stockValue' => (float) ($medAgg->stock_value ?? 0),
                'lowStockCount' => (int) ($medAgg->low_stock ?? 0),
                'dispensationsInPeriod' => $dispensedCount,
            ];
        }

        $clinicalSummary = [
            'activeAdmissions' => $canAdmissions
                ? Admission::whereHas('patient', fn ($q) => $q->where('hospital_id', $hospital->id))->where('status', 'admitted')->count()
                : null,
            'admissionsInPeriod' => $canAdmissions
                ? Admission::whereHas('patient', fn ($q) => $q->where('hospital_id', $hospital->id))->whereBetween('admitted_at', [$from, $to])->count()
                : null,
            'ancBookingsInPeriod' => $canAnc
                ? AntenatalCard::where('hospital_id', $hospital->id)->whereBetween('created_at', [$from, $to])->count()
                : null,
            'totalAncCards' => $canAnc
                ? AntenatalCard::where('hospital_id', $hospital->id)->count()
                : null,
        ];

        return Inertia::render('Reports/Index', [
            'filters' => [
                'from' => $fromDate,
                'to' => $toDate,
            ],
            'currency' => $hospital->currency ?: 'USD',
            'patients' => $patientSummary,
            'appointments' => $appointmentSummary,
            'billing' => $billingSummary,
            'pharmacy' => $pharmacySummary,
            'clinical' => $clinicalSummary,
            'can' => [
                'patients' => $canPatients,
                'appointments' => $canAppointments,
                'billing' => $canBilling,
                'pharmacy' => $canPharmacy,
                'admissions' => $canAdmissions,
                'anc' => $canAnc,
            ],
            'analytics' => $intelligence->reportsAnalytics($hospital->id, $from, $to, $user),
        ]);
    }

    public function exportPayments(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('billing.view'), 403);
        $hospital = Hospital::default();

        $fromDate = (string) $request->query('from', today()->subDays(29)->toDateString());
        $toDate = (string) $request->query('to', today()->toDateString());
        $from = Carbon::parse($fromDate)->startOfDay();
        $to = Carbon::parse($toDate)->endOfDay();

        $payments = Payment::query()
            ->whereHas('invoice', fn ($q) => $q->where('hospital_id', $hospital->id))
            ->whereBetween('paid_at', [$from, $to])
            ->with(['invoice.patient:id,mrn,first_name,last_name', 'recorder:id,name'])
            ->orderByDesc('paid_at')
            ->get();

        return response()->streamDownload(function () use ($payments) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Paid At', 'Invoice Number', 'MRN', 'Patient', 'Method', 'Amount', 'Reference', 'Recorded By']);
            foreach ($payments as $payment) {
                $patient = $payment->invoice?->patient;
                fputcsv($out, [
                    $payment->paid_at?->toDateTimeString(),
                    $payment->invoice?->invoice_number,
                    $patient?->mrn,
                    $patient ? "{$patient->first_name} {$patient->last_name}" : '',
                    $payment->method,
                    $payment->amount,
                    $payment->reference,
                    $payment->recorder?->name ?? 'System',
                ]);
            }
            fclose($out);
        }, "payments-{$fromDate}-to-{$toDate}.csv", ['Content-Type' => 'text/csv']);
    }
}
