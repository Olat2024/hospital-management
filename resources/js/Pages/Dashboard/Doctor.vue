<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ClinicalModal from '@/Components/ClinicalModal.vue';

const props = defineProps({
    doctor: Object,
    appointments: Array,
    recentNotes: { type: Array, default: () => [] },
    stats: { type: Object, default: () => ({}) },
    intelligence: { type: Object, default: null },
});

const inspectedAppointment = ref(null);
const triageFor = (appointmentId) => props.intelligence?.triageByAppointment?.[appointmentId] || { acuity: 'routine', flags: [] };

const page = usePage();
const loginName = computed(() => page.props.auth.user?.name || 'there');
const greetingName = computed(() => (
    /^Dr\.?\s/i.test(loginName.value) ? loginName.value : `Dr. ${loginName.value}`
));

const todayLabel = new Date().toLocaleDateString(undefined, {
    weekday: 'long',
    month: 'long',
    day: 'numeric',
});

const markStatus = (appointmentId, status) => {
    router.put(route('appointments.update', appointmentId), { status }, { preserveScroll: true });
};
</script>

<template>
    <AppLayout>
        <div class="clinical-page">
            <header class="app-page-header">
                <div class="app-page-header-content">
                    <div class="app-page-eyebrow">Clinical workspace</div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h1 class="app-page-title">Welcome back, {{ greetingName }}</h1>
                        <span v-if="doctor?.specialization" class="badge bg-primary-subtle text-primary border border-primary-subtle">
                            {{ doctor.specialization }}
                        </span>
                    </div>
                    <p class="app-page-description">{{ todayLabel }} — your patient consultation queue and recent records.</p>
                </div>
                <div class="app-page-header-actions">
                    <Link :href="route('patients.index')" class="quick-action-chip">
                        <i class="bi bi-people text-primary" /> Patient directory
                    </Link>
                    <Link :href="route('appointments.index')" class="quick-action-chip">
                        <i class="bi bi-calendar3 text-success" /> Full schedule
                    </Link>
                </div>
            </header>

            <section class="row g-3 mb-4" aria-label="Schedule summary">
                <div class="col-sm-6 col-xl-3">
                    <div class="kpi-tile kpi-tile-blue h-100">
                        <span class="kpi-tile-icon"><i class="bi bi-calendar-check" /></span>
                        <div>
                            <div class="kpi-tile-label">Today's appointments</div>
                            <div class="kpi-tile-value">{{ stats.todayAppointments ?? appointments?.length ?? 0 }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="kpi-tile kpi-tile-amber h-100">
                        <span class="kpi-tile-icon"><i class="bi bi-hourglass-split" /></span>
                        <div>
                            <div class="kpi-tile-label">Waiting to be seen</div>
                            <div class="kpi-tile-value">{{ stats.waiting ?? (appointments?.filter((a) => a.status === 'scheduled').length || 0) }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="kpi-tile kpi-tile-green h-100">
                        <span class="kpi-tile-icon"><i class="bi bi-check2-circle" /></span>
                        <div>
                            <div class="kpi-tile-label">Completed today</div>
                            <div class="kpi-tile-value">{{ stats.completed ?? 0 }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="kpi-tile kpi-tile-violet h-100">
                        <span class="kpi-tile-icon"><i class="bi bi-hospital" /></span>
                        <div>
                            <div class="kpi-tile-label">Active inpatients</div>
                            <div class="kpi-tile-value">{{ stats.activeAdmissions ?? 0 }}</div>
                        </div>
                    </div>
                </div>
            </section>

            <div v-if="!doctor" class="alert alert-warning mb-4">
                Your account is not linked to a doctor profile. Please contact an administrator.
            </div>

            <!-- AI Shift Brief -->
            <section v-if="intelligence" class="card ai-command-card mb-4" aria-label="AI clinical shift brief">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3 py-3 px-4">
                    <div class="d-flex align-items-start gap-3">
                        <span class="ai-pill mt-1"><i class="bi bi-stars" /> AI Shift Brief</span>
                        <div>
                            <div class="fw-semibold text-dark">{{ intelligence.briefSummary }}</div>
                            <div class="small text-muted mt-1">
                                14-day completion rate: <strong>{{ intelligence.completionRate14d }}%</strong>
                                ({{ intelligence.consultations14d }} completed)
                                <template v-if="intelligence.pendingDispenseCount > 0">
                                    · <strong>{{ intelligence.pendingDispenseCount }}</strong> recent prescription(s) awaiting pharmacy dispensing
                                </template>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span v-if="intelligence.highPriorityCount > 0" class="badge bg-danger">
                            {{ intelligence.highPriorityCount }} abnormal vital alert{{ intelligence.highPriorityCount === 1 ? '' : 's' }}
                        </span>
                        <span v-else class="badge bg-success-subtle text-success border border-success-subtle">
                            Queue vitals stable
                        </span>
                    </div>
                </div>
            </section>

            <div class="row g-4">
                <div class="col-lg-8">
                    <section class="card clinical-panel h-100">
                        <div class="card-header">
                            <div>
                                <div class="app-page-eyebrow mb-0">Daily schedule</div>
                                <h2>Today's patient queue</h2>
                            </div>
                            <span class="badge bg-light text-dark border">
                                {{ appointments?.length || 0 }} visit{{ appointments?.length === 1 ? '' : 's' }}
                            </span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Time</th>
                                        <th>Patient</th>
                                        <th>Latest Vitals</th>
                                        <th>Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="appointment in appointments" :key="appointment.id">
                                        <td><strong>{{ appointment.scheduled_time }}</strong></td>
                                        <td>
                                            <div class="d-flex flex-wrap align-items-center gap-2">
                                                <span class="fw-semibold">{{ appointment.patient.first_name }} {{ appointment.patient.last_name }}</span>
                                                <span
                                                    v-if="triageFor(appointment.id).acuity === 'high'"
                                                    class="badge bg-danger"
                                                    title="Multiple abnormal vital signs"
                                                >
                                                    Priority
                                                </span>
                                                <span
                                                    v-else-if="triageFor(appointment.id).acuity === 'moderate'"
                                                    class="badge bg-warning text-dark"
                                                    title="Abnormal vital sign flagged"
                                                >
                                                    Watch
                                                </span>
                                            </div>
                                            <div class="small text-muted"><code>{{ appointment.patient.mrn }}</code> · {{ appointment.patient.phone || '—' }}</div>
                                        </td>
                                        <td class="small">
                                            <template v-if="appointment.patient.latest_vital_sign">
                                                <div class="d-flex flex-wrap gap-1">
                                                    <span v-if="appointment.patient.latest_vital_sign.systolic_blood_pressure" class="badge bg-light text-dark border">
                                                        BP {{ appointment.patient.latest_vital_sign.systolic_blood_pressure }}/{{ appointment.patient.latest_vital_sign.diastolic_blood_pressure }}
                                                    </span>
                                                    <span v-if="appointment.patient.latest_vital_sign.temperature_celsius" class="badge bg-light text-dark border">
                                                        {{ appointment.patient.latest_vital_sign.temperature_celsius }}°C
                                                    </span>
                                                    <span v-if="appointment.patient.latest_vital_sign.oxygen_saturation" class="badge bg-light text-dark border">
                                                        SpO2 {{ appointment.patient.latest_vital_sign.oxygen_saturation }}%
                                                    </span>
                                                </div>
                                            </template>
                                            <span v-else class="text-muted">No vitals</span>
                                        </td>
                                        <td>
                                            <span class="badge text-capitalize" :class="appointment.status === 'completed' ? 'bg-success' : appointment.status === 'cancelled' ? 'bg-secondary' : appointment.status === 'no_show' ? 'bg-danger' : 'bg-primary'">
                                                {{ appointment.status.replace('_', ' ') }}
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <div class="d-inline-flex gap-1">
                                                <button
                                                    v-if="appointment.patient?.latest_vital_sign"
                                                    type="button"
                                                    class="btn btn-sm btn-outline-secondary"
                                                    title="Quick vitals & AI triage brief"
                                                    @click="inspectedAppointment = appointment"
                                                >
                                                    <i class="bi bi-heart-pulse" />
                                                </button>
                                                <button
                                                    v-if="appointment.status === 'scheduled'"
                                                    type="button"
                                                    class="btn btn-sm btn-outline-success"
                                                    title="Mark completed"
                                                    @click="markStatus(appointment.id, 'completed')"
                                                >
                                                    <i class="bi bi-check2" />
                                                </button>
                                                <Link :href="route('patients.show', appointment.patient.id)" class="btn btn-sm btn-outline-primary">
                                                    View chart
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!appointments || appointments.length === 0">
                                        <td colspan="5" class="text-center py-5 text-muted">
                                            <i class="bi bi-calendar2-x fs-3 d-block mb-2" />
                                            <div class="fw-semibold">No appointments scheduled for today</div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <div class="col-lg-4">
                    <section class="card clinical-panel h-100">
                        <div class="card-header">
                            <div>
                                <div class="app-page-eyebrow mb-0">Clinical activity</div>
                                <h2>Recent consultation notes</h2>
                            </div>
                        </div>
                        <div class="list-group list-group-flush">
                            <Link
                                v-for="note in recentNotes"
                                :key="note.id"
                                :href="route('patients.show', note.patient.id)"
                                class="list-group-item list-group-item-action py-3"
                            >
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <strong class="small">{{ note.patient?.first_name }} {{ note.patient?.last_name }}</strong>
                                    <span class="small text-muted">{{ new Date(note.created_at).toLocaleDateString() }}</span>
                                </div>
                                <div class="small text-dark mt-1">{{ note.diagnosis }}</div>
                                <div v-if="note.prescription" class="small text-muted text-truncate mt-1">Rx: {{ note.prescription }}</div>
                            </Link>
                            <div v-if="recentNotes.length === 0" class="list-group-item text-center py-5 text-muted small">
                                No clinical notes recorded yet.
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <ClinicalModal
                :show="!!inspectedAppointment"
                :title="inspectedAppointment ? `${inspectedAppointment.patient.first_name} ${inspectedAppointment.patient.last_name}` : ''"
                :subtitle="inspectedAppointment ? `MRN ${inspectedAppointment.patient.mrn} · Scheduled ${inspectedAppointment.scheduled_time}` : ''"
                eyebrow="Pre-consultation AI Triage"
                icon="bi-heart-pulse"
                size="md"
                @close="inspectedAppointment = null"
            >
                <div v-if="inspectedAppointment?.patient?.latest_vital_sign" class="d-flex flex-column gap-3">
                    <div
                        v-if="triageFor(inspectedAppointment.id).flags.length"
                        class="alert alert-warning mb-0 py-2 px-3 small"
                    >
                        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-1" /> Flagged Clinical Signals</div>
                        <ul class="mb-0 ps-3">
                            <li v-for="(flag, idx) in triageFor(inspectedAppointment.id).flags" :key="idx">{{ flag }}</li>
                        </ul>
                    </div>
                    <div v-else class="alert alert-success mb-0 py-2 px-3 small">
                        <i class="bi bi-check-circle me-1" /> Latest recorded vitals fall within standard reference thresholds.
                    </div>

                    <div class="row g-2">
                        <div class="col-6 col-sm-4">
                            <div class="p-2 border rounded-3 bg-light">
                                <div class="small text-muted">Blood pressure</div>
                                <div class="fw-bold">
                                    {{ inspectedAppointment.patient.latest_vital_sign.systolic_blood_pressure || '—' }}/{{ inspectedAppointment.patient.latest_vital_sign.diastolic_blood_pressure || '—' }} mmHg
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 border rounded-3 bg-light">
                                <div class="small text-muted">Temperature</div>
                                <div class="fw-bold">{{ inspectedAppointment.patient.latest_vital_sign.temperature_celsius ?? '—' }} °C</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 border rounded-3 bg-light">
                                <div class="small text-muted">SpO2</div>
                                <div class="fw-bold">{{ inspectedAppointment.patient.latest_vital_sign.oxygen_saturation ?? '—' }}%</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 border rounded-3 bg-light">
                                <div class="small text-muted">Pulse</div>
                                <div class="fw-bold">{{ inspectedAppointment.patient.latest_vital_sign.pulse_rate ?? '—' }} bpm</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 border rounded-3 bg-light">
                                <div class="small text-muted">Respiration</div>
                                <div class="fw-bold">{{ inspectedAppointment.patient.latest_vital_sign.respiratory_rate ?? '—' }}/min</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 border rounded-3 bg-light">
                                <div class="small text-muted">Weight</div>
                                <div class="fw-bold">{{ inspectedAppointment.patient.latest_vital_sign.weight_kg ?? '—' }} kg</div>
                            </div>
                        </div>
                    </div>
                </div>
                <template #footer>
                    <button type="button" class="btn btn-outline-secondary" @click="inspectedAppointment = null">Close</button>
                    <Link
                        v-if="inspectedAppointment"
                        :href="route('patients.show', inspectedAppointment.patient.id)"
                        class="btn btn-primary"
                    >
                        Open full chart <i class="bi bi-arrow-right ms-1" />
                    </Link>
                </template>
            </ClinicalModal>
        </div>
    </AppLayout>
</template>
