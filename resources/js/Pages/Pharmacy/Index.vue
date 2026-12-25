<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import ClinicalModal from '@/Components/ClinicalModal.vue';
import { confirmAction } from '@/Composables/useSweetAlert';

const props = defineProps({
    medicines: Object,
    dispensableMedicines: { type: Array, default: () => [] },
    prescriptions: Object,
    stockMovements: { type: Array, default: () => [] },
    filters: Object,
    summary: Object,
    intelligence: { type: Object, default: () => ({ forecasts: [], atRisk: [], atRiskCount: 0, restockEstimatedValue: 0 }) },
    currency: String,
    canManage: Boolean,
});

const search = ref(props.filters.search || '');
const medicineSearch = ref(props.filters.medicine_search || '');
const prescriptionSearch = ref(props.filters.prescription_search || '');
const stockStatus = ref(props.filters.stock_status || 'all');
const rxStatus = ref(props.filters.rx_status || 'all');
const activePrescription = ref(null);
const activePrescriptionRecord = ref(null);
const showAddMedicineModal = ref(false);
const showAiAdvisorModal = ref(false);
const medicineForm = useForm({
    name: '',
    generic_name: '',
    strength: '',
    dosage_form: '',
    unit_price: '',
    initial_stock: 0,
    reorder_level: 10,
});
const stockForm = useForm({ medicine_id: '', quantity: '', reference: '' });
const editingMedicineId = ref(null);
const editMedicineForm = useForm({
    name: '',
    generic_name: '',
    strength: '',
    dosage_form: '',
    unit_price: '',
    reorder_level: 0,
});
const dispenseForm = useForm({
    notes: '',
    items: [{ medicine_id: '', quantity: 1 }],
});
const selectedMedicine = computed(() =>
    props.medicines.data.find((medicine) => medicine.id === Number(stockForm.medicine_id))
);
const medicineStockFor = (medicineId) =>
    props.dispensableMedicines.find((medicine) => medicine.id === Number(medicineId));
const remainingAfterDispense = (index) => {
    const item = dispenseForm.items[index];
    const medicine = medicineStockFor(item.medicine_id);

    return medicine
        ? Math.max(0, medicine.stock_quantity - (Number(item.quantity) || 0))
        : null;
};
const dispenseTotal = computed(() => dispenseForm.items.reduce((total, item) => {
    const medicine = medicineStockFor(item.medicine_id);
    return total + (medicine ? Number(medicine.unit_price) * (Number(item.quantity) || 0) : 0);
}, 0));
const formatMoney = (amount) => new Intl.NumberFormat(undefined, {
    style: 'currency',
    currency: props.currency || 'USD',
}).format(Number(amount) || 0);
const stockLevelPercent = (medicine) => medicine.reorder_level > 0
    ? Math.min(100, Math.round((medicine.stock_quantity / medicine.reorder_level) * 100))
    : medicine.stock_quantity > 0 ? 100 : 0;

const applySearch = () => {
    medicineSearch.value = search.value;
    prescriptionSearch.value = search.value;
    router.get(route('pharmacy.index'), {
        search: search.value || undefined,
        stock_status: stockStatus.value !== 'all' ? stockStatus.value : undefined,
        rx_status: rxStatus.value !== 'all' ? rxStatus.value : undefined,
    }, { preserveState: true, replace: true });
};

const applyMedicineSearch = () => router.get(route('pharmacy.index'), {
    medicine_search: medicineSearch.value || undefined,
    prescription_search: prescriptionSearch.value || undefined,
    stock_status: stockStatus.value !== 'all' ? stockStatus.value : undefined,
    rx_status: rxStatus.value !== 'all' ? rxStatus.value : undefined,
}, { preserveState: true, preserveScroll: true, replace: true });

const applyPrescriptionSearch = () => router.get(route('pharmacy.index'), {
    medicine_search: medicineSearch.value || undefined,
    prescription_search: prescriptionSearch.value || undefined,
    stock_status: stockStatus.value !== 'all' ? stockStatus.value : undefined,
    rx_status: rxStatus.value !== 'all' ? rxStatus.value : undefined,
}, { preserveState: true, preserveScroll: true, replace: true });

const setStockStatus = (value) => {
    stockStatus.value = value;
    applyMedicineSearch();
};

const setRxStatus = (value) => {
    rxStatus.value = value;
    applyPrescriptionSearch();
};

const addMedicine = () => medicineForm.post(route('pharmacy.medicines.store'), {
    preserveScroll: true,
    onSuccess: () => {
        medicineForm.reset();
        showAddMedicineModal.value = false;
    },
});

const stockTargetMedicine = ref(null);

const openStock = (medicine) => {
    stockForm.reset();
    stockForm.clearErrors();
    stockTargetMedicine.value = medicine;
    stockForm.medicine_id = medicine.id;
};

const closeStockModal = () => {
    stockTargetMedicine.value = null;
    stockForm.reset();
    stockForm.clearErrors();
};

const receiveStock = () => stockForm.post(route('pharmacy.stock.store', stockForm.medicine_id), {
    preserveScroll: true,
    onSuccess: () => closeStockModal(),
});

const editMedicine = (medicine) => {
    editingMedicineId.value = medicine.id;
    editMedicineForm.name = medicine.name;
    editMedicineForm.generic_name = medicine.generic_name || '';
    editMedicineForm.strength = medicine.strength || '';
    editMedicineForm.dosage_form = medicine.dosage_form || '';
    editMedicineForm.unit_price = medicine.unit_price;
    editMedicineForm.reorder_level = medicine.reorder_level;
};

const cancelEditMedicine = () => {
    editingMedicineId.value = null;
    editMedicineForm.reset();
    editMedicineForm.clearErrors();
};

const updateMedicine = () => editMedicineForm.patch(route('pharmacy.medicines.update', editingMedicineId.value), {
    preserveScroll: true,
    onSuccess: () => {
        editingMedicineId.value = null;
        editMedicineForm.reset();
    },
});

const openDispense = (prescription) => {
    activePrescription.value = prescription.id;
    activePrescriptionRecord.value = prescription;
    dispenseForm.reset();
    dispenseForm.clearErrors();
    dispenseForm.items = [{ medicine_id: '', quantity: 1 }];
};

const closeDispense = () => {
    activePrescription.value = null;
    activePrescriptionRecord.value = null;
    dispenseForm.reset();
    dispenseForm.clearErrors();
};

const addDispenseItem = () => dispenseForm.items.push({ medicine_id: '', quantity: 1 });
const removeDispenseItem = (index) => {
    if (dispenseForm.items.length > 1) dispenseForm.items.splice(index, 1);
};

const dispense = (recordId) => dispenseForm.post(route('pharmacy.dispense', recordId), {
    preserveScroll: true,
    onSuccess: () => closeDispense(),
});

const archiveMedicine = async (medicine) => {
    const confirmed = await confirmAction({
        title: `Remove ${medicine.name} from active inventory?`,
        text: 'Historical dispensing and stock movement audit records will be preserved.',
        confirmButtonText: 'Remove medicine',
    });

    if (confirmed) {
        router.patch(route('pharmacy.medicines.deactivate', medicine.id), {}, { preserveScroll: true });
    }
};

const medicineLabel = (medicine) =>
    [medicine.name, medicine.strength, medicine.dosage_form].filter(Boolean).join(' · ');

const analyticsCards = computed(() => [
    {
        label: 'Active medicines',
        value: props.summary.medicineCount,
        detail: 'Products in the active catalogue',
        icon: 'bi-capsule',
        tone: 'pharmacy-card-blue',
    },
    {
        label: 'Units in stock',
        value: props.summary.unitsInStock.toLocaleString(),
        detail: 'Available across active medicines',
        icon: 'bi-box-seam',
        tone: 'pharmacy-card-teal',
    },
    {
        label: 'Low-stock items',
        value: props.summary.lowStockCount,
        detail: 'At or below the reorder level',
        icon: 'bi-exclamation-triangle',
        tone: props.summary.lowStockCount > 0 ? 'pharmacy-card-amber' : 'pharmacy-card-green',
    },
    {
        label: 'Prescriptions on file',
        value: props.summary.prescriptionCount,
        detail: 'Clinical prescriptions recorded',
        icon: 'bi-prescription2',
        tone: 'pharmacy-card-violet',
    },
]);
</script>

<template>
    <AppLayout>
        <div class="app-page-header">
            <div class="app-page-header-content">
                <div class="app-page-eyebrow">Medication services</div>
                <h1 class="app-page-title">Pharmacy</h1>
                <p class="app-page-description">Manage medicine stock and dispense against clinical prescriptions.</p>
            </div>
            <div class="app-page-header-actions">
                <form class="d-flex gap-1" @submit.prevent="applySearch">
                    <label for="pharmacy-search" class="visually-hidden">Search pharmacy</label>
                    <input id="pharmacy-search" v-model="search" class="form-control" placeholder="Search medicines or patients">
                    <button class="btn btn-outline-primary" type="submit"><i class="bi bi-search" /></button>
                </form>
                <button
                    type="button"
                    class="btn btn-outline-primary"
                    @click="showAiAdvisorModal = true"
                >
                    <i class="bi bi-stars me-1" /> AI Forecast
                    <span v-if="intelligence?.atRiskCount" class="badge bg-danger ms-1">{{ intelligence.atRiskCount }}</span>
                </button>
                <button
                    v-if="canManage"
                    type="button"
                    class="btn btn-primary"
                    @click="showAddMedicineModal = true"
                >
                    <i class="bi bi-plus-lg me-1" /> Add medicine
                </button>
            </div>
        </div>

        <section class="row g-3 mb-4 pharmacy-analytics" aria-label="Pharmacy analytics">
            <div v-for="card in analyticsCards" :key="card.label" class="col-sm-6 col-xl-3">
                <article class="pharmacy-analytics-card h-100" :class="card.tone">
                    <div class="pharmacy-analytics-top">
                        <span class="pharmacy-analytics-icon"><i class="bi" :class="card.icon"></i></span>
                        <span class="pharmacy-analytics-context">Inventory</span>
                    </div>
                    <div class="pharmacy-analytics-label">{{ card.label }}</div>
                    <div class="pharmacy-analytics-value">{{ card.value }}</div>
                    <div class="pharmacy-analytics-detail">{{ card.detail }}</div>
                    <div class="pharmacy-analytics-accent" aria-hidden="true"></div>
                </article>
            </div>
        </section>

        <!-- AI Stock & Demand Intelligence -->
        <section v-if="intelligence" class="card ai-command-card mb-4" aria-label="AI pharmacy demand forecast">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3 py-3 px-4">
                <div class="d-flex align-items-start gap-3">
                    <span class="ai-pill mt-1"><i class="bi bi-stars" /> AI Demand Forecast</span>
                    <div>
                        <div class="fw-semibold text-dark">
                            <template v-if="intelligence.atRiskCount > 0">
                                {{ intelligence.atRiskCount }} medicine{{ intelligence.atRiskCount === 1 ? '' : 's' }} projected below 7-day stock runway or reorder threshold
                            </template>
                            <template v-else>
                                All active medicines hold safe stock runway based on 30-day dispensing velocity
                            </template>
                        </div>
                        <div class="small text-muted mt-1">
                            <template v-if="intelligence.restockEstimatedValue > 0">
                                Estimated restock budget to restore 21-day safety cover: <strong>{{ formatMoney(intelligence.restockEstimatedValue) }}</strong>
                            </template>
                            <template v-else>
                                No immediate replenishment expenditure required.
                            </template>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary" @click="showAiAdvisorModal = true">
                    Open restock advisor <i class="bi bi-arrow-right ms-1" />
                </button>
            </div>
        </section>

        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h5 class="mb-0">Medicine inventory</h5>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Filter stock status">
                        <button type="button" class="btn" :class="stockStatus === 'all' ? 'btn-primary' : 'btn-outline-secondary'" @click="setStockStatus('all')">All</button>
                        <button type="button" class="btn" :class="stockStatus === 'low' ? 'btn-warning' : 'btn-outline-secondary'" @click="setStockStatus('low')">Low stock</button>
                        <button type="button" class="btn" :class="stockStatus === 'out' ? 'btn-danger' : 'btn-outline-secondary'" @click="setStockStatus('out')">Out of stock</button>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <form class="d-flex gap-1" @submit.prevent="applyMedicineSearch">
                        <label for="medicine-inventory-search" class="visually-hidden">Filter medicines</label>
                        <input id="medicine-inventory-search" v-model="medicineSearch" class="form-control form-control-sm" placeholder="Filter medicines">
                        <button class="btn btn-sm btn-outline-secondary" type="submit" aria-label="Filter medicines"><i class="bi bi-search" /></button>
                    </form>
                    <a :href="route('pharmacy.export')" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-download me-1" /> CSV
                    </a>
                    <span class="small text-muted text-nowrap">{{ medicines.total }} items</span>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr><th>Medicine</th><th>Generic name</th><th>Dosage form</th><th>Unit price</th><th>Available stock</th><th>Reorder at</th><th>Status</th><th v-if="canManage" class="text-end">Action</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="medicine in medicines.data" :key="medicine.id">
                            <td class="fw-semibold">{{ medicine.name }}<div v-if="medicine.strength" class="small text-muted">{{ medicine.strength }}</div></td>
                            <td>{{ medicine.generic_name || '—' }}</td>
                            <td>{{ medicine.dosage_form || '—' }}</td>
                            <td>{{ formatMoney(medicine.unit_price) }}</td>
                            <td>
                                <div class="stock-quantity">{{ medicine.stock_quantity }} <span>units</span></div>
                                <div class="stock-meter" role="progressbar" :aria-valuenow="medicine.stock_quantity" aria-valuemin="0" :aria-valuemax="Math.max(medicine.reorder_level, 1)" :aria-label="`${medicine.name} stock level`">
                                    <span :class="medicine.stock_quantity <= medicine.reorder_level ? 'stock-meter-low' : 'stock-meter-ok'" :style="{ width: `${stockLevelPercent(medicine)}%` }" />
                                </div>
                                <div class="stock-caption">Remaining in inventory</div>
                            </td>
                            <td>{{ medicine.reorder_level }}</td>
                            <td>
                                <span v-if="medicine.stock_quantity <= medicine.reorder_level" class="badge bg-warning text-dark">Low stock</span>
                                <span v-else class="badge bg-success">In stock</span>
                            </td>
                            <td v-if="canManage" class="text-end">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="editMedicine(medicine)">
                                    <i class="bi bi-pencil me-1"></i> Edit
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-primary" @click="openStock(medicine)">
                                    <i class="bi bi-box-seam me-1"></i> Receive stock
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger" title="Remove from active inventory" @click="archiveMedicine(medicine)">
                                    <i class="bi bi-archive" />
                                </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="medicines.data.length === 0">
                            <td :colspan="canManage ? 8 : 7" class="text-center py-4 text-muted">No medicines found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="medicines.last_page > 1" class="card-footer bg-white">
                <Pagination :paginator="medicines" aria-label="Medicine inventory pagination" show-summary />
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h5 class="mb-0">Prescriptions</h5>
                        <span v-if="summary.pendingPrescriptionCount" class="badge bg-warning text-dark">
                            {{ summary.pendingPrescriptionCount }} awaiting dispensing
                        </span>
                    </div>
                    <p class="small text-muted mb-0">Confirm medicine, strength, form, and quantity against the doctor's prescription before dispensing.</p>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Filter prescription status">
                        <button type="button" class="btn" :class="rxStatus === 'all' ? 'btn-primary' : 'btn-outline-secondary'" @click="setRxStatus('all')">All</button>
                        <button type="button" class="btn" :class="rxStatus === 'pending' ? 'btn-warning' : 'btn-outline-secondary'" @click="setRxStatus('pending')">Awaiting</button>
                        <button type="button" class="btn" :class="rxStatus === 'dispensed' ? 'btn-success' : 'btn-outline-secondary'" @click="setRxStatus('dispensed')">Dispensed</button>
                    </div>
                    <form class="d-flex gap-1" @submit.prevent="applyPrescriptionSearch">
                        <label for="prescription-patient-search" class="visually-hidden">Filter prescriptions by patient</label>
                        <input id="prescription-patient-search" v-model="prescriptionSearch" class="form-control form-control-sm" placeholder="Filter by patient or MRN">
                        <button class="btn btn-sm btn-outline-secondary" type="submit" aria-label="Filter prescriptions"><i class="bi bi-search" /></button>
                    </form>
                    <span class="small text-muted text-nowrap">{{ prescriptions.total }} records</span>
                </div>
            </div>
            <div class="list-group list-group-flush">
                <div v-for="prescription in prescriptions.data" :key="prescription.id" class="list-group-item p-3">
                    <div class="d-flex flex-wrap justify-content-between gap-3">
                        <div class="flex-grow-1">
                            <div class="fw-semibold">
                                {{ prescription.patient.first_name }} {{ prescription.patient.last_name }}
                                <span class="small text-muted ms-1">{{ prescription.patient.mrn }}</span>
                            </div>
                            <div class="small text-muted">
                                {{ prescription.created_at }} · Dr. {{ prescription.doctor?.first_name }} {{ prescription.doctor?.last_name }}
                            </div>
                            <div class="mt-2"><strong>Prescription:</strong> {{ prescription.prescription }}</div>
                            <div v-if="prescription.dispensations.length" class="mt-3 small">
                                <div class="text-muted fw-semibold mb-1">Dispensing history</div>
                                <div v-for="dispensation in prescription.dispensations" :key="dispensation.id" class="border-start border-success border-3 ps-2 mb-2">
                                    <div>{{ new Date(dispensation.dispensed_at).toLocaleString() }} · {{ dispensation.dispensed_by?.name || 'Staff' }}</div>
                                    <div v-for="item in dispensation.items" :key="item.id">
                                        {{ item.quantity }} × {{ medicineLabel(item.medicine) }}
                                    </div>
                                    <div v-if="dispensation.notes" class="text-muted">{{ dispensation.notes }}</div>
                                </div>
                            </div>
                        </div>
                        <div v-if="canManage" class="align-self-start">
                            <button type="button" class="btn btn-sm btn-success" @click="openDispense(prescription)">
                                <i class="bi bi-bag-check me-1" /> Record dispensing
                            </button>
                        </div>
                    </div>
                </div>
                <div v-if="prescriptions.data.length === 0" class="text-center py-5 text-muted">
                    No prescriptions found.
                </div>
            </div>
            <div v-if="prescriptions.last_page > 1" class="card-footer bg-white">
                <Pagination :paginator="prescriptions" aria-label="Prescriptions pagination" show-summary />
            </div>
        </div>

        <div class="card shadow-sm mt-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <div>
                    <h5 class="mb-0">Recent stock movements</h5>
                    <p class="small text-muted mb-0">Audit log of the latest 25 stock receipts and dispensations.</p>
                </div>
                <span class="small text-muted">{{ stockMovements.length }} entries</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Medicine</th>
                            <th>Type</th>
                            <th class="text-end">Quantity</th>
                            <th>Reference</th>
                            <th>Recorded by</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="movement in stockMovements" :key="movement.id">
                            <td class="text-nowrap small">{{ new Date(movement.recorded_at).toLocaleString() }}</td>
                            <td class="fw-semibold">{{ movement.medicine ? medicineLabel(movement.medicine) : '—' }}</td>
                            <td>
                                <span class="badge text-capitalize" :class="movement.type === 'received' ? 'bg-success' : 'bg-info text-dark'">
                                    {{ movement.type }}
                                </span>
                            </td>
                            <td class="text-end fw-semibold">
                                {{ movement.type === 'received' ? '+' : '−' }}{{ movement.quantity }}
                            </td>
                            <td class="small text-muted">{{ movement.reference || '—' }}</td>
                            <td class="small">{{ movement.recorded_by?.name || 'System' }}</td>
                        </tr>
                        <tr v-if="stockMovements.length === 0">
                            <td colspan="6" class="text-center py-4 text-muted">No stock movements recorded yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Add Medicine Modal -->
        <ClinicalModal
            :show="canManage && showAddMedicineModal"
            title="Add medicine to inventory"
            subtitle="Create an active formulary item with opening stock and reorder alert level."
            eyebrow="Pharmacy formulary"
            icon="bi-capsule"
            size="lg"
            @close="showAddMedicineModal = false"
        >
            <form id="add-medicine-form" @submit.prevent="addMedicine">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="medicine-name" class="form-label">Brand / medicine name</label>
                        <input id="medicine-name" v-model="medicineForm.name" class="form-control" :class="{ 'is-invalid': medicineForm.errors.name }" required>
                        <div class="invalid-feedback">{{ medicineForm.errors.name }}</div>
                    </div>
                    <div class="col-md-6">
                        <label for="medicine-generic" class="form-label">Generic name</label>
                        <input id="medicine-generic" v-model="medicineForm.generic_name" class="form-control" :class="{ 'is-invalid': medicineForm.errors.generic_name }">
                        <div class="invalid-feedback">{{ medicineForm.errors.generic_name }}</div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <label for="medicine-strength" class="form-label">Strength</label>
                        <input id="medicine-strength" v-model="medicineForm.strength" class="form-control" :class="{ 'is-invalid': medicineForm.errors.strength }" placeholder="e.g. 250 mg">
                        <div class="invalid-feedback">{{ medicineForm.errors.strength }}</div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <label for="medicine-form" class="form-label">Dosage form</label>
                        <input id="medicine-form" v-model="medicineForm.dosage_form" class="form-control" :class="{ 'is-invalid': medicineForm.errors.dosage_form }" placeholder="Tablet">
                        <div class="invalid-feedback">{{ medicineForm.errors.dosage_form }}</div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <label for="medicine-unit-price" class="form-label">Price per unit ({{ currency || 'USD' }})</label>
                        <input id="medicine-unit-price" v-model="medicineForm.unit_price" type="number" min="0.01" step="0.01" class="form-control" :class="{ 'is-invalid': medicineForm.errors.unit_price }" required>
                        <div class="invalid-feedback">{{ medicineForm.errors.unit_price }}</div>
                    </div>
                    <div class="col-sm-6">
                        <label for="medicine-initial-stock" class="form-label">Opening stock (units)</label>
                        <input id="medicine-initial-stock" v-model="medicineForm.initial_stock" type="number" min="0" class="form-control" :class="{ 'is-invalid': medicineForm.errors.initial_stock }" required>
                        <div class="invalid-feedback">{{ medicineForm.errors.initial_stock }}</div>
                    </div>
                    <div class="col-sm-6">
                        <label for="medicine-reorder-level" class="form-label">Reorder level (units)</label>
                        <input id="medicine-reorder-level" v-model="medicineForm.reorder_level" type="number" min="0" class="form-control" :class="{ 'is-invalid': medicineForm.errors.reorder_level }" required>
                        <div class="invalid-feedback">{{ medicineForm.errors.reorder_level }}</div>
                    </div>
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="showAddMedicineModal = false">Cancel</button>
                <button type="submit" form="add-medicine-form" class="btn btn-primary" :disabled="medicineForm.processing">
                    <span v-if="medicineForm.processing" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />
                    Add medicine
                </button>
            </template>
        </ClinicalModal>

        <!-- Edit Medicine Modal -->
        <ClinicalModal
            :show="!!(canManage && editingMedicineId)"
            title="Edit medicine"
            :subtitle="editMedicineForm.name || ''"
            eyebrow="Update formulary details"
            icon="bi-pencil-square"
            size="lg"
            @close="cancelEditMedicine"
        >
            <form id="edit-medicine-form-el" @submit.prevent="updateMedicine">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="edit-medicine-name" class="form-label">Brand / medicine name</label>
                        <input id="edit-medicine-name" v-model="editMedicineForm.name" class="form-control" :class="{ 'is-invalid': editMedicineForm.errors.name }" required>
                        <div class="invalid-feedback">{{ editMedicineForm.errors.name }}</div>
                    </div>
                    <div class="col-md-6">
                        <label for="edit-medicine-generic" class="form-label">Generic name</label>
                        <input id="edit-medicine-generic" v-model="editMedicineForm.generic_name" class="form-control" :class="{ 'is-invalid': editMedicineForm.errors.generic_name }">
                        <div class="invalid-feedback">{{ editMedicineForm.errors.generic_name }}</div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <label for="edit-medicine-strength" class="form-label">Strength</label>
                        <input id="edit-medicine-strength" v-model="editMedicineForm.strength" class="form-control" :class="{ 'is-invalid': editMedicineForm.errors.strength }">
                        <div class="invalid-feedback">{{ editMedicineForm.errors.strength }}</div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <label for="edit-medicine-form" class="form-label">Dosage form</label>
                        <input id="edit-medicine-form" v-model="editMedicineForm.dosage_form" class="form-control" :class="{ 'is-invalid': editMedicineForm.errors.dosage_form }">
                        <div class="invalid-feedback">{{ editMedicineForm.errors.dosage_form }}</div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <label for="edit-medicine-price" class="form-label">Unit price ({{ currency }})</label>
                        <input id="edit-medicine-price" v-model="editMedicineForm.unit_price" type="number" min="0.01" step="0.01" class="form-control" :class="{ 'is-invalid': editMedicineForm.errors.unit_price }" required>
                        <div class="invalid-feedback">{{ editMedicineForm.errors.unit_price }}</div>
                    </div>
                    <div class="col-sm-6">
                        <label for="edit-medicine-reorder" class="form-label">Reorder level (units)</label>
                        <input id="edit-medicine-reorder" v-model="editMedicineForm.reorder_level" type="number" min="0" class="form-control" :class="{ 'is-invalid': editMedicineForm.errors.reorder_level }" required>
                        <div class="invalid-feedback">{{ editMedicineForm.errors.reorder_level }}</div>
                    </div>
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="cancelEditMedicine">Cancel</button>
                <button type="submit" form="edit-medicine-form-el" class="btn btn-primary" :disabled="editMedicineForm.processing">
                    <span v-if="editMedicineForm.processing" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />
                    Save changes
                </button>
            </template>
        </ClinicalModal>

        <!-- Receive Stock Modal -->
        <ClinicalModal
            :show="!!(canManage && stockForm.medicine_id)"
            :title="`Receive stock: ${stockTargetMedicine?.name || selectedMedicine?.name || ''}`"
            :subtitle="`Current stock: ${(stockTargetMedicine?.stock_quantity ?? selectedMedicine?.stock_quantity ?? 0)} units`"
            eyebrow="Inventory replenishment"
            icon="bi-box-seam"
            size="md"
            @close="closeStockModal"
        >
            <form id="receive-stock-form" @submit.prevent="receiveStock">
                <div class="mb-3">
                    <label for="stock-quantity" class="form-label">Quantity received</label>
                    <input id="stock-quantity" v-model="stockForm.quantity" type="number" min="1" class="form-control" :class="{ 'is-invalid': stockForm.errors.quantity }" required>
                    <div class="invalid-feedback">{{ stockForm.errors.quantity }}</div>
                </div>
                <div class="mb-3">
                    <label for="stock-reference" class="form-label">Supplier / invoice reference</label>
                    <input id="stock-reference" v-model="stockForm.reference" class="form-control" :class="{ 'is-invalid': stockForm.errors.reference }" placeholder="e.g. PO-2026-042">
                    <div class="invalid-feedback">{{ stockForm.errors.reference }}</div>
                </div>
                <div v-if="Number(stockForm.quantity) > 0" class="p-3 rounded-3 bg-light border small d-flex justify-content-between">
                    <span>Projected stock after receipt</span>
                    <strong>{{ (stockTargetMedicine?.stock_quantity ?? selectedMedicine?.stock_quantity ?? 0) + Number(stockForm.quantity) }} units</strong>
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="closeStockModal">Cancel</button>
                <button type="submit" form="receive-stock-form" class="btn btn-primary" :disabled="stockForm.processing">
                    <span v-if="stockForm.processing" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />
                    Record stock receipt
                </button>
            </template>
        </ClinicalModal>

        <!-- Dispense Prescription Modal -->
        <ClinicalModal
            :show="!!(canManage && activePrescriptionRecord)"
            title="Record prescription dispensing"
            :subtitle="activePrescriptionRecord ? `${activePrescriptionRecord.patient.first_name} ${activePrescriptionRecord.patient.last_name} (${activePrescriptionRecord.patient.mrn})` : ''"
            eyebrow="Medication verification & billing"
            icon="bi-bag-check"
            size="lg"
            @close="closeDispense"
        >
            <div v-if="activePrescriptionRecord" class="p-3 rounded-3 bg-light border mb-3 small">
                <div class="fw-bold text-dark mb-1">Doctor's Prescription</div>
                <div>{{ activePrescriptionRecord.prescription }}</div>
            </div>
            <form v-if="activePrescriptionRecord" id="dispense-prescription-form" @submit.prevent="dispense(activePrescriptionRecord.id)">
                <div v-for="(item, index) in dispenseForm.items" :key="index" class="row g-2 align-items-start mb-3">
                    <div class="col-md-8">
                        <label :for="`dispense-medicine-${index}`" class="form-label">Medicine</label>
                        <select :id="`dispense-medicine-${index}`" v-model="item.medicine_id" class="form-select" :class="{ 'is-invalid': dispenseForm.errors[`items.${index}.medicine_id`] }" required>
                            <option value="" disabled>Select medicine in stock</option>
                            <option v-for="medicine in dispensableMedicines" :key="medicine.id" :value="medicine.id" :disabled="dispenseForm.items.some((other, otherIndex) => otherIndex !== index && Number(other.medicine_id) === medicine.id)">
                                {{ medicineLabel(medicine) }} — {{ formatMoney(medicine.unit_price) }} per unit · {{ medicine.stock_quantity }} in stock
                            </option>
                        </select>
                        <div class="invalid-feedback">{{ dispenseForm.errors[`items.${index}.medicine_id`] }}</div>
                    </div>
                    <div class="col-8 col-md-3">
                        <label :for="`dispense-quantity-${index}`" class="form-label">Units</label>
                        <input :id="`dispense-quantity-${index}`" v-model="item.quantity" type="number" min="1" :max="medicineStockFor(item.medicine_id)?.stock_quantity" class="form-control" :class="{ 'is-invalid': dispenseForm.errors[`items.${index}.quantity`] }" required>
                        <div class="invalid-feedback">{{ dispenseForm.errors[`items.${index}.quantity`] }}</div>
                    </div>
                    <div class="col-4 col-md-1 d-flex justify-content-end pt-md-4">
                        <button type="button" class="btn btn-outline-danger" :disabled="dispenseForm.items.length === 1" :aria-label="`Remove medicine ${index + 1}`" @click="removeDispenseItem(index)">
                            <i class="bi bi-trash" />
                        </button>
                    </div>
                    <div v-if="medicineStockFor(item.medicine_id)" class="col-12">
                        <div class="dispense-stock-monitor" :class="{ 'dispense-stock-empty': remainingAfterDispense(index) === 0 }">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <span><i class="bi bi-box-seam me-1"></i> Current stock <strong>{{ medicineStockFor(item.medicine_id).stock_quantity }} units</strong></span>
                                <span>Remaining after dispensing <strong>{{ remainingAfterDispense(index) }} units</strong></span>
                            </div>
                            <div class="dispense-stock-track" role="progressbar" :aria-valuenow="remainingAfterDispense(index)" aria-valuemin="0" :aria-valuemax="medicineStockFor(item.medicine_id).stock_quantity">
                                <span :style="{ width: `${medicineStockFor(item.medicine_id).stock_quantity ? remainingAfterDispense(index) / medicineStockFor(item.medicine_id).stock_quantity * 100 : 0}%` }" />
                            </div>
                            <small v-if="remainingAfterDispense(index) === 0" class="text-danger">This dispense will deplete all available stock.</small>
                        </div>
                        <div class="small text-muted mt-1">
                            Line total: {{ formatMoney(Number(medicineStockFor(item.medicine_id).unit_price) * (Number(item.quantity) || 0)) }}
                        </div>
                    </div>
                </div>
                <div v-if="dispenseForm.errors.items" class="text-danger small mb-2">{{ dispenseForm.errors.items }}</div>
                <button type="button" class="btn btn-sm btn-outline-primary mb-3" @click="addDispenseItem">
                    <i class="bi bi-plus-lg me-1"></i> Add another medicine
                </button>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center rounded bg-light px-3 py-2 fw-semibold border">
                        <span>Generated invoice total</span>
                        <span class="text-primary">{{ formatMoney(dispenseTotal) }}</span>
                    </div>
                </div>
                <div class="mb-0">
                    <label for="dispense-notes-modal" class="form-label">Dispensing notes</label>
                    <input id="dispense-notes-modal" v-model="dispenseForm.notes" class="form-control" :class="{ 'is-invalid': dispenseForm.errors.notes }" placeholder="Optional verification notes">
                    <div class="invalid-feedback">{{ dispenseForm.errors.notes }}</div>
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="closeDispense">Cancel</button>
                <button type="submit" form="dispense-prescription-form" class="btn btn-success" :disabled="dispenseForm.processing || dispensableMedicines.length === 0">
                    <span v-if="dispenseForm.processing" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />
                    Confirm dispensing
                </button>
            </template>
        </ClinicalModal>

        <!-- AI Restock Advisor Modal -->
        <ClinicalModal
            :show="showAiAdvisorModal"
            title="AI Demand & Restock Advisor"
            subtitle="30-day dispensation burn rate, estimated stockout runway & replenishment budget"
            eyebrow="Pharmacy Intelligence"
            icon="bi-stars"
            size="lg"
            @close="showAiAdvisorModal = false"
        >
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 rounded-3 bg-light border mb-3">
                <div>
                    <div class="small text-muted fw-semibold text-uppercase">Estimated Replenishment Budget (21-day cover)</div>
                    <div class="h4 fw-bold text-primary mb-0">{{ formatMoney(intelligence?.restockEstimatedValue || 0) }}</div>
                </div>
                <span class="ai-pill"><i class="bi bi-stars" /> {{ intelligence?.atRiskCount || 0 }} Priority SKUs</span>
            </div>

            <div v-if="intelligence?.atRisk?.length" class="table-responsive border rounded-3">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Medicine</th>
                            <th class="text-end">On hand</th>
                            <th class="text-end">30d burn</th>
                            <th class="text-end">Runway</th>
                            <th class="text-end">Suggested order</th>
                            <th v-if="canManage" class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in intelligence.atRisk" :key="item.id">
                            <td class="fw-semibold">{{ item.label }}</td>
                            <td class="text-end">
                                <span :class="item.stock_quantity === 0 ? 'text-danger fw-bold' : ''">{{ item.stock_quantity }}</span>
                            </td>
                            <td class="text-end small text-muted">{{ item.daily_burn }}/day</td>
                            <td class="text-end">
                                <span class="badge" :class="item.stock_quantity === 0 ? 'bg-danger' : 'bg-warning text-dark'">
                                    {{ item.stock_quantity === 0 ? 'Out of stock' : item.days_remaining !== null ? `~${item.days_remaining}d left` : 'Below reorder' }}
                                </span>
                            </td>
                            <td class="text-end fw-semibold text-primary">+{{ item.suggested_order }}</td>
                            <td v-if="canManage" class="text-end">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-primary"
                                    @click="showAiAdvisorModal = false; openStock({ id: item.id, name: item.label, stock_quantity: item.stock_quantity })"
                                >
                                    Receive
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="text-center py-4 text-muted">
                <i class="bi bi-check-circle fs-3 text-success d-block mb-2" />
                No stockout risks detected across active medicines.
            </div>

            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="showAiAdvisorModal = false">Close</button>
                <a :href="route('pharmacy.export')" class="btn btn-primary">
                    <i class="bi bi-download me-1" /> Export inventory CSV
                </a>
            </template>
        </ClinicalModal>
    </AppLayout>
</template>

<style scoped>
.pharmacy-analytics-card {
    background: linear-gradient(145deg, #fff 0%, #fbfdff 100%);
    border: 1px solid #e6edf3;
    border-radius: 0.9rem;
    box-shadow: 0 5px 20px rgb(34 56 84 / 4%);
    min-height: 172px;
    overflow: hidden;
    padding: 1.15rem 1.2rem 1rem;
    position: relative;
}

.pharmacy-analytics-top {
    align-items: center;
    display: flex;
    justify-content: space-between;
    margin-bottom: 1rem;
}

.pharmacy-analytics-icon {
    align-items: center;
    border-radius: 0.72rem;
    display: inline-flex;
    font-size: 1.15rem;
    height: 42px;
    justify-content: center;
    width: 42px;
}

.pharmacy-analytics-context {
    background: #f3f7fb;
    border-radius: 2rem;
    color: #78879a;
    font-size: 0.65rem;
    font-weight: 600;
    padding: 0.35rem 0.6rem;
}

.pharmacy-analytics-label {
    color: #78879a;
    font-size: 0.78rem;
    font-weight: 600;
}

.pharmacy-analytics-value {
    color: #203047;
    font-size: 1.9rem;
    font-weight: 700;
    letter-spacing: -0.045em;
    line-height: 1.2;
    margin-top: 0.15rem;
}

.pharmacy-analytics-detail {
    color: #8795a7;
    font-size: 0.7rem;
    margin-top: 0.45rem;
}

.pharmacy-analytics-accent {
    background: currentColor;
    border-radius: 50%;
    bottom: -34px;
    height: 70px;
    opacity: 0.06;
    position: absolute;
    right: -24px;
    width: 70px;
}

.pharmacy-card-blue { color: #2878d0; }
.pharmacy-card-blue .pharmacy-analytics-icon { background: #eaf3ff; }
.pharmacy-card-teal { color: #168b89; }
.pharmacy-card-teal .pharmacy-analytics-icon { background: #e6f6f5; }
.pharmacy-card-amber { color: #cc851d; }
.pharmacy-card-amber .pharmacy-analytics-icon { background: #fff4e3; }
.pharmacy-card-green { color: #16956a; }
.pharmacy-card-green .pharmacy-analytics-icon { background: #e8f7f1; }
.pharmacy-card-violet { color: #7855c4; }
.pharmacy-card-violet .pharmacy-analytics-icon { background: #f1edff; }

.stock-quantity {
    color: #203047;
    font-weight: 700;
}

.stock-quantity span,
.stock-caption {
    color: #8795a7;
    font-size: 0.68rem;
    font-weight: 400;
}

.stock-meter,
.dispense-stock-track {
    background: #eaf0f4;
    border-radius: 1rem;
    height: 5px;
    margin-top: 0.4rem;
    overflow: hidden;
}

.stock-meter span,
.dispense-stock-track span {
    border-radius: inherit;
    display: block;
    height: 100%;
    transition: width 0.2s ease;
}

.stock-meter-low { background: #e8a43a; }
.stock-meter-ok { background: #20a577; }

.stock-caption {
    margin-top: 0.2rem;
}

.dispense-stock-monitor {
    background: #f0f8f6;
    border: 1px solid #d8eee7;
    border-radius: 0.65rem;
    color: #536b68;
    font-size: 0.76rem;
    padding: 0.7rem 0.8rem;
}

.dispense-stock-monitor strong {
    color: #203047;
    margin-left: 0.2rem;
}

.dispense-stock-monitor .dispense-stock-track {
    height: 6px;
    margin: 0.55rem 0 0.25rem;
}

.dispense-stock-track span {
    background: #20a577;
}

.dispense-stock-empty {
    background: #fff6f3;
    border-color: #f4d8d1;
}

.dispense-stock-empty .dispense-stock-track span {
    background: #dc6555;
}
</style>
