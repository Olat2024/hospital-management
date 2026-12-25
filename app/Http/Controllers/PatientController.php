<?php

namespace App\Http\Controllers;

use App\Models\Hospital;
use App\Models\Patient;
use App\Services\HospitalIntelligenceService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientController extends Controller
{
    /**
     * Patient directory with search + pagination.
     */
    public function index(Request $request)
    {
        $hospitalId = Hospital::default()->id;

        $canManage = $request->user()->can('patients.manage');
        $query = Patient::query()->where('hospital_id', $hospitalId);
        $query->withExists([
            'appointments',
            'medicalRecords',
            'vitalSigns',
            'invoices',
            'admissions',
            'referrals',
            'antenatalCards',
        ]);

        if ($canManage && $request->boolean('include_archived')) {
            $query->withTrashed();
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $like = '%'.mb_strtolower($search, 'UTF-8').'%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(mrn) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(phone) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
            });
        }

        $gender = $request->query('gender');
        if (in_array($gender, ['Male', 'Female', 'Other'], true)) {
            $query->where('gender', $gender);
        }

        return Inertia::render('Patients/Index', [
            'patients' => $query->orderBy('last_name')
                ->orderBy('first_name')
                ->paginate(12)
                ->withQueryString(),
            'filters' => [
                'search' => $search,
                'gender' => in_array($gender, ['Male', 'Female', 'Other'], true) ? $gender : '',
                'include_archived' => $canManage && $request->boolean('include_archived'),
            ],
            'can' => [
                'create' => $request->user()->can('patients.create'),
                'manage' => $canManage,
            ],
        ]);
    }

    /**
     * Lightweight JSON patient search for booking, billing, and ANC forms.
     */
    public function search(Request $request): JsonResponse
    {
        $hospitalId = Hospital::default()->id;
        $term = trim((string) $request->query('q', ''));
        $gender = $request->query('gender');

        $patients = Patient::query()
            ->where('hospital_id', $hospitalId)
            ->when(in_array($gender, ['Male', 'Female', 'Other'], true), fn ($q) => $q->where('gender', $gender))
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.mb_strtolower($term, 'UTF-8').'%';
                $q->where(fn ($sub) => $sub
                    ->whereRaw('LOWER(mrn) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(phone) LIKE ?', [$like]));
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(25)
            ->get(['id', 'mrn', 'first_name', 'last_name', 'dob', 'phone', 'address']);

        return response()->json($patients);
    }

    public function export(Request $request): StreamedResponse
    {
        $hospitalId = Hospital::default()->id;
        $search = trim((string) $request->query('search', ''));
        $gender = $request->query('gender');

        $patients = Patient::query()
            ->where('hospital_id', $hospitalId)
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.mb_strtolower($search, 'UTF-8').'%';
                $q->where(fn ($sub) => $sub
                    ->whereRaw('LOWER(mrn) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(phone) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]));
            })
            ->when(in_array($gender, ['Male', 'Female', 'Other'], true), fn ($q) => $q->where('gender', $gender))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return response()->streamDownload(function () use ($patients) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['MRN', 'First Name', 'Last Name', 'Gender', 'DOB', 'Blood Group', 'Phone', 'Email', 'Address', 'EMS', 'Pregnancy Status']);
            foreach ($patients as $patient) {
                fputcsv($out, [
                    $patient->mrn,
                    $patient->first_name,
                    $patient->last_name,
                    $patient->gender,
                    $patient->dob?->toDateString(),
                    $patient->blood_group,
                    $patient->phone,
                    $patient->email,
                    $patient->address,
                    $patient->is_ems_patient ? 'Yes' : 'No',
                    $patient->pregnancy_status,
                ]);
            }
            fclose($out);
        }, 'patients-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function create()
    {
        return Inertia::render('Patients/Create', [
            'can' => [
                'createPatient' => request()->user()->can('patients.create'),
                'manageFamilyCards' => request()->user()->can('family-cards.manage'),
                'manageAnc' => request()->user()->can('antenatal.manage'),
            ],
        ]);
    }

    public function createIndividual(Request $request)
    {
        $hospital = Hospital::default();
        $selectedFamilyCard = null;
        $familyCardId = $request->query('family_card_id');

        if ($familyCardId !== null) {
            $selectedFamilyCard = \App\Models\FamilyCard::query()
                ->where('hospital_id', $hospital->id)
                ->findOrFail($familyCardId);
        }

        return Inertia::render('Patients/IndividualCreate', [
            'familyCards' => \App\Models\FamilyCard::query()
                ->where('hospital_id', $hospital->id)
                ->orderBy('family_name')
                ->get(['id', 'card_number', 'family_name']),
            'selectedFamilyCard' => $selectedFamilyCard,
        ]);
    }

    public function store(Request $request)
    {
        $hospital = Hospital::default();
        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'dob' => 'required|date|before:today',
            'gender' => 'required|in:Male,Female,Other',
            'blood_group' => 'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-',
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email|max:255',
            'address' => 'required|string|max:1000',
            'city' => 'required|string|max:255',
            'state' => 'required|string|max:255',
            'allergies' => 'nullable|string|max:1000',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:20',
            'insurance_provider' => 'nullable|string|max:255',
            'insurance_number' => 'nullable|string|max:100',
            'family_card_id' => [
                'nullable',
                'integer',
                Rule::exists('family_cards', 'id')->where('hospital_id', $hospital->id),
            ],
            'family_relationship' => 'nullable|string|max:100',
            'is_ems_patient' => 'nullable|boolean',
        ]);

        // The schema stores a single address, so fold the location fields into it.
        $validated['address'] = collect([
            $validated['address'],
            $validated['city'],
            $validated['state'],
        ])->filter()->implode(', ');

        unset($validated['city'], $validated['state']);

        $patient = DB::transaction(function () use ($validated, $hospital) {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    return Patient::create($validated + [
                        'hospital_id' => $hospital->id,
                        'mrn' => self::nextMrn(),
                    ]);
                } catch (UniqueConstraintViolationException $e) {
                    if ($attempt === 4) {
                        throw $e;
                    }
                }
            }
        });

        return redirect()->route('patients.show', $patient)
            ->with('success', 'Patient registered successfully.');
    }

    public function edit(Request $request, int $patient)
    {
        $patient = Patient::query()
            ->where('hospital_id', Hospital::default()->id)
            ->findOrFail($patient);

        return Inertia::render('Patients/Edit', [
            'patient' => $patient,
            'familyCards' => \App\Models\FamilyCard::query()
                ->where('hospital_id', $patient->hospital_id)
                ->orderBy('family_name')
                ->get(['id', 'card_number', 'family_name']),
        ]);
    }

    public function update(Request $request, int $patient)
    {
        $patient = Patient::query()
            ->where('hospital_id', Hospital::default()->id)
            ->findOrFail($patient);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'dob' => ['required', 'date', 'before:today'],
            'gender' => ['required', 'in:Male,Female,Other'],
            'blood_group' => ['nullable', 'in:A+,A-,B+,B-,AB+,AB-,O+,O-'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:1000'],
            'allergies' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20'],
            'insurance_provider' => ['nullable', 'string', 'max:255'],
            'insurance_number' => ['nullable', 'string', 'max:100'],
            'family_card_id' => [
                'nullable',
                'integer',
                Rule::exists('family_cards', 'id')->where('hospital_id', $patient->hospital_id),
            ],
            'family_relationship' => ['nullable', 'string', 'max:100'],
            'pregnancy_status' => ['nullable', 'string', 'in:Not Pregnant,Pregnant,High Risk Pregnancy,Postpartum'],
            'is_ems_patient' => ['nullable', 'boolean'],
            'pregnancy_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $patient->update($validated);

        return redirect()->route('patients.show', $patient)
            ->with('success', 'Patient record updated successfully.');
    }

    public function destroy(Request $request, int $patient)
    {
        $patient = Patient::query()
            ->where('hospital_id', Hospital::default()->id)
            ->findOrFail($patient);

        $archived = DB::transaction(function () use ($patient) {
            $patient = Patient::query()
                ->whereKey($patient->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($patient->admissions()->where('status', 'admitted')->exists()) {
                return false;
            }

            if ($patient->hasClinicalHistory()) {
                $patient->delete();

                return true;
            }

            $patient->forceDelete();

            return null;
        });

        if ($archived === false) {
            return back()->with('error', 'This patient has an active admission and cannot be archived until discharge.');
        }

        return redirect()->route('patients.index')
            ->with(
                'success',
                $archived
                    ? 'Patient archived because their clinical or billing history must be preserved. You can restore the record later.'
                    : 'Empty patient record permanently deleted.',
            );
    }

    public function restore(Request $request, int $patient)
    {
        $patient = Patient::withTrashed()
            ->where('hospital_id', Hospital::default()->id)
            ->findOrFail($patient);

        abort_unless($patient->trashed(), 404);
        $patient->restore();

        return redirect()->route('patients.index', ['include_archived' => 1])
            ->with('success', 'Patient record restored successfully.');
    }

    public function show(Request $request, Patient $patient, HospitalIntelligenceService $intelligence)
    {
        $hospital = Hospital::default();
        abort_unless($patient->hospital_id === $hospital->id, 404);

        $canViewAppointments = $request->user()->can('appointments.view');
        $canViewMedicalRecords = $request->user()->can('medical-records.view');
        $canViewVitals = $request->user()->can('nursing.view') || $request->user()->can('nursing.vitals.view');
        $canViewAnc = $request->user()->can('antenatal.view');
        $canViewBilling = $request->user()->can('billing.view');
        $relations = [];

        if ($canViewAppointments) {
            $relations['appointments'] = fn ($query) => $query->orderByDesc('scheduled_at');
            $relations[] = 'appointments.doctor';
        }

        if ($canViewMedicalRecords) {
            $relations['medicalRecords'] = fn ($query) => $query
                ->orderByDesc('created_at')
                ->with(['doctor', 'recordedBy:id,name']);
            $relations['referrals'] = fn ($query) => $query->orderByDesc('referred_at')->with('doctor');
        }

        if ($request->user()->can('admissions.view')) {
            $relations['admissions'] = fn ($query) => $query
                ->orderByDesc('admitted_at')
                ->with(['admittedBy:id,name', 'dischargedBy:id,name']);
        }

        $relations['familyCard.patients'] = fn ($query) => $query->orderBy('last_name')->orderBy('first_name');
        if ($canViewVitals) {
            $relations['vitalSigns'] = fn ($query) => $query
                ->orderByDesc('recorded_at')
                ->with('recorder:id,name');
        }
        if ($canViewAnc) {
            $relations['antenatalCards'] = fn ($query) => $query->orderByDesc('booking_date');
        }
        if ($canViewBilling) {
            $relations['invoices'] = fn ($query) => $query->orderByDesc('issued_at')->orderByDesc('id');
        }

        $patient->load($relations);

        $canFlags = [
            'viewAppointments' => $canViewAppointments,
            'viewMedicalRecords' => $canViewMedicalRecords,
            'viewVitals' => $canViewVitals,
            'nursingStation' => $request->user()->can('nursing.view'),
            'viewAnc' => $canViewAnc,
            'manageAnc' => $request->user()->can('antenatal.manage'),
            'viewBilling' => $canViewBilling,
            'createBilling' => $request->user()->can('billing.create'),
            'managePatient' => $request->user()->can('patients.manage'),
            'manageVitals' => $request->user()->can('nursing.manage') || $request->user()->can('nursing.vitals.manage'),
            'addNote' => $request->user()->can('medical-records.create'),
            'addReferral' => $request->user()->can('referrals.create'),
            'manageFamilyCard' => $request->user()->can('family-cards.manage'),
            'viewAdmissions' => $request->user()->can('admissions.view'),
            'manageAdmissions' => $request->user()->can('admissions.manage'),
            'bookAppointment' => $request->user()->can('appointments.create'),
        ];

        return Inertia::render('Patients/Show', [
            'patient' => $patient,
            'hospitalTimezone' => $hospital->timezone ?: config('app.timezone'),
            'currency' => $hospital->currency ?: 'USD',
            'hasClinicalHistory' => $patient->hasClinicalHistory(),
            'can' => $canFlags,
            'clinicalInsight' => $intelligence->patientClinicalSummary($patient, $canFlags),
        ]);
    }

    /**
     * Medical Record Number, e.g. MRN-261023-00001
     *
     * Sequences per day, derived from the highest MRN issued that day so
     * deletions never cause a duplicate (the column is unique).
     */
    protected static function nextMrn(): string
    {
        $prefix = 'MRN-'.now()->format('ymd').'-';

        $last = Patient::withTrashed()
            ->where('mrn', 'like', $prefix.'%')
            ->orderByDesc('mrn')
            ->lockForUpdate()
            ->value('mrn');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return sprintf('%s%05d', $prefix, $next);
    }
}
