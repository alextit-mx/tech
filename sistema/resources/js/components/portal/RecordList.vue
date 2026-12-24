<script setup lang="ts" generic="T extends { id: number }">
import { Plus } from '@lucide/vue';
import { disableLeavingRow } from '@/composables/useEditableRows';
import { Button } from '@/components/ui/button';
import EmptyState from './EmptyState.vue';
import PageHeader from './PageHeader.vue';

defineProps<{
    title: string;
    add: string;
    rows: T[];
    columns: string[];
    changed: number | null;
    description?: string;
}>();
defineEmits<{
    create: [event: Event];
    edit: [row: T, event: Event];
    view: [row: T, event: Event];
}>();
</script>

<template>
    <section class="portal-pilot space-y-5">
        <PageHeader
            :title="title"
            :description="
                description ??
                rows.length.toLocaleString('es-MX') + ' registros'
            "
        >
            <template #actions>
                <Button class="portal-primary" @click="$emit('create', $event)"
                    ><Plus aria-hidden="true" /> {{ add }}</Button
                >
            </template>
        </PageHeader>
        <div class="portal-surface portal-table overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr>
                        <th v-for="column in columns" :key="column" scope="col">
                            {{ column }}
                        </th>
                        <th scope="col">
                            <span class="sr-only">Acciones</span>
                        </th>
                    </tr>
                </thead>
                <TransitionGroup
                    name="portal-record"
                    tag="tbody"
                    @before-leave="disableLeavingRow"
                >
                    <tr
                        v-for="row in rows"
                        :key="row.id"
                        class="portal-crud-row"
                        :class="{ 'portal-record-updated': changed === row.id }"
                    >
                        <slot name="cells" :row="row" />
                        <td class="portal-row-actions">
                            <Button
                                variant="ghost"
                                @click="$emit('view', row, $event)"
                                >Ver</Button
                            >
                            <Button
                                variant="outline"
                                @click="$emit('edit', row, $event)"
                                >Editar</Button
                            >
                            <slot name="actions" :row="row" />
                        </td>
                    </tr>
                </TransitionGroup>
            </table>
            <EmptyState v-if="!rows.length" title="Aún no hay registros." />
        </div>
    </section>
</template>
