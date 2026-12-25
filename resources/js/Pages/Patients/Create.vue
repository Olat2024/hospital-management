<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({
    can: Object,
});
</script>

<template>
    <AppLayout>
        <div class="clinical-page">
            <header class="clinical-page-heading">
                <div>
                    <div class="clinical-eyebrow">Patient directory</div>
                    <h1 class="clinical-page-title">New registration</h1>
                    <p class="clinical-page-subtitle">Choose the clinical or household record you want to register.</p>
                </div>
                <Link :href="route('patients.index')" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back to patients
                </Link>
            </header>

            <div class="row g-4">
                <div class="col-md-4">
                    <div class="card clinical-panel h-100">
                        <div class="card-body p-4 d-flex flex-column">
                            <div class="kpi-tile-icon mb-3" style="background: #eaf3ff; color: #2878d0; width: 48px; height: 48px; font-size: 1.3rem;">
                                <i class="bi bi-person-plus" />
                            </div>
                            <h2 class="h5 fw-bold mb-2">Individual patient</h2>
                            <p class="text-muted small flex-grow-1">
                                Register a new patient with demographics, contact info, allergies, insurance, and optional family card link.
                            </p>
                            <Link :href="route('patients.create.individual')" class="btn btn-primary w-100 mt-2">
                                Register patient <i class="bi bi-arrow-right ms-1" />
                            </Link>
                        </div>
                    </div>
                </div>

                <div v-if="can.manageFamilyCards" class="col-md-4">
                    <div class="card clinical-panel h-100">
                        <div class="card-body p-4 d-flex flex-column">
                            <div class="kpi-tile-icon mb-3" style="background: #e6f6f5; color: #168b89; width: 48px; height: 48px; font-size: 1.3rem;">
                                <i class="bi bi-house-heart" />
                            </div>
                            <h2 class="h5 fw-bold mb-2">Family card</h2>
                            <p class="text-muted small flex-grow-1">
                                Create a shared household card number first, then attach family members during individual registration.
                            </p>
                            <Link :href="route('family-cards.create')" class="btn btn-outline-primary w-100 mt-2">
                                Create family card <i class="bi bi-arrow-right ms-1" />
                            </Link>
                        </div>
                    </div>
                </div>

                <div v-if="can.manageAnc" class="col-md-4">
                    <div class="card clinical-panel h-100">
                        <div class="card-body p-4 d-flex flex-column">
                            <div class="kpi-tile-icon mb-3" style="background: #fdeef2; color: #d14d72; width: 48px; height: 48px; font-size: 1.3rem;">
                                <i class="bi bi-person-vcard" />
                            </div>
                            <h2 class="h5 fw-bold mb-2">ANC (Ante-Natal Card)</h2>
                            <p class="text-muted small flex-grow-1">
                                Start a maternal care booking card, obstetric history, LMP/EDD tracking, and initial antenatal visit notes.
                            </p>
                            <Link :href="route('antenatal.create')" class="btn btn-outline-primary w-100 mt-2">
                                Start ANC card <i class="bi bi-arrow-right ms-1" />
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
