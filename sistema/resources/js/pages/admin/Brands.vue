<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import RecordList from '@/components/portal/RecordList.vue';
import { useRecordModals } from '@/composables/useRecordModals';
import { store, update } from '@/routes/admin/brands';

type Brand = { id: number; name: string; slug: string; products_count: number };
const props = defineProps<{ brands: Brand[] }>();
const { create, edit, view, changed } = useRecordModals({
    prop: 'brands',
    rows: () => props.brands,
    create: store.url(),
    update: (id) => update.url(id),
    titles: ['Nueva marca', 'Editar marca', 'Detalle de marca'],
    saved: 'Guardar marca',
    initial: (row) => ({ name: row?.name ?? '', slug: row?.slug ?? '' }),
    fields: () => [
        { name: 'name', label: 'Nombre de marca' },
        {
            name: 'slug',
            label: 'Dirección (slug)',
            hint: 'Se genera con el nombre si lo dejas vacío.',
        },
    ],
    details: (row) => ({
        fields: [
            { label: 'Nombre', value: row.name },
            { label: 'Dirección (slug)', value: row.slug },
            { label: 'Productos', value: row.products_count },
        ],
    }),
});
</script>

<template>
    <Head title="Marcas" />
    <RecordList
        title="Marcas"
        add="Nueva marca"
        :rows="brands"
        :columns="['Marca', 'Productos']"
        :changed="changed"
        @create="create"
        @edit="edit"
        @view="view"
    >
        <template #cells="{ row }">
            <td class="font-semibold">{{ row.name }}</td>
            <td>{{ row.products_count }}</td>
        </template>
    </RecordList>
</template>
