<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight } from '@lucide/vue';
import { useMediaQuery, useTransition, TransitionPresets } from '@vueuse/core';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    label: string;
    value: number | null;
    detail?: string;
    href?: string;
    percent?: boolean;
}>();
const reduceMotion = useMediaQuery('(prefers-reduced-motion: reduce)');
const target = ref(0);
const animated = useTransition(target, {
    duration: 200,
    transition: TransitionPresets.easeOutCubic,
    disabled: reduceMotion,
});
const format = (value: number) =>
    value.toLocaleString('es-MX', {
        maximumFractionDigits: props.percent ? 1 : 0,
        minimumFractionDigits: props.percent ? 1 : 0,
    }) + (props.percent ? '%' : '');
const display = computed(() =>
    props.value === null ? '—' : format(animated.value),
);
onMounted(() => {
    target.value = props.value ?? 0;
});
watch(
    () => props.value,
    (value) => {
        target.value = value ?? 0;
    },
);
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        class="portal-surface portal-stat"
    >
        <span class="portal-stat-label">{{ label }}</span>
        <span v-if="href" class="portal-stat-link"
            ><ArrowUpRight :size="16" aria-hidden="true"
        /></span>
        <span class="portal-stat-value" aria-hidden="true">{{ display }}</span>
        <span class="sr-only">{{
            value === null ? 'Sin datos' : format(value)
        }}</span>
        <span v-if="detail" class="portal-stat-detail">{{ detail }}</span>
    </component>
</template>
