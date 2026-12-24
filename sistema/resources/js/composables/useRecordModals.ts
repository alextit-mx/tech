import type { Component } from 'vue';
import type { Field } from '@/components/portal/modal/RecordForm.vue';
import RecordForm from '@/components/portal/modal/RecordForm.vue';
import RecordDetails from '@/components/portal/modal/RecordDetails.vue';
import { useCrudList } from '@/composables/useCrudList';
import { useModal, useModalRoute } from '@/composables/useModal';
import type { ModalOptions } from '@/composables/useModal';

type RecordRow = { id: number };
type Details = {
    fields: { label: string; value?: string | number | null }[];
    image?: string;
    alt?: string;
};

export function useRecordModals<T extends RecordRow>(options: {
    prop: string;
    rows: () => T[];
    create: string;
    update: (id: number) => string;
    titles: [string, string, string];
    saved: string;
    initial: (row?: T) => Record<string, unknown>;
    fields: (row?: T) => Field[];
    details: (row: T) => Details;
    upload?: boolean;
    extra?: (query: URLSearchParams) => ModalOptions | undefined;
    /** Formulario propio en lugar de RecordForm (recibe las mismas props más las de `props`). */
    component?: Component;
    props?: (row?: T) => Record<string, unknown>;
    size?: ModalOptions['size'];
}) {
    const { open } = useModal();
    const list = useCrudList([options.prop]);
    const form = (row?: T): ModalOptions => ({
        title: options.titles[row ? 1 : 0],
        query: row ? { editar: row.id } : { nuevo: 1 },
        size: options.size ?? (options.upload ? 'large' : 'medium'),
        component: options.component ?? RecordForm,
        props: {
            fields: options.fields(row),
            initial: options.initial(row),
            url: row ? options.update(row.id) : options.create,
            method: row && !options.upload ? 'PATCH' : 'POST',
            label: options.saved,
            upload: options.upload,
            ...options.props?.(row),
        },
        onSaved: ({ id }) => void list.refresh(id, 'Cambios guardados.'),
    });
    const view = (row: T): ModalOptions => ({
        title: options.titles[2],
        query: { ver: row.id },
        component: RecordDetails,
        props: options.details(row),
    });

    useModalRoute((query) => {
        if (query.has('nuevo')) return form();
        const edit = options
            .rows()
            .find((row) => String(row.id) === query.get('editar'));
        if (edit) return form(edit);
        const detail = options
            .rows()
            .find((row) => String(row.id) === query.get('ver'));
        if (detail) return view(detail);
        return options.extra?.(query);
    });

    return {
        ...list,
        create: (event: Event) => open(form(), event),
        edit: (row: T, event: Event) => open(form(row), event),
        view: (row: T, event: Event) => open(view(row), event),
    };
}
