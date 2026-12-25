<!-- resources/js/Pages/Patients/Show.vue -->
<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ClinicalModal from '@/Components/ClinicalModal.vue';
import AnalyticsChart from '@/Components/AnalyticsChart.vue';
import { confirmAction } from '@/Composables/useSweetAlert';

const page = usePage();
const props = defineProps({
    patient: Object,
    hospitalTimezone: { type: String, required: true },
    currency: { type: String, default: 'USD' },
    hasClinicalHistory: Boolean,
    can: Object,
    clinicalInsight: {
        type: Object,
        default: () => ({ riskLevel: 'low', riskScore: 12, bmi: null, signals: [], vitalTrend: [] }),
    },
});
const flash = computed(() => page.props.flash || {});
const activeTab = ref('all');
const showAiModal = ref(false);

const vitalChartItems = computed(() => (props.clinicalInsight?.vitalTrend || []).map((pt) => ({
    label: pt.label,
    primary: Number(pt.systolic || 0),
    secondary: Number(pt.pulse || 0),
})).filter((pt) => pt.primary > 0 || pt.secondary > 0));

const riskBadgeClass = computed(() => ({
    high: 'bg-danger',
    moderate: 'bg-warning text-dark',
    low: 'bg-success',
}[props.clinicalInsight?.riskLevel] || 'bg-secondary'));

const money = (amount) => new Intl.NumberFormat(undefined, {
    style: 'currency',
    currency: props.currency || 'USD',
    maximumFractionDigits: 2,
}).format(Number(amount || 0));

const outstandingBalance = computed(() =>
    (props.patient.invoices || [])
        .filter((inv) => inv.status === 'unpaid' || inv.status === 'partial')
        .reduce((sum, inv) => sum + Number(inv.balance || 0), 0),
);

const isAbnormalBp = (vital) => Number(vital?.systolic_blood_pressure) >= 140 || Number(vital?.diastolic_blood_pressure) >= 90;
const isFever = (vital) => Number(vital?.temperature_celsius) >= 38.0;
const isLowSpo2 = (vital) => vital?.oxygen_saturation && Number(vital.oxygen_saturation) < 94;

const archivePatient = async () => {
    const hasHistory = props.hasClinicalHistory;
    const confirmed = await confirmAction({
        title: `${hasHistory ? 'Archive' : 'Permanently delete'} ${props.patient.first_name} ${props.patient.last_name}?`,
        text: hasHistory
            ? 'This patient has linked records. The patient will be archived, and their clinical, ANC, and billing history will be preserved.'
            : 'This patient has no appointments, clinical notes, vitals, admissions, referrals, ANC cards, or invoices. Their record will be permanently deleted and cannot be restored.',
        confirmButtonText: hasHistory ? 'Archive patient' : 'Permanently delete',
    });

    if (confirmed) {
        router.delete(route('patients.destroy', props.patient.id));
    }
};

const age = (dob) => {
    if (!dob) return null;
    return Math.floor((Date.now() - new Date(dob).getTime()) / (365.25 * 24 * 60 * 60 * 1000));
};

const statusBadge = {
    scheduled: 'bg-primary',
    completed: 'bg-success',
    cancelled: 'bg-secondary',
    no_show: 'bg-danger',
};

const formatDate = (value) =>
    new Date(value).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
const localDateTime = (timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone) => {
    const date = new Date();
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(date).reduce((values, part) => {
        values[part.type] = part.value;
        return values;
    }, {});

    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
};

// ---- Add clinical note ----
const showNoteForm = ref(false);

const noteForm = useForm({
    patient_id: props.patient.id,
    diagnosis: '',
    prescription: '',
    notes: '',
});

const submitNote = () => {
    noteForm.post(route('medical-records.store'), {
        preserveScroll: true,
        onSuccess: () => {
            noteForm.reset();
            showNoteForm.value = false;
        },
    });
};

const familyForm = useForm({
    family_card_number: '',
    family_name: '',
    contact_name: '',
    phone: '',
    address: '',
    relationship: '',
});
const submitFamilyCard = () => familyForm.post(route('patients.family-card.store', props.patient.id), {
    preserveScroll: true,
    onSuccess: () => familyForm.reset(),
});

const referralForm = useForm({
    referred_to: '',
    reason: '',
    notes: '',
    referred_at: localDateTime(),
});
const submitReferral = () => referralForm.post(route('patients.referrals.store', props.patient.id), {
    preserveScroll: true,
    onSuccess: () => referralForm.reset('referred_to', 'reason', 'notes'),
});

const admissionForm = useForm({
    reason: '',
    notes: '',
    admitted_at: localDateTime(props.hospitalTimezone),
});
const submitAdmission = () => admissionForm.post(route('patients.admissions.store', props.patient.id), {
    preserveScroll: true,
    onSuccess: () => admissionForm.reset('reason', 'notes'),
});

const dischargeForm = useForm({ discharge_notes: '' });
const discharge = (admission) => dischargeForm.post(route('admissions.discharge', admission.id), {
    preserveScroll: true,
    onSuccess: () => dischargeForm.reset(),
});
const printPage = () => window.print();
</script>

<template>
    <AppLayout>
        <div class="clinical-page">
        <header class="app-page-header">
            <div class="app-page-header-content">
                <div class="app-page-eyebrow">Patient record</div>
                <h1 class="app-page-title">{{ patient.first_name }} {{ patient.last_name }}</h1>
                <p class="app-page-description">Medical record number <code>{{ patient.mrn }}</code></p>
            </div>
            <div class="app-page-header-actions no-print">
                <button type="button" class="btn btn-outline-primary" @click="printPage">
                    <i class="bi bi-printer me-1"></i> Print chart
                </button>
                <Link :href="route('patients.index')" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Patient directory
                </Link>
            </div>
        </header>
        <div v-if="flash.success" class="alert alert-success" role="status" aria-live="polite">
            <i class="bi bi-check-circle me-2"></i>{{ flash.success }}
        </div>
        <div v-if="flash.error" class="alert alert-danger" role="alert" aria-live="assertive">
            <i class="bi bi-exclamation-circle me-2"></i>{{ flash.error }}
        </div>
        <div class="row">
            <div class="col-md-4 mb-4">
                <div class="card clinical-panel patient-profile-card">
                    <div class="card-body">
                        <div class="patient-profile-icon"><i class="bi bi-person"></i></div>
                        <h2 class="h5 card-title mt-3">{{ patient.first_name }} {{ patient.last_name }}</h2>
                        <p class="text-muted mb-1">MRN: <code>{{ patient.mrn }}</code></p>
                        <p class="text-muted mb-3">
                            <template v-if="age(patient.dob) !== null">{{ age(patient.dob) }} yrs</template>
                            <span v-if="patient.gender"> &middot; {{ patient.gender }}</span>
                            <span v-if="patient.dob_display"> &middot; Born {{ patient.dob_display }}</span>
                        </p>

                        <h3 class="patient-section-title mt-4">Contact information</h3>
                        <ul class="list-unstyled mb-0">
                            <li class="mb-2"><strong>Phone:</strong> {{ patient.phone }}</li>
                            <li class="mb-2" v-if="patient.email"><strong>Email:</strong> {{ patient.email }}</li>
                            <li class="mb-2"><strong>Address:</strong> {{ patient.address }}</li>
                            <li v-if="patient.blood_group"><strong>Blood Group:</strong> {{ patient.blood_group }}</li>
                        </ul>

                        <h3 class="patient-section-title mt-4" v-if="patient.allergies">Allergies</h3>
                        <p class="allergy-notice mb-0" v-if="patient.allergies">
                            <i class="bi bi-exclamation-triangle me-1"></i>{{ patient.allergies }}
                        </p>

                        <h3 class="patient-section-title mt-4" v-if="patient.emergency_contact_name">Emergency contact</h3>
                        <p class="mb-0" v-if="patient.emergency_contact_name">
                            {{ patient.emergency_contact_name }}
                            <span v-if="patient.emergency_contact_phone"> &middot; {{ patient.emergency_contact_phone }}</span>
                        </p>

                        <h3 class="patient-section-title mt-4" v-if="patient.insurance_provider || patient.insurance_number">Insurance</h3>
                        <p class="mb-0" v-if="patient.insurance_provider || patient.insurance_number">
                            <span v-if="patient.insurance_provider">{{ patient.insurance_provider }}</span>
                            <span v-if="patient.insurance_number"> &middot; <code>{{ patient.insurance_number }}</code></span>
                        </p>

                        <div v-if="patient.pregnancy_status || patient.is_ems_patient || patient.pregnancy_notes">
                            <h3 class="patient-section-title mt-4">Pregnancy / EMS</h3>
                            <p class="mb-1" v-if="patient.pregnancy_status"><strong>Status:</strong> {{ patient.pregnancy_status }}</p>
                            <p class="mb-1" v-if="patient.is_ems_patient"><span class="badge bg-warning text-dark">EMS flagged</span></p>
                            <p class="mb-0" v-if="patient.pregnancy_notes">{{ patient.pregnancy_notes }}</p>
                        </div>

                        <div class="d-grid gap-2 mt-4 no-print">
                            <Link v-if="can.bookAppointment" :href="route('appointments.create', { patient_id: patient.id })" class="btn btn-primary btn-sm">
                                <i class="bi bi-calendar-plus me-1"></i> Schedule Appointment
                            </Link>
                            <Link v-if="can.createBilling" :href="route('billing.create', { patient_id: patient.id })" class="btn btn-outline-success btn-sm">
                                <i class="bi bi-receipt me-1"></i> Create Invoice
                            </Link>
                        </div>
                        <div v-if="can.managePatient" class="d-grid gap-2 mt-3">
                            <Link :href="route('patients.edit', patient.id)" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-pencil me-1"></i> Edit patient record
                            </Link>
                            <button type="button" class="btn btn-outline-danger btn-sm" @click="archivePatient">
                                <i class="bi me-1" :class="hasClinicalHistory ? 'bi-archive' : 'bi-trash'"></i>
                                {{ hasClinicalHistory ? 'Archive patient' : 'Delete empty patient record' }}
                            </button>
                        </div>
                    </div>
                </div>

                <div class="card clinical-panel mt-4">
                    <div class="card-header">
                        <h2>Family card</h2>
                        <span v-if="patient.family_card" class="badge bg-primary">{{ patient.family_card.card_number }}</span>
                    </div>
                    <div v-if="patient.family_card" class="card-body">
                        <div class="fw-semibold">{{ patient.family_card.family_name }} family</div>
                        <div v-if="patient.family_card.contact_name" class="small text-muted mt-1">
                            Contact: {{ patient.family_card.contact_name }}<span v-if="patient.family_card.phone"> · {{ patient.family_card.phone }}</span>
                        </div>
                        <div v-if="patient.family_relationship" class="small text-muted mt-1">Relationship: {{ patient.family_relationship }}</div>
                        <div v-if="patient.family_card.address" class="small text-muted mt-1">{{ patient.family_card.address }}</div>
                        <hr>
                        <div class="small fw-semibold mb-2">Family members</div>
                        <ul class="list-unstyled mb-0">
                            <li v-for="member in patient.family_card.patients" :key="member.id" class="mb-2">
                                <Link :href="route('patients.show', member.id)" class="text-decoration-none">
                                    {{ member.first_name }} {{ member.last_name }}
                                </Link>
                                <span v-if="member.family_relationship" class="small text-muted"> · {{ member.family_relationship }}</span>
                            </li>
                        </ul>
                    </div>
                    <div v-else-if="can.manageFamilyCard" class="card-body">
                        <p class="small text-muted">Create a shared family card or add this patient to an existing one.</p>
                        <form @submit.prevent="submitFamilyCard">
                            <div class="mb-3">
                                <label for="family-card-number" class="form-label">Existing family card number</label>
                                <input id="family-card-number" v-model="familyForm.family_card_number" class="form-control" :class="{ 'is-invalid': familyForm.errors.family_card_number }" placeholder="Leave blank to create a card">
                                <div class="invalid-feedback">{{ familyForm.errors.family_card_number }}</div>
                            </div>
                            <template v-if="!familyForm.family_card_number">
                                <div class="mb-3">
                                    <label for="family-name" class="form-label">Family name</label>
                                    <input id="family-name" v-model="familyForm.family_name" class="form-control" :class="{ 'is-invalid': familyForm.errors.family_name }" required>
                                    <div class="invalid-feedback">{{ familyForm.errors.family_name }}</div>
                                </div>
                                <div class="mb-3">
                                    <label for="family-contact" class="form-label">Family contact</label>
                                    <input id="family-contact" v-model="familyForm.contact_name" class="form-control" :class="{ 'is-invalid': familyForm.errors.contact_name }">
                                    <div class="invalid-feedback">{{ familyForm.errors.contact_name }}</div>
                                </div>
                                <div class="mb-3">
                                    <label for="family-phone" class="form-label">Family phone</label>
                                    <input id="family-phone" v-model="familyForm.phone" class="form-control" :class="{ 'is-invalid': familyForm.errors.phone }">
                                    <div class="invalid-feedback">{{ familyForm.errors.phone }}</div>
                                </div>
                                <div class="mb-3">
                                    <label for="family-address" class="form-label">Family address</label>
                                    <textarea id="family-address" v-model="familyForm.address" class="form-control" :class="{ 'is-invalid': familyForm.errors.address }" rows="2"></textarea>
                                    <div class="invalid-feedback">{{ familyForm.errors.address }}</div>
                                </div>
                            </template>
                            <div class="mb-3">
                                <label for="family-relationship" class="form-label">Patient's relationship to family</label>
                                <input id="family-relationship" v-model="familyForm.relationship" class="form-control" :class="{ 'is-invalid': familyForm.errors.relationship }" placeholder="e.g. Parent, child">
                                <div class="invalid-feedback">{{ familyForm.errors.relationship }}</div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary" :disabled="familyForm.processing">
                                {{ familyForm.family_card_number ? 'Add to family card' : 'Create family card' }}
                            </button>
                        </form>
                    </div>
                    <div v-else class="card-body text-muted small">No family card linked.</div>
                </div>

                <div v-if="can.viewAnc" class="card clinical-panel mt-4">
                    <div class="card-header">
                        <h2>ANC cards</h2>
                        <Link v-if="can.manageAnc" :href="route('antenatal.create')" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-plus-lg me-1"></i> New ANC card
                        </Link>
                    </div>
                    <div v-if="patient.antenatal_cards?.length" class="list-group list-group-flush">
                        <Link
                            v-for="card in patient.antenatal_cards"
                            :key="card.id"
                            :href="route('antenatal.show', card.id)"
                            class="list-group-item list-group-item-action"
                        >
                            <div class="d-flex justify-content-between gap-2">
                                <span class="fw-semibold">ANC card</span>
                                <span class="small text-muted">{{ card.booking_date ? formatDate(card.booking_date) : 'Date not recorded' }}</span>
                            </div>
                            <div class="small text-muted">{{ card.pregnancy_duration_at_booking || 'Pregnancy duration not recorded' }}</div>
                        </Link>
                    </div>
                    <div v-else class="card-body text-muted small">No ANC cards linked to this patient.</div>
                </div>
            </div>

            <div class="col-md-8">
                <!-- AI Clinical Summary Card -->
                <section v-if="clinicalInsight" class="card ai-command-card mb-4 no-print" aria-label="AI clinical snapshot">
                    <div class="card-body py-3 px-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="ai-pill"><i class="bi bi-stars" /> AI Clinical Brief</span>
                                <span class="badge text-capitalize" :class="riskBadgeClass">
                                    {{ clinicalInsight.riskLevel }} acuity ({{ clinicalInsight.riskScore }}/100)
                                </span>
                                <span v-if="clinicalInsight.bmi" class="badge bg-light text-dark border">
                                    BMI {{ clinicalInsight.bmi }}
                                </span>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary" @click="showAiModal = true">
                                <i class="bi bi-graph-up me-1" /> Full clinical insights
                            </button>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <span
                                v-for="(signal, idx) in (clinicalInsight.signals || []).slice(0, 3)"
                                :key="idx"
                                class="badge border fw-normal text-wrap text-start py-1 px-2"
                                :class="signal.tone === 'danger' ? 'bg-danger-subtle text-danger border-danger-subtle' : signal.tone === 'warning' ? 'bg-warning-subtle text-dark border-warning-subtle' : signal.tone === 'success' ? 'bg-success-subtle text-success border-success-subtle' : 'bg-white text-dark'"
                            >
                                <strong>{{ signal.label }}:</strong> {{ signal.detail }}
                            </span>
                        </div>
                    </div>
                </section>

                <div class="chart-tab-bar mb-4 no-print" role="tablist" aria-label="Patient chart sections">
                    <button type="button" class="chart-tab-btn" :class="{ active: activeTab === 'all' }" @click="activeTab = 'all'">
                        All sections
                    </button>
                    <button v-if="can.viewVitals" type="button" class="chart-tab-btn" :class="{ active: activeTab === 'vitals' }" @click="activeTab = 'vitals'">
                        Vitals ({{ (patient.vital_signs || []).length }})
                    </button>
                    <button v-if="can.viewMedicalRecords" type="button" class="chart-tab-btn" :class="{ active: activeTab === 'notes' }" @click="activeTab = 'notes'">
                        Clinical notes ({{ (patient.medical_records || []).length }})
                    </button>
                    <button v-if="can.viewAppointments" type="button" class="chart-tab-btn" :class="{ active: activeTab === 'appointments' }" @click="activeTab = 'appointments'">
                        Appointments ({{ (patient.appointments || []).length }})
                    </button>
                    <button v-if="can.viewAdmissions" type="button" class="chart-tab-btn" :class="{ active: activeTab === 'admissions' }" @click="activeTab = 'admissions'">
                        Admissions ({{ (patient.admissions || []).length }})
                    </button>
                    <button v-if="can.viewBilling" type="button" class="chart-tab-btn" :class="{ active: activeTab === 'billing' }" @click="activeTab = 'billing'">
                        Billing ({{ (patient.invoices || []).length }})
                    </button>
                </div>

                <div v-if="can.viewAdmissions && (activeTab === 'all' || activeTab === 'admissions')" class="card clinical-panel mb-4">
                    <div class="card-header">
                        <h2>Inpatient / admissions</h2>
                        <span class="badge bg-light text-dark border">{{ (patient.admissions || []).length }}</span>
                    </div>
                    <div v-if="can.manageAdmissions && !patient.admissions?.some((admission) => admission.status === 'admitted')" class="card-body border-bottom">
                        <h3 class="h6">Admit patient</h3>
                        <form @submit.prevent="submitAdmission">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="admission-reason" class="form-label">Reason for admission</label>
                                    <textarea id="admission-reason" v-model="admissionForm.reason" class="form-control" :class="{ 'is-invalid': admissionForm.errors.reason }" rows="2" required></textarea>
                                    <div class="invalid-feedback">{{ admissionForm.errors.reason }}</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="admission-date" class="form-label">Admission date and time</label>
                                    <input id="admission-date" v-model="admissionForm.admitted_at" type="datetime-local" class="form-control" :class="{ 'is-invalid': admissionForm.errors.admitted_at }" required>
                                    <div class="invalid-feedback">{{ admissionForm.errors.admitted_at }}</div>
                                    <label for="admission-notes" class="form-label mt-2">Notes (optional)</label>
                                    <textarea id="admission-notes" v-model="admissionForm.notes" class="form-control" :class="{ 'is-invalid': admissionForm.errors.notes }" rows="2"></textarea>
                                    <div class="invalid-feedback">{{ admissionForm.errors.notes }}</div>
                                </div>
                            </div>
                            <div class="text-end mt-3">
                                <button type="submit" class="btn btn-primary" :disabled="admissionForm.processing">Admit patient</button>
                            </div>
                        </form>
                    </div>
                    <div class="list-group list-group-flush">
                        <div v-for="admission in patient.admissions" :key="admission.id" class="list-group-item py-3">
                            <div class="d-flex justify-content-between gap-3">
                                <div>
                                    <span class="badge me-2" :class="admission.status === 'admitted' ? 'bg-success' : 'bg-secondary'">{{ admission.status }}</span>
                                    <strong>{{ formatDate(admission.admitted_at) }}</strong>
                                    <div class="mt-2">{{ admission.reason }}</div>
                                    <div v-if="admission.notes" class="small text-muted mt-1">{{ admission.notes }}</div>
                                    <div v-if="admission.discharged_at" class="small text-muted mt-1">
                                        Discharged {{ formatDate(admission.discharged_at) }}<span v-if="admission.discharged_by"> by {{ admission.discharged_by.name }}</span>
                                    </div>
                                    <div v-if="admission.discharge_notes" class="small text-muted">{{ admission.discharge_notes }}</div>
                                </div>
                                <form v-if="can.manageAdmissions && admission.status === 'admitted'" class="d-flex flex-column gap-2" @submit.prevent="discharge(admission)">
                                    <label :for="`discharge-notes-${admission.id}`" class="visually-hidden">Discharge notes</label>
                                    <input :id="`discharge-notes-${admission.id}`" v-model="dischargeForm.discharge_notes" class="form-control form-control-sm" placeholder="Discharge notes (optional)">
                                    <button type="submit" class="btn btn-sm btn-outline-success" :disabled="dischargeForm.processing">Discharge patient</button>
                                </form>
                            </div>
                        </div>
                        <div v-if="!(patient.admissions || []).length" class="list-group-item py-4 text-center text-muted">No admission history recorded.</div>
                    </div>
                </div>

                <div v-if="can.viewVitals && (activeTab === 'all' || activeTab === 'vitals')" class="card clinical-panel mb-4">
                    <div class="card-header">
                        <h2>
                            Vital signs
                            <span class="badge bg-light text-dark border ms-2">{{ (patient.vital_signs || []).length }}</span>
                        </h2>
                        <Link
                            v-if="can.manageVitals"
                            :href="can.nursingStation ? route('nursing.index', { patient_id: patient.id }) : route('nursing.vitals.index', { patient_id: patient.id })"
                            class="btn btn-sm btn-primary"
                        >
                            <i class="bi bi-heart-pulse me-1"></i> Record vitals
                        </Link>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Recorded</th>
                                    <th>Blood pressure</th>
                                    <th>Pulse</th>
                                    <th>Respiration</th>
                                    <th>Temperature</th>
                                    <th>Oxygen</th>
                                    <th>Weight</th>
                                    <th>Height</th>
                                    <th>Pain</th>
                                    <th>Notes</th>
                                    <th>Recorded by</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="vital in patient.vital_signs" :key="vital.id">
                                    <td>{{ new Date(vital.recorded_at).toLocaleString() }}</td>
                                    <td>
                                        <template v-if="vital.systolic_blood_pressure || vital.diastolic_blood_pressure">
                                            <span :class="isAbnormalBp(vital) ? 'badge bg-danger-subtle text-danger fw-semibold' : ''">
                                                {{ vital.systolic_blood_pressure || '—' }}/{{ vital.diastolic_blood_pressure || '—' }} mmHg
                                            </span>
                                        </template>
                                        <span v-else class="text-muted">—</span>
                                    </td>
                                    <td>{{ vital.pulse_rate ? `${vital.pulse_rate} bpm` : '—' }}</td>
                                    <td>{{ vital.respiratory_rate ? `${vital.respiratory_rate}/min` : '—' }}</td>
                                    <td>
                                        <span v-if="vital.temperature_celsius" :class="isFever(vital) ? 'badge bg-warning text-dark fw-semibold' : ''">
                                            {{ vital.temperature_celsius }} °C
                                        </span>
                                        <span v-else class="text-muted">—</span>
                                    </td>
                                    <td>
                                        <span v-if="vital.oxygen_saturation" :class="isLowSpo2(vital) ? 'badge bg-danger text-white fw-semibold' : ''">
                                            {{ vital.oxygen_saturation }}%
                                        </span>
                                        <span v-else class="text-muted">—</span>
                                    </td>
                                    <td>{{ vital.weight_kg ? `${vital.weight_kg} kg` : '—' }}</td>
                                    <td>{{ vital.height_cm ? `${vital.height_cm} cm` : '—' }}</td>
                                    <td>{{ vital.pain_score ?? '—' }}</td>
                                    <td>{{ vital.notes || '—' }}</td>
                                    <td>{{ vital.recorder?.name || 'Former staff member' }}</td>
                                </tr>
                                <tr v-if="!patient.vital_signs?.length">
                                    <td colspan="11" class="text-center py-4 text-muted">No vital signs have been recorded for this patient.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div v-if="can.viewAppointments && (activeTab === 'all' || activeTab === 'appointments')" class="card clinical-panel mb-4">
                    <div class="card-header">
                        <h2>Appointment history</h2>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Doctor</th>
                                        <th>Reason</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="appointment in patient.appointments" :key="appointment.id">
                                        <td><strong>{{ appointment.scheduled_date }}</strong></td>
                                        <td>{{ appointment.scheduled_time }}</td>
                                        <td>
                                            <template v-if="appointment.doctor">
                                                Dr. {{ appointment.doctor.first_name }} {{ appointment.doctor.last_name }}
                                            </template>
                                            <span v-else class="text-muted">Unassigned</span>
                                        </td>
                                        <td class="text-truncate" style="max-width: 180px;" :title="appointment.reason">
                                            {{ appointment.reason || '—' }}
                                        </td>
                                        <td>
                                            <span class="badge" :class="statusBadge[appointment.status] || 'bg-secondary'">
                                                {{ appointment.status }}
                                            </span>
                                        </td>
                                    </tr>
                                    <tr v-if="!patient.appointments || patient.appointments.length === 0">
                                        <td colspan="5" class="text-center py-4 text-muted">No appointment history found for this patient.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div v-if="can.viewBilling && (activeTab === 'all' || activeTab === 'billing')" class="card clinical-panel mb-4">
                    <div class="card-header">
                        <h2>
                            Billing &amp; Invoices
                            <span v-if="outstandingBalance > 0" class="badge bg-warning text-dark ms-2">
                                Due: {{ money(outstandingBalance) }}
                            </span>
                        </h2>
                        <Link v-if="can.createBilling" :href="route('billing.create', { patient_id: patient.id })" class="btn btn-sm btn-outline-primary no-print">
                            <i class="bi bi-plus-lg me-1"></i> New invoice
                        </Link>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Invoice</th>
                                    <th>Issued</th>
                                    <th>Status</th>
                                    <th class="text-end">Total</th>
                                    <th class="text-end">Balance</th>
                                    <th class="text-end no-print"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="invoice in patient.invoices" :key="invoice.id">
                                    <td><code>{{ invoice.invoice_number }}</code></td>
                                    <td>{{ invoice.issued_at }}</td>
                                    <td>
                                        <span class="badge text-capitalize" :class="invoice.status === 'paid' ? 'bg-success' : invoice.status === 'partial' ? 'bg-info text-dark' : invoice.status === 'void' ? 'bg-secondary' : 'bg-warning text-dark'">
                                            {{ invoice.status }}
                                        </span>
                                    </td>
                                    <td class="text-end">{{ money(invoice.total) }}</td>
                                    <td class="text-end fw-semibold">{{ money(invoice.balance) }}</td>
                                    <td class="text-end no-print">
                                        <Link :href="route('billing.show', invoice.id)" class="btn btn-sm btn-outline-secondary">Open</Link>
                                    </td>
                                </tr>
                                <tr v-if="!(patient.invoices || []).length">
                                    <td colspan="6" class="text-center py-4 text-muted">No invoices recorded for this patient.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div v-if="can.viewMedicalRecords && (activeTab === 'all' || activeTab === 'notes')" class="card clinical-panel">
                    <div class="card-header">
                        <h2>
                            Clinical Notes
                            <span class="badge bg-light text-dark border ms-2">{{ (patient.medical_records || []).length }}</span>
                        </h2>
                        <button v-if="can.addNote" class="btn btn-sm btn-success" @click="showNoteForm = !showNoteForm">
                            <i class="bi bi-journal-plus me-1"></i> Add Clinical Note
                        </button>
                    </div>

                    <!-- Inline note form -->
                    <div class="card-body border-bottom" v-if="showNoteForm && can.addNote">
                        <form @submit.prevent="submitNote">
                            <div class="mb-3">
                                <label for="diagnosis" class="form-label">Diagnosis <span class="text-danger">*</span></label>
                                <textarea
                                    id="diagnosis"
                                    class="form-control"
                                    :class="{ 'is-invalid': noteForm.errors.diagnosis }"
                                    rows="2"
                                    v-model="noteForm.diagnosis"
                                    required
                                ></textarea>
                                <div class="invalid-feedback" v-if="noteForm.errors.diagnosis">{{ noteForm.errors.diagnosis }}</div>
                            </div>
                            <div class="mb-3">
                                <label for="prescription" class="form-label">Prescription for pharmacy</label>
                                <div class="form-text mb-1">This prescription will appear in the pharmacy queue for dispensing.</div>
                                <textarea
                                    id="prescription"
                                    class="form-control"
                                    :class="{ 'is-invalid': noteForm.errors.prescription }"
                                    rows="2"
                                    v-model="noteForm.prescription"
                                ></textarea>
                                <div class="invalid-feedback" v-if="noteForm.errors.prescription">{{ noteForm.errors.prescription }}</div>
                            </div>
                            <div class="mb-3">
                                <label for="note" class="form-label">Notes</label>
                                <textarea
                                    id="note"
                                    class="form-control"
                                    :class="{ 'is-invalid': noteForm.errors.notes }"
                                    rows="2"
                                    v-model="noteForm.notes"
                                ></textarea>
                                <div class="invalid-feedback" v-if="noteForm.errors.notes">{{ noteForm.errors.notes }}</div>
                            </div>
                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="showNoteForm = false">Cancel</button>
                                <button type="submit" class="btn btn-sm btn-success" :disabled="noteForm.processing">
                                    <span v-if="noteForm.processing" class="spinner-border spinner-border-sm me-1" role="status"></span>
                                    Save Note
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="list-group list-group-flush">
                        <div class="list-group-item py-3" v-for="record in patient.medical_records" :key="record.id">
                            <div class="d-flex justify-content-between align-items-start mb-1">
                                <h6 class="mb-0">{{ record.diagnosis }}</h6>
                                <span class="small text-muted">{{ formatDate(record.created_at) }}</span>
                            </div>
                            <div class="small text-muted mb-2">
                                By
                                <template v-if="record.doctor">
                                    Dr. {{ record.doctor.first_name }} {{ record.doctor.last_name }}
                                </template>
                                <template v-else-if="record.recorded_by">
                                    {{ record.recorded_by.name }}
                                </template>
                                <template v-else>Unknown practitioner</template>
                            </div>
                            <p class="mb-1" v-if="record.prescription"><strong>Prescription:</strong> {{ record.prescription }}</p>
                            <p class="mb-0" v-if="record.notes"><strong>Notes:</strong> {{ record.notes }}</p>
                        </div>
                        <div class="list-group-item py-4 text-center text-muted" v-if="!(patient.medical_records || []).length">
                            No clinical notes recorded yet.
                        </div>

                        <div v-if="can.viewMedicalRecords" class="card clinical-panel mt-4">
                            <div class="card-header">
                                <h2>Referrals</h2>
                                <span class="badge bg-light text-dark border">{{ (patient.referrals || []).length }}</span>
                            </div>
                            <div v-if="can.addReferral" class="card-body border-bottom">
                                <form @submit.prevent="submitReferral">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="referral-hospital" class="form-label">Refer to hospital</label>
                                            <input id="referral-hospital" v-model="referralForm.referred_to" class="form-control" :class="{ 'is-invalid': referralForm.errors.referred_to }" required>
                                            <div class="invalid-feedback">{{ referralForm.errors.referred_to }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="referral-date" class="form-label">Referral date and time</label>
                                            <input id="referral-date" v-model="referralForm.referred_at" type="datetime-local" class="form-control" :class="{ 'is-invalid': referralForm.errors.referred_at }" required>
                                            <div class="invalid-feedback">{{ referralForm.errors.referred_at }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="referral-reason" class="form-label">Reason for referral</label>
                                            <textarea id="referral-reason" v-model="referralForm.reason" class="form-control" :class="{ 'is-invalid': referralForm.errors.reason }" rows="2" required></textarea>
                                            <div class="invalid-feedback">{{ referralForm.errors.reason }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="referral-notes" class="form-label">Referral notes (optional)</label>
                                            <textarea id="referral-notes" v-model="referralForm.notes" class="form-control" :class="{ 'is-invalid': referralForm.errors.notes }" rows="2"></textarea>
                                            <div class="invalid-feedback">{{ referralForm.errors.notes }}</div>
                                        </div>
                                    </div>
                                    <div class="text-end mt-3">
                                        <button type="submit" class="btn btn-primary" :disabled="referralForm.processing">Record referral</button>
                                    </div>
                                </form>
                            </div>
                            <div class="list-group list-group-flush">
                                <div v-for="referral in patient.referrals" :key="referral.id" class="list-group-item py-3">
                                    <div class="d-flex justify-content-between gap-3">
                                        <strong>To {{ referral.referred_to }}</strong>
                                        <span class="small text-muted">{{ formatDate(referral.referred_at) }}</span>
                                    </div>
                                    <div class="mt-1">{{ referral.reason }}</div>
                                    <div v-if="referral.doctor" class="small text-muted">Referred by Dr. {{ referral.doctor.first_name }} {{ referral.doctor.last_name }}</div>
                                    <div v-if="referral.notes" class="small text-muted mt-1">{{ referral.notes }}</div>
                                </div>
                                <div v-if="!(patient.referrals || []).length" class="list-group-item py-4 text-center text-muted">No referrals recorded.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- AI Clinical Insight Modal -->
        <ClinicalModal
            :show="showAiModal"
            :title="`AI Clinical Brief: ${patient.first_name} ${patient.last_name}`"
            :subtitle="`MRN ${patient.mrn} · Automated vital screening, acuity & continuity flags`"
            eyebrow="Patient Intelligence"
            icon="bi-stars"
            size="lg"
            @close="showAiModal = false"
        >
            <div class="d-flex flex-column gap-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 rounded-3 bg-light border">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge text-capitalize" :class="riskBadgeClass">
                            {{ clinicalInsight.riskLevel }} acuity
                        </span>
                        <span class="fw-semibold">Clinical Risk Index: {{ clinicalInsight.riskScore }}/100</span>
                    </div>
                    <span v-if="clinicalInsight.bmi" class="small fw-semibold text-muted">
                        Calculated BMI: <strong class="text-dark">{{ clinicalInsight.bmi }} kg/m²</strong>
                    </span>
                </div>

                <div>
                    <h3 class="h6 fw-bold mb-2">Detected Clinical &amp; Operational Signals</h3>
                    <div class="d-flex flex-column gap-2">
                        <div
                            v-for="(signal, idx) in clinicalInsight.signals"
                            :key="idx"
                            class="ai-insight-item"
                            :class="`ai-insight-${signal.tone === 'danger' ? 'critical' : signal.tone === 'success' ? 'positive' : signal.tone}`"
                        >
                            <div class="fw-bold small text-dark">{{ signal.label }}</div>
                            <div class="small text-muted">{{ signal.detail }}</div>
                        </div>
                    </div>
                </div>

                <div v-if="vitalChartItems.length" class="p-3 rounded-3 border bg-white">
                    <h3 class="h6 fw-bold mb-2">Recent Vitals Trend (Systolic BP &amp; Pulse)</h3>
                    <AnalyticsChart
                        :items="vitalChartItems"
                        primary-label="Systolic BP (mmHg)"
                        secondary-label="Pulse (bpm)"
                        :format-primary="(v) => `${v} mmHg`"
                        :format-secondary="(v) => `${v} bpm`"
                        :height="185"
                    />
                </div>
            </div>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="showAiModal = false">Close</button>
                <Link v-if="can.bookAppointment" :href="route('appointments.create', { patient_id: patient.id })" class="btn btn-primary">
                    <i class="bi bi-calendar-plus me-1" /> Schedule follow-up
                </Link>
            </template>
        </ClinicalModal>
        </div>
    </AppLayout>
</template>

<style scoped>
.patient-profile-icon {
    align-items: center;
    background: linear-gradient(145deg, #e8f4fa, #e5f7f2);
    border-radius: 0.9rem;
    color: #176b87;
    display: flex;
    font-size: 1.7rem;
    height: 54px;
    justify-content: center;
    width: 54px;
}

.patient-section-title {
    border-bottom: 1px solid #e8edf3;
    color: #61758b;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.07em;
    padding-bottom: 0.55rem;
    text-transform: uppercase;
}

.allergy-notice {
    background: #fff3f1;
    border-radius: 0.55rem;
    color: #b34035;
    padding: 0.7rem;
}
</style>
