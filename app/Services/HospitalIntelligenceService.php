<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\AntenatalCard;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\PharmacyStockMovement;
use App\Models\User;
use App\Models\VitalSign;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class HospitalIntelligenceService
{
    /**
     * Generate permission-scoped AI operational insights, clinical risk signals,
     * and 14-day interactive trend series for the main staff dashboard.
     */
    public function staffDashboardIntelligence(int $hospitalId, User $user): array
    {
        $insights = [];
        $scoreDeductions = 0;

        $canVitals = $user->can('nursing.view') || $user->can('nursing.vitals.view') || $user->can('patients.view');
        $canPharmacy = $user->can('pharmacy.view');
        $canBilling = $user->can('billing.view');
        $canAppointments = $user->can('appointments.view');
        $canAdmissions = $user->can('admissions.view');
        $canAnc = $user->can('antenatal.view');

        if ($canVitals) {
            $recentVitals = VitalSign::query()
                ->whereHas('patient', fn ($q) => $q->where('hospital_id', $hospitalId))
                ->where('recorded_at', '>=', now()->subHours(72))
                ->with('patient:id,mrn,first_name,last_name')
                ->orderByDesc('recorded_at')
                ->limit(150)
                ->get()
                ->unique('patient_id');

            $flaggedPatients = [];
            foreach ($recentVitals as $vital) {
                $flags = $this->vitalWarningLabels($vital);
                if (! empty($flags) && $vital->patient) {
                    $flaggedPatients[] = [
                        'id' => $vital->patient->id,
                        'name' => "{$vital->patient->first_name} {$vital->patient->last_name}",
                        'mrn' => $vital->patient->mrn,
                        'flags' => $flags,
                        'recorded_at' => $vital->recorded_at?->diffForHumans(),
                    ];
                }
            }

            if (count($flaggedPatients) > 0) {
                $scoreDeductions += min(25, count($flaggedPatients) * 6);
                $insights[] = [
                    'id' => 'clinical-vitals-risk',
                    'severity' => count($flaggedPatients) >= 3 ? 'critical' : 'warning',
                    'category' => 'Clinical Triage',
                    'title' => count($flaggedPatients).' patient'.(count($flaggedPatients) === 1 ? '' : 's').' flagged with abnormal recent vitals',
                    'summary' => 'Automated vital-sign screening detected elevated blood pressure, pyrexia, or low SpO2 within the past 72 hours.',
                    'metric' => count($flaggedPatients).' flagged',
                    'recommendation' => 'Prioritize physician or nurse follow-up for highlighted charts before routine queue visits.',
                    'items' => array_slice(array_map(fn ($p) => "{$p['name']} ({$p['mrn']}): ".implode(', ', $p['flags']), $flaggedPatients), 0, 4),
                    'actionRoute' => $user->can('nursing.view') ? 'nursing.index' : ($user->can('nursing.vitals.view') ? 'nursing.vitals.index' : 'patients.index'),
                    'actionLabel' => 'Review vitals',
                ];
            }
        }

        if ($canPharmacy) {
            $forecast = $this->pharmacyRunway($hospitalId);
            $atRisk = $forecast['atRisk'];
            if (count($atRisk) > 0) {
                $outCount = collect($atRisk)->where('stock_quantity', 0)->count();
                $scoreDeductions += min(20, $outCount * 5 + count($atRisk) * 2);
                $insights[] = [
                    'id' => 'pharmacy-runway',
                    'severity' => $outCount > 0 ? 'critical' : 'warning',
                    'category' => 'Pharmacy Forecast',
                    'title' => count($atRisk).' active medicine'.(count($atRisk) === 1 ? '' : 's').' at stockout risk',
                    'summary' => $outCount > 0
                        ? "{$outCount} item(s) are completely out of stock and others are projected to run dry within 7 days at current dispensing velocity."
                        : 'Projected stock runway drops below 7 days based on 30-day dispensation demand.',
                    'metric' => $outCount > 0 ? "{$outCount} out of stock" : count($atRisk).' low runway',
                    'recommendation' => 'Trigger supplier purchase orders for critical SKUs and check unfulfilled prescriptions.',
                    'items' => array_slice(array_map(
                        fn ($item) => "{$item['label']} — {$item['stock_quantity']} left (".($item['days_remaining'] === null ? 'Below reorder' : "~{$item['days_remaining']}d runway").')',
                        $atRisk
                    ), 0, 4),
                    'actionRoute' => 'pharmacy.index',
                    'actionLabel' => 'Open pharmacy',
                ];
            }
        }

        if ($canBilling) {
            $current7d = (float) Payment::query()
                ->whereHas('invoice', fn ($q) => $q->where('hospital_id', $hospitalId))
                ->whereBetween('paid_at', [now()->subDays(6)->startOfDay(), now()->endOfDay()])
                ->sum('amount');
            $prior7d = (float) Payment::query()
                ->whereHas('invoice', fn ($q) => $q->where('hospital_id', $hospitalId))
                ->whereBetween('paid_at', [now()->subDays(13)->startOfDay(), now()->subDays(7)->endOfDay()])
                ->sum('amount');

            $overdueQuery = Invoice::query()
                ->where('hospital_id', $hospitalId)
                ->whereIn('status', ['unpaid', 'partial'])
                ->where(function ($q) {
                    $q->where('due_at', '<', today()->toDateString())
                        ->orWhere(fn ($sub) => $sub->whereNull('due_at')->where('issued_at', '<=', today()->subDays(7)->toDateString()));
                });

            $overdueCount = (clone $overdueQuery)->count();
            $overdueBalance = (float) (clone $overdueQuery)->selectRaw('COALESCE(SUM(total - amount_paid), 0) as bal')->value('bal');

            if ($overdueCount > 0) {
                $scoreDeductions += min(18, $overdueCount * 2);
                $insights[] = [
                    'id' => 'billing-receivables',
                    'severity' => $overdueCount >= 5 ? 'warning' : 'info',
                    'category' => 'Revenue Health',
                    'title' => "{$overdueCount} aging unpaid/partial invoice".($overdueCount === 1 ? '' : 's'),
                    'summary' => 'Open receivables have passed their due date or remain unsettled more than 7 days after issue.',
                    'metric' => number_format($overdueBalance, 2).' due',
                    'recommendation' => 'Follow up on partial balances and clear billing bottlenecks at discharge/checkout.',
                    'items' => [],
                    'actionRoute' => 'billing.index',
                    'actionLabel' => 'Inspect invoices',
                ];
            } elseif ($current7d > 0 || $prior7d > 0) {
                $growth = $prior7d > 0 ? round((($current7d - $prior7d) / $prior7d) * 100, 1) : 100.0;
                $insights[] = [
                    'id' => 'billing-velocity',
                    'severity' => $growth >= 0 ? 'positive' : 'info',
                    'category' => 'Revenue Velocity',
                    'title' => $growth >= 0
                        ? "Collections tracking +{$growth}% vs prior 7 days"
                        : 'Collections down '.abs($growth).'% vs prior 7 days',
                    'summary' => 'Rolling 7-day cashflow comparison against the preceding 7-day baseline.',
                    'metric' => ($growth >= 0 ? '+' : '')."{$growth}%",
                    'recommendation' => 'Monitor payment channel mix and daily settlement rates in Payment Analytics.',
                    'items' => [],
                    'actionRoute' => 'billing.analytics',
                    'actionLabel' => 'View analytics',
                ];
            }
        }

        if ($canAppointments) {
            $recentAppts = Appointment::query()
                ->where('hospital_id', $hospitalId)
                ->where('scheduled_at', '>=', now()->subDays(14)->startOfDay())
                ->get(['status', 'scheduled_at']);

            $total14 = $recentAppts->count();
            $missed14 = $recentAppts->whereIn('status', ['no_show', 'cancelled'])->count();
            $missRate = $total14 > 0 ? round(($missed14 / $total14) * 100, 1) : 0.0;

            if ($total14 >= 3 && $missRate >= 20) {
                $scoreDeductions += 10;
                $insights[] = [
                    'id' => 'appointment-noshow',
                    'severity' => 'warning',
                    'category' => 'Patient Flow',
                    'title' => "Elevated missed-visit rate ({$missRate}% over 14 days)",
                    'summary' => "{$missed14} of {$total14} recent appointments ended as no-shows or cancellations.",
                    'metric' => "{$missRate}% attrition",
                    'recommendation' => 'Confirm scheduled visits a day ahead and rebalance overloaded clinic time slots.',
                    'items' => [],
                    'actionRoute' => 'appointments.index',
                    'actionLabel' => 'Manage schedule',
                ];
            }
        }

        if ($canAdmissions) {
            $longStays = Admission::query()
                ->whereHas('patient', fn ($q) => $q->where('hospital_id', $hospitalId))
                ->where('status', 'admitted')
                ->where('admitted_at', '<=', now()->subDays(7))
                ->with('patient:id,mrn,first_name,last_name')
                ->get();

            if ($longStays->isNotEmpty()) {
                $scoreDeductions += min(10, $longStays->count() * 3);
                $insights[] = [
                    'id' => 'inpatient-los',
                    'severity' => 'info',
                    'category' => 'Inpatient Utilization',
                    'title' => $longStays->count().' inpatient'.($longStays->count() === 1 ? '' : 's').' admitted over 7 days',
                    'summary' => 'Prolonged length of stay detected; review discharge readiness and ward capacity.',
                    'metric' => $longStays->count().' long stay',
                    'recommendation' => 'Conduct multidisciplinary ward rounds on extended-stay cases.',
                    'items' => $longStays->take(4)->map(fn ($a) => ($a->patient ? "{$a->patient->first_name} {$a->patient->last_name} ({$a->patient->mrn})" : 'Patient').' — admitted '.$a->admitted_at?->diffForHumans())->all(),
                    'actionRoute' => 'admissions.index',
                    'actionLabel' => 'View admissions',
                ];
            }
        }

        if ($canAnc) {
            $overdueEddCount = AntenatalCard::query()
                ->where('hospital_id', $hospitalId)
                ->whereNotNull('expected_delivery_date')
                ->whereDate('expected_delivery_date', '<', today()->toDateString())
                ->count();

            if ($overdueEddCount > 0) {
                $insights[] = [
                    'id' => 'anc-overdue-edd',
                    'severity' => 'info',
                    'category' => 'Maternal Care',
                    'title' => "{$overdueEddCount} ANC card".($overdueEddCount === 1 ? '' : 's').' past Expected Delivery Date',
                    'summary' => 'Booked maternal patients have passed their recorded EDD; confirm delivery outcomes or follow-up visits.',
                    'metric' => "{$overdueEddCount} ANC review",
                    'recommendation' => 'Update post-delivery status or contact expectant mothers for obstetric assessment.',
                    'items' => [],
                    'actionRoute' => 'antenatal.index',
                    'actionLabel' => 'Open ANC registry',
                ];
            }
        }

        if (empty($insights)) {
            $insights[] = [
                'id' => 'system-optimal',
                'severity' => 'positive',
                'category' => 'Operational Readiness',
                'title' => 'All monitored hospital modules operating within normal thresholds',
                'summary' => 'No critical vital-sign outliers, acute medicine stockouts, or abnormal scheduling bottlenecks were detected.',
                'metric' => 'Healthy',
                'recommendation' => 'Continue routine triage, inventory monitoring, and daily reconciliation.',
                'items' => [],
                'actionRoute' => 'reports.index',
                'actionLabel' => 'Open Analytics Hub',
            ];
        }

        $healthScore = max(45, 100 - $scoreDeductions);

        return [
            'healthScore' => $healthScore,
            'healthLabel' => $healthScore >= 85 ? 'Optimal' : ($healthScore >= 65 ? 'Attention Needed' : 'Action Required'),
            'insights' => $insights,
            'trends' => $this->dailySeries($hospitalId, now()->subDays(13)->startOfDay(), now()->endOfDay(), $canAppointments, $canBilling),
        ];
    }

    /**
     * AI shift brief and patient triage acuity scoring for the Doctor workspace.
     */
    public function doctorDashboardIntelligence(int $hospitalId, int $doctorId, Collection $todayAppointments): array
    {
        $patientAlerts = [];
        foreach ($todayAppointments as $appointment) {
            if (! $appointment->patient) {
                continue;
            }
            $flags = $appointment->patient->latestVitalSign
                ? $this->vitalWarningLabels($appointment->patient->latestVitalSign)
                : [];
            $acuity = count($flags) >= 2 ? 'high' : (count($flags) === 1 ? 'moderate' : 'routine');

            $patientAlerts[$appointment->id] = [
                'acuity' => $acuity,
                'flags' => $flags,
            ];
        }

        $highPriorityCount = collect($patientAlerts)->whereIn('acuity', ['high', 'moderate'])->count();
        $recent14 = Appointment::query()
            ->where('hospital_id', $hospitalId)
            ->where('doctor_id', $doctorId)
            ->where('scheduled_at', '>=', now()->subDays(13)->startOfDay())
            ->get(['status']);

        $completed14 = $recent14->where('status', 'completed')->count();
        $total14 = $recent14->count();
        $completionRate = $total14 > 0 ? round(($completed14 / $total14) * 100, 1) : 100.0;

        $pendingRx = MedicalRecord::query()
            ->where('doctor_id', $doctorId)
            ->whereNotNull('prescription')
            ->where('prescription', '!=', '')
            ->where('created_at', '>=', now()->subDays(7))
            ->doesntHave('dispensations')
            ->count();

        return [
            'triageByAppointment' => $patientAlerts,
            'highPriorityCount' => $highPriorityCount,
            'completionRate14d' => $completionRate,
            'consultations14d' => $completed14,
            'pendingDispenseCount' => $pendingRx,
            'briefSummary' => $highPriorityCount > 0
                ? "{$highPriorityCount} patient(s) in today's queue carry abnormal latest vital signs requiring priority review."
                : "All patients with recorded vitals in today's queue fall within standard baseline ranges.",
        ];
    }

    /**
     * Interactive chart datasets and AI executive brief for Reports & Analytics Hub.
     */
    public function reportsAnalytics(int $hospitalId, Carbon $from, Carbon $to, User $user): array
    {
        $canAppointments = $user->can('appointments.view');
        $canBilling = $user->can('billing.view');
        $canPharmacy = $user->can('pharmacy.view');

        $dailySeries = $this->dailySeries($hospitalId, $from, $to, $canAppointments, $canBilling);

        $peakHours = [];
        if ($canAppointments) {
            $appts = Appointment::query()
                ->where('hospital_id', $hospitalId)
                ->whereBetween('scheduled_at', [$from, $to])
                ->get(['scheduled_at']);

            $hourBuckets = array_fill(7, 13, 0); // 07:00 - 19:00 clinic window
            foreach ($appts as $appt) {
                if (! $appt->scheduled_at) {
                    continue;
                }
                $h = (int) $appt->scheduled_at->format('G');
                $bucket = max(7, min(19, $h));
                $hourBuckets[$bucket]++;
            }

            foreach ($hourBuckets as $hour => $count) {
                $peakHours[] = [
                    'hour' => sprintf('%02d:00', $hour),
                    'count' => $count,
                ];
            }
        }

        $topMedicines = [];
        if ($canPharmacy) {
            $movements = PharmacyStockMovement::query()
                ->where('type', 'dispensed')
                ->whereBetween('recorded_at', [$from, $to])
                ->whereHas('medicine', fn ($q) => $q->where('hospital_id', $hospitalId))
                ->with('medicine:id,name,strength,stock_quantity,reorder_level')
                ->get();

            $days = max(1, $from->diffInDays($to) + 1);
            $topMedicines = $movements->groupBy('medicine_id')
                ->map(function (Collection $rows) use ($days) {
                    $med = $rows->first()->medicine;
                    $dispensed = (int) $rows->sum('quantity');
                    $burnRate = $dispensed / $days;
                    $daysLeft = $burnRate > 0 && $med ? (int) floor($med->stock_quantity / $burnRate) : null;

                    return [
                        'id' => $med?->id,
                        'name' => $med ? trim($med->name.' '.($med->strength ?? '')) : 'Unknown',
                        'dispensed' => $dispensed,
                        'currentStock' => (int) ($med?->stock_quantity ?? 0),
                        'daysLeft' => $daysLeft,
                    ];
                })
                ->sortByDesc('dispensed')
                ->values()
                ->take(6)
                ->all();
        }

        $executive = $this->staffDashboardIntelligence($hospitalId, $user);

        return [
            'dailySeries' => $dailySeries,
            'peakHours' => $peakHours,
            'topMedicines' => $topMedicines,
            'insights' => $executive['insights'],
            'healthScore' => $executive['healthScore'],
            'healthLabel' => $executive['healthLabel'],
        ];
    }

    /**
     * Pharmacy 30-day demand velocity & stockout runway forecasts.
     */
    public function pharmacyRunway(int $hospitalId): array
    {
        $medicines = Medicine::query()
            ->where('hospital_id', $hospitalId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'strength', 'dosage_form', 'unit_price', 'stock_quantity', 'reorder_level']);

        $dispensed30 = PharmacyStockMovement::query()
            ->where('type', 'dispensed')
            ->where('recorded_at', '>=', now()->subDays(30))
            ->whereIn('medicine_id', $medicines->pluck('id'))
            ->get(['medicine_id', 'quantity'])
            ->groupBy('medicine_id')
            ->map(fn (Collection $rows) => (int) $rows->sum('quantity'));

        $forecasts = [];
        $atRisk = [];
        $restockBudget = 0.0;

        foreach ($medicines as $med) {
            $used30 = (int) ($dispensed30[$med->id] ?? 0);
            $burnRate = round($used30 / 30, 2);
            $daysRemaining = $burnRate > 0 ? (int) floor($med->stock_quantity / $burnRate) : null;
            $needsRestock = $med->stock_quantity <= $med->reorder_level || ($daysRemaining !== null && $daysRemaining <= 7);

            $suggestedOrder = 0;
            if ($needsRestock) {
                $targetStock = max($med->reorder_level * 2, (int) ceil($burnRate * 21), 10);
                $suggestedOrder = max(0, $targetStock - $med->stock_quantity);
                $restockBudget += $suggestedOrder * (float) $med->unit_price;
            }

            $entry = [
                'id' => $med->id,
                'label' => trim($med->name.' '.($med->strength ?? '')),
                'stock_quantity' => $med->stock_quantity,
                'reorder_level' => $med->reorder_level,
                'used_30d' => $used30,
                'daily_burn' => $burnRate,
                'days_remaining' => $daysRemaining,
                'suggested_order' => $suggestedOrder,
                'needs_restock' => $needsRestock,
            ];

            $forecasts[] = $entry;
            if ($needsRestock) {
                $atRisk[] = $entry;
            }
        }

        usort($atRisk, function ($a, $b) {
            $aKey = $a['stock_quantity'] === 0 ? -1 : ($a['days_remaining'] ?? 999);
            $bKey = $b['stock_quantity'] === 0 ? -1 : ($b['days_remaining'] ?? 999);

            return $aKey <=> $bKey;
        });

        return [
            'forecasts' => $forecasts,
            'atRisk' => $atRisk,
            'atRiskCount' => count($atRisk),
            'restockEstimatedValue' => round($restockBudget, 2),
        ];
    }

    /**
     * Individual patient AI clinical insight summary computed from loaded chart relations.
     */
    public function patientClinicalSummary(Patient $patient, array $can): array
    {
        $signals = [];
        $score = 12; // Baseline healthy profile

        $vitals = $patient->relationLoaded('vitalSigns') ? $patient->vitalSigns : collect();
        $latestVital = $vitals->first();
        $previousVital = $vitals->skip(1)->first();

        $bmi = null;
        if ($latestVital && $latestVital->weight_kg && $latestVital->height_cm && (float) $latestVital->height_cm > 0) {
            $meters = (float) $latestVital->height_cm / 100;
            $bmi = round((float) $latestVital->weight_kg / ($meters * $meters), 1);
        }

        if ($latestVital) {
            $vitalFlags = $this->vitalWarningLabels($latestVital);
            foreach ($vitalFlags as $flag) {
                $score += 24;
                $signals[] = [
                    'tone' => 'danger',
                    'label' => 'Abnormal Vital Sign',
                    'detail' => $flag.' (recorded '.($latestVital->recorded_at?->diffForHumans() ?? 'recently').')',
                ];
            }

            if ($previousVital && $latestVital->systolic_blood_pressure && $previousVital->systolic_blood_pressure) {
                $delta = $latestVital->systolic_blood_pressure - $previousVital->systolic_blood_pressure;
                if (abs($delta) >= 15) {
                    $signals[] = [
                        'tone' => $delta > 0 ? 'warning' : 'info',
                        'label' => 'BP Trend Shift',
                        'detail' => 'Systolic BP changed by '.($delta > 0 ? "+{$delta}" : $delta)." mmHg since previous reading ({$previousVital->systolic_blood_pressure}/{$previousVital->diastolic_blood_pressure}).",
                    ];
                }
            }
        } elseif ($can['viewVitals'] ?? false) {
            $signals[] = [
                'tone' => 'info',
                'label' => 'Missing Baseline Vitals',
                'detail' => 'No vital sign measurements logged on chart yet.',
            ];
        }

        if (! empty($patient->allergies)) {
            $score += 10;
            $signals[] = [
                'tone' => 'warning',
                'label' => 'Documented Allergy',
                'detail' => $patient->allergies,
            ];
        }

        if ($patient->is_ems_patient) {
            $score += 12;
            $signals[] = [
                'tone' => 'warning',
                'label' => 'EMS Priority Flag',
                'detail' => 'Patient is flagged for Emergency Medical Services monitoring.',
            ];
        }

        $admissions = $patient->relationLoaded('admissions') ? $patient->admissions : collect();
        $activeAdmission = $admissions->firstWhere('status', 'admitted');
        if ($activeAdmission) {
            $daysIn = $activeAdmission->admitted_at ? (int) $activeAdmission->admitted_at->diffInDays(now()) : 0;
            $score += $daysIn >= 7 ? 20 : 12;
            $signals[] = [
                'tone' => $daysIn >= 7 ? 'warning' : 'info',
                'label' => 'Active Inpatient Stay',
                'detail' => "Admitted {$daysIn} day".($daysIn === 1 ? '' : 's').' ago'.($activeAdmission->ward ? " ({$activeAdmission->ward})" : '').'.',
            ];
        }

        $ancCards = $patient->relationLoaded('antenatalCards') ? $patient->antenatalCards : collect();
        foreach ($ancCards as $card) {
            if ($card->expected_delivery_date && Carbon::parse($card->expected_delivery_date)->isPast()) {
                $score += 15;
                $signals[] = [
                    'tone' => 'warning',
                    'label' => 'ANC Past Expected Delivery Date',
                    'detail' => 'Recorded EDD '.Carbon::parse($card->expected_delivery_date)->toDateString().' has passed — confirm delivery status.',
                ];
                break;
            }
        }

        if ($can['viewBilling'] ?? false) {
            $invoices = $patient->relationLoaded('invoices') ? $patient->invoices : collect();
            $unpaidBalance = (float) $invoices
                ->whereIn('status', ['unpaid', 'partial'])
                ->sum(fn ($inv) => max(0, (float) $inv->total - (float) $inv->amount_paid));
            if ($unpaidBalance > 0) {
                $signals[] = [
                    'tone' => 'info',
                    'label' => 'Open Billing Balance',
                    'detail' => 'Outstanding unpaid/partial balance of '.number_format($unpaidBalance, 2).' across '.$invoices->whereIn('status', ['unpaid', 'partial'])->count().' invoice(s).',
                ];
            }
        }

        if (empty($signals)) {
            $signals[] = [
                'tone' => 'success',
                'label' => 'Stable Baseline',
                'detail' => 'No active clinical warning flags, overdue ANC alerts, or abnormal recent vitals detected.',
            ];
        }

        $cappedScore = min(98, $score);
        $riskLevel = $cappedScore >= 55 ? 'high' : ($cappedScore >= 30 ? 'moderate' : 'low');

        $vitalTrend = $vitals->take(8)->reverse()->values()->map(fn ($v) => [
            'label' => $v->recorded_at?->format('M d H:i') ?? '',
            'systolic' => $v->systolic_blood_pressure ? (int) $v->systolic_blood_pressure : null,
            'diastolic' => $v->diastolic_blood_pressure ? (int) $v->diastolic_blood_pressure : null,
            'pulse' => $v->pulse_rate ? (int) $v->pulse_rate : null,
            'temp' => $v->temperature_celsius ? (float) $v->temperature_celsius : null,
            'spo2' => $v->oxygen_saturation ? (int) $v->oxygen_saturation : null,
        ])->all();

        return [
            'riskLevel' => $riskLevel,
            'riskScore' => $cappedScore,
            'bmi' => $bmi,
            'signals' => $signals,
            'vitalTrend' => $vitalTrend,
        ];
    }

    /**
     * Evaluate standard early-warning vitals thresholds.
     */
    public function vitalWarningLabels(VitalSign $vital): array
    {
        $flags = [];
        $sys = $vital->systolic_blood_pressure ? (int) $vital->systolic_blood_pressure : null;
        $dia = $vital->diastolic_blood_pressure ? (int) $vital->diastolic_blood_pressure : null;
        $temp = $vital->temperature_celsius !== null ? (float) $vital->temperature_celsius : null;
        $spo2 = $vital->oxygen_saturation ? (int) $vital->oxygen_saturation : null;
        $pulse = $vital->pulse_rate ? (int) $vital->pulse_rate : null;

        if (($sys && $sys >= 140) || ($dia && $dia >= 90)) {
            $severe = ($sys !== null && $sys >= 160) || ($dia !== null && $dia >= 100);
            $flags[] = ($severe ? 'Severe BP ' : 'Elevated BP ').($sys ?? '?').'/'.($dia ?? '?').' mmHg';
        }
        if ($temp !== null && $temp >= 38.0) {
            $flags[] = "Pyrexia {$temp}°C";
        }
        if ($spo2 !== null && $spo2 < 94) {
            $flags[] = "Low SpO2 {$spo2}%";
        }
        if ($pulse !== null && ($pulse > 110 || $pulse < 50)) {
            $flags[] = ($pulse > 110 ? 'Tachycardia ' : 'Bradycardia ')."{$pulse} bpm";
        }

        return $flags;
    }

    /**
     * Driver-agnostic daily bucketed series for Appointments & Revenue.
     */
    protected function dailySeries(int $hospitalId, Carbon $from, Carbon $to, bool $includeAppointments, bool $includeBilling): array
    {
        $days = [];
        $cursor = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();

        // Cap series granularity cleanly to 45 days max in case of huge custom ranges
        if ($cursor->diffInDays($end) > 45) {
            $cursor = $end->copy()->subDays(44);
        }

        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();
            $days[$key] = [
                'date' => $key,
                'label' => $cursor->format('M j'),
                'appointments' => 0,
                'revenue' => 0.0,
            ];
            $cursor->addDay();
        }

        $windowStart = Carbon::parse(array_key_first($days))->startOfDay();
        $windowEnd = Carbon::parse(array_key_last($days))->endOfDay();

        if ($includeAppointments) {
            $appts = Appointment::query()
                ->where('hospital_id', $hospitalId)
                ->whereBetween('scheduled_at', [$windowStart, $windowEnd])
                ->get(['scheduled_at']);

            foreach ($appts as $appt) {
                if (! $appt->scheduled_at) {
                    continue;
                }
                $key = $appt->scheduled_at->toDateString();
                if (isset($days[$key])) {
                    $days[$key]['appointments']++;
                }
            }
        }

        if ($includeBilling) {
            $payments = Payment::query()
                ->whereHas('invoice', fn ($q) => $q->where('hospital_id', $hospitalId))
                ->whereBetween('paid_at', [$windowStart, $windowEnd])
                ->get(['paid_at', 'amount']);

            foreach ($payments as $payment) {
                if (! $payment->paid_at) {
                    continue;
                }
                $key = $payment->paid_at->toDateString();
                if (isset($days[$key])) {
                    $days[$key]['revenue'] = round($days[$key]['revenue'] + (float) $payment->amount, 2);
                }
            }
        }

        return array_values($days);
    }
}
