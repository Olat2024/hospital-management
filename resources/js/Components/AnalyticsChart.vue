<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    items: { type: Array, default: () => [] }, // [{ label, primary, secondary? }]
    primaryLabel: { type: String, default: 'Volume' },
    secondaryLabel: { type: String, default: '' },
    primaryColor: { type: String, default: '#0f766e' },
    secondaryColor: { type: String, default: '#2563eb' },
    formatPrimary: { type: Function, default: (v) => String(v ?? 0) },
    formatSecondary: { type: Function, default: (v) => String(v ?? 0) },
    height: { type: Number, default: 210 },
});

const hoveredIndex = ref(null);
const uid = `grad-${Math.random().toString(36).slice(2, 8)}`;

const plot = computed(() => {
    const width = 680;
    const height = props.height;
    const pad = { left: 16, right: 16, top: 18, bottom: 28 };
    const innerW = width - pad.left - pad.right;
    const innerH = height - pad.top - pad.bottom;
    const baseline = pad.top + innerH;

    const list = props.items || [];
    const maxP = Math.max(1, ...list.map((d) => Number(d.primary || 0)));
    const maxS = Math.max(1, ...list.map((d) => Number(d.secondary || 0)));
    const slot = list.length ? innerW / list.length : innerW;

    const points = list.map((item, idx) => {
        const pVal = Number(item.primary || 0);
        const sVal = Number(item.secondary || 0);
        const cx = list.length === 1 ? pad.left + innerW / 2 : pad.left + idx * slot + slot / 2;
        const py = baseline - (pVal / maxP) * (innerH - 8);
        const sy = baseline - (sVal / maxS) * (innerH - 8);
        const barW = Math.max(4, Math.min(26, slot * 0.52));

        return {
            ...item,
            idx,
            cx,
            py,
            sy,
            barX: cx - barW / 2,
            barW,
            barH: Math.max(2, baseline - sy),
        };
    });

    const linePath = points.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.cx.toFixed(1)} ${p.py.toFixed(1)}`).join(' ');
    const areaPath = points.length
        ? `${linePath} L ${points[points.length - 1].cx.toFixed(1)} ${baseline} L ${points[0].cx.toFixed(1)} ${baseline} Z`
        : '';

    const tickIndexes = points.length <= 7
        ? points.map((_, i) => i)
        : [...new Set([0, 0.25, 0.5, 0.75, 1].map((r) => Math.round((points.length - 1) * r)))];

    return {
        width,
        height,
        baseline,
        pad,
        points,
        linePath,
        areaPath,
        ticks: tickIndexes.map((idx) => points[idx]).filter(Boolean),
    };
});

const activePoint = computed(() => (
    hoveredIndex.value !== null ? plot.value.points[hoveredIndex.value] : null
));
</script>

<template>
    <div class="position-relative">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="d-flex flex-wrap align-items-center gap-3 small">
                <span class="d-inline-flex align-items-center gap-1 fw-semibold text-dark">
                    <span class="rounded-circle d-inline-block" :style="{ width: '9px', height: '9px', background: primaryColor }" />
                    {{ primaryLabel }}
                </span>
                <span v-if="secondaryLabel" class="d-inline-flex align-items-center gap-1 fw-semibold text-muted">
                    <span class="rounded-1 d-inline-block" :style="{ width: '10px', height: '10px', background: secondaryColor, opacity: 0.35 }" />
                    {{ secondaryLabel }}
                </span>
            </div>
            <div v-if="activePoint" class="small bg-light border rounded-pill px-3 py-1 fw-semibold text-dark">
                {{ activePoint.label }}:
                <span :style="{ color: primaryColor }">{{ formatPrimary(activePoint.primary) }}</span>
                <template v-if="secondaryLabel">
                    · <span :style="{ color: secondaryColor }">{{ formatSecondary(activePoint.secondary) }}</span>
                </template>
            </div>
            <div v-else class="small text-muted">Hover points for details</div>
        </div>

        <svg
            v-if="plot.points.length"
            :viewBox="`0 0 ${plot.width} ${plot.height}`"
            class="w-100"
            role="img"
            :aria-label="`${primaryLabel} trend chart`"
            @mouseleave="hoveredIndex = null"
        >
            <defs>
                <linearGradient :id="uid" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" :stop-color="primaryColor" stop-opacity="0.26" />
                    <stop offset="100%" :stop-color="primaryColor" stop-opacity="0.02" />
                </linearGradient>
            </defs>

            <!-- Subtle horizontal gridlines -->
            <line
                v-for="step in [0.25, 0.5, 0.75, 1]"
                :key="step"
                :x1="plot.pad.left"
                :x2="plot.width - plot.pad.right"
                :y1="plot.pad.top + (plot.baseline - plot.pad.top) * step"
                :y2="plot.pad.top + (plot.baseline - plot.pad.top) * step"
                stroke="#e8eff5"
                stroke-dasharray="3 3"
            />

            <!-- Optional secondary metric bars -->
            <g v-if="secondaryLabel">
                <rect
                    v-for="pt in plot.points"
                    :key="`bar-${pt.idx}`"
                    :x="pt.barX"
                    :y="pt.sy"
                    :width="pt.barW"
                    :height="pt.barH"
                    rx="3"
                    :fill="secondaryColor"
                    :opacity="hoveredIndex === pt.idx ? 0.45 : 0.2"
                />
            </g>

            <!-- Primary area & line -->
            <path v-if="plot.areaPath" :d="plot.areaPath" :fill="`url(#${uid})`" />
            <path
                v-if="plot.linePath"
                :d="plot.linePath"
                fill="none"
                :stroke="primaryColor"
                stroke-width="2.5"
                stroke-linecap="round"
                stroke-linejoin="round"
            />

            <!-- Hover guide & interactive hit targets -->
            <line
                v-if="activePoint"
                :x1="activePoint.cx"
                :x2="activePoint.cx"
                :y1="plot.pad.top"
                :y2="plot.baseline"
                stroke="#94a3b8"
                stroke-dasharray="3 3"
            />

            <g v-for="pt in plot.points" :key="`pt-${pt.idx}`">
                <circle
                    :cx="pt.cx"
                    :cy="pt.py"
                    :r="hoveredIndex === pt.idx ? 5 : 3"
                    :fill="hoveredIndex === pt.idx ? '#fff' : primaryColor"
                    :stroke="primaryColor"
                    stroke-width="2"
                />
                <rect
                    :x="pt.cx - Math.max(10, (plot.width / Math.max(1, plot.points.length)) / 2)"
                    :y="0"
                    :width="Math.max(20, plot.width / Math.max(1, plot.points.length))"
                    :height="plot.height"
                    fill="transparent"
                    style="cursor: pointer"
                    @mouseenter="hoveredIndex = pt.idx"
                />
            </g>

            <!-- X axis date ticks -->
            <text
                v-for="tick in plot.ticks"
                :key="`lbl-${tick.idx}`"
                :x="tick.cx"
                :y="plot.height - 6"
                text-anchor="middle"
                font-size="10.5"
                fill="#64748b"
            >
                {{ tick.label }}
            </text>
        </svg>
        <div v-else class="text-center py-4 text-muted small">
            No timeline points available for the selected range.
        </div>
    </div>
</template>
