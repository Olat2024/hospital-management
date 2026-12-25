<?php

namespace App\Http\Controllers;

use App\Models\FamilyCard;
use App\Models\Hospital;
use App\Models\Patient;
use App\Support\QuerySearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FamilyCardController extends Controller
{
    public function index(Request $request): Response
    {
        $hospital = Hospital::default();
        $search = trim((string) $request->query('search', ''));

        return Inertia::render('FamilyCards/Index', [
            'cards' => FamilyCard::query()
                ->where('hospital_id', $hospital->id)
                ->when($search !== '', fn ($query) => QuerySearch::whereLike($query, ['card_number', 'family_name', 'contact_name', 'phone'], $search))
                ->with(['patients:id,family_card_id,mrn,first_name,last_name'])
                ->latest()
                ->paginate(12)
                ->withQueryString(),
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('FamilyCards/Create');
    }

    public function edit(int $familyCard): Response
    {
        $familyCard = FamilyCard::query()
            ->where('hospital_id', Hospital::default()->id)
            ->findOrFail($familyCard);

        return Inertia::render('FamilyCards/Create', [
            'card' => $familyCard->only([
                'id',
                'card_number',
                'family_name',
                'contact_name',
                'phone',
                'address',
            ]),
        ]);
    }

    public function storeCard(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'family_name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);
        $hospital = Hospital::default();

        do {
            $cardNumber = 'FC-'.now()->format('ymd').'-'.Str::upper(Str::random(6));
        } while (FamilyCard::where('card_number', $cardNumber)->exists());

        $familyCard = FamilyCard::create([
            ...$validated,
            'hospital_id' => $hospital->id,
            'card_number' => $cardNumber,
        ]);

        return redirect()->route('family-cards.index')
            ->with('success', "Family card {$familyCard->card_number} created successfully.");
    }

    public function updateCard(Request $request, int $familyCard): RedirectResponse
    {
        $validated = $request->validate([
            'family_name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);
        $familyCard = FamilyCard::query()
            ->where('hospital_id', Hospital::default()->id)
            ->findOrFail($familyCard);
        $familyCard->update($validated);

        return redirect()->route('family-cards.index')
            ->with('success', "Family card {$familyCard->card_number} updated successfully.");
    }

    public function store(Request $request, int $patient): RedirectResponse
    {
        $validated = $request->validate([
            'family_card_number' => ['nullable', 'string', 'max:50'],
            'family_name' => ['required_without:family_card_number', 'nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
            'relationship' => ['nullable', 'string', 'max:100'],
        ]);
        $hospital = Hospital::default();

        DB::transaction(function () use ($patient, $hospital, $validated) {
            $patient = Patient::query()
                ->where('hospital_id', $hospital->id)
                ->lockForUpdate()
                ->findOrFail($patient);

            if ($patient->family_card_id) {
                throw ValidationException::withMessages([
                    'family_card_number' => 'This patient already belongs to a family card.',
                ]);
            }

            if (! empty($validated['family_card_number'])) {
                $familyCard = FamilyCard::query()
                    ->where('hospital_id', $hospital->id)
                    ->where('card_number', $validated['family_card_number'])
                    ->first();

                if (! $familyCard) {
                    throw ValidationException::withMessages([
                        'family_card_number' => 'No family card with that number was found.',
                    ]);
                }
            } else {
                do {
                    $cardNumber = 'FC-'.now()->format('ymd').'-'.Str::upper(Str::random(6));
                } while (FamilyCard::where('card_number', $cardNumber)->exists());

                $familyCard = FamilyCard::create([
                    'hospital_id' => $hospital->id,
                    'card_number' => $cardNumber,
                    'family_name' => $validated['family_name'],
                    'contact_name' => $validated['contact_name'] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'address' => $validated['address'] ?? null,
                ]);
            }

            $patient->update([
                'family_card_id' => $familyCard->id,
                'family_relationship' => $validated['relationship'] ?? null,
            ]);
        });

        return back()->with('success', 'Patient linked to the family card.');
    }
}
