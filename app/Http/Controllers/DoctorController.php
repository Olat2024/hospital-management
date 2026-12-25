<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\User;
use App\Support\QuerySearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Doctor directory + staff onboarding (Admin only).
 *
 * Every doctor needs a login account, so store() provisions a User with the
 * Doctor role. destroy() deactivates rather than deletes to preserve historical
 * clinical notes and doctor assignments.
 */
class DoctorController extends Controller
{
    public function index(Request $request)
    {
        $hospitalId = Hospital::default()->id;
        $search = trim((string) $request->query('search', ''));

        $query = Doctor::with('user')
            ->where(fn ($q) => $q->where('hospital_id', $hospitalId)->orWhereNull('hospital_id'))
            ->withCount('appointments');

        if ($search !== '') {
            $pattern = QuerySearch::pattern($search);
            $query->where(function ($q) use ($pattern) {
                $q->whereRaw('LOWER(first_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(specialization) LIKE ?', [$pattern])
                    ->orWhereHas('user', fn ($u) => $u->whereRaw('LOWER(email) LIKE ?', [$pattern]));
            });
        }

        return Inertia::render('Doctors/Index', [
            'doctors' => $query->orderBy('last_name')
                ->orderBy('first_name')
                ->paginate(12)
                ->withQueryString(),
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function create()
    {
        return Inertia::render('Doctors/Create', [
            'unlinkedDoctorUsers' => User::query()
                ->whereHas('roles', fn ($query) => $query->where('name', 'Doctor'))
                ->whereDoesntHave('doctorProfile')
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'specialization' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'is_active' => 'nullable|boolean',
            'email' => ['required_without:user_id', 'nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required_without:user_id', 'nullable', 'string', 'min:8'],
        ]);

        $doctor = DB::transaction(function () use ($validated) {
            if ($validated['user_id'] ?? false) {
                $user = User::query()->lockForUpdate()->findOrFail($validated['user_id']);

                if (! $user->hasRole('Doctor') || $user->doctorProfile()->exists()) {
                    throw ValidationException::withMessages([
                        'user_id' => 'Select an unlinked account with the Doctor role.',
                    ]);
                }

                $user->name = $validated['first_name'].' '.$validated['last_name'];
                $user->save();
            } else {
                $user = User::create([
                    'name' => $validated['first_name'].' '.$validated['last_name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                ]);

                // Doctors must land on the verified side of the verified middleware.
                $user->email_verified_at = now();
                $user->save();
                $user->assignRole('Doctor');
            }

            return Doctor::create([
                'user_id' => $user->id,
                'hospital_id' => Hospital::default()->id,
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'specialization' => $validated['specialization'],
                'phone' => $validated['phone'],
                'is_active' => $validated['is_active'] ?? true,
            ]);
        });

        return redirect()->route('doctors.index')
            ->with('success', "Dr. {$doctor->first_name} {$doctor->last_name} added successfully.");
    }

    public function edit(Doctor $doctor)
    {
        $hospitalId = Hospital::default()->id;
        abort_unless($doctor->hospital_id === null || $doctor->hospital_id === $hospitalId, 404);

        return Inertia::render('Doctors/Edit', [
            'doctor' => $doctor->load('user'),
        ]);
    }

    public function update(Request $request, Doctor $doctor)
    {
        $hospitalId = Hospital::default()->id;
        abort_unless($doctor->hospital_id === null || $doctor->hospital_id === $hospitalId, 404);
        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'specialization' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'is_active' => 'nullable|boolean',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($doctor->user_id)],
            'password' => 'nullable|string|min:8',
        ]);

        DB::transaction(function () use ($doctor, $validated) {
            $isActive = $validated['is_active'] ?? $doctor->is_active;

            $doctor->update([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'specialization' => $validated['specialization'],
                'phone' => $validated['phone'],
                'is_active' => $isActive,
            ]);

            $user = $doctor->user;

            $user->name = $validated['first_name'].' '.$validated['last_name'];
            $user->email = $validated['email'];
            $user->is_active = (bool) $isActive;

            if (! empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }

            $user->save();
        });

        return redirect()->route('doctors.index')
            ->with('success', "Dr. {$validated['last_name']} updated successfully.");
    }

    /**
     * Deactivate (never hard-delete) a doctor to preserve clinical records.
     */
    public function destroy(Request $request, Doctor $doctor)
    {
        $hospitalId = Hospital::default()->id;
        abort_unless($doctor->hospital_id === null || $doctor->hospital_id === $hospitalId, 404);

        DB::transaction(function () use ($doctor) {
            $doctor->update(['is_active' => false]);
            $doctor->user()->update(['is_active' => false]);
        });

        return redirect()->route('doctors.index')
            ->with('success', "Dr. {$doctor->last_name} deactivated. Existing records are preserved.");
    }
}
