<script setup lang="ts">
import { ExternalLink, Plus } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import SpecInput from '@/components/SpecInput.vue';
import type { SpecSchema } from '@/lib/specs';
import InputError from '@/components/InputError.vue';
import ModalActions from '@/components/portal/modal/ModalActions.vue';
import ModalFormError from '@/components/portal/modal/ModalFormError.vue';
import { useModalForm } from '@/composables/useModalForm';
import { store, update } from '@/routes/admin/products';
import ImageUploader from '@/components/ImageUploader.vue';
import type { ProductImg } from '@/components/ImageUploader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

const props = defineProps<{
    specSchema: SpecSchema;
    product: any | null;
    categories: { id: number; name: string; builder_slot: string | null }[];
    brands: { id: number; name: string }[];
    photos?: boolean;
    onPhotos?: () => void;
}>();
const { form, message, send, controls, complete } = useModalForm({
    sku: props.product?.sku ?? '',
    name: props.product?.name ?? '',
    model: props.product?.model ?? '',
    slug: props.product?.slug ?? '',
    category_id: props.product?.category_id ?? '',
    brand_id: props.product?.brand_id ?? '',
    short_description: props.product?.short_description ?? '',
    description: props.product?.description ?? '',
    cost: props.product?.cost ?? null,
    cost_currency: props.product?.cost_currency ?? 'MXN',
    price: props.product?.price ?? null,
    price_mode: props.product?.price_mode ?? 'show',
    stock: props.product?.stock ?? 0,
    stock_24h: props.product?.stock_24h ?? 0,
    is_published: props.product?.is_published ?? false,
    is_featured: props.product?.is_featured ?? false,
    keep_without_price_list: props.product?.keep_without_price_list ?? false,
    specs: structuredClone(props.product?.specs ?? {}),
    confirm_specs: false,
    warranty_months: props.product?.warranty_months ?? null,
});
const images = ref<ProductImg[]>(props.product?.images ?? []);
const slot = computed(
    () => props.categories.find((c) => c.id == form.category_id)?.builder_slot,
);
const fields = Object.fromEntries(
    Object.entries(props.specSchema).map(([slot, fields]) => [
        slot,
        Object.keys(fields),
    ]),
);
const fieldLabels = Object.fromEntries(
    Object.values(props.specSchema).flatMap((fields) =>
        Object.entries(fields).map(([key, field]) => [key, field.label]),
    ),
);
const sourceLabels: Record<string, string> = {
    manual: 'Manual',
    icecat: 'Icecat',
    tabla: 'Tabla',
    nombre: 'Del nombre',
    supuesto: 'Por confirmar',
};
const specSource = (key: string) =>
    form.confirm_specs ||
    JSON.stringify(form.specs[key]) !==
        JSON.stringify(props.product?.specs?.[key])
        ? 'Manual'
        : (sourceLabels[props.product?.spec_sources?.[key]] ?? 'Por confirmar');
const customSpecs = ref<Array<{ name: string; value: string }>>(
    Array.isArray(props.product?.specs)
        ? structuredClone(props.product.specs)
        : [],
);

const sections = [
    { id: 'general', label: 'General' },
    { id: 'precio', label: 'Precio y existencias' },
    { id: 'fotos', label: 'Fotos' },
    { id: 'specs', label: 'Especificaciones' },
    { id: 'web', label: 'Web y SEO' },
];
const money = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    maximumFractionDigits: 2,
});
const preview = computed(() => ({
    image: images.value[0]
        ? `/uploads/${images.value[0].path}`
        : '/img/producto-sin-foto.svg',
    brand: props.brands.find((b) => b.id == form.brand_id)?.name ?? '',
    price:
        form.price_mode === 'quote' || !Number(form.price)
            ? 'Cotizar'
            : money.format(Number(form.price)),
    stock:
        form.stock > 0
            ? 'Entrega inmediata'
            : form.stock_24h > 0
              ? 'Llega mañana'
              : 'Sobre pedido',
    level:
        form.stock > 0
            ? 'bg-emerald-500'
            : form.stock_24h > 0
              ? 'bg-amber-500'
              : 'bg-zinc-400',
}));
const belowCost = computed(() => {
    const cost = Number(form.cost);
    return (
        form.cost_currency === 'MXN' &&
        cost > 0 &&
        Number(form.price) > 0 &&
        Number(form.price) / 1.16 < cost
    );
});

const initialSpecs = JSON.stringify(customSpecs.value);
const photosBusy = ref(false);
const photosPending = ref(false);
const formBody = ref<HTMLFormElement>();

function scrollToSection(id: string) {
    formBody.value?.querySelector('#' + id)?.scrollIntoView({ block: 'start' });
}
onMounted(() => {
    if (props.photos) scrollToSection('fotos');
});

function save(after?: 'photos' | 'shop') {
    if (photosBusy.value || photosPending.value || form.processing) return;
    if (after === 'shop') {
        const shop = window.open('', '_blank');
        if (shop) shop.opener = null;
        void submit(after, shop);
        return;
    }
    void submit(after);
}

async function submit(after?: 'photos' | 'shop', shop?: Window | null) {
    let saved = false;
    await send<{ id: number; shop: string | null }>(
        props.product ? 'PATCH' : 'POST',
        props.product ? update.url(props.product.id) : store.url(),
        { ...form.data(), specs: slot.value ? form.specs : customSpecs.value },
        (result) => {
            saved = true;
            if (shop && result.shop) shop.location.href = result.shop;
            else shop?.close();
            complete({ id: result.id, photos: after === 'photos' });
        },
    );
    if (!saved) shop?.close();
}
controls(
    save,
    () =>
        photosPending.value ||
        JSON.stringify(customSpecs.value) !== initialSpecs,
    () => photosBusy.value,
);
const field = 'h-9 w-full rounded-md border bg-background px-2 text-sm';
</script>

<template>
    <section class="portal-product-form">
        <div class="portal-product-sections">
            <nav
                aria-label="Secciones del producto"
                class="flex min-w-0 gap-2 overflow-auto"
            >
                <button
                    v-for="s in sections"
                    :key="s.id"
                    type="button"
                    class="portal-chip shrink-0"
                    @click="scrollToSection(s.id)"
                >
                    {{ s.label }}
                </button>
            </nav>
            <a
                v-if="product?.is_published"
                :href="`/producto/${product.slug}`"
                target="_blank"
                rel="noopener"
                class="portal-chip shrink-0"
            >
                Ver en tienda <ExternalLink class="size-4" aria-hidden="true" />
            </a>
        </div>
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_215px]">
            <form
                ref="formBody"
                class="grid min-w-0 gap-4"
                novalidate
                @submit.prevent="save()"
            >
                <ModalFormError :message="message" />

                <section
                    id="general"
                    class="grid scroll-mt-6 gap-4 rounded-xl border bg-card p-5 md:grid-cols-2"
                >
                    <h2 class="text-lg font-semibold md:col-span-2">General</h2>
                    <label class="grid gap-1 text-sm md:col-span-2"
                        >Nombre<Input
                            v-model="form.name"
                            name="name"
                            :aria-invalid="!!form.errors.name"
                            required /><InputError :message="form.errors.name"
                    /></label>
                    <label class="grid gap-1 text-sm"
                        >Modelo<Input
                            v-model="form.model"
                            name="model"
                            :aria-invalid="!!form.errors.model"
                            maxlength="255" /><InputError
                            :message="form.errors.model"
                    /></label>
                    <label class="grid gap-1 text-sm"
                        >SKU<Input
                            v-model="form.sku"
                            name="sku"
                            :aria-invalid="!!form.errors.sku"
                            required /><InputError :message="form.errors.sku"
                    /></label>
                    <label class="grid gap-1 text-sm"
                        >Garantía (meses)<Input
                            v-model.number="form.warranty_months"
                            name="warranty_months"
                            :aria-invalid="!!form.errors.warranty_months"
                            type="number"
                            min="0" /><InputError
                            :message="form.errors.warranty_months"
                    /></label>
                    <label class="grid gap-1 text-sm"
                        >Categoría
                        <select
                            v-model="form.category_id"
                            name="category_id"
                            :aria-invalid="!!form.errors.category_id"
                            required
                            :class="field"
                        >
                            <option value="">Selecciona</option>
                            <option
                                v-for="c in categories"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.category_id"
                    /></label>
                    <label class="grid gap-1 text-sm"
                        >Marca
                        <select
                            v-model="form.brand_id"
                            name="brand_id"
                            :aria-invalid="!!form.errors.brand_id"
                            :class="field"
                        >
                            <option value="">Sin marca</option>
                            <option
                                v-for="b in brands"
                                :key="b.id"
                                :value="b.id"
                            >
                                {{ b.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.brand_id"
                    /></label>
                    <label class="grid gap-1 text-sm md:col-span-2"
                        >Condición o nota breve<Input
                            v-model="form.short_description"
                            name="short_description"
                            :aria-invalid="!!form.errors.short_description"
                            placeholder="Ej. Caja abierta, Remate" /><InputError
                            :message="form.errors.short_description"
                    /></label>
                </section>

                <section
                    id="precio"
                    class="grid scroll-mt-6 gap-4 rounded-xl border bg-card p-5 md:grid-cols-2"
                >
                    <h2 class="text-lg font-semibold md:col-span-2">
                        Precio y existencias
                    </h2>
                    <label class="grid gap-1 text-sm"
                        >Precio con IVA<Input
                            v-model.number="form.price"
                            name="price"
                            :aria-invalid="!!form.errors.price"
                            type="number"
                            step=".01"
                            min="0"
                            placeholder="Vacío = Cotizar" /><InputError
                            :message="form.errors.price"
                    /></label>
                    <label class="grid gap-1 text-sm"
                        >En la tienda
                        <select
                            v-model="form.price_mode"
                            name="price_mode"
                            :aria-invalid="!!form.errors.price_mode"
                            :class="field"
                        >
                            <option value="show">Mostrar precio</option>
                            <option value="quote">Cotizar</option>
                        </select>
                        <InputError :message="form.errors.price_mode"
                    /></label>
                    <label class="grid gap-1 text-sm"
                        >Costo<Input
                            v-model.number="form.cost"
                            name="cost"
                            :aria-invalid="!!form.errors.cost"
                            type="number"
                            step=".01"
                            min="0" /><InputError :message="form.errors.cost"
                    /></label>
                    <label class="grid gap-1 text-sm"
                        >Moneda del costo
                        <select
                            v-model="form.cost_currency"
                            name="cost_currency"
                            :aria-invalid="!!form.errors.cost_currency"
                            :class="field"
                        >
                            <option>MXN</option>
                            <option>USD</option>
                        </select>
                        <InputError :message="form.errors.cost_currency"
                    /></label>
                    <p
                        v-if="belowCost"
                        class="rounded-md bg-amber-500/10 px-3 py-2 text-sm text-amber-700 md:col-span-2 dark:text-amber-400"
                    >
                        El precio sin IVA queda por debajo del costo.
                    </p>
                    <label class="grid gap-1 text-sm"
                        >Entrega inmediata (en tienda)<Input
                            v-model.number="form.stock"
                            name="stock"
                            :aria-invalid="!!form.errors.stock"
                            type="number"
                            min="0" /><InputError :message="form.errors.stock"
                    /></label>
                    <label class="grid gap-1 text-sm"
                        >Llega en 24 h<Input
                            v-model.number="form.stock_24h"
                            name="stock_24h"
                            :aria-invalid="!!form.errors.stock_24h"
                            type="number"
                            min="0" /><InputError
                            :message="form.errors.stock_24h"
                    /></label>
                    <details
                        v-if="product?.price_changes?.length"
                        class="text-sm md:col-span-2"
                    >
                        <summary class="cursor-pointer text-muted-foreground">
                            Historial de precios ({{
                                product.price_changes.length
                            }})
                        </summary>
                        <ul class="mt-2 divide-y rounded-md border">
                            <li
                                v-for="change in product.price_changes"
                                :key="change.id"
                                class="flex flex-wrap justify-between gap-2 px-3 py-2"
                            >
                                <span class="tabular-nums"
                                    >${{ change.old_price ?? '—' }} → ${{
                                        change.new_price ?? '—'
                                    }}
                                    · costo ${{ change.old_cost ?? '—' }} → ${{
                                        change.new_cost ?? '—'
                                    }}</span
                                >
                                <span class="text-muted-foreground"
                                    >{{
                                        new Date(
                                            change.created_at,
                                        ).toLocaleString('es-MX', {
                                            dateStyle: 'medium',
                                            timeStyle: 'short',
                                        })
                                    }}<template v-if="change.user">
                                        · {{ change.user.name }}</template
                                    ></span
                                >
                            </li>
                        </ul>
                    </details>
                </section>

                <section
                    id="fotos"
                    class="grid scroll-mt-6 gap-3 rounded-xl border bg-card p-5"
                >
                    <h2 class="text-lg font-semibold">Fotos</h2>
                    <ImageUploader
                        v-if="product"
                        :product-id="product.id"
                        :images="images"
                        @change="
                            images = $event;
                            onPhotos?.();
                        "
                        @busy="photosBusy = $event"
                        @pending="photosPending = $event"
                    />
                    <p
                        v-else
                        class="rounded-md bg-muted px-3 py-4 text-sm text-muted-foreground"
                    >
                        Guarda el producto y enseguida podrás agregar sus fotos
                        aquí.
                    </p>
                </section>

                <section
                    id="specs"
                    class="grid scroll-mt-6 gap-4 rounded-xl border bg-card p-5 md:grid-cols-2"
                >
                    <h2 class="text-lg font-semibold md:col-span-2">
                        {{
                            slot
                                ? 'Especificaciones de armado'
                                : 'Ficha técnica'
                        }}
                    </h2>
                    <div
                        v-if="slot && product?.spec_conflicts?.length"
                        role="alert"
                        class="rounded-md border border-amber-500 bg-amber-50 p-3 text-sm text-amber-950 md:col-span-2 dark:bg-amber-950 dark:text-amber-100"
                    >
                        <p class="font-semibold">
                            La ficha tiene conflictos con Icecat
                        </p>
                        <p>Revisa la variante antes de confirmar la ficha.</p>
                        <ul class="mt-2 list-inside list-disc">
                            <li
                                v-for="conflict in product.spec_conflicts"
                                :key="conflict.field"
                            >
                                {{
                                    fieldLabels[conflict.field] ??
                                    conflict.field
                                }}: actual {{ conflict.actual }}; Icecat
                                {{ conflict.icecat }}.
                            </li>
                        </ul>
                    </div>
                    <Button
                        v-if="slot"
                        type="button"
                        variant="outline"
                        class="md:col-span-2"
                        @click="
                            form.confirm_specs = true;
                            save();
                        "
                        >Confirmar ficha</Button
                    >
                    <InputError
                        :message="form.errors.specs"
                        class="md:col-span-2"
                    />
                    <template v-if="slot && fields[slot]">
                        <label
                            v-for="key in fields[slot]"
                            :key="key"
                            class="grid gap-1 text-sm"
                            >{{ fieldLabels[key] ?? key }}
                            <small class="text-muted-foreground">{{
                                specSource(key)
                            }}</small>
                            <SpecInput
                                v-model="form.specs[key]"
                                :field="specSchema[slot][key]"
                            />
                        </label>
                    </template>
                    <template v-else>
                        <div
                            v-for="(item, index) in customSpecs"
                            :key="index"
                            class="grid grid-cols-2 gap-2 md:col-span-2"
                        >
                            <Input
                                v-model="item.name"
                                aria-label="Característica"
                                placeholder="Característica"
                            />
                            <Input
                                v-model="item.value"
                                aria-label="Valor"
                                placeholder="Valor"
                            />
                        </div>
                        <Button
                            variant="outline"
                            type="button"
                            class="justify-self-start md:col-span-2"
                            @click="customSpecs.push({ name: '', value: '' })"
                            ><Plus class="size-4" /> Agregar
                            característica</Button
                        >
                    </template>
                </section>

                <section
                    id="web"
                    class="grid scroll-mt-6 gap-4 rounded-xl border bg-card p-5"
                >
                    <h2 class="text-lg font-semibold">Web y SEO</h2>
                    <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                        <label class="flex items-center gap-2"
                            ><input
                                v-model="form.is_published"
                                name="is_published"
                                :aria-invalid="!!form.errors.is_published"
                                type="checkbox" />
                            Publicado en la tienda<InputError
                                :message="form.errors.is_published"
                        /></label>
                        <label class="flex items-center gap-2"
                            ><input
                                v-model="form.is_featured"
                                name="is_featured"
                                :aria-invalid="!!form.errors.is_featured"
                                type="checkbox" />
                            Destacado<InputError
                                :message="form.errors.is_featured"
                        /></label>
                        <label class="flex items-center gap-2"
                            ><input
                                v-model="form.keep_without_price_list"
                                name="keep_without_price_list"
                                type="checkbox" />
                            No depende de la lista del proveedor (no se
                            oculta si no viene en el Excel)</label
                        >
                    </div>
                    <p
                        v-if="props.product?.price_list_missing_since"
                        class="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-300"
                    >
                        Este producto no viene en la lista del proveedor desde el
                        {{ new Date(props.product.price_list_missing_since).toLocaleDateString('es-MX', { timeZone: 'UTC' }) }}{{
                            props.product.hidden_by_price_list ? ' y se ocultó de la tienda automáticamente' : ''
                        }}. Si lo vendes por tu cuenta, marca «No depende de la lista del proveedor» y publícalo.
                    </p>
                    <label class="grid gap-1 text-sm"
                        >Dirección (slug)<Input
                            v-model="form.slug"
                            name="slug"
                            :aria-invalid="!!form.errors.slug"
                            placeholder="Se genera con el nombre si lo dejas vacío" /><InputError
                            :message="form.errors.slug"
                    /></label>
                    <label class="grid gap-1 text-sm"
                        >Descripción<Textarea
                            v-model="form.description"
                            name="description"
                            :aria-invalid="!!form.errors.description"
                            rows="5" /><InputError
                            :message="form.errors.description"
                    /></label>
                </section>
            </form>

            <aside class="hidden lg:block">
                <div class="sticky top-6 grid gap-2">
                    <p
                        class="text-xs font-medium text-muted-foreground uppercase"
                    >
                        Así se verá en la tienda
                    </p>
                    <article class="overflow-hidden rounded-xl border bg-card">
                        <img
                            :src="preview.image"
                            alt=""
                            class="aspect-square w-full bg-muted object-cover"
                        />
                        <div class="grid gap-1 p-3">
                            <span
                                v-if="form.short_description"
                                class="justify-self-start rounded bg-amber-500/15 px-1.5 py-0.5 text-[11px] font-semibold text-amber-700 dark:text-amber-400"
                                >{{ form.short_description }}</span
                            >
                            <span
                                class="text-xs text-muted-foreground uppercase"
                                >{{ preview.brand }}</span
                            >
                            <b class="line-clamp-2 text-sm leading-snug">{{
                                form.name || 'Nombre del producto'
                            }}</b>
                            <span class="mt-1 text-lg font-bold">{{
                                preview.price
                            }}</span>
                            <span
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                                ><i
                                    class="size-2 rounded-full"
                                    :class="preview.level"
                                />{{ preview.stock }}</span
                            >
                            <span
                                v-if="form.warranty_months"
                                class="text-xs text-muted-foreground"
                                >Garantía {{ form.warranty_months }} meses</span
                            >
                        </div>
                    </article>
                    <p
                        v-if="!form.is_published"
                        class="text-xs text-muted-foreground"
                    >
                        Oculto: no aparece en la tienda.
                    </p>
                </div>
            </aside>
        </div>
    </section>
    <ModalActions
        :label="product ? 'Guardar producto' : 'Crear producto'"
        :disabled="photosBusy || photosPending"
        :processing="form.processing"
        @submit="save()"
    >
        <template #context>
            <span>{{
                form.isDirty || JSON.stringify(customSpecs) !== initialSpecs
                    ? 'Cambios sin guardar'
                    : ''
            }}</span>
        </template>
        <Button
            v-if="!product"
            type="button"
            variant="outline"
            :disabled="form.processing"
            @click="save('photos')"
            >Crear y agregar fotos</Button
        >
        <Button
            v-else-if="form.is_published"
            type="button"
            variant="outline"
            :disabled="form.processing || photosBusy || photosPending"
            @click="save('shop')"
            >Guardar y ver en tienda</Button
        >
    </ModalActions>
</template>
