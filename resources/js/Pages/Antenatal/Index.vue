<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    cards: Object,
    filters: { type: Object, default: () => ({ search: '' }) },
});

const search = ref(props.filters.search || '');
const applySearch = () => router.get(route('antenatal.index'), {
    search: search.value || undefined,
}, { preserveState: true, replace: true });
</script>

<template>
    <AppLayout>
        <div class="clinical-page">
            <header class="app-page-header">
                <div class="app-page-header-content">
                    <div class="app-page-eyebrow">Maternal care</div>
                    <h1 class="app-page-title">ANC cards</h1>
                    <p class="app-page-description">{{ cards.total }} ante-natal card<span v-if="cards.total !== 1">s</span></p>
                </div>
                <div class="app-page-header-actions">
                    <form class="d-flex gap-1" @submit.prevent="applySearch">
                        <input v-model="search" class="form-control" placeholder="Search patient, MRN, phone">
                        <button type="submit" class="btn btn-outline-primary" aria-label="Search"><i class="bi bi-search" /></button>
                    </form>
                    <Link :href="route('antenatal.create')" class="btn btn-primary">
                        <i class="bi bi-plus-lg me-1"></i> Register ANC card
                    </Link>
                </div>
            </header>

            <section class="card clinical-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Patient / I.P. number</th>
                                <th>Phone</th>
                                <th>Date of booking</th>
                                <th>Pregnancy at booking</th>
                                <th>Visits</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="card in cards.data" :key="card.id">
                                <td>
                                    <div class="fw-semibold">{{ card.patient.last_name }}, {{ card.patient.first_name }}</div>
                                    <code>{{ card.patient.mrn }}</code>
                                </td>
                                <td>{{ card.patient.phone || '—' }}</td>
                                <td>{{ card.booking_date ? new Date(card.booking_date).toLocaleDateString() : '—' }}</td>
                                <td>{{ card.pregnancy_duration_at_booking || '—' }}</td>
                                <td>{{ card.visits_count }}</td>
                                <td class="text-end">
                                    <Link :href="route('antenatal.show', card.id)" class="btn btn-sm btn-outline-primary">
                                        View ANC card <i class="bi bi-arrow-right"></i>
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="!cards.data.length">
                                <td colspan="6" class="text-center text-muted py-5">
                                    No ANC cards have been registered.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="cards.last_page > 1" class="card-footer bg-white">
                    <Pagination :paginator="cards" aria-label="ANC card pagination" />
                </div>
            </section>
        </div>
    </AppLayout>
</template>
