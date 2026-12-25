<?php

namespace App\Http\Middleware;

use App\Models\Hospital;
use App\Models\HospitalSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Determine which props are always shared with the front-end.
     *
     * @return array<string, mixed>
     */
        /**
     * Determine which props are always shared with the front-end.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $activeHospital = null;
        $setup = null;

        // Wrap all DB queries in a try-catch to prevent 500 errors 
        // if the database is slow, maxed out on connections, or missing tables.
        try {
            $activeHospital = Hospital::query()->where('is_active', true)->first();
            
            if ($activeHospital) {
                $setup = HospitalSetup::query()->where('hospital_id', $activeHospital->id)->first();
            }
        } catch (\Throwable $e) {
            // Log the error for debugging, but don't crash the page
            Log::warning('Inertia Share DB Query Failed: ' . $e->getMessage());
        }

        $hospital = $user ? $activeHospital : null;

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                // Spatie roles for role-based navigation.
                'roles' => $user ? $user->getRoleNames() : [],
                'permissions' => $user ? $user->getAllPermissions()->pluck('name') : [],
            ],
            // Hospital branding shown in the application shell.
            'hospital' => $hospital ? [
                'id' => $hospital->id,
                'name' => $setup?->name ?: $hospital->name,
                'tagline' => $setup?->tagline ?: $hospital->tagline,
                'primary_color' => $setup?->primary_color ?: ($hospital->primary_color ?: '#176b87'),
                'secondary_color' => $setup?->secondary_color ?: ($hospital->secondary_color ?: '#159a83'),
                'phone' => $setup?->phone ?: $hospital->phone,
                'email' => $setup?->email ?: $hospital->email,
                'address' => $setup?->address ?: $hospital->address,
                'currency' => $setup?->currency ?: ($hospital->currency ?: 'USD'),
            ] : null,
            // Logo from HospitalSetup (new rich setup) or fallback to Hospital (legacy)
            'hospital_logo_url' => $setup?->logo_url ?? $hospital?->logo_url,
            'hospital_favicon_url' => $setup?->favicon_url ?? $activeHospital?->favicon_url,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }
}
