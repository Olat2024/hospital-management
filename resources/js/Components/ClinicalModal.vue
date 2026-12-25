<script setup>
import { onMounted, onUnmounted, watch } from 'vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    eyebrow: { type: String, default: '' },
    icon: { type: String, default: 'bi-window' },
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['sm', 'md', 'lg', 'xl'].includes(value),
    },
    closeable: { type: Boolean, default: true },
});

const emit = defineEmits(['close']);

const close = () => {
    if (props.closeable) {
        emit('close');
    }
};

const onKeydown = (event) => {
    if (event.key === 'Escape' && props.show) {
        close();
    }
};

watch(
    () => props.show,
    (isOpen) => {
        if (typeof document !== 'undefined') {
            document.body.style.overflow = isOpen ? 'hidden' : '';
        }
    },
    { immediate: true },
);

onMounted(() => document.addEventListener('keydown', onKeydown));
onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="clinical-modal-backdrop"
            role="presentation"
            @click.self="close"
        >
            <section
                class="clinical-modal-card"
                :class="`clinical-modal-${size}`"
                role="dialog"
                aria-modal="true"
                :aria-label="title || 'Dialog'"
            >
                <header class="clinical-modal-header">
                    <div class="d-flex align-items-start gap-3 min-w-0">
                        <span class="clinical-modal-icon" aria-hidden="true">
                            <i class="bi" :class="icon" />
                        </span>
                        <div class="min-w-0">
                            <div v-if="eyebrow" class="app-page-eyebrow mb-1">{{ eyebrow }}</div>
                            <h2 class="h5 fw-bold mb-0 text-dark">{{ title }}</h2>
                            <p v-if="subtitle" class="small text-muted mb-0 mt-1">{{ subtitle }}</p>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <slot name="headerExtra" />
                        <button
                            v-if="closeable"
                            type="button"
                            class="btn-close"
                            aria-label="Close modal"
                            @click="close"
                        />
                    </div>
                </header>

                <div class="clinical-modal-body">
                    <slot />
                </div>

                <footer v-if="$slots.footer" class="clinical-modal-footer">
                    <slot name="footer" />
                </footer>
            </section>
        </div>
    </Teleport>
</template>
