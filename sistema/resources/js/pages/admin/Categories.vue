<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import RecordList from '@/components/portal/RecordList.vue';
import { useRecordModals } from '@/composables/useRecordModals';
import { store, update } from '@/routes/admin/categories';

type Category = {
    id: number;
    name: string;
    slug: string;
    parent_id: number | null;
    parent: { name: string } | null;
    builder_slot: string | null;
    sort: number;
    is_visible: boolean;
    description: string | null;
};
const props = defineProps<{ categories: Category[] }>();
const slots: Record<string, string> = {
    cpu: 'Procesador',
    motherboard: 'Tarjeta madre',
    ram: 'Memoria RAM',
    gpu: 'Tarjeta de video',
    storage: 'Almacenamiento',
    psu: 'Fuente',
    cooler: 'Enfriamiento',
    case: 'Gabinete',
};
const { create, edit, view, changed } = useRecordModals({
    prop: 'categories',
    rows: () => props.categories,
    create: store.url(),
    update: (id) => update.url(id),
    titles: ['Nueva categoría', 'Editar categoría', 'Detalle de categoría'],
    saved: 'Guardar categoría',
    initial: (row) => ({
        name: row?.name ?? '',
        slug: row?.slug ?? '',
        parent_id: row?.parent_id ?? null,
        builder_slot: row?.builder_slot ?? '',
        sort: row?.sort ?? 0,
        is_visible: row?.is_visible ?? true,
        description: row?.description ?? '',
    }),
    fields: (row) => [
        { name: 'name', label: 'Nombre de la categoría' },
        { name: 'slug', label: 'Dirección (slug)' },
        {
            name: 'parent_id',
            label: 'Categoría principal',
            type: 'select',
            options: [
                { value: null, label: 'Sin categoría principal' },
                ...props.categories
                    .filter((category) => category.id !== row?.id)
                    .map((category) => ({
                        value: category.id,
                        label: category.name,
                    })),
            ],
        },
        {
            name: 'builder_slot',
            label: 'Componente del configurador',
            type: 'select',
            options: [
                { value: '', label: 'Sin componente' },
                ...Object.entries(slots).map(([value, label]) => ({
                    value,
                    label,
                })),
            ],
        },
        { name: 'sort', label: 'Orden', type: 'number' },
        { name: 'is_visible', label: 'Visible en tienda', type: 'checkbox' },
        {
            name: 'description',
            label: 'Descripción',
            type: 'textarea',
            wide: true,
        },
    ],
    details: (row) => ({
        fields: [
            { label: 'Nombre', value: row.name },
            { label: 'Dirección (slug)', value: row.slug },
            { label: 'Categoría principal', value: row.parent?.name },
            { label: 'Componente', value: slots[row.builder_slot ?? ''] },
            { label: 'Orden', value: row.sort },
            { label: 'Tienda', value: row.is_visible ? 'Visible' : 'Oculta' },
            { label: 'Descripción', value: row.description },
        ],
    }),
});
</script>

<template>
    <Head title="Categorías" />
    <RecordList
        title="Categorías"
        add="Nueva categoría"
        :rows="categories"
        :columns="['Categoría', 'Componente', 'Tienda']"
        :changed="changed"
        @create="create"
        @edit="edit"
        @view="view"
    >
        <template #cells="{ row }">
            <td class="font-semibold">{{ row.name }}</td>
            <td>{{ slots[row.builder_slot ?? ''] ?? '—' }}</td>
            <td>{{ row.is_visible ? 'Visible' : 'Oculta' }}</td>
        </template>
    </RecordList>
</template>
