<script setup lang="ts">
import type { ProductImg } from '@/components/ImageUploader.vue';
import RecordDetails from './RecordDetails.vue';

const props = defineProps<{
    product: {
        id: number;
        name: string;
        sku: string;
        model: string | null;
        description: string | null;
        category_id: number;
        brand_id: number | null;
        price: string | null;
        price_mode: string;
        stock: number;
        stock_24h: number;
        is_published: boolean;
        is_featured: boolean;
        warranty_months: number | null;
        images: ProductImg[];
        short_description: string | null;
    };
    categories: { id: number; name: string }[];
    brands: { id: number; name: string }[];
}>();
const money = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});
const image = props.product.images?.[0]?.path;
</script>

<template>
    <RecordDetails
        :image="image ? '/uploads/' + image : undefined"
        :alt="product.name"
        :fields="[
            { label: 'Nombre', value: product.name },
            { label: 'SKU', value: product.sku },
            { label: 'Modelo', value: product.model },
            {
                label: 'Categoría',
                value: categories.find(
                    (item) => item.id === product.category_id,
                )?.name,
            },
            {
                label: 'Marca',
                value: brands.find((item) => item.id === product.brand_id)
                    ?.name,
            },
            {
                label: 'Precio con IVA',
                value:
                    product.price_mode === 'quote' || !Number(product.price)
                        ? 'Cotizar'
                        : money.format(Number(product.price)),
            },
            { label: 'Entrega inmediata', value: product.stock },
            { label: 'Llega en 24 h', value: product.stock_24h },
            {
                label: 'Tienda',
                value: product.is_published ? 'Publicado' : 'Oculto',
            },
            { label: 'Garantía (meses)', value: product.warranty_months },
            ...(product.short_description
                ? [{ label: 'Condición', value: product.short_description }]
                : []),
            ...(product.description
                ? [{ label: 'Descripción', value: product.description }]
                : []),
        ]"
    />
</template>
