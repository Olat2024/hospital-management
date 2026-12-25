<script setup>
import { Link } from '@inertiajs/vue3';
import ClinicalModal from '@/Components/ClinicalModal.vue';

defineProps({
    show: { type: Boolean, default: false },
    insight: { type: Object, default: null },
    insights: { type: Array, default: () => [] },
    healthScore: { type: Number, default: null },
    healthLabel: { type: String, default: '' },
    title: { type: String, default: 'AI Operational & Clinical Brief' },
});

const emit = defineEmits(['close']);

const severityBadge = (severity) => ({
    critical: 'bg-danger',
    warning: 'bg-warning text-dark',
    info: 'bg-primary',
    positive: 'bg-success',
}[severity] || 'bg-secondary');
</script>

<template>
    <ClinicalModal
        :show="show"
        :title="insight ? insight.title : title"
        :subtitle="insight ? insight.category : 'Automated risk screening, demand forecasting & operational signals'"
        eyebrow="Hospital Intelligence"
        icon="bi-stars"
        size="lg"
        @close="emit('close')"
    >
        <div v-if="insight" class="d-flex flex-column gap-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 rounded-3 bg-light border">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge" :class="severityBadge(insight.severity)">{{ insight.severity }}</span>
                    <span class="fw-semibold text-dark">{{ insight.category }}</span>
                </div>
                <span v-if="insight.metric" class="fw-bold text-primary">{{ insight.metric }}</span>
            </div>

            <div>
                <h3 class="h6 fw-bold mb-1">Finding</h3>
                <p class="text-muted mb-0">{{ insight.summary }}</p>
            </div>

            <div v-if="insight.items?.length">
                <h3 class="h6 fw-bold mb-2">Flagged Records</h3>
                <ul class="list-group list-group-flush border rounded-3 overflow-hidden">
                    <li v-for="(item, index) in insight.items" :key="index" class="list-group-item small py-2">
                        <i class="bi bi-dot text-primary me-1" />{{ item }}
                    </li>
                </ul>
            </div>

            <div class="p-3 rounded-3 border bg-primary-subtle bg-opacity-25">
                <div class="small text-uppercase fw-bold text-primary mb-1">
                    <i class="bi bi-lightbulb me-1" />Recommended Action
                </div>
                <p class="mb-0 small text-dark">{{ insight.recommendation }}</p>
            </div>
        </div>

        <div v-else class="d-flex flex-column gap-3">
            <div v-if="healthScore !== null" class="d-flex flex-wrap align-items-center justify-content-between gap-3 p-3 rounded-3 bg-light border">
                <div>
                    <div class="small text-muted fw-semibold text-uppercase">Operational Readiness Score</div>
                    <div class="h4 fw-bold mb-0">{{ healthScore }}/100 · {{ healthLabel }}</div>
                </div>
                <span class="ai-pill"><i class="bi bi-stars" /> Live Heuristic Analysis</span>
            </div>

            <div
                v-for="item in insights"
                :key="item.id"
                class="ai-insight-item"
                :class="`ai-insight-${item.severity}`"
            >
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge" :class="severityBadge(item.severity)">{{ item.category }}</span>
                        <span class="fw-bold text-dark">{{ item.title }}</span>
                    </div>
                    <span v-if="item.metric" class="small fw-bold text-muted">{{ item.metric }}</span>
                </div>
                <p class="small text-muted mb-2">{{ item.summary }}</p>
                <ul v-if="item.items?.length" class="small mb-2 ps-3">
                    <li v-for="(detail, idx) in item.items" :key="idx">{{ detail }}</li>
                </ul>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                    <span class="small text-dark"><i class="bi bi-lightbulb text-warning me-1" />{{ item.recommendation }}</span>
                    <Link
                        v-if="item.actionRoute"
                        :href="route(item.actionRoute)"
                        class="btn btn-sm btn-outline-primary"
                        @click="emit('close')"
                    >
                        {{ item.actionLabel || 'Open' }}
                    </Link>
                </div>
            </div>
        </div>

        <template #footer>
            <button type="button" class="btn btn-outline-secondary" @click="emit('close')">Close</button>
            <Link
                v-if="insight?.actionRoute"
                :href="route(insight.actionRoute)"
                class="btn btn-primary"
                @click="emit('close')"
            >
                {{ insight.actionLabel || 'Take Action' }} <i class="bi bi-arrow-right ms-1" />
            </Link>
        </template>
    </ClinicalModal>
</template>
