<!-- resources/js/Layouts/AppLayout.vue -->
<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { showToast } from '@/Composables/useSweetAlert';

const page = usePage();
const userRoles = computed(() => page.props.auth.roles || []);
const userPermissions = computed(() => page.props.auth.permissions || []);
const user = computed(() => page.props.auth.user);
const hospital = computed(() => page.props.hospital);
const hospitalLogoUrl = computed(() => page.props.hospital_logo_url);
const flash = computed(() => page.props.flash || {});
const isSidebarCollapsed = ref(localStorage.getItem('hospital-sidebar-collapsed') === 'true');
const isMobileSidebarOpen = ref(false);

const brandVars = computed(() => ({
    '--brand-primary': hospital.value?.primary_color || '#176b87',
    '--brand-secondary': hospital.value?.secondary_color || '#159a83',
}));

const toggleSidebar = () => {
    if (window.matchMedia('(max-width: 767.98px)').matches) {
        isMobileSidebarOpen.value = !isMobileSidebarOpen.value;
        return;
    }

    isSidebarCollapsed.value = !isSidebarCollapsed.value;
    localStorage.setItem('hospital-sidebar-collapsed', String(isSidebarCollapsed.value));
};

watch(
    () => [flash.value.success, flash.value.error],
    ([success, error]) => {
        if (success) showToast(success, 'success');
        else if (error) showToast(error, 'error');
    },
    { immediate: true },
);

watch(() => page.url, () => {
    isMobileSidebarOpen.value = false;
});

const hasRole = (role) => userRoles.value.includes(role);
const isAdministrator = computed(() => hasRole('Admin') || hasRole('super-admin'));
const hasPermission = (permission) => userPermissions.value.includes(permission) || isAdministrator.value;
const canViewReports = computed(() =>
    ['hospital.view', 'billing.view', 'patients.view', 'pharmacy.view', 'appointments.view', 'admissions.view', 'antenatal.view']
        .some((permission) => hasPermission(permission)),
);

const currentPath = computed(() => page.url.split('?')[0]);
const isPatientsIndexActive = computed(() =>
    currentPath.value === '/patients'
    || (/^\/patients\/\d+/.test(currentPath.value)),
);

const initials = computed(() => {
    const name = user.value?.name || '?';
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');
});
</script>

<template>
    <div class="app-shell d-flex" :style="brandVars" style="min-height: 100vh;">

        <!-- Sidebar Navigation -->
        <aside
            id="app-sidebar"
            class="app-sidebar text-white p-3 d-flex flex-column"
            :class="{
                'sidebar-collapsed': isSidebarCollapsed,
                'sidebar-mobile-open': isMobileSidebarOpen,
            }"
            aria-label="Main navigation"
        >
            <!-- Hospital branding -->
            <div class="sidebar-brand mb-3 mt-1">
                <img
                    v-if="hospitalLogoUrl"
                    :src="hospitalLogoUrl"
                    :alt="hospital?.name"
                    class="sidebar-brand-logo rounded-circle"
                >
                <div
                    v-else
                    class="sidebar-brand-logo sidebar-brand-fallback rounded-circle text-white d-flex align-items-center justify-content-center fw-bold"
                >
                    <i class="bi bi-heart-pulse-fill" />
                </div>
                <div class="sidebar-brand-name">{{ hospital?.name || 'Hospital System' }}</div>
                <div v-if="hospital?.tagline" class="sidebar-brand-tagline">{{ hospital.tagline }}</div>
            </div>

            <ul class="nav flex-column gap-1 mb-auto sidebar-nav-scroll">
                <li class="nav-item">
                    <div class="sidebar-section-label">Workspace</div>
                </li>
                <li class="nav-item">
                    <Link :href="route('dashboard')" class="nav-link" :title="isSidebarCollapsed ? 'Dashboard' : undefined" :class="{ 'is-active': currentPath === '/dashboard' }">
                        <i class="bi bi-speedometer2 me-2"></i><span class="sidebar-label">Dashboard</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="canViewReports">
                    <Link :href="route('reports.index')" class="nav-link" :title="isSidebarCollapsed ? 'Reports & Exports' : undefined" :class="{ 'is-active': currentPath.startsWith('/reports') }">
                        <i class="bi bi-bar-chart-line me-2"></i><span class="sidebar-label">Reports &amp; Exports</span>
                    </Link>
                </li>

                <li class="nav-item" v-if="hasPermission('patients.view') || hasPermission('appointments.view') || hasPermission('nursing.view') || hasPermission('nursing.vitals.view') || hasPermission('antenatal.view') || hasPermission('admissions.view')">
                    <div class="sidebar-section-label">Clinical Care</div>
                </li>
                <li class="nav-item" v-if="hasPermission('patients.view')">
                    <Link :href="route('patients.index')" class="nav-link" :title="isSidebarCollapsed ? 'All Patients' : undefined" :class="{ 'is-active': isPatientsIndexActive }">
                        <i class="bi bi-people me-2"></i><span class="sidebar-label">All Patients</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('patients.create')">
                    <Link :href="route('patients.create')" class="nav-link" :title="isSidebarCollapsed ? 'Register Patient' : undefined" :class="{ 'is-active': currentPath.startsWith('/patients/create') }">
                        <i class="bi bi-person-plus me-2"></i><span class="sidebar-label">Register Patient</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('appointments.view')">
                    <Link :href="route('appointments.index')" class="nav-link" :title="isSidebarCollapsed ? 'Appointments' : undefined" :class="{ 'is-active': currentPath.startsWith('/appointments') && !currentPath.startsWith('/appointments/create') }">
                        <i class="bi bi-calendar3 me-2"></i><span class="sidebar-label">Appointments</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('appointments.create')">
                    <Link :href="route('appointments.create')" class="nav-link" :title="isSidebarCollapsed ? 'Book Appointment' : undefined" :class="{ 'is-active': currentPath.startsWith('/appointments/create') }">
                        <i class="bi bi-calendar-plus me-2"></i><span class="sidebar-label">Book Appointment</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('nursing.view')">
                    <Link :href="route('nursing.index')" class="nav-link" :title="isSidebarCollapsed ? 'Nursing Station' : undefined" :class="{ 'is-active': currentPath.startsWith('/nursing') }">
                        <i class="bi bi-heart-pulse me-2"></i><span class="sidebar-label">Nursing</span>
                    </Link>
                </li>
                <li class="nav-item" v-else-if="hasPermission('nursing.vitals.view')">
                    <Link :href="route('nursing.vitals.index')" class="nav-link" :title="isSidebarCollapsed ? 'Patient Vitals' : undefined" :class="{ 'is-active': currentPath.startsWith('/vitals') }">
                        <i class="bi bi-heart-pulse me-2"></i><span class="sidebar-label">Patient vitals</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('antenatal.view')">
                    <Link :href="route('antenatal.index')" class="nav-link" :title="isSidebarCollapsed ? 'ANC Cards' : undefined" :class="{ 'is-active': currentPath.startsWith('/anc') }">
                        <i class="bi bi-person-vcard me-2"></i><span class="sidebar-label">ANC Cards</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('family-cards.manage')">
                    <Link :href="route('family-cards.index')" class="nav-link" :title="isSidebarCollapsed ? 'Family Cards' : undefined" :class="{ 'is-active': currentPath.startsWith('/family-cards') }">
                        <i class="bi bi-house-heart me-2"></i><span class="sidebar-label">Family Cards</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('admissions.view')">
                    <Link :href="route('admissions.index')" class="nav-link" :title="isSidebarCollapsed ? 'Admissions' : undefined" :class="{ 'is-active': currentPath.startsWith('/admissions') }">
                        <i class="bi bi-hospital me-2"></i><span class="sidebar-label">Admissions</span>
                    </Link>
                </li>

                <li class="nav-item" v-if="hasPermission('pharmacy.view') || hasPermission('billing.view')">
                    <div class="sidebar-section-label">Operations</div>
                </li>
                <li class="nav-item" v-if="hasPermission('pharmacy.view')">
                    <Link :href="route('pharmacy.index')" class="nav-link" :title="isSidebarCollapsed ? 'Pharmacy' : undefined" :class="{ 'is-active': currentPath.startsWith('/pharmacy') }">
                        <i class="bi bi-capsule me-2"></i><span class="sidebar-label">Pharmacy</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('billing.view')">
                    <Link :href="route('billing.index')" class="nav-link" :title="isSidebarCollapsed ? 'Billing & Invoices' : undefined" :class="{ 'is-active': currentPath.startsWith('/billing') && !currentPath.startsWith('/billing/analytics') }">
                        <i class="bi bi-receipt me-2"></i><span class="sidebar-label">Billing</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('billing.view')">
                    <Link :href="route('billing.analytics')" class="nav-link" :title="isSidebarCollapsed ? 'Revenue Analytics' : undefined" :class="{ 'is-active': currentPath.startsWith('/billing/analytics') }">
                        <i class="bi bi-graph-up-arrow me-2"></i><span class="sidebar-label">Revenue Analytics</span>
                    </Link>
                </li>

                <!-- Administration -->
                <li class="nav-item" v-if="isAdministrator || hasPermission('doctors.manage') || hasPermission('users.manage') || hasPermission('hospital.manage') || hasPermission('roles.manage')">
                    <div class="sidebar-section-label">Administration</div>
                </li>
                <li class="nav-item" v-if="hasPermission('doctors.manage')">
                    <Link :href="route('doctors.index')" class="nav-link" :title="isSidebarCollapsed ? 'Doctors' : undefined" :class="{ 'is-active': currentPath.startsWith('/doctors') }">
                        <i class="bi bi-person-badge me-2"></i><span class="sidebar-label">Doctors</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('users.manage')">
                    <Link :href="route('staff.index')" class="nav-link" :title="isSidebarCollapsed ? 'Staff' : undefined" :class="{ 'is-active': currentPath.startsWith('/staff') }">
                        <i class="bi bi-person-gear me-2"></i><span class="sidebar-label">Staff</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('hospital.manage')">
                    <Link :href="route('settings.hospital-setup.edit')" class="nav-link" :title="isSidebarCollapsed ? 'Hospital Setup' : undefined" :class="{ 'is-active': currentPath.startsWith('/settings/hospital') }">
                        <i class="bi bi-building me-2"></i><span class="sidebar-label">Hospital Setup</span>
                    </Link>
                </li>
                <li class="nav-item" v-if="hasPermission('roles.manage')">
                    <Link :href="route('settings.roles')" class="nav-link" :title="isSidebarCollapsed ? 'Roles & Permissions' : undefined" :class="{ 'is-active': currentPath.startsWith('/settings/roles') }">
                        <i class="bi bi-shield-lock me-2"></i><span class="sidebar-label">Roles &amp; Permissions</span>
                    </Link>
                </li>
            </ul>

            <hr class="sidebar-divider my-2">

            <!-- User photo & Logout -->
            <div class="sidebar-user mt-1 d-flex align-items-center gap-2 px-1 mb-2">
                <img
                    v-if="user?.avatar_url"
                    :src="user.avatar_url"
                    :alt="user.name"
                    class="rounded-circle"
                    style="width: 38px; height: 38px; object-fit: cover;"
                >
                <div
                    v-else
                    class="rounded-circle sidebar-user-avatar text-white d-flex align-items-center justify-content-center fw-bold"
                    style="width: 38px; height: 38px;"
                >
                    {{ initials }}
                </div>
                <div class="sidebar-user-details flex-grow-1 min-w-0">
                    <div class="fw-semibold text-truncate small">{{ user.name }}</div>
                    <Link :href="route('profile.edit')" class="sidebar-profile-link text-decoration-none">
                        My photo &amp; profile
                    </Link>
                </div>
            </div>
            <Link :href="route('logout')" method="post" as="button" class="sidebar-logout btn btn-outline-light btn-sm w-100" title="Log out">
                <i class="bi bi-box-arrow-right"></i><span class="sidebar-label ms-1">Log Out</span>
            </Link>
        </aside>

        <!-- Main Content Area -->
        <div class="flex-grow-1 d-flex flex-column min-w-0" style="background: var(--hospital-canvas);">
            <nav class="navbar navbar-light bg-white border-bottom px-4 py-2 app-topbar sticky-top">
                <div class="container-fluid d-flex justify-content-between align-items-center gap-3 px-0">
                    <div class="d-flex align-items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-link sidebar-toggle p-2"
                            :aria-label="isMobileSidebarOpen ? 'Close navigation menu' : isSidebarCollapsed ? 'Expand navigation menu' : 'Collapse navigation menu'"
                            aria-controls="app-sidebar"
                            :aria-expanded="isMobileSidebarOpen || !isSidebarCollapsed"
                            @click="toggleSidebar"
                        >
                            <i class="bi" :class="isMobileSidebarOpen ? 'bi-x-lg' : 'bi-list'"></i>
                        </button>
                        <div class="d-none d-md-flex align-items-center gap-2 text-muted small">
                            <span class="topbar-hospital-dot" aria-hidden="true" />
                            <span class="fw-semibold text-dark">{{ hospital?.name || 'Hospital Management' }}</span>
                            <span v-if="userRoles.length" class="badge bg-light text-secondary border fw-semibold">
                                {{ userRoles[0] }}
                            </span>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <div class="d-none d-lg-flex align-items-center gap-2 me-2 no-print">
                            <Link v-if="hasPermission('patients.create')" :href="route('patients.create.individual')" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-person-plus me-1" /> New patient
                            </Link>
                            <Link v-if="hasPermission('appointments.create')" :href="route('appointments.create')" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-calendar-plus me-1" /> Book visit
                            </Link>
                            <Link v-if="hasPermission('billing.create')" :href="route('billing.create')" class="btn btn-sm btn-primary">
                                <i class="bi bi-receipt me-1" /> Invoice
                            </Link>
                        </div>

                        <Link :href="route('profile.edit')" class="text-decoration-none text-dark d-flex align-items-center gap-2 topbar-user-pill">
                            <img
                                v-if="user?.avatar_url"
                                :src="user.avatar_url"
                                :alt="user.name"
                                class="rounded-circle"
                                style="width: 30px; height: 30px; object-fit: cover;"
                            >
                            <span
                                v-else
                                class="rounded-circle text-white d-inline-flex align-items-center justify-content-center fw-bold"
                                style="width: 30px; height: 30px; font-size: .75rem; background: var(--brand-primary);"
                            >
                                {{ initials }}
                            </span>
                            <span class="small fw-semibold d-none d-sm-inline">{{ user.name }}</span>
                        </Link>
                    </div>
                </div>
            </nav>

            <button
                v-if="isMobileSidebarOpen"
                type="button"
                class="sidebar-backdrop"
                aria-label="Close navigation menu"
                @click="isMobileSidebarOpen = false"
            ></button>

            <!-- Page Content Injection -->
            <main class="p-4 flex-grow-1">
                <slot />
            </main>
        </div>

    </div>
</template>

<style scoped>
.app-sidebar {
    background: linear-gradient(180deg, #0f1f2f 0%, #142a3d 58%, #102434 100%);
    border-right: 1px solid rgb(255 255 255 / 7%);
    flex: 0 0 264px;
    min-height: 100vh;
    overflow-x: hidden;
    position: sticky;
    top: 0;
    height: 100vh;
    transition: flex-basis 0.2s ease, width 0.2s ease, padding 0.2s ease;
    width: 264px;
}

.sidebar-nav-scroll {
    overflow-y: auto;
    padding-right: 2px;
}

.sidebar-brand {
    align-items: center;
    background: rgb(255 255 255 / 5%);
    border: 1px solid rgb(255 255 255 / 8%);
    border-radius: 0.9rem;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    padding: 0.85rem 0.75rem;
    text-align: center;
}

.sidebar-brand-logo {
    border: 2px solid rgb(255 255 255 / 22%);
    flex: 0 0 58px;
    height: 58px;
    object-fit: cover;
    width: 58px;
}

.sidebar-brand-fallback {
    background: linear-gradient(135deg, var(--brand-primary), var(--brand-secondary));
    font-size: 1.45rem;
}

.sidebar-brand-name {
    align-self: stretch;
    font-size: 0.9rem;
    font-weight: 700;
    line-height: 1.3;
    overflow-wrap: anywhere;
}

.sidebar-brand-tagline {
    color: rgb(255 255 255 / 58%);
    font-size: 0.7rem;
    line-height: 1.25;
}

.sidebar-section-label {
    color: rgb(255 255 255 / 42%);
    font-size: 0.64rem;
    font-weight: 700;
    letter-spacing: 0.1em;
    margin: 0.65rem 0 0.2rem;
    padding: 0 0.6rem;
    text-transform: uppercase;
}

.nav-link {
    border-radius: 0.6rem;
    color: rgb(255 255 255 / 78%);
    font-size: 0.86rem;
    font-weight: 500;
    padding: 0.52rem 0.75rem;
    transition: background-color 0.16s ease, color 0.16s ease;
    white-space: nowrap;
}

.nav-link:hover {
    background-color: rgb(255 255 255 / 9%);
    color: #fff;
}

.nav-link.is-active {
    background: linear-gradient(110deg, var(--brand-primary), var(--brand-secondary));
    box-shadow: 0 6px 16px rgb(15 44 64 / 35%);
    color: #fff;
    font-weight: 600;
}

.sidebar-divider {
    border-color: rgb(255 255 255 / 12%);
}

.sidebar-user-avatar {
    background: rgb(255 255 255 / 16%);
    font-size: 0.78rem;
}

.sidebar-profile-link {
    color: rgb(255 255 255 / 60%);
    font-size: 0.72rem;
}

.sidebar-profile-link:hover {
    color: #fff;
}

.sidebar-collapsed.app-sidebar {
    flex-basis: 76px;
    padding-left: 0.65rem !important;
    padding-right: 0.65rem !important;
    width: 76px;
}

.sidebar-collapsed .sidebar-brand {
    padding: 0.45rem;
}

.sidebar-collapsed .sidebar-brand-logo {
    flex-basis: 40px;
    height: 40px;
    width: 40px;
}

.sidebar-collapsed .sidebar-brand-name,
.sidebar-collapsed .sidebar-brand-tagline,
.sidebar-collapsed .sidebar-label,
.sidebar-collapsed .sidebar-section-label,
.sidebar-collapsed .sidebar-user-details {
    display: none;
}

.sidebar-collapsed .nav-link {
    text-align: center;
    padding-left: 0.5rem;
    padding-right: 0.5rem;
}

.sidebar-collapsed .nav-link i {
    margin-right: 0 !important;
}

.sidebar-collapsed .sidebar-user {
    justify-content: center;
    padding-left: 0 !important;
    padding-right: 0 !important;
}

.sidebar-collapsed .sidebar-logout {
    padding-left: 0.3rem;
    padding-right: 0.3rem;
}

.app-topbar {
    min-height: 60px;
    z-index: 1020;
}

.topbar-hospital-dot {
    background: var(--brand-secondary);
    border-radius: 50%;
    display: inline-block;
    height: 8px;
    width: 8px;
}

.topbar-user-pill {
    background: #f5f8fc;
    border: 1px solid #e3ebf3;
    border-radius: 999px;
    padding: 0.2rem 0.65rem 0.2rem 0.25rem;
}

.topbar-user-pill:hover {
    border-color: var(--brand-primary);
}

.sidebar-toggle {
    color: var(--brand-primary);
    font-size: 1.45rem;
    line-height: 1;
    text-decoration: none;
}

.sidebar-toggle:hover,
.sidebar-toggle:focus {
    color: #124e64;
}

.sidebar-backdrop {
    display: none;
}

@media (max-width: 767.98px) {
    .app-sidebar {
        bottom: 0;
        flex-basis: 264px;
        height: 100vh;
        left: 0;
        max-width: min(84vw, 290px);
        position: fixed;
        top: 0;
        transform: translateX(-100%);
        transition: transform 0.2s ease;
        width: 264px;
        z-index: 1080;
    }

    .app-sidebar.sidebar-mobile-open {
        transform: translateX(0);
    }

    .app-sidebar.sidebar-collapsed {
        flex-basis: 264px;
        padding: 1rem !important;
        width: 264px;
    }

    .app-sidebar.sidebar-collapsed .sidebar-brand-logo {
        flex-basis: 58px;
        height: 58px;
        width: 58px;
    }

    .app-sidebar.sidebar-collapsed .sidebar-brand-name,
    .app-sidebar.sidebar-collapsed .sidebar-brand-tagline,
    .app-sidebar.sidebar-collapsed .sidebar-label,
    .app-sidebar.sidebar-collapsed .sidebar-section-label,
    .app-sidebar.sidebar-collapsed .sidebar-user-details {
        display: initial;
    }

    .app-sidebar.sidebar-collapsed .nav-link {
        text-align: left;
    }

    .app-sidebar.sidebar-collapsed .nav-link i {
        margin-right: 0.5rem !important;
    }

    .app-sidebar.sidebar-collapsed .sidebar-user {
        justify-content: flex-start;
        padding-left: 0.25rem !important;
        padding-right: 0.25rem !important;
    }

    .sidebar-backdrop {
        background: rgb(18 32 48 / 45%);
        border: 0;
        display: block;
        inset: 0;
        position: fixed;
        z-index: 1070;
    }

    .app-topbar {
        padding-left: 0.75rem !important;
        padding-right: 0.75rem !important;
    }
}
</style>
