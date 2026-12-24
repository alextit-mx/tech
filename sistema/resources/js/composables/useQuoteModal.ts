import { defineAsyncComponent } from 'vue';
import type { ModalOptions } from '@/composables/useModal';
import { modalData } from '@/composables/useModalForm';
import { create, edit } from '@/routes/admin/quotes';

const QuoteEditor = defineAsyncComponent(
    () => import('@/pages/admin/QuoteEditor.vue'),
);
const QuoteDetails = defineAsyncComponent(
    () => import('@/components/portal/modal/QuoteDetails.vue'),
);

export function quoteModal(options: {
    id?: number;
    view?: boolean;
    customerId?: number;
    fromCustomers?: boolean;
    onSaved?: ModalOptions['onSaved'];
    onStatus?: (id: number) => void;
}): ModalOptions {
    const { id, view, customerId, fromCustomers, onSaved, onStatus } = options;
    return {
        title: view
            ? 'Detalle de cotización'
            : id
              ? 'Editar cotización'
              : 'Nueva cotización',
        size: view ? 'large' : 'full',
        component: view ? QuoteDetails : QuoteEditor,
        query: id
            ? view
                ? { ver: id }
                : { editar: id }
            : fromCustomers
              ? { cotizar: customerId! }
              : customerId
                ? { nuevo: 1, customer_id: customerId }
                : { nuevo: 1 },
        load: () =>
            modalData(
                id
                    ? edit.url(id)
                    : create.url({
                          query: customerId ? { customer_id: customerId } : {},
                      }),
            ),
        props: view ? {} : { onStatus },
        onSaved,
    };
}
