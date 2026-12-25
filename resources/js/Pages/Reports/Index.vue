<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import AnalyticsChart from '@/Components/AnalyticsChart.vue';
import AiInsightModal from '@/Components/AiInsightModal.vue';

const props = defineProps({
    filters: Object,
    currency: String,
    patients: Object,
    appointments: Object,
    billing: Object,
    pharmacy: Object,
    clinical: Object,
    can: Object,
    analytics: {
        type: Object,
        default: () => ({ dailySeries: [], peakHours: [], topMedicines: [], insights: [], healthScore: 100, healthLabel: 'Optimal' }),
    },
});

const from = ref(props.filters.from);
const to = ref(props.filters.to);
const showAiModal = ref(false);
const activeInsight = ref(null);

const applyFilter = () => router.get(route('reports.index'), {
    from: from.value,
    to: to.value,
}, { preserveState: true, replace: true });

const money = (amount) => new Intl.NumberFormat(undefined, {
    style: 'currency',
    currency: props.currency || 'USD',
    maximumFractionDigits: 2,
}).format(Number(amount || 0));

const printReport = () => window.print();

const dailyChartItems = computed(() => (props.analytics?.dailySeries || []).map((day) => ({
    label: day.label,
    primary: props.can.billing ? Number(day.revenue || 0) : Number(day.appointments || 0),
    secondary: props.can.billing && props.can.appointments ? Number(day.appointments || 0) : 0,
})));

const maxHourCount = computed(() => Math.max(1, ...(props.analytics?.peakHours || []).map((h) => h.count)));
</script>

<template>
    <AppLayout>
        <div class="clinical-page">
            <header class="app-page-header">
                <div class="app-page-header-content">
                    <div class="app-page-eyebrow">Operations &amp; audit</div>
                    <h1 class="app-page-title">Hospital Reports &amp; Exports</h1>
                    <p class="app-page-description">Period summary from {{ filters.from }} to {{ filters.to }} with CSV exports.</p>
                </div>
                <div class="app-page-header-actions no-print">
                    <form class="d-flex flex-wrap align-items-center gap-2" @submit.prevent="applyFilter">
                        <input v-model="from" type="date" class="form-control form-control-sm" aria-label="From date">
                        <span class="text-muted small">to</span>
                        <input v-model="to" type="date" class="form-control form-control-sm" aria-label="To date">
                        <button type="submit" class="btn btn-sm btn-primary">Apply</button>
                    </form>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="printReport">
                        <i class="bi bi-printer me-1" /> Print
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-primary"
                        @click="activeInsight = null; showAiModal = true"
                    >
                        <i class="bi bi-stars me-1" /> AI Executive Brief
                    </button>
                </div>
            </header>

            <!-- AI Executive Strip & Readiness -->
            <section v-if="analytics?.insights?.length" class="card ai-command-card mb-4" aria-label="AI executive insights">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="ai-pill"><i class="bi bi-stars" /> AI Executive Brief</span>
                            <span class="small text-muted fw-semibold">Automated period anomalies, stockout runway &amp; triage alerts</span>
                        </div>
                        <div class="ai-score-badge">
                            <span class="small text-muted">Hospital Health</span>
                            <strong :class="analytics.healthScore >= 85 ? 'text-success' : analytics.healthScore >= 65 ? 'text-warning-emphasis' : 'text-danger'">
                                {{ analytics.healthScore }}/100 · {{ analytics.healthLabel }}
                            </strong>
                        </div>
                    </div>
                    <div class="row g-3">
                        <div v-for="insight in analytics.insights.slice(0, 3)" :key="insight.id" class="col-md-4">
                            <div
                                class="ai-insight-item h-100"
                                :class="`ai-insight-${insight.severity}`"
                                role="button"
                                tabindex="0"
                                @click="activeInsight = insight; showAiModal = true"
                                @keydown.enter="activeInsight = insight; showAiModal = true"
                            >
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <span class="small text-uppercase fw-bold text-muted">{{ insight.category }}</span>
                                    <span v-if="insight.metric" class="badge bg-light text-dark border">{{ insight.metric }}</span>
                                </div>
                                <div class="fw-bold text-dark small mb-1">{{ insight.title }}</div>
                                <div class="small text-muted">{{ insight.summary }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Interactive Trend & Peak Load Charts -->
            <section v-if="dailyChartItems.length || analytics?.peakHours?.length" class="row g-4 mb-4" aria-label="Interactive operational charts">
                <div v-if="dailyChartItems.length" :class="analytics?.peakHours?.length ? 'col-lg-8' : 'col-12'">
                    <div class="card analytics-chart-card h-100">
                        <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="app-page-eyebrow mb-0">Timeline</div>
                                <h2 class="h6 fw-bold mb-0">
                                    {{ can.billing ? 'Daily Revenue & Visit Volume' : 'Daily Visit Volume' }}
                                </h2>
                            </div>
                            <span class="small text-muted">{{ filters.from }} → {{ filters.to }}</span>
                        </div>
                        <div class="card-body">
                            <AnalyticsChart
                                :items="dailyChartItems"
                                :primary-label="can.billing ? 'Revenue collected' : 'Appointments'"
                                :secondary-label="can.billing && can.appointments ? 'Appointments' : ''"
                                :format-primary="(v) => can.billing ? money(v) : `${v} visits`"
                                :format-secondary="(v) => `${v} visits`"
                                :height="220"
                            />
                        </div>
                    </div>
                </div>

                <div v-if="analytics?.peakHours?.length" :class="dailyChartItems.length ? 'col-lg-4' : 'col-12'">
                    <div class="card analytics-chart-card h-100">
                        <div class="card-header bg-white border-bottom py-3">
                            <div class="app-page-eyebrow mb-0">Scheduling density</div>
                            <h2 class="h6 fw-bold mb-0">Peak Clinic Hours</h2>
                        </div>
                        <div class="card-body d-flex flex-column justify-content-between gap-2">
                            <div v-for="slot in analytics.peakHours" :key="slot.hour" class="d-flex align-items-center gap-2 small">
                                <span class="text-muted font-monospace" style="width: 44px">{{ slot.hour }}</span>
                                <div class="progress flex-grow-1" style="height: 8px; background: #edf2f7;">
                                    <div
                                        class="progress-bar bg-primary"
                                        :style="{ width: `${Math.round((slot.count / maxHourCount) * 100)}%` }"
                                    />
                                </div>
                                <span class="fw-semibold text-end" style="width: 24px">{{ slot.count }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Billing & Revenue -->
            <section v-if="can.billing && billing" class="mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h2 class="h6 text-uppercase text-muted fw-bold mb-0">Billing &amp; Revenue</h2>
                    <div class="d-flex gap-2 no-print">
                        <a :href="route('reports.payments.export', { from: filters.from, to: filters.to })" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-download me-1" /> Export payments CSV
                        </a>
                        <a :href="route('billing.export')" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-download me-1" /> Export invoices CSV
                        </a>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-sm-6 col-xl-3">
                        <div class="kpi-tile kpi-tile-green h-100">
                            <span class="kpi-tile-icon"><i class="bi bi-cash-stack" /></span>
                            <div>
                                <div class="kpi-tile-label">Collected in period</div>
                                <div class="kpi-tile-value">{{ money(billing.collectedInPeriod) }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl-3">
                        <div class="kpi-tile kpi-tile-blue h-100">
                            <span class="kpi-tile-icon"><i class="bi bi-receipt" /></span>
                            <div>
                                <div class="kpi-tile-label">Total billed in period</div>
                                <div class="kpi-tile-value">{{ money(billing.totalBilled) }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl-3">
                        <div class="kpi-tile kpi-tile-teal h-100">
                            <span class="kpi-tile-icon"><i class="bi bi-file-earmark-text" /></span>
                            <div>
                                <div class="kpi-tile-label">Invoices issued</div>
                                <div class="kpi-tile-value">{{ billing.invoicesIssued }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl-3">
                        <div class="kpi-tile kpi-tile-amber h-100">
                            <span class="kpi-tile-icon"><i class="bi bi-exclamation-circle" /></span>
                            <div>
                                <div class="kpi-tile-label">Outstanding balance</div>
                                <div class="kpi-tile-value">{{ money(billing.totalOutstanding) }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Patients & Appointments -->
            <div class="row g-4 mb-4">
                <div v-if="can.patients && patients" class="col-lg-6">
                    <section class="card clinical-panel h-100">
                        <div class="card-header">
                            <h2><i class="bi bi-people me-2 text-primary" />Patient directory summary</h2>
                            <a :href="route('patients.export')" class="btn btn-sm btn-outline-primary no-print">
                                <i class="bi bi-download me-1" /> Export CSV
                            </a>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-6">
                                    <div class="border rounded-3 p-3 bg-light">
                                        <div class="small text-muted">Total registered</div>
                                        <div class="h4 fw-bold mb-0">{{ patients.total }}</div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="border rounded-3 p-3 bg-light">
                                        <div class="small text-muted">New in period</div>
                                        <div class="h4 fw-bold text-primary mb-0">{{ patients.registeredInPeriod }}</div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-muted">Female</div>
                                    <div class="fw-bold">{{ patients.female }}</div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-muted">Male</div>
                                    <div class="fw-bold">{{ patients.male }}</div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-muted">EMS flagged</div>
                                    <div class="fw-bold text-warning-emphasis">{{ patients.emsFlagged }}</div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>

                <div v-if="can.appointments && appointments" class="col-lg-6">
                    <section class="card clinical-panel h-100">
                        <div class="card-header">
                            <h2><i class="bi bi-calendar3 me-2 text-primary" />Appointment activity (period)</h2>
                            <Link :href="route('appointments.index')" class="btn btn-sm btn-outline-secondary no-print">View schedule</Link>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-6">
                                    <div class="border rounded-3 p-3 bg-light">
                                        <div class="small text-muted">Total bookings</div>
                                        <div class="h4 fw-bold mb-0">{{ appointments.inPeriod }}</div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="border rounded-3 p-3 bg-light">
                                        <div class="small text-muted">Completed</div>
                                        <div class="h4 fw-bold text-success mb-0">{{ appointments.completed }}</div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="small text-muted">Cancelled</div>
                                    <div class="fw-bold">{{ appointments.cancelled }}</div>
                                </div>
                                <div class="col-6">
                                    <div class="small text-muted">No-show</div>
                                    <div class="fw-bold text-danger">{{ appointments.noShow }}</div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <!-- Pharmacy & Clinical Care -->
            <div class="row g-4">
                <div v-if="can.pharmacy && pharmacy" class="col-lg-7">
                    <section class="card clinical-panel h-100">
                        <div class="card-header">
                            <h2><i class="bi bi-capsule me-2 text-primary" />Pharmacy valuation &amp; dispensing</h2>
                            <a :href="route('pharmacy.export')" class="btn btn-sm btn-outline-primary no-print">
                                <i class="bi bi-download me-1" /> Export inventory CSV
                            </a>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <div class="border rounded-3 p-3 bg-light">
                                        <div class="small text-muted">Stock valuation</div>
                                        <div class="h4 fw-bold text-success mb-0">{{ money(pharmacy.stockValue) }}</div>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="border rounded-3 p-3 bg-light">
                                        <div class="small text-muted">Dispensations (period)</div>
                                        <div class="h4 fw-bold mb-0">{{ pharmacy.dispensationsInPeriod }}</div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-muted">Active products</div>
                                    <div class="fw-bold">{{ pharmacy.activeSkus }}</div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-muted">Units on hand</div>
                                    <div class="fw-bold">{{ pharmacy.totalUnits.toLocaleString() }}</div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-muted">Low-stock alerts</div>
                                    <div class="fw-bold" :class="pharmacy.lowStockCount > 0 ? 'text-danger' : 'text-success'">
                                        {{ pharmacy.lowStockCount }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>

                <div v-if="can.admissions || can.anc" class="col-lg-5">
                    <section class="card clinical-panel h-100">
                        <div class="card-header">
                            <h2><i class="bi bi-hospital me-2 text-primary" />Inpatient &amp; Maternal care</h2>
                        </div>
                        <div class="card-body d-flex flex-column gap-3">
                            <div v-if="can.admissions" class="d-flex justify-content-between align-items-center border-bottom pb-2">
                                <div>
                                    <div class="fw-semibold">Currently admitted inpatients</div>
                                    <div class="small text-muted">{{ clinical.admissionsInPeriod }} admitted during period</div>
                                </div>
                                <span class="badge bg-primary fs-6">{{ clinical.activeAdmissions }}</span>
                            </div>
                            <div v-if="can.anc" class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold">Registered ANC cards</div>
                                    <div class="small text-muted">{{ clinical.ancBookingsInPeriod }} booked during period</div>
                                </div>
                                <span class="badge bg-success fs-6">{{ clinical.totalAncCards }}</span>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <!-- Top Dispensed Medicines & Stock Runway -->
            <section v-if="can.pharmacy && analytics?.topMedicines?.length" class="card clinical-panel mt-4" aria-label="Top dispensed medicines">
                <div class="card-header">
                    <div>
                        <div class="app-page-eyebrow mb-0">Demand forecasting</div>
                        <h2>Top dispensed medicines &amp; stock runway</h2>
                    </div>
                    <Link :href="route('pharmacy.index')" class="btn btn-sm btn-outline-primary no-print">Open Pharmacy</Link>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Medicine</th>
                                <th class="text-end">Dispensed (period)</th>
                                <th class="text-end">Current stock</th>
                                <th class="text-end">Estimated runway</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="med in analytics.topMedicines" :key="med.name">
                                <td class="fw-semibold">{{ med.name }}</td>
                                <td class="text-end">{{ med.dispensed }} units</td>
                                <td class="text-end">{{ med.currentStock }} units</td>
                                <td class="text-end">
                                    <span
                                        v-if="med.daysLeft !== null"
                                        class="badge"
                                        :class="med.daysLeft <= 7 ? 'bg-danger' : med.daysLeft <= 14 ? 'bg-warning text-dark' : 'bg-success-subtle text-success border border-success-subtle'"
                                    >
                                        ~{{ med.daysLeft }} day{{ med.daysLeft === 1 ? '' : 's' }} left
                                    </span>
                                    <span v-else class="text-muted small">Low burn</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <AiInsightModal
                :show="showAiModal"
                :insight="activeInsight"
                :insights="analytics?.insights || []"
                :health-score="analytics?.healthScore ?? null"
                :health-label="analytics?.healthLabel || ''"
                @close="showAiModal = false; activeInsight = null"
            />
        </div>
    </AppLayout>
</template>
