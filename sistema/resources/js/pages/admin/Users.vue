<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { reactive } from 'vue';
import RecordList from '@/components/portal/RecordList.vue';
import { Button } from '@/components/ui/button';
import { useRecordModals } from '@/composables/useRecordModals';
import { store, update } from '@/routes/admin/users';

type User = {
    id: number;
    name: string;
    email: string;
    role: 'owner' | 'seller';
    is_active: boolean;
};
const props = defineProps<{ users: User[] }>();
const page = usePage();
const roles = { owner: 'Dueño', seller: 'Vendedor' };
const active = reactive(new Map<number, boolean>());
const { create, edit, view, changed, pending, quick } = useRecordModals({
    prop: 'users',
    rows: () => props.users,
    create: store.url(),
    update: (id) => update.url(id),
    titles: ['Nuevo usuario', 'Editar usuario', 'Detalle de usuario'],
    saved: 'Guardar usuario',
    initial: (row) => ({
        name: row?.name ?? '',
        email: row?.email ?? '',
        role: row?.role ?? 'seller',
        password: '',
        is_active: row?.is_active ?? true,
    }),
    fields: (row) => [
        { name: 'name', label: 'Nombre', autocomplete: 'name' },
        {
            name: 'email',
            label: 'Correo',
            type: 'email',
            autocomplete: 'email',
        },
        {
            name: 'role',
            label: 'Rol del usuario',
            type: 'select',
            options: Object.entries(roles).map(([value, label]) => ({
                value,
                label,
            })),
        },
        {
            name: 'password',
            label: row ? 'Contraseña nueva (opcional)' : 'Contraseña inicial',
            type: 'password',
            autocomplete: 'new-password',
        },
        { name: 'is_active', label: 'Usuario activo', type: 'checkbox' },
    ],
    details: (row) => ({
        fields: [
            { label: 'Nombre', value: row.name },
            { label: 'Correo', value: row.email },
            { label: 'Rol', value: roles[row.role] },
            { label: 'Estado', value: row.is_active ? 'Activo' : 'Inactivo' },
        ],
    }),
});

async function toggle(row: User) {
    const next = !row.is_active;
    await quick(
        row.id,
        'PATCH',
        update.url(row.id),
        { name: row.name, email: row.email, role: row.role, is_active: next },
        () => {
            active.set(row.id, next);
            return () => active.delete(row.id);
        },
    );
    active.delete(row.id);
}
</script>

<template>
    <Head title="Usuarios" />
    <RecordList
        title="Usuarios"
        add="Nuevo usuario"
        :rows="users"
        :columns="['Usuario', 'Rol', 'Estado']"
        :changed="changed"
        @create="create"
        @edit="edit"
        @view="view"
    >
        <template #cells="{ row }">
            <td>
                <strong class="block">{{ row.name }}</strong
                ><span class="text-muted-foreground">{{ row.email }}</span>
            </td>
            <td>{{ roles[row.role] }}</td>
            <td>
                {{
                    (active.get(row.id) ?? row.is_active)
                        ? 'Activo'
                        : 'Inactivo'
                }}
            </td>
        </template>
        <template #actions="{ row }">
            <Button
                v-if="row.id !== page.props.auth.user.id"
                variant="ghost"
                :disabled="pending.has(row.id)"
                @click="toggle(row)"
            >
                {{
                    (active.get(row.id) ?? row.is_active)
                        ? 'Desactivar'
                        : 'Activar'
                }}
            </Button>
        </template>
    </RecordList>
</template>
