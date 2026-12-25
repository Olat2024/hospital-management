<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\AntenatalCard;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Payment;
use App\Services\HospitalIntelligenceService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request, HospitalIntelligenceService $intelligence)
    {
        $user = $request->user();
        $hospital = Hospital::default();
        $hospitalId = $hospital->id;

        // If the logged-in user is a Doctor, fetch their specific schedule + patient vitals
        if ($user->hasRole('Doctor')) {
            $doctor = Doctor::where('user_id', $user->id)->first();

            $appointments = $doctor ? Appointment::with(['patient.latestVitalSign'])
                ->where('doctor_id', $doctor->id)
                ->whereDate('scheduled_at', today())
                ->orderBy('scheduled_at')
                ->get() : collect();

            $recentNotes = $doctor ? MedicalRecord::with('patient:id,mrn,first_name,last_name')
                ->where('doctor_id', $doctor->id)
                ->latest()
                ->take(5)
                ->get() : collect();

            return Inertia::render('Dashboard/Doctor', [
                'doctor' => $doctor,
                'appointments' => $appointments,
                'recentNotes' => $recentNotes,
                'stats' => [
                    'todayAppointments' => $appointments->count(),
                    'waiting' => $appointments->where('status', 'scheduled')->count(),
                    'completed' => $appointments->where('status', 'completed')->count(),
                    'activeAdmissions' => $user->can('admissions.view')
                        ? Admission::whereHas('patient', fn ($q) => $q->where('hospital_id', $hospitalId))
                            ->where('status', 'admitted')
                            ->count()
                        : 0,
                ],
                'intelligence' => $doctor
                    ? $intelligence->doctorDashboardIntelligence($hospitalId, $doctor->id, $appointments)
                    : null,
            ]);
        }

        // Default overview for Admins, Nurses, Pharmacists, and Receptionists (permission-scoped).
        $canViewPatients = $user->can('patients.view');
        $canViewAppointments = $user->can('appointments.view');
        $canViewAdmissions = $user->can('admissions.view');
        $canViewPharmacy = $user->can('pharmacy.view');
        $canViewBilling = $user->can('billing.view');
        $canViewAnc = $user->can('antenatal.view');

        return Inertia::render('Dashboard/Staff', [
            'currency' => $hospital->currency ?: 'USD',
            'stats' => [
                'totalPatients' => $canViewPatients
                    ? Patient::where('hospital_id', $hospitalId)->count()
                    : 0,
                'todayAppointments' => $canViewAppointments
                    ? Appointment::where('hospital_id', $hospitalId)
                        ->whereDate('scheduled_at', today())->count()
                    : 0,
                'waiting' => $canViewAppointments
                    ? Appointment::where('hospital_id', $hospitalId)
                        ->whereDate('scheduled_at', today())
                        ->where('status', 'scheduled')->count()
                    : 0,
                'doctors' => Doctor::where('hospital_id', $hospitalId)->active()->count(),
                'activeAdmissions' => $canViewAdmissions
                    ? Admission::whereHas('patient', fn ($q) => $q->where('hospital_id', $hospitalId))
                        ->where('status', 'admitted')
                        ->count()
                    : 0,
                'lowStockMedicines' => $canViewPharmacy
                    ? Medicine::where('hospital_id', $hospitalId)
                        ->where('is_active', true)
                        ->whereColumn('stock_quantity', '<=', 'reorder_level')
                        ->count()
                    : 0,
                'pendingPrescriptions' => $canViewPharmacy
                    ? MedicalRecord::whereNotNull('prescription')
                        ->where('prescription', '!=', '')
                        ->whereHas('patient', fn ($q) => $q->where('hospital_id', $hospitalId))
                        ->doesntHave('dispensations')
                        ->count()
                    : 0,
                'outstandingInvoices' => $canViewBilling
                    ? Invoice::where('hospital_id', $hospitalId)
                        ->whereIn('status', ['unpaid', 'partial'])
                        ->count()
                    : 0,
                'todayCollected' => $canViewBilling
                    ? (float) Payment::whereHas('invoice', fn ($q) => $q->where('hospital_id', $hospitalId))
                        ->whereDate('paid_at', today())
                        ->sum('amount')
                    : 0.0,
                'ancCards' => $canViewAnc
                    ? AntenatalCard::where('hospital_id', $hospitalId)->count()
                    : 0,
            ],
            'recentAppointments' => $canViewAppointments
                ? Appointment::with(['patient.latestVitalSign', 'doctor'])
                    ->where('hospital_id', $hospitalId)
                    ->whereDate('scheduled_at', today())
                    ->orderBy('scheduled_at')
                    ->take(6)
                    ->get()
                : [],
            'recentPatients' => $canViewPatients
                ? Patient::where('hospital_id', $hospitalId)
                    ->latest()
                    ->take(5)
                    ->get(['id', 'mrn', 'first_name', 'last_name', 'gender', 'phone', 'created_at'])
                : [],
            'intelligence' => $intelligence->staffDashboardIntelligence($hospitalId, $user),
        ]);
    }
}
