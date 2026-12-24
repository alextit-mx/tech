<script setup lang="ts">
import {
    ArrowRight,
    CircleAlert,
    FileSpreadsheet,
    LoaderCircle,
    ShieldCheck,
    Upload,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { firstError, http } from '@/lib/http';
import { notify } from '@/portal/notify';

/**
 * Productos → "Subir Excel de precios": revisar primero, aplicar después. Nunca borra productos. Con la lista del
 * proveedor, lo publicado que no venga en ella se oculta de la tienda (si la casilla está activa) y vuelve solo.
 */
type Summary = {
    format: 'supplier' | 'portal';
    format_label: string;
    rows: number;
    created: number;
    updated: number;
    price_changes: number;
    unchanged: number;
    archived: number;
    errors: number;
    /** base = precio del archivo (costo sin ganancia) y profit = ganancia, solo cuando se usa ganancia. */
    price_examples: {
        sku: string;
        name: string;
        old: number | null;
        new: number | null;
        base?: number;
        profit?: number;
    }[];
    new_examples: {
        sku: string;
        name: string;
        price: number | null;
        published: boolean;
        base?: number;
        profit?: number;
    }[];
    error_list: { row: number; sku: string; message: string }[];
    notes: string[];
    markup: number | null;
    applied: boolean;
    hide_missing: boolean;
    hidden: number;
    hidden_examples: { sku: string; name: string }[];
    restored: number;
    restored_examples: { sku: string; name: string }[];
    include_outlet: boolean;
    outlet_skipped: number;
    outlet_hidden: number;
    outlet_examples: { sku: string; name: string }[];
};

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ applied: [] }>();
/** Estado actual de «Mostrar remates y caja abierta» (Configuración): la casilla parte de ahí. */
const props = defineProps<{ outletVisible?: boolean }>();

const file = ref<File | null>(null);
const dragging = ref(false);
const busy = ref<'' | 'checking' | 'applying'>('');
const progress = ref(0);
const error = ref('');
const token = ref<string | null>(null);
const summary = ref<Summary | null>(null);
const input = ref<HTMLInputElement | null>(null);

/** La lista del proveedor manda: ocultar de la tienda lo que no venga en ella (por omisión, sí). */
const hideMissing = ref(true);
/** Subir remates y caja abierta; con «no» tampoco se muestran los que ya estén en la base. */
const includeOutlet = ref(props.outletVisible ?? true);
watch([hideMissing, includeOutlet], () => {
    if (summary.value && !summary.value.applied) {
        summary.value = null;
        token.value = null;
    }
});

/** Ganancia opcional: el precio del archivo se toma como costo sin ganancia y se le suma este %. */
const markup = ref('');
const presets = [10, 15, 20, 25, 30];
const markupValue = computed(() => {
    const value = Number(String(markup.value).replace(',', '.'));

    return markup.value !== '' &&
        Number.isFinite(value) &&
        value > 0 &&
        value <= 500
        ? value
        : null;
});
const markupInvalid = computed(
    () => markup.value !== '' && markupValue.value === null,
);
const markupExample = computed(() =>
    markupValue.value === null
        ? ''
        : `Ej.: costo ${money.format(1000)} + ${markupValue.value} % = precio ${money.format(1000 * (1 + markupValue.value / 100))} (ganancia ${money.format(10 * markupValue.value)})`,
);
// Si cambia la ganancia después de revisar, hay que volver a revisar con el nuevo porcentaje.
watch(markup, () => {
    if (summary.value && !summary.value.applied) {
        summary.value = null;
        token.value = null;
    }
});

const money = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    maximumFractionDigits: 2,
});
const n = (value: number) => value.toLocaleString('es-MX');
const price = (value: number | null) =>
    value === null ? 'Sin precio' : money.format(value);

const stats = computed(() =>
    summary.value
        ? [
              { label: 'Nuevos', value: summary.value.created, tone: 'new' },
              {
                  label: 'Actualizados',
                  value: summary.value.updated,
                  tone: 'up',
              },
              {
                  label: 'Cambios de precio',
                  value: summary.value.price_changes,
                  tone: 'price',
              },
              {
                  label: 'Sin cambios',
                  value: summary.value.unchanged,
                  tone: 'muted',
              },
              {
                  label: 'Archivados (no se tocan)',
                  value: summary.value.archived,
                  tone: 'muted',
              },
              ...(summary.value.hide_missing
                  ? [
                        {
                            label: 'Se ocultan (no vienen en la lista)',
                            value: summary.value.hidden,
                            tone: summary.value.hidden ? 'bad' : 'muted',
                        },
                        {
                            label: 'Vuelven a la tienda',
                            value: summary.value.restored,
                            tone: summary.value.restored ? 'new' : 'muted',
                        },
                    ]
                  : []),
              ...(!summary.value.include_outlet
                  ? [
                        {
                            label: 'Remates / caja abierta sin subir',
                            value: summary.value.outlet_skipped,
                            tone: 'muted',
                        },
                        {
                            label: 'Remates / caja abierta ocultados',
                            value: summary.value.outlet_hidden,
                            tone: summary.value.outlet_hidden ? 'bad' : 'muted',
                        },
                    ]
                  : []),
              {
                  label: 'Con error',
                  value: summary.value.errors,
                  tone: summary.value.errors ? 'bad' : 'muted',
              },
          ]
        : [],
);
const pending = computed(() =>
    summary.value
        ? summary.value.created +
          summary.value.updated +
          (summary.value.hidden ?? 0) +
          (summary.value.outlet_hidden ?? 0)
        : 0,
);

watch(open, (value) => {
    if (!value && !busy.value) {
        reset();
        markup.value = '';
        hideMissing.value = true;
        includeOutlet.value = props.outletVisible ?? true;
    }
});

function reset() {
    file.value = null;
    error.value = '';
    token.value = null;
    summary.value = null;
    progress.value = 0;
    if (input.value) {
        input.value.value = '';
    }
}

function choose(list: FileList | null | undefined) {
    const picked = list?.[0];
    if (!picked) {
        return;
    }
    error.value = '';
    summary.value = null;
    token.value = null;
    if (!picked.name.toLowerCase().endsWith('.xlsx')) {
        file.value = null;
        error.value =
            'Sube un archivo .xlsx. Si es .xls o .csv, ábrelo en Excel y guárdalo como "Libro de Excel (.xlsx)".';

        return;
    }
    file.value = picked;
}

function drop(event: DragEvent) {
    dragging.value = false;
    choose(event.dataTransfer?.files);
}

function offline(): boolean {
    if (navigator.onLine) {
        return false;
    }
    error.value = 'Para subir el Excel se necesita internet.';

    return true;
}

async function review() {
    if (!file.value || busy.value || markupInvalid.value || offline()) {
        return;
    }
    busy.value = 'checking';
    error.value = '';
    progress.value = 0;
    const body = new FormData();
    body.append('file', file.value);
    if (markupValue.value !== null) {
        body.append('markup', String(markupValue.value));
    }
    body.append('hide_missing', hideMissing.value ? '1' : '0');
    body.append('include_outlet', includeOutlet.value ? '1' : '0');
    const res = await http<{ token: string; summary: Summary }>(
        'POST',
        '/admin/products/import/preview',
        body,
        (fraction) => (progress.value = fraction),
    );
    busy.value = '';
    if (!res.ok) {
        error.value = firstError(res.data, 'No se pudo revisar el archivo.');

        return;
    }
    token.value = res.data.token;
    summary.value = res.data.summary;
}

async function apply() {
    if (!token.value || busy.value || offline()) {
        return;
    }
    busy.value = 'applying';
    error.value = '';
    const res = await http<{ summary: Summary }>(
        'POST',
        '/admin/products/import/apply',
        { token: token.value },
    );
    busy.value = '';
    if (!res.ok) {
        error.value = firstError(
            res.data,
            'No se pudieron aplicar los cambios.',
        );

        return;
    }
    const done = res.data.summary;
    summary.value = done;
    token.value = null;
    notify.success(
        `Precios actualizados: ${n(done.created)} nuevos, ${n(done.updated)} actualizados.`,
    );
    emit('applied');
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="price-import max-h-[92vh] overflow-y-auto sm:max-w-3xl"
            @interact-outside="(e: Event) => busy && e.preventDefault()"
            @escape-key-down="(e: Event) => busy && e.preventDefault()"
        >
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <FileSpreadsheet class="size-5 text-primary" />
                    Subir Excel de precios
                </DialogTitle>
                <DialogDescription>
                    Actualiza precios y existencias por SKU y agrega los
                    productos nuevos. Primero revisas qué va a cambiar y después
                    confirmas.
                </DialogDescription>
            </DialogHeader>

            <p class="price-import__safe">
                <ShieldCheck class="size-4 shrink-0" />
                No se borra ni se oculta ningún producto que no venga en el
                archivo.
            </p>

            <!-- 1. Archivo -->
            <label
                v-if="!summary?.applied"
                class="price-import__drop"
                :class="{ 'is-over': dragging, 'has-file': file }"
                @dragover.prevent="dragging = true"
                @dragleave.prevent="dragging = false"
                @drop.prevent="drop"
            >
                <input
                    ref="input"
                    type="file"
                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                    class="sr-only"
                    :disabled="!!busy"
                    @change="choose(($event.target as HTMLInputElement).files)"
                />
                <Upload class="size-6" />
                <span v-if="file" class="price-import__file">{{
                    file.name
                }}</span>
                <span v-else class="font-medium"
                    >Arrastra aquí el Excel o haz clic para elegirlo</span
                >
                <small>
                    Sirve la lista de precios del proveedor (ID, PRODUCTO,
                    PRECIO, CENTRO, 24H) o el Excel que descargas aquí en
                    Productos.
                </small>
            </label>

            <!-- Ganancia opcional sobre el costo -->
            <div v-if="!summary?.applied" class="price-import__markup">
                <label for="price-import-markup">
                    <strong>Agregar ganancia (opcional)</strong>
                    <small>
                        Si lo llenas, el precio del archivo se toma como
                        <b>costo sin ganancia</b> y a cada producto se le suma
                        este porcentaje. Vacío = se usa el precio tal cual.
                    </small>
                </label>
                <div class="price-import__markup-row">
                    <div
                        class="price-import__percent"
                        :class="{ 'is-bad': markupInvalid }"
                    >
                        <input
                            id="price-import-markup"
                            v-model.trim="markup"
                            inputmode="decimal"
                            placeholder="0"
                            :disabled="!!busy"
                            :aria-invalid="markupInvalid || undefined"
                        />
                        <span>%</span>
                    </div>
                    <button
                        v-for="p in presets"
                        :key="p"
                        type="button"
                        class="price-import__chip"
                        :class="{ 'is-on': markupValue === p }"
                        :disabled="!!busy"
                        @click="markup = markupValue === p ? '' : String(p)"
                    >
                        {{ p }} %
                    </button>
                </div>
                <small v-if="markupInvalid" class="price-import__bad"
                    >Escribe un porcentaje entre 0 y 500.</small
                >
                <small v-else-if="markupExample" class="price-import__hint">{{
                    markupExample
                }}</small>
                <label class="price-import__hide">
                    <input v-model="hideMissing" type="checkbox" />
                    <span>
                        <b>La lista del proveedor manda:</b> ocultar de la
                        tienda lo que no venga en ella.
                        <small
                            >No se borra nada; en cotizaciones internas sigue
                            disponible con aviso. Si vuelve en otra lista, se
                            publica solo. No aplica al Excel descargado del
                            portal.</small
                        >
                    </span>
                </label>
                <label class="price-import__hide">
                    <input v-model="includeOutlet" type="checkbox" />
                    <span>
                        <b>Subir y mostrar remates y caja abierta</b>
                        <small
                            >Si lo desmarcas, esas filas no se suben y ningún
                            remate ni caja abierta se ve en la tienda, el
                            carrito, las cotizaciones en línea, Arma tu PC ni en
                            el asistente IA (en el portal siguen disponibles).
                            Se puede cambiar después en Configuración › Tienda
                            en línea.</small
                        >
                    </span>
                </label>
            </div>

            <p v-if="error" class="price-import__error">
                <CircleAlert class="size-4 shrink-0" /> {{ error }}
            </p>

            <!-- 2. Revisión -->
            <section
                v-if="summary"
                class="price-import__review"
                aria-live="polite"
            >
                <header>
                    <strong>{{
                        summary.applied
                            ? 'Cambios aplicados'
                            : 'Revisión del archivo'
                    }}</strong>
                    <span
                        >{{ summary.format_label }} ·
                        {{ n(summary.rows) }} filas</span
                    >
                </header>
                <p v-if="summary.markup" class="price-import__markup-note">
                    Ganancia de <b>{{ summary.markup }} %</b> sobre el costo del
                    archivo: precio final = costo + {{ summary.markup }} %.
                </p>
                <div class="price-import__stats">
                    <div
                        v-for="s in stats"
                        :key="s.label"
                        :class="`is-${s.tone}`"
                    >
                        <b>{{ n(s.value) }}</b>
                        <span>{{ s.label }}</span>
                    </div>
                </div>

                <ul v-if="summary.notes.length" class="price-import__notes">
                    <li v-for="note in summary.notes" :key="note">
                        {{ note }}
                    </li>
                </ul>

                <details v-if="summary.hidden_examples?.length" open>
                    <summary>
                        {{ summary.applied ? 'Se ocultaron' : 'Se ocultarán' }}
                        {{ n(summary.hidden) }} productos publicados que no
                        vienen en esta lista
                        {{
                            summary.hidden > summary.hidden_examples.length
                                ? `(primeros ${summary.hidden_examples.length})`
                                : ''
                        }}
                    </summary>
                    <ul class="price-import__notes">
                        <li v-for="p in summary.hidden_examples" :key="p.sku">
                            {{ p.sku }} · {{ p.name }}
                        </li>
                    </ul>
                </details>
                <details v-if="summary.outlet_examples?.length">
                    <summary>
                        {{ summary.applied ? 'Se ocultaron' : 'Se ocultarán' }}
                        {{ n(summary.outlet_hidden) }} remates y cajas abiertas
                        que ya estaban publicados
                    </summary>
                    <ul class="price-import__notes">
                        <li v-for="p in summary.outlet_examples" :key="p.sku">
                            {{ p.sku }} · {{ p.name }}
                        </li>
                    </ul>
                </details>
                <details v-if="summary.restored_examples?.length">
                    <summary>
                        Vuelven a la tienda {{ n(summary.restored) }} productos
                        que estaban ocultos
                    </summary>
                    <ul class="price-import__notes">
                        <li v-for="p in summary.restored_examples" :key="p.sku">
                            {{ p.sku }} · {{ p.name }}
                        </li>
                    </ul>
                </details>

                <details v-if="summary.price_examples.length" open>
                    <summary>Ejemplos de cambios de precio</summary>
                    <table v-if="summary.markup" class="price-import__margin">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th>Costo sin ganancia</th>
                                <th>Ganancia</th>
                                <th>Precio final</th>
                                <th>Antes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="p in summary.price_examples"
                                :key="p.sku"
                            >
                                <td class="price-import__name">
                                    {{ p.name }}
                                    <small class="price-import__sku">{{
                                        p.sku
                                    }}</small>
                                </td>
                                <td class="price-import__money">
                                    {{ price(p.base ?? null) }}
                                </td>
                                <td class="price-import__money is-profit">
                                    +{{ price(p.profit ?? null) }}
                                </td>
                                <td class="price-import__money">
                                    <b>{{ price(p.new) }}</b>
                                </td>
                                <td
                                    class="price-import__money price-import__old"
                                >
                                    {{ price(p.old) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <table v-else>
                        <tbody>
                            <tr
                                v-for="p in summary.price_examples"
                                :key="p.sku"
                            >
                                <td class="price-import__sku">{{ p.sku }}</td>
                                <td class="price-import__name">{{ p.name }}</td>
                                <td class="price-import__money">
                                    {{ price(p.old) }}
                                    <ArrowRight class="inline size-3.5" />
                                    <b
                                        :class="
                                            (p.new ?? 0) > (p.old ?? 0)
                                                ? 'is-up'
                                                : 'is-down'
                                        "
                                        >{{ price(p.new) }}</b
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </details>

                <details v-if="summary.new_examples.length">
                    <summary>Algunos productos nuevos</summary>
                    <table v-if="summary.markup" class="price-import__margin">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th>Costo sin ganancia</th>
                                <th>Ganancia</th>
                                <th>Precio final</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in summary.new_examples" :key="p.sku">
                                <td class="price-import__name">
                                    {{ p.name }}
                                    <small class="price-import__sku"
                                        >{{ p.sku }} ·
                                        {{
                                            p.published
                                                ? 'en tienda'
                                                : 'oculto (sin existencia o precio)'
                                        }}</small
                                    >
                                </td>
                                <td class="price-import__money">
                                    {{ price(p.base ?? null) }}
                                </td>
                                <td class="price-import__money is-profit">
                                    +{{ price(p.profit ?? null) }}
                                </td>
                                <td class="price-import__money">
                                    <b>{{ price(p.price) }}</b>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <table v-else>
                        <tbody>
                            <tr v-for="p in summary.new_examples" :key="p.sku">
                                <td class="price-import__sku">{{ p.sku }}</td>
                                <td class="price-import__name">{{ p.name }}</td>
                                <td class="price-import__money">
                                    {{ price(p.price) }}
                                    <small>{{
                                        p.published
                                            ? 'en tienda'
                                            : 'oculto (sin existencia o precio)'
                                    }}</small>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </details>

                <details
                    v-if="summary.error_list.length"
                    :open="summary.errors > 0 && pending === 0"
                >
                    <summary>
                        Filas con error ({{ n(summary.errors)
                        }}{{
                            summary.errors > summary.error_list.length
                                ? `, se muestran ${summary.error_list.length}`
                                : ''
                        }})
                    </summary>
                    <ul class="price-import__errors">
                        <li
                            v-for="e in summary.error_list"
                            :key="`${e.row}-${e.sku}`"
                        >
                            <b>Fila {{ e.row }}</b>
                            <span v-if="e.sku"> · {{ e.sku }}</span
                            >: {{ e.message }}
                        </li>
                    </ul>
                </details>
            </section>

            <footer class="price-import__actions">
                <template v-if="summary?.applied">
                    <Button class="portal-primary" @click="open = false"
                        >Listo</Button
                    >
                </template>
                <template v-else-if="summary">
                    <Button variant="outline" :disabled="!!busy" @click="reset"
                        >Elegir otro archivo</Button
                    >
                    <Button
                        class="portal-primary"
                        :disabled="!!busy || pending === 0"
                        @click="apply"
                    >
                        <LoaderCircle
                            v-if="busy === 'applying'"
                            class="size-4 animate-spin"
                        />
                        {{
                            busy === 'applying'
                                ? 'Aplicando…'
                                : pending
                                  ? `Aplicar ${n(pending)} cambios`
                                  : 'No hay cambios que aplicar'
                        }}
                    </Button>
                </template>
                <template v-else>
                    <Button
                        variant="outline"
                        :disabled="!!busy"
                        @click="open = false"
                        >Cancelar</Button
                    >
                    <Button
                        class="portal-primary"
                        :disabled="!file || !!busy || markupInvalid"
                        @click="review"
                    >
                        <LoaderCircle
                            v-if="busy === 'checking'"
                            class="size-4 animate-spin"
                        />
                        {{
                            busy === 'checking'
                                ? progress < 1
                                    ? `Subiendo ${Math.round(progress * 100)} %…`
                                    : 'Revisando…'
                                : 'Revisar archivo'
                        }}
                    </Button>
                </template>
            </footer>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.price-import__safe {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    border-radius: 0.6rem;
    background: color-mix(in oklab, #16a34a 12%, transparent);
    color: color-mix(in oklab, #16a34a 80%, var(--foreground, #111));
    padding: 0.55rem 0.8rem;
    font-size: 0.85rem;
    font-weight: 600;
}
.price-import__drop {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.35rem;
    border: 2px dashed var(--border, #d4d4d8);
    border-radius: 0.9rem;
    padding: 1.4rem 1rem;
    text-align: center;
    cursor: pointer;
    transition:
        border-color 0.15s,
        background-color 0.15s;
}
.price-import__drop:hover,
.price-import__drop.is-over {
    border-color: var(--primary, #e10600);
    background: color-mix(in oklab, var(--primary, #e10600) 6%, transparent);
}
.price-import__drop.has-file {
    border-style: solid;
    border-color: color-mix(in oklab, var(--primary, #e10600) 55%, transparent);
}
.price-import__drop small {
    max-width: 34rem;
    color: var(--muted-foreground, #71717a);
}
.price-import__file {
    font-weight: 700;
    word-break: break-all;
}
.price-import__error {
    display: flex;
    align-items: flex-start;
    gap: 0.5rem;
    border-radius: 0.6rem;
    background: color-mix(in oklab, #dc2626 12%, transparent);
    color: #b91c1c;
    padding: 0.55rem 0.8rem;
    font-size: 0.875rem;
}
.price-import__review {
    display: grid;
    gap: 0.75rem;
}
.price-import__review header {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 0.5rem;
}
.price-import__review header span {
    color: var(--muted-foreground, #71717a);
    font-size: 0.85rem;
}
.price-import__stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
}
.price-import__stats > div {
    display: grid;
    border: 1px solid var(--border, #e4e4e7);
    border-radius: 0.75rem;
    padding: 0.6rem 0.75rem;
}
.price-import__stats b {
    font-size: 1.35rem;
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
}
.price-import__stats span {
    color: var(--muted-foreground, #71717a);
    font-size: 0.78rem;
}
.price-import__stats .is-new b {
    color: #16a34a;
}
.price-import__stats .is-up b,
.price-import__stats .is-price b {
    color: var(--primary, #e10600);
}
.price-import__stats .is-bad b {
    color: #dc2626;
}
.price-import__notes {
    margin: 0;
    padding-left: 1.1rem;
    list-style: disc;
    color: #b45309;
    font-size: 0.85rem;
}
.price-import__review details {
    border: 1px solid var(--border, #e4e4e7);
    border-radius: 0.75rem;
    padding: 0.5rem 0.75rem;
}
.price-import__review summary {
    cursor: pointer;
    font-weight: 600;
    font-size: 0.9rem;
}
.price-import__review table {
    width: 100%;
    margin-top: 0.5rem;
    font-size: 0.82rem;
    border-collapse: collapse;
}
.price-import__review td {
    padding: 0.3rem 0.4rem;
    border-top: 1px solid var(--border, #f4f4f5);
    vertical-align: top;
}
.price-import__sku {
    font-family: ui-monospace, monospace;
    color: var(--muted-foreground, #71717a);
    white-space: nowrap;
}
.price-import__name {
    width: 100%;
}
.price-import__money {
    text-align: right;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}
.price-import__money small {
    display: block;
    color: var(--muted-foreground, #71717a);
}
.price-import__money .is-up {
    color: #dc2626;
}
.price-import__money .is-down {
    color: #16a34a;
}
.price-import__errors {
    margin: 0.5rem 0 0;
    padding-left: 1rem;
    list-style: disc;
    font-size: 0.82rem;
}
.price-import__hide {
    display: flex;
    align-items: flex-start;
    gap: 0.6rem;
    margin-top: 0.9rem;
    font-size: 0.85rem;
    line-height: 1.45;
    cursor: pointer;
}
.price-import__hide input {
    margin-top: 0.2rem;
}
.price-import__hide small {
    display: block;
    margin-top: 0.2rem;
    opacity: 0.75;
}
.price-import__markup {
    display: grid;
    gap: 0.45rem;
    border: 1px solid var(--border, #e4e4e7);
    border-radius: 0.9rem;
    padding: 0.75rem 0.9rem;
}
.price-import__markup label {
    display: grid;
    gap: 0.15rem;
}
.price-import__markup label small,
.price-import__hint {
    color: var(--muted-foreground, #71717a);
    font-size: 0.8rem;
}
.price-import__markup-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
}
.price-import__percent {
    display: flex;
    align-items: center;
    border: 1px solid var(--border, #d4d4d8);
    border-radius: 0.6rem;
    padding: 0 0.6rem;
    background: var(--background, #fff);
}
.price-import__percent:focus-within {
    border-color: var(--primary, #e10600);
    box-shadow: 0 0 0 3px
        color-mix(in oklab, var(--primary, #e10600) 18%, transparent);
}
.price-import__percent.is-bad {
    border-color: #dc2626;
}
.price-import__percent input {
    width: 4.5rem;
    border: 0;
    background: transparent;
    padding: 0.45rem 0.2rem;
    font-size: 1rem;
    font-weight: 700;
    text-align: right;
    font-variant-numeric: tabular-nums;
    outline: none;
}
.price-import__percent span {
    color: var(--muted-foreground, #71717a);
    font-weight: 600;
}
.price-import__chip {
    border: 1px solid var(--border, #d4d4d8);
    border-radius: 999px;
    padding: 0.35rem 0.75rem;
    font-size: 0.82rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    transition:
        background-color 0.15s,
        border-color 0.15s,
        color 0.15s;
}
.price-import__chip:hover {
    border-color: var(--primary, #e10600);
}
.price-import__chip.is-on {
    border-color: var(--primary, #e10600);
    background: var(--primary, #e10600);
    color: #fff;
}
.price-import__bad {
    color: #dc2626;
    font-size: 0.8rem;
}
.price-import__markup-note {
    border-radius: 0.6rem;
    background: color-mix(in oklab, #16a34a 10%, transparent);
    padding: 0.5rem 0.75rem;
    font-size: 0.85rem;
}
.price-import__margin th {
    padding: 0.3rem 0.4rem;
    color: var(--muted-foreground, #71717a);
    font-size: 0.72rem;
    font-weight: 600;
    text-align: right;
    white-space: nowrap;
}
.price-import__margin th:first-child {
    text-align: left;
}
.price-import__margin .price-import__sku {
    display: block;
    font-size: 0.72rem;
}
.price-import__money.is-profit {
    color: #16a34a;
    font-weight: 600;
}
.price-import__old {
    color: var(--muted-foreground, #71717a);
}
.price-import__actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.5rem;
}
@media (max-width: 640px) {
    .price-import__stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
