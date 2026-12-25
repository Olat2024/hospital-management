<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const hospital = computed(() => page.props.hospital);
const hospitalLogoUrl = computed(() => page.props.hospital_logo_url);
</script>

<template>
    <div class="guest-auth-shell min-vh-100 d-flex flex-column justify-content-center align-items-center p-4">
        <Link href="/" class="guest-auth-brand text-decoration-none mb-4 d-flex align-items-center gap-2">
            <img
                v-if="hospitalLogoUrl"
                :src="hospitalLogoUrl"
                :alt="hospital?.name"
                class="rounded-circle border shadow-sm"
                style="width: 44px; height: 44px; object-fit: cover;"
            >
            <span
                v-else
                class="d-inline-flex align-items-center justify-content-center rounded-circle text-white shadow-sm"
                style="width: 44px; height: 44px; background: linear-gradient(135deg, #176b87, #159a83);"
            >
                <i class="bi bi-heart-pulse-fill" />
            </span>
            <span class="fw-bold fs-5 text-dark">{{ hospital?.name || 'Hospital Management' }}</span>
        </Link>

        <div class="card shadow-sm w-100" style="max-width: 460px;">
            <div class="card-body p-4 p-md-5">
                <slot />
            </div>
        </div>
    </div>
</template>

<style scoped>
.guest-auth-shell {
    background:
        radial-gradient(ellipse at 15% 15%, rgb(23 107 135 / 10%), transparent 45%),
        radial-gradient(ellipse at 85% 85%, rgb(21 154 131 / 10%), transparent 45%),
        var(--hospital-canvas, #f3f7fb);
}
</style>
