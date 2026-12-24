<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    AppWindow,
    ChevronDown,
    ChevronUp,
    Clapperboard,
    ExternalLink,
    GalleryHorizontal,
    Megaphone,
    PanelBottom,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import type { Component } from 'vue';
import AdForm from '@/components/portal/ads/AdForm.vue';
import EmptyState from '@/components/portal/EmptyState.vue';
import PageHeader from '@/components/portal/PageHeader.vue';
import StatCard from '@/components/portal/StatCard.vue';
import ConfirmModal from '@/components/portal/modal/ConfirmModal.vue';
import { Button } from '@/components/ui/button';
import { useModal } from '@/composables/useModal';
import type { ModalOptions } from '@/composables/useModal';
import { useRecordModals } from '@/composables/useRecordModals';
import { http } from '@/lib/http';
import { destroy, move, store, update } from '@/routes/admin/banners';

interface Banner {
    id: number;
    placement: string;
    pages: string;
    image_url: string | null;
    image_mobile_url: string | null;
    video_url: string | null;
    alt: string;
    link: string | null;
    is_active: boolean;
    show_text: boolean;
    starts_at: string | null;
    ends_at: string | null;
    delay_seconds: number;
    duration_seconds: number;
    frequency: string;
    shape: string;
    views: number;
    clicks: number;
}
const props = defineProps<{
    banners: Banner[];
    placements: Record<string, string>;
    pages: Record<string, string>;
    frequencies: Record<string, string>;
    shapes: Record<string, string>;
}>();
const { open } = useModal();
const active = reactive(new Map<number, boolean>());
const date = (value: string | null) => value?.slice(0, 10) ?? '';
const icons: Record<string, Component> = {
    popup: AppWindow,
    footer: PanelBottom,
    carousel: GalleryHorizontal,
};

const { create, edit, view, changed, refresh, pending, quick } =
    useRecordModals({
        prop: 'banners',
        rows: () => props.banners,
        create: store.url(),
        update: (id) => update.url(id),
        titles: ['Nuevo anuncio', 'Editar anuncio', 'Detalle del anuncio'],
        saved: 'Guardar anuncio',
        upload: true,
        size: 'full',
        component: AdForm,
        props: (row) => ({
            placements: props.placements,
            pages: props.pages,
            frequencies: props.frequencies,
            shapes: props.shapes,
            current: row
                ? {
                      image_url: row.image_url,
                      image_mobile_url: row.image_mobile_url,
                      video_url: row.video_url,
                  }
                : null,
        }),
        initial: (row) => ({
            placement: row?.placement ?? 'popup',
            pages: row?.pages ?? 'all',
            image: null,
            image_mobile: null,
            video: null,
            remove_image: false,
            remove_video: false,
            alt: row?.alt ?? '',
            link: row?.link ?? '',
            is_active: row?.is_active ?? true,
            show_text: row?.show_text ?? false,
            starts_at: date(row?.starts_at ?? null),
            ends_at: date(row?.ends_at ?? null),
            delay_seconds: row?.delay_seconds ?? 4,
            duration_seconds: row?.duration_seconds ?? 10,
            frequency: row?.frequency ?? 'day',
            shape: row?.shape ?? 'auto',
        }),
        fields: () => [],
        details: (row) => ({
            image: row.image_url ?? undefined,
            alt: row.alt,
            fields: [
                { label: 'Ubicación', value: props.placements[row.placement] },
                { label: 'Dónde aparece', value: props.pages[row.pages] },
                { label: 'Enlace', value: row.link },
                { label: 'Video', value: row.video_url ? 'Sí' : 'No' },
                { label: 'Vistas', value: row.views },
                { label: 'Clics', value: row.clicks },
            ],
        }),
        extra: (query) => {
            const banner = props.banners.find(
                (row) => String(row.id) === query.get('borrar'),
            );
            return banner ? deletion(banner) : undefined;
        },
    });

// ── Estado, filtros y cifras ────────────────────────────────────────────
const today = new Date().toISOString().slice(0, 10);
const isOn = (row: Banner) => active.get(row.id) ?? row.is_active;
function status(row: Banner): { label: string; tone: string } {
    if (!isOn(row)) return { label: 'Inactivo', tone: 'off' };
    if (row.starts_at && date(row.starts_at) > today)
        return { label: 'Programado', tone: 'soon' };
    if (row.ends_at && date(row.ends_at) < today)
        return { label: 'Vencido', tone: 'old' };
    return { label: 'Al aire', tone: 'live' };
}
const filter = ref<string>('all');
const counts = computed(() => {
    const result: Record<string, number> = { all: props.banners.length };
    for (const key of Object.keys(props.placements))
        result[key] = props.banners.filter((b) => b.placement === key).length;
    return result;
});
const groups = computed(() =>
    Object.keys(props.placements)
        .filter((key) => filter.value === 'all' || filter.value === key)
        .map((key) => ({
            key,
            rows: props.banners.filter((b) => b.placement === key),
        }))
        .filter((group) => group.rows.length || filter.value !== 'all'),
);
const totals = computed(() => {
    const views = props.banners.reduce((sum, b) => sum + b.views, 0);
    const clicks = props.banners.reduce((sum, b) => sum + b.clicks, 0);
    return {
        live: props.banners.filter((b) => status(b).tone === 'live').length,
        views,
        clicks,
        ctr: views ? (clicks / views) * 100 : null,
    };
});
const ctr = (row: Banner) =>
    row.views ? `${((row.clicks / row.views) * 100).toFixed(1)} %` : '—';
const ctrWidth = (row: Banner) =>
    row.views ? Math.min(100, (row.clicks / row.views) * 1000) : 0;

function summary(row: Banner): string {
    if (row.placement === 'popup') {
        const visible = row.duration_seconds
            ? `${row.duration_seconds} s visible`
            : 'hasta cerrarla';
        const shape =
            row.shape && row.shape !== 'auto'
                ? ` · ${props.shapes[row.shape] ?? ''}`
                : '';
        return `A los ${row.delay_seconds} s · ${visible} · ${props.frequencies[row.frequency] ?? ''}${shape}`;
    }
    return row.placement === 'footer'
        ? 'Franja antes del pie de página'
        : 'Diapositiva del carrusel';
}
const fmt = (value: string | null) =>
    value
        ? new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString(
              'es-MX',
              { day: 'numeric', month: 'short' },
          )
        : null;
function schedule(row: Banner): string {
    const from = fmt(row.starts_at);
    const to = fmt(row.ends_at);
    if (from && to) return `Del ${from} al ${to}`;
    if (from) return `Desde el ${from}`;
    if (to) return `Hasta el ${to}`;
    return 'Sin fecha de fin';
}
const sameSpot = (row: Banner) =>
    props.banners.filter((item) => item.placement === row.placement);

// ── Acciones ────────────────────────────────────────────────────────────
function deletion(banner: Banner): ModalOptions {
    return {
        title: '¿Eliminar este anuncio?',
        description: `Se eliminará «${banner.alt}» y sus archivos del sitio.`,
        query: { borrar: banner.id },
        size: 'small',
        component: ConfirmModal,
        props: {
            label: 'Eliminar anuncio',
            danger: true,
            action: () => http('DELETE', destroy.url(banner.id)),
        },
        onSaved: () => void refresh(undefined, 'Anuncio eliminado.'),
    };
}
async function toggle(row: Banner) {
    const next = !isOn(row);
    await quick(
        row.id,
        'POST',
        update.url(row.id),
        {
            alt: row.alt,
            link: row.link,
            is_active: next,
            show_text: row.show_text,
            starts_at: date(row.starts_at),
            ends_at: date(row.ends_at),
        },
        () => {
            active.set(row.id, next);
            return () => active.delete(row.id);
        },
    );
    active.delete(row.id);
}
/** Abre la página donde aparece el anuncio, mostrándolo al momento (sin frecuencia ni conteo). */
function preview(row: Banner) {
    const page =
        row.placement === 'carousel' || row.pages === 'shop' ? '/tienda' : '/';
    window.open(`${page}?ver-anuncio=${row.id}`, '_blank', 'noopener');
}
const play = (event: Event) =>
    void (event.currentTarget as HTMLElement)
        .querySelector('video')
        ?.play()
        .catch(() => {});
const stop = (event: Event) =>
    (event.currentTarget as HTMLElement).querySelector('video')?.pause();
</script>

<template>
    <Head title="Publicidad" />
    <section class="portal-pilot space-y-5">
        <PageHeader
            title="Publicidad"
            description="Ventana al entrar, franja antes del pie de página y carrusel de la tienda."
        >
            <template #actions>
                <Button class="portal-primary" @click="create($event)"
                    ><Plus aria-hidden="true" /> Nuevo anuncio</Button
                >
            </template>
        </PageHeader>

        <div class="portal-kpis grid grid-cols-2 lg:grid-cols-4">
            <StatCard
                label="Al aire"
                :value="totals.live"
                detail="Activos y vigentes hoy"
            />
            <StatCard
                label="Vistas"
                :value="totals.views"
                detail="Veces que se mostraron"
            />
            <StatCard
                label="Clics"
                :value="totals.clicks"
                detail="Personas que abrieron el enlace"
            />
            <StatCard
                label="Clics por vista"
                :value="totals.ctr"
                percent
                detail="Arriba de 1 % es buen resultado"
            />
        </div>

        <div
            class="flex flex-wrap gap-2"
            role="group"
            aria-label="Filtrar por ubicación"
        >
            <button
                type="button"
                class="portal-chip inline-flex h-9 items-center gap-2 text-sm"
                :aria-pressed="filter === 'all'"
                @click="filter = 'all'"
            >
                Todos <span>{{ counts.all }}</span>
            </button>
            <button
                v-for="(label, key) in placements"
                :key="key"
                type="button"
                class="portal-chip inline-flex h-9 items-center gap-2 text-sm"
                :aria-pressed="filter === key"
                @click="filter = key"
            >
                <component :is="icons[key]" :size="15" aria-hidden="true" />
                {{ label }} <span>{{ counts[key] }}</span>
            </button>
        </div>

        <EmptyState
            v-if="!banners.length"
            :icon="Megaphone"
            title="Todavía no hay anuncios"
            description="Sube una imagen o un video y elige dónde se muestra: ventana al entrar, franja antes del pie o carrusel de la tienda."
        >
            <Button class="portal-primary" @click="create($event)"
                ><Plus aria-hidden="true" /> Crear el primero</Button
            >
        </EmptyState>

        <section v-for="group in groups" :key="group.key" class="space-y-3">
            <h2 class="ads-group-title">
                <component
                    :is="icons[group.key]"
                    :size="16"
                    aria-hidden="true"
                />
                {{ placements[group.key] }}
                <small>{{ group.rows.length }}</small>
            </h2>
            <p v-if="!group.rows.length" class="ads-group-empty">
                Sin anuncios en esta ubicación.
            </p>
            <div class="ads-grid">
                <article
                    v-for="(row, index) in group.rows"
                    :key="row.id"
                    class="ads-card portal-surface"
                    :class="{
                        'is-off': status(row).tone !== 'live',
                        'portal-record-updated': changed === row.id,
                    }"
                >
                    <button
                        type="button"
                        class="ads-media"
                        :class="`is-${row.placement}`"
                        :aria-label="`Ver detalle de «${row.alt}»`"
                        @click="view(row, $event)"
                        @mouseenter="play"
                        @mouseleave="stop"
                        @focus="play"
                        @blur="stop"
                    >
                        <video
                            v-if="row.video_url"
                            :src="`${row.video_url}#t=0.5`"
                            muted
                            loop
                            playsinline
                            preload="metadata"
                        />
                        <img
                            v-else-if="row.image_url"
                            :src="row.image_url"
                            alt=""
                            loading="lazy"
                        />
                        <span class="ads-badges">
                            <span
                                class="ads-status"
                                :data-tone="status(row).tone"
                                >{{ status(row).label }}</span
                            >
                            <span v-if="row.video_url" class="ads-pill"
                                ><Clapperboard :size="12" aria-hidden="true" />
                                Video</span
                            >
                        </span>
                        <span class="ads-order">#{{ index + 1 }}</span>
                    </button>

                    <div class="ads-body">
                        <h3 :title="row.alt">{{ row.alt }}</h3>
                        <p class="ads-meta">{{ summary(row) }}</p>
                        <p class="ads-meta">
                            <template v-if="row.placement !== 'carousel'"
                                >{{ pages[row.pages] }} · </template
                            >{{ schedule(row) }}
                        </p>

                        <div class="ads-metrics" aria-label="Resultados">
                            <div>
                                <strong>{{
                                    row.views.toLocaleString('es-MX')
                                }}</strong>
                                <span>vistas</span>
                            </div>
                            <div>
                                <strong>{{
                                    row.clicks.toLocaleString('es-MX')
                                }}</strong>
                                <span>clics</span>
                            </div>
                            <div class="ads-ctr">
                                <strong>{{ ctr(row) }}</strong>
                                <span>por vista</span>
                                <i :style="{ width: `${ctrWidth(row)}%` }" />
                            </div>
                        </div>
                    </div>

                    <footer class="ads-actions">
                        <label
                            class="ads-toggle"
                            :class="{ 'is-on': isOn(row) }"
                        >
                            <input
                                type="checkbox"
                                class="sr-only"
                                :checked="isOn(row)"
                                :disabled="pending.has(row.id)"
                                @change="toggle(row)"
                            />
                            <span class="ads-toggle-track" aria-hidden="true"
                                ><i
                            /></span>
                            {{ isOn(row) ? 'Activo' : 'Inactivo' }}
                        </label>
                        <div class="flex items-center gap-0.5">
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label="Ver en el sitio"
                                :title="
                                    isOn(row)
                                        ? 'Ver en el sitio'
                                        : 'Actívalo para verlo en el sitio'
                                "
                                :disabled="!isOn(row)"
                                @click="preview(row)"
                                ><ExternalLink aria-hidden="true"
                            /></Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label="Editar anuncio"
                                title="Editar"
                                @click="edit(row, $event)"
                                ><Pencil aria-hidden="true"
                            /></Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label="Subir anuncio"
                                title="Mostrar antes"
                                :disabled="
                                    pending.has(row.id) ||
                                    sameSpot(row)[0]?.id === row.id
                                "
                                @click="
                                    quick(row.id, 'POST', move.url(row.id), {
                                        direction: -1,
                                    })
                                "
                                ><ChevronUp aria-hidden="true"
                            /></Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label="Bajar anuncio"
                                title="Mostrar después"
                                :disabled="
                                    pending.has(row.id) ||
                                    sameSpot(row).at(-1)?.id === row.id
                                "
                                @click="
                                    quick(row.id, 'POST', move.url(row.id), {
                                        direction: 1,
                                    })
                                "
                                ><ChevronDown aria-hidden="true"
                            /></Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="text-red-600"
                                aria-label="Eliminar anuncio"
                                title="Eliminar"
                                @click="open(deletion(row), $event)"
                                ><Trash2 aria-hidden="true"
                            /></Button>
                        </div>
                    </footer>
                </article>
            </div>
        </section>
    </section>
</template>

<style scoped>
.ads-group-title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.ads-group-title small {
    padding: 1px 8px;
    border-radius: 999px;
    background: var(--portal-well);
    font-size: 12px;
    letter-spacing: 0;
}
.ads-group-empty {
    color: var(--portal-muted);
    font-size: 14px;
}
.ads-grid {
    display: grid;
    gap: 16px;
    grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
}
.ads-card {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border-radius: var(--portal-radius-panel, 16px);
    transition:
        transform 260ms var(--portal-spring),
        box-shadow 260ms ease,
        border-color 260ms ease;
}
.ads-card:hover {
    transform: translateY(-3px);
    box-shadow: var(--portal-shadow-lift);
    border-color: color-mix(in srgb, var(--red) 28%, var(--portal-line));
}
.ads-media {
    position: relative;
    display: block;
    width: 100%;
    aspect-ratio: 16 / 9;
    overflow: hidden;
    background:
        radial-gradient(
            400px 200px at 50% 0%,
            rgb(227 6 19 / 18%),
            transparent 70%
        ),
        #0b0b0e;
    cursor: zoom-in;
}
.ads-media img,
.ads-media video {
    width: 100%;
    height: 100%;
    object-fit: contain;
    transition: transform 500ms var(--portal-spring);
}
.ads-card:hover .ads-media img,
.ads-card:hover .ads-media video {
    transform: scale(1.03);
}
.ads-card.is-off .ads-media img,
.ads-card.is-off .ads-media video {
    filter: grayscale(0.85) brightness(0.7);
}
.ads-badges {
    position: absolute;
    top: 10px;
    left: 10px;
    display: flex;
    gap: 6px;
}
.ads-status,
.ads-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    color: #fff;
    background: rgb(0 0 0 / 62%);
    backdrop-filter: blur(6px);
}
.ads-status::before {
    content: '';
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #9ca3af;
}
.ads-status[data-tone='live']::before {
    background: #22c55e;
    box-shadow: 0 0 0 3px rgb(34 197 94 / 25%);
}
.ads-status[data-tone='soon']::before {
    background: #f59e0b;
}
.ads-status[data-tone='old']::before {
    background: #ef4444;
}
.ads-order {
    position: absolute;
    top: 10px;
    right: 10px;
    padding: 2px 8px;
    border-radius: 8px;
    background: rgb(0 0 0 / 62%);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
}
.ads-body {
    display: grid;
    gap: 4px;
    padding: 14px 16px 12px;
    flex: 1;
}
.ads-body h3 {
    display: -webkit-box;
    overflow: hidden;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    font-size: 15px;
    font-weight: 700;
    line-height: 1.3;
}
.ads-meta {
    color: var(--portal-muted);
    font-size: 12.5px;
}
.ads-metrics {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 8px;
    margin-top: 10px;
    padding: 10px 12px;
    border-radius: 12px;
    background: var(--portal-well);
}
.ads-metrics div {
    position: relative;
    display: grid;
}
.ads-metrics strong {
    font-size: 16px;
    font-variant-numeric: tabular-nums;
}
.ads-metrics span {
    color: var(--portal-muted);
    font-size: 11px;
}
.ads-ctr i {
    position: absolute;
    left: 0;
    bottom: -5px;
    height: 3px;
    border-radius: 2px;
    background: linear-gradient(90deg, var(--red), #ff6b6b);
    transition: width 600ms var(--portal-spring);
}
.ads-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 8px 10px 10px 16px;
    border-top: 1px solid var(--portal-line);
}
.ads-toggle {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}
.ads-toggle:has(input:focus-visible) .ads-toggle-track {
    outline: 2px solid var(--portal-focus);
    outline-offset: 2px;
}
.ads-toggle-track {
    position: relative;
    width: 36px;
    height: 20px;
    border-radius: 999px;
    background: var(--portal-control-border);
    transition: background 200ms ease;
}
.ads-toggle-track i {
    position: absolute;
    top: 2px;
    left: 2px;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: #fff;
    box-shadow: 0 1px 3px rgb(0 0 0 / 30%);
    transition: transform 220ms var(--portal-spring);
}
.ads-toggle.is-on .ads-toggle-track {
    background: var(--red);
}
.ads-toggle.is-on .ads-toggle-track i {
    transform: translateX(16px);
}
</style>
