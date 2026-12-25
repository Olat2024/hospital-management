<!-- resources/js/Pages/Dashboard/Staff.vue -->
<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import AnalyticsChart from '@/Components/AnalyticsChart.vue';
import AiInsightModal from '@/Components/AiInsightModal.vue';

const props = defineProps({
    currency: { type: String, default: 'USD' },
    stats: Object,
    recentAppointments: Array,
    recentPatients: { type: Array, default: () => [] },
    intelligence: { type: Object, default: () => ({ healthScore: 100, healthLabel: 'Optimal', insights: [], trends: [] }) },
});

const selectedInsight = ref(null);
const showAllInsightsModal = ref(false);

const trendSeries = computed(() => {
    const showRevenue = can('billing.view');
    const showAppts = can('appointments.view');
    if (!showRevenue && !showAppts) return [];

    return (props.intelligence?.trends || []).map((day) => ({
        label: day.label,
        primary: showRevenue ? Number(day.revenue || 0) : Number(day.appointments || 0),
        secondary: showRevenue && showAppts ? Number(day.appointments || 0) : 0,
    }));
});

const page = usePage();
const roles = computed(() => page.props.auth.roles || []);
const permissions = computed(() => page.props.auth.permissions || []);
const userName = computed(() => page.props.auth.user?.name || 'there');
const isAdmin = computed(() => roles.value.includes('Admin') || roles.value.includes('super-admin'));
const can = (permission) => isAdmin.value || permissions.value.includes(permission);

const greetingName = computed(() => (
    roles.value.includes('Doctor') && !/^Dr\.?\s/i.test(userName.value)
        ? `Dr. ${userName.value}`
        : userName.value
));

const money = (amount) => new Intl.NumberFormat(undefined, {
    style: 'currency',
    currency: props.currency || 'USD',
    maximumFractionDigits: 2,
}).format(Number(amount || 0));

const statusBadge = {
    scheduled: 'bg-primary',
    completed: 'bg-success',
    cancelled: 'bg-secondary',
    no_show: 'bg-danger',
};

const todayLabel = new Date().toLocaleDateString(undefined, {
    weekday: 'long',
    month: 'long',
    day: 'numeric',
});
</script>

<template>
    <AppLayout>
        <div class="clinical-page">
            <header class="app-page-header">
                <div class="app-page-header-content">
                    <div class="app-page-eyebrow">Hospital command center</div>
                    <h1 class="app-page-title">Welcome back, {{ greetingName }}</h1>
                    <p class="app-page-description">{{ todayLabel }} — live clinical and operational overview.</p>
                </div>
                <div class="app-page-header-actions">
                    <Link v-if="can('patients.create')" :href="route('patients.create.individual')" class="quick-action-chip">
                        <i class="bi bi-person-plus text-primary" /> Register patient
                    </Link>
                    <Link v-if="can('appointments.create')" :href="route('appointments.create')" class="quick-action-chip">
                        <i class="bi bi-calendar-plus text-success" /> Book appointment
                    </Link>
                    <Link v-if="can('nursing.vitals.view') || can('nursing.view')" :href="can('nursing.view') ? route('nursing.index') : route('nursing.vitals.index')" class="quick-action-chip">
                        <i class="bi bi-heart-pulse text-danger" /> Record vitals
                    </Link>
                    <Link v-if="can('billing.create')" :href="route('billing.create')" class="quick-action-chip">
                        <i class="bi bi-receipt text-primary" /> New invoice
                    </Link>
                </div>
            </header>

            <!-- Primary KPI Strip -->
            <section class="row g-3 mb-4" aria-label="Hospital statistics">
                <div v-if="can('appointments.view')" class="col-sm-6 col-xl-3">
                    <div class="kpi-tile kpi-tile-blue h-100">
                        <span class="kpi-tile-icon"><i class="bi bi-calendar-check" /></span>
                        <div>
                            <div class="kpi-tile-label">Today's appointments</div>
                            <div class="kpi-tile-value">{{ stats.todayAppointments }}</div>
                            <div class="kpi-tile-sub">{{ stats.waiting }} waiting to be seen</div>
                        </div>
                    </div>
                </div>
                <div v-if="can('patients.view')" class="col-sm-6 col-xl-3">
                    <div class="kpi-tile kpi-tile-green h-100">
                        <span class="kpi-tile-icon"><i class="bi bi-people" /></span>
                        <div>
                            <div class="kpi-tile-label">Registered patients</div>
                            <div class="kpi-tile-value">{{ stats.totalPatients }}</div>
                            <div class="kpi-tile-sub">{{ stats.doctors }} active doctors</div>
                        </div>
                    </div>
                </div>
                <div v-if="can('billing.view')" class="col-sm-6 col-xl-3">
                    <div class="kpi-tile kpi-tile-teal h-100">
                        <span class="kpi-tile-icon"><i class="bi bi-cash-coin" /></span>
                        <div>
                            <div class="kpi-tile-label">Collected today</div>
                            <div class="kpi-tile-value">{{ money(stats.todayCollected) }}</div>
                            <div class="kpi-tile-sub">{{ stats.outstandingInvoices }} unpaid / partial invoices</div>
                        </div>
                    </div>
                </div>
                <div v-if="can('pharmacy.view')" class="col-sm-6 col-xl-3">
                    <div class="kpi-tile kpi-tile-amber h-100">
                        <span class="kpi-tile-icon"><i class="bi bi-capsule" /></span>
                        <div>
                            <div class="kpi-tile-label">Pharmacy queue</div>
                            <div class="kpi-tile-value">{{ stats.pendingPrescriptions }}</div>
                            <div class="kpi-tile-sub">{{ stats.lowStockMedicines }} low-stock item{{ stats.lowStockMedicines === 1 ? '' : 's' }}</div>
                        </div>
                    </div>
                </div>
                <div v-if="can('admissions.view')" class="col-sm-6 col-xl-3">
                    <div class="kpi-tile kpi-tile-violet h-100">
                        <span class="kpi-tile-icon"><i class="bi bi-hospital" /></span>
                        <div>
                            <div class="kpi-tile-label">Active admissions</div>
                            <div class="kpi-tile-value">{{ stats.activeAdmissions }}</div>
                            <div class="kpi-tile-sub">Current inpatients</div>
                        </div>
                    </div>
                </div>
                <div v-if="can('antenatal.view')" class="col-sm-6 col-xl-3">
                    <div class="kpi-tile kpi-tile-rose h-100">
                        <span class="kpi-tile-icon"><i class="bi bi-person-vcard" /></span>
                        <div>
                            <div class="kpi-tile-label">ANC cards on file</div>
                            <div class="kpi-tile-value">{{ stats.ancCards }}</div>
                            <div class="kpi-tile-sub">Maternal care</div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- AI Operational Intelligence & 14-Day Trend -->
            <section class="row g-4 mb-4" aria-label="AI insights and operational trends">
                <div :class="trendSeries.length ? 'col-lg-7' : 'col-12'">
                    <div class="card ai-command-card h-100">
                        <div class="card-body p-4">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="ai-pill"><i class="bi bi-stars" /> AI Insights</span>
                                    <span class="small text-muted fw-semibold">Automated clinical &amp; operational screening</span>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="ai-score-badge">
                                        <span class="small text-muted">Readiness</span>
                                        <strong :class="(intelligence?.healthScore ?? 100) >= 85 ? 'text-success' : (intelligence?.healthScore ?? 100) >= 65 ? 'text-warning-emphasis' : 'text-danger'">
                                            {{ intelligence?.healthScore ?? 100 }}/100
                                        </strong>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary"
                                        @click="selectedInsight = null; showAllInsightsModal = true"
                                    >
                                        Full brief
                                    </button>
                                </div>
                            </div>

                            <div class="row g-2">
                                <div
                                    v-for="item in (intelligence?.insights || []).slice(0, 4)"
                                    :key="item.id"
                                    class="col-md-6"
                                >
                                    <div
                                        class="ai-insight-item h-100 d-flex flex-column justify-content-between"
                                        :class="`ai-insight-${item.severity}`"
                                        role="button"
                                        tabindex="0"
                                        @click="selectedInsight = item; showAllInsightsModal = true"
                                        @keydown.enter="selectedInsight = item; showAllInsightsModal = true"
                                    >
                                        <div>
                                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                                <span class="small fw-bold text-uppercase text-muted">{{ item.category }}</span>
                                                <span v-if="item.metric" class="badge bg-light text-dark border">{{ item.metric }}</span>
                                            </div>
                                            <div class="fw-semibold text-dark small mb-1">{{ item.title }}</div>
                                            <div class="small text-muted" style="font-size: 0.78rem">{{ item.recommendation }}</div>
                                        </div>
                                        <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center small">
                                            <span class="text-primary fw-semibold">Inspect insight</span>
                                            <i class="bi bi-arrow-up-right text-primary" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="trendSeries.length" class="col-lg-5">
                    <div class="card analytics-chart-card h-100">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div>
                                    <div class="app-page-eyebrow mb-0">14-day pulse</div>
                                    <h2 class="h6 fw-bold mb-0">
                                        {{ can('billing.view') ? 'Collections & Patient Flow' : 'Appointment Velocity' }}
                                    </h2>
                                </div>
                                <Link
                                    v-if="can('hospital.view') || can('billing.view') || can('appointments.view')"
                                    :href="route('reports.index')"
                                    class="btn btn-sm btn-outline-secondary"
                                >
                                    Analytics
                                </Link>
                            </div>
                            <AnalyticsChart
                                :items="trendSeries"
                                :primary-label="can('billing.view') ? 'Revenue' : 'Appointments'"
                                :secondary-label="can('billing.view') && can('appointments.view') ? 'Appointments' : ''"
                                :format-primary="(v) => can('billing.view') ? money(v) : `${v} visits`"
                                :format-secondary="(v) => `${v} visits`"
                                :height="195"
                            />
                        </div>
                    </div>
                </div>
            </section>

            <AiInsightModal
                :show="showAllInsightsModal"
                :insight="selectedInsight"
                :insights="intelligence?.insights || []"
                :health-score="intelligence?.healthScore ?? null"
                :health-label="intelligence?.healthLabel || ''"
                @close="showAllInsightsModal = false; selectedInsight = null"
            />

            <div class="row g-4">
                <div v-if="can('appointments.view')" :class="can('patients.view') && recentPatients.length ? 'col-lg-8' : 'col-12'">
                    <section class="card clinical-panel h-100">
                        <div class="card-header">
                            <div>
                                <div class="app-page-eyebrow mb-0">Daily schedule</div>
                                <h2>Today's appointments</h2>
                            </div>
                            <Link :href="route('appointments.index')" class="btn btn-primary btn-sm">
                                View schedule <i class="bi bi-arrow-right ms-1" />
                            </Link>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Time</th>
                                        <th>Patient</th>
                                        <th>Doctor</th>
                                        <th>Latest Vitals</th>
                                        <th>Status</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="appointment in recentAppointments" :key="appointment.id">
                                        <td><strong>{{ appointment.scheduled_time }}</strong></td>
                                        <td>
                                            <template v-if="appointment.patient">
                                                <div class="fw-semibold">{{ appointment.patient.first_name }} {{ appointment.patient.last_name }}</div>
                                                <div class="small text-muted"><code>{{ appointment.patient.mrn }}</code></div>
                                            </template>
                                            <span v-else class="text-muted">Unknown</span>
                                        </td>
                                        <td>
                                            <template v-if="appointment.doctor">
                                                Dr. {{ appointment.doctor.first_name }} {{ appointment.doctor.last_name }}
                                            </template>
                                            <span v-else class="text-muted">Unassigned</span>
                                        </td>
                                        <td class="small">
                                            <template v-if="appointment.patient?.latest_vital_sign">
                                                <span class="badge bg-light text-dark border">
                                                    <template v-if="appointment.patient.latest_vital_sign.systolic_blood_pressure">
                                                        {{ appointment.patient.latest_vital_sign.systolic_blood_pressure }}/{{ appointment.patient.latest_vital_sign.diastolic_blood_pressure }}
                                                    </template>
                                                    <template v-if="appointment.patient.latest_vital_sign.temperature_celsius">
                                                        · {{ appointment.patient.latest_vital_sign.temperature_celsius }}°C
                                                    </template>
                                                </span>
                                            </template>
                                            <span v-else class="text-muted">Not recorded</span>
                                        </td>
                                        <td>
                                            <span class="badge text-capitalize" :class="statusBadge[appointment.status] || 'bg-secondary'">
                                                {{ appointment.status.replace('_', ' ') }}
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <Link
                                                v-if="appointment.patient && can('patients.view')"
                                                :href="route('patients.show', appointment.patient.id)"
                                                class="btn btn-sm btn-outline-primary"
                                            >
                                                Open chart
                                            </Link>
                                        </td>
                                    </tr>
                                    <tr v-if="recentAppointments.length === 0">
                                        <td colspan="6" class="text-center py-5 text-muted">
                                            <i class="bi bi-calendar2-x fs-3 d-block mb-2" />
                                            <div class="fw-semibold">No appointments scheduled for today</div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <div v-if="can('patients.view')" :class="can('appointments.view') ? 'col-lg-4' : 'col-12'">
                    <section class="card clinical-panel h-100">
                        <div class="card-header">
                            <div>
                                <div class="app-page-eyebrow mb-0">Directory</div>
                                <h2>Recent patients</h2>
                            </div>
                            <Link :href="route('patients.index')" class="btn btn-sm btn-outline-secondary">All patients</Link>
                        </div>
                        <div class="list-group list-group-flush">
                            <Link
                                v-for="patient in recentPatients"
                                :key="patient.id"
                                :href="route('patients.show', patient.id)"
                                class="list-group-item list-group-item-action d-flex align-items-center justify-content-between py-3"
                            >
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="avatar-initials">
                                        {{ (patient.first_name?.[0] || '') + (patient.last_name?.[0] || '') }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="fw-semibold text-truncate">{{ patient.first_name }} {{ patient.last_name }}</div>
                                        <div class="small text-muted"><code>{{ patient.mrn }}</code> · {{ patient.gender }}</div>
                                    </div>
                                </div>
                                <i class="bi bi-chevron-right text-muted small" />
                            </Link>
                            <div v-if="recentPatients.length === 0" class="list-group-item text-center py-5 text-muted">
                                No patients registered yet.
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
