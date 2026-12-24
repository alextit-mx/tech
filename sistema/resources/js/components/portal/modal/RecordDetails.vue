<script setup lang="ts">
defineProps<{
    fields: { label: string; value?: string | number | null }[];
    image?: string;
    alt?: string;
}>();
</script>

<template>
    <img
        v-if="image"
        :src="image"
        :alt="alt ?? ''"
        width="720"
        height="280"
        class="mb-4 max-h-65 w-full rounded-xl border object-contain"
    />
    <dl class="portal-modal-details">
        <div v-for="field in fields" :key="field.label">
            <dt>{{ field.label }}</dt>
            <dd>
                {{
                    field.value === '' || field.value == null
                        ? '—'
                        : field.value
                }}
            </dd>
        </div>
    </dl>
</template>
