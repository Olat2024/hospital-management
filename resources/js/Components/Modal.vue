<script setup>
import ClinicalModal from '@/Components/ClinicalModal.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    maxWidth: { type: String, default: '2xl' },
    closeable: { type: Boolean, default: true },
    title: { type: String, default: 'Confirm action' },
});

const emit = defineEmits(['close']);

const sizeMap = {
    sm: 'sm',
    md: 'md',
    lg: 'lg',
    xl: 'lg',
    '2xl': 'lg',
};
</script>

<template>
    <ClinicalModal
        :show="show"
        :size="sizeMap[maxWidth] || 'md'"
        :closeable="closeable"
        :title="title"
        icon="bi-shield-check"
        @close="emit('close')"
    >
        <slot />
    </ClinicalModal>
</template>
