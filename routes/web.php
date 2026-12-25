<?php

use App\Http\Controllers\AdmissionController;
use App\Http\Controllers\AntenatalController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\FamilyCardController;
use App\Http\Controllers\HospitalSettingsController;
use App\Http\Controllers\HospitalSetupController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MedicalRecordController;
use App\Http\Controllers\NursingController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PharmacyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\StaffController;
use App\Models\Hospital;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    $hospital = Hospital::query()->where('is_active', true)->first();
    $setup = $hospital?->setup;

    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'hospitalName' => $setup?->name ?: ($hospital?->name ?: 'Siloam Grace Clinic & Maternity Home'),
        'tagline' => $setup?->tagline ?: ($hospital?->tagline ?: 'Compassionate care. Connected teams.'),
        'logoUrl' => $setup?->logo_url ?? $hospital?->logo_url,
    ]);
});

// ---------------------------------------------------------
// Profile (auth only, no email verification required)
// ---------------------------------------------------------
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// ---------------------------------------------------------
// Core application (auth + verified email)
// ---------------------------------------------------------
Route::middleware(['auth', 'verified'])->group(function () {

    // Dashboard (every signed-in staff member)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Reports & CSV Exports
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/payments/export', [ReportController::class, 'exportPayments'])->name('reports.payments.export');

    // ACL: patient registration (Receptionist / Admin)
    Route::middleware(['permission:patients.create'])->group(function () {
        Route::get('/patients/create', [PatientController::class, 'create'])->name('patients.create');
        Route::get('/patients/create/individual', [PatientController::class, 'createIndividual'])->name('patients.create.individual');
        Route::post('/patients', [PatientController::class, 'store'])->name('patients.store');
    });

    Route::middleware('permission:patients.manage')->group(function () {
        Route::get('/patients/{patient}/edit', [PatientController::class, 'edit'])->name('patients.edit');
        Route::put('/patients/{patient}', [PatientController::class, 'update'])->name('patients.update');
        Route::delete('/patients/{patient}', [PatientController::class, 'destroy'])->name('patients.destroy');
        Route::post('/patients/{patient}/restore', [PatientController::class, 'restore'])->name('patients.restore');
    });

    Route::middleware(['permission:family-cards.manage'])->prefix('family-cards')->name('family-cards.')->group(function () {
        Route::get('/', [FamilyCardController::class, 'index'])->name('index');
        Route::get('/create', [FamilyCardController::class, 'create'])->name('create');
        Route::post('/', [FamilyCardController::class, 'storeCard'])->name('store');
        Route::get('/{familyCard}/edit', [FamilyCardController::class, 'edit'])->name('edit');
        Route::put('/{familyCard}', [FamilyCardController::class, 'updateCard'])->name('update');
    });

    Route::get('/anc', [AntenatalController::class, 'index'])
        ->middleware('permission:antenatal.view')
        ->name('antenatal.index');
    Route::get('/anc/create', [AntenatalController::class, 'create'])
        ->middleware('permission:antenatal.manage')
        ->name('antenatal.create');
    Route::post('/anc', [AntenatalController::class, 'store'])
        ->middleware('permission:antenatal.manage')
        ->name('antenatal.store');
    Route::get('/anc/{antenatalCard}', [AntenatalController::class, 'show'])
        ->middleware('permission:antenatal.view')
        ->name('antenatal.show');
    Route::post('/anc/{antenatalCard}/visits', [AntenatalController::class, 'storeVisit'])
        ->middleware('permission:antenatal.manage')
        ->name('antenatal.visits.store');

    // ACL: appointment booking (Receptionist / Admin)
    Route::middleware(['permission:appointments.create'])->group(function () {
        Route::get('/appointments/create', [AppointmentController::class, 'create'])->name('appointments.create');
        Route::post('/appointments', [AppointmentController::class, 'store'])->name('appointments.store');
    });

    // ACL: viewing a patient chart (Doctor / Receptionist / Admin)
    Route::middleware(['permission:patients.view'])->group(function () {
        // Explicit URIs registered before {patient} so they never bind.
        Route::get('/patients', [PatientController::class, 'index'])->name('patients.index');
        Route::get('/patients/search', [PatientController::class, 'search'])->name('patients.search');
        Route::get('/patients/export', [PatientController::class, 'export'])->name('patients.export');
        Route::get('/patients/{patient}', [PatientController::class, 'show'])->name('patients.show');
    });

    // ACL: viewing the appointment schedule (Doctor / Receptionist / Admin)
    Route::get('/appointments', [AppointmentController::class, 'index'])
        ->middleware('permission:appointments.view')
        ->name('appointments.index');

    // Status changes / reschedules. Auth + verified only: the controller allows
    // booking clerks (appointments.create) and Doctors, not just managers.
    Route::put('/appointments/{appointment}', [AppointmentController::class, 'update'])
        ->name('appointments.update');

    // ACL: writing clinical notes (Doctor / Admin)
    Route::post('/medical-records', [MedicalRecordController::class, 'store'])
        ->middleware('permission:medical-records.create')
        ->name('medical-records.store');

    Route::post('/patients/{patient}/family-card', [FamilyCardController::class, 'store'])
        ->middleware('permission:family-cards.manage')
        ->name('patients.family-card.store');

    Route::post('/patients/{patient}/referrals', [ReferralController::class, 'store'])
        ->middleware('permission:referrals.create')
        ->name('patients.referrals.store');

    Route::get('/admissions', [AdmissionController::class, 'index'])
        ->middleware('permission:admissions.view')
        ->name('admissions.index');

    Route::middleware('permission:admissions.manage')->group(function () {
        Route::post('/patients/{patient}/admissions', [AdmissionController::class, 'store'])
            ->name('patients.admissions.store');
        Route::post('/admissions/{admission}/discharge', [AdmissionController::class, 'discharge'])
            ->name('admissions.discharge');
    });

    Route::get('/nursing', [NursingController::class, 'index'])
        ->middleware('permission:nursing.view')
        ->name('nursing.index');

    Route::get('/vitals', [NursingController::class, 'vitals'])
        ->middleware('permission:nursing.vitals.view')
        ->name('nursing.vitals.index');

    Route::get('/nursing/ems', [NursingController::class, 'ems'])
        ->middleware('permission:nursing.view')
        ->name('nursing.ems');

    Route::post('/nursing/vitals', [NursingController::class, 'store'])
        ->middleware('permission:nursing.manage|nursing.vitals.manage')
        ->name('nursing.vitals.store');

    Route::get('/pharmacy', [PharmacyController::class, 'index'])
        ->middleware('permission:pharmacy.view')
        ->name('pharmacy.index');

    Route::get('/pharmacy/export', [PharmacyController::class, 'exportInventory'])
        ->middleware('permission:pharmacy.view')
        ->name('pharmacy.export');

    Route::middleware('permission:pharmacy.manage')->prefix('pharmacy')->name('pharmacy.')->group(function () {
        Route::post('/medicines', [PharmacyController::class, 'storeMedicine'])->name('medicines.store');
        Route::patch('/medicines/{medicine}', [PharmacyController::class, 'updateMedicine'])->name('medicines.update');
        Route::patch('/medicines/{medicine}/price', [PharmacyController::class, 'updateMedicinePrice'])->name('medicines.price');
        Route::patch('/medicines/{medicine}/deactivate', [PharmacyController::class, 'deactivateMedicine'])->name('medicines.deactivate');
        Route::post('/medicines/{medicine}/stock', [PharmacyController::class, 'receiveStock'])->name('stock.store');
        Route::post('/prescriptions/{record}/dispense', [PharmacyController::class, 'dispense'])->name('dispense');
    });

    // ACL: invoice records (Receptionist / Admin / Doctor view)
    Route::get('/billing', [InvoiceController::class, 'index'])
        ->middleware('permission:billing.view')
        ->name('billing.index');

    Route::get('/billing/export', [InvoiceController::class, 'export'])
        ->middleware('permission:billing.view')
        ->name('billing.export');

    Route::get('/billing/analytics', [InvoiceController::class, 'analytics'])
        ->middleware('permission:billing.view')
        ->name('billing.analytics');

    Route::get('/billing/create', [InvoiceController::class, 'create'])
        ->middleware('permission:billing.create')
        ->name('billing.create');

    Route::post('/billing', [InvoiceController::class, 'store'])
        ->middleware('permission:billing.create')
        ->name('billing.store');

    Route::get('/billing/{invoice}', [InvoiceController::class, 'show'])
        ->middleware('permission:billing.view')
        ->name('billing.show');

    Route::post('/billing/{invoice}/payments', [InvoiceController::class, 'recordPayment'])
        ->middleware('permission:billing.manage')
        ->name('billing.payments.store');

    Route::post('/billing/{invoice}/void', [InvoiceController::class, 'void'])
        ->middleware('permission:billing.manage')
        ->name('billing.void');

    // ACL: doctor directory & staff onboarding (Admin)
    Route::middleware(['permission:doctors.manage'])->prefix('doctors')->group(function () {
        Route::get('/', [DoctorController::class, 'index'])->name('doctors.index');
        Route::get('/create', [DoctorController::class, 'create'])->name('doctors.create');
        Route::post('/', [DoctorController::class, 'store'])->name('doctors.store');
        Route::get('/{doctor}/edit', [DoctorController::class, 'edit'])->name('doctors.edit');
        Route::put('/{doctor}', [DoctorController::class, 'update'])->name('doctors.update');
        Route::delete('/{doctor}', [DoctorController::class, 'destroy'])->name('doctors.destroy');
    });

    // ACL: staff accounts (Admin)
    Route::middleware('permission:users.manage')->prefix('staff')->name('staff.')->group(function () {
        Route::get('/', [StaffController::class, 'index'])->name('index');
        Route::get('/create', [StaffController::class, 'create'])->name('create');
        Route::post('/', [StaffController::class, 'store'])->name('store');
        Route::get('/{staff}/edit', [StaffController::class, 'edit'])->name('edit');
        Route::put('/{staff}', [StaffController::class, 'update'])->name('update');
        Route::delete('/{staff}', [StaffController::class, 'destroy'])->name('destroy');
    });
});

// ---------------------------------------------------------
// Administration: hospital setup + roles & permissions
// ---------------------------------------------------------
Route::prefix('settings')
    ->name('settings.')
    ->middleware(['auth', 'verified'])
    ->group(function () {

        // ---- Legacy single-hospital setup (kept for backward compatibility) ----
        Route::get('/hospital', [HospitalSettingsController::class, 'edit'])
            ->middleware('permission:hospital.manage')
            ->name('hospital');                       // → settings.hospital

        Route::put('/hospital', [HospitalSettingsController::class, 'update'])
            ->middleware('permission:hospital.manage')
            ->name('hospital.update');                // → settings.hospital.update

        // ---- Rich hospital setup (branding, social, colors, etc.) ----
        Route::get('/hospital-setup', [HospitalSetupController::class, 'edit'])
            ->middleware('permission:hospital.manage')
            ->name('hospital-setup.edit');            // → settings.hospital-setup.edit   ✅ FIXED

        Route::put('/hospital-setup', [HospitalSetupController::class, 'update'])
            ->middleware('permission:hospital.manage')
            ->name('hospital-setup.update');          // → settings.hospital-setup.update

        // ---- Roles & permissions ----
        Route::get('/roles', [RoleController::class, 'index'])
            ->middleware('permission:roles.manage')
            ->name('roles');                          // → settings.roles

        Route::post('/roles', [RoleController::class, 'store'])
            ->middleware('permission:roles.manage')
            ->name('roles.store');                    // → settings.roles.store

        Route::put('/roles/{role}', [RoleController::class, 'update'])
            ->middleware('permission:roles.manage')
            ->name('roles.update');                   // → settings.roles.update

        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
            ->middleware('permission:roles.manage')
            ->name('roles.destroy');                  // → settings.roles.destroy

        Route::post('/permissions', [RoleController::class, 'storePermission'])
            ->middleware('permission:roles.manage')
            ->name('permissions.store');              // → settings.permissions.store
    });

require __DIR__.'/auth.php';
