<script setup lang="ts">
import {
    AppWindow,
    Clapperboard,
    GalleryHorizontal,
    ImagePlus,
    PanelBottom,
    Smartphone,
} from '@lucide/vue';
import { computed, onBeforeUnmount, reactive } from 'vue';
import InputError from '@/components/InputError.vue';
import ModalActions from '@/components/portal/modal/ModalActions.vue';
import ModalFormError from '@/components/portal/modal/ModalFormError.vue';
import { Input } from '@/components/ui/input';
import { multipart, useModalForm } from '@/composables/useModalForm';

/**
 * Formulario de un anuncio (Sitio web › Publicidad): ubicación en tarjetas, imagen y video con vista previa,
 * simulación de dónde aparece y el comportamiento de la ventana. Imagen, video o ambos (el servidor exige uno).
 */
type Media = {
    image_url: string | null;
    image_mobile_url: string | null;
    video_url: string | null;
};
type FileField = 'image' | 'image_mobile' | 'video';

const props = defineProps<{
    initial: Record<string, any>;
    url: string;
    label: string;
    placements: Record<string, string>;
    pages: Record<string, string>;
    frequencies: Record<string, string>;
    shapes: Record<string, string>;
    current?: Media | null;
}>();
const { form, message, send, controls } = useModalForm(props.initial);

function save() {
    void send('POST', props.url, multipart(form.data()));
}
controls(save);

const spots = [
    {
        value: 'popup',
        icon: AppWindow,
        text: 'Sale unos segundos después de entrar y se cierra sola.',
    },
    {
        value: 'footer',
        icon: PanelBottom,
        text: 'Franja antes del pie de página; si hay varias, rotan.',
    },
    {
        value: 'carousel',
        icon: GalleryHorizontal,
        text: 'Diapositiva grande arriba de la tienda.',
    },
];
const sizes: Record<string, { image: string; mobile: string }> = {
    popup: { image: '1200 × 1200 o 1600 × 680', mobile: '1080 × 1080' },
    footer: { image: '2400 × 400', mobile: '1200 × 600' },
    carousel: { image: '2400 × 800', mobile: '1200 × 1500' },
};
const size = computed(() => sizes[form.placement] ?? sizes.popup);

// Archivos nuevos: vista previa local (se libera al cerrar).
const picked = reactive<Record<FileField, string | null>>({
    image: null,
    image_mobile: null,
    video: null,
});
function pick(field: FileField, event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    if (picked[field]) URL.revokeObjectURL(picked[field]!);
    picked[field] = file ? URL.createObjectURL(file) : null;
    form[field] = file;
    if (file && field === 'video') form.remove_video = false;
    if (file && field !== 'video') form.remove_image = false;
    input.value = '';
}
/** Quita el archivo nuevo o, si no hay, marca el actual para borrarlo al guardar. */
function clear(field: FileField) {
    if (form[field]) {
        if (picked[field]) URL.revokeObjectURL(picked[field]!);
        picked[field] = null;
        form[field] = null;
        return;
    }
    if (field === 'video') form.remove_video = true;
    else form.remove_image = true;
}
onBeforeUnmount(() =>
    Object.values(picked).forEach((url) => url && URL.revokeObjectURL(url)),
);

const shown = computed(() => ({
    image:
        picked.image ??
        (form.remove_image ? null : (props.current?.image_url ?? null)),
    mobile:
        picked.image_mobile ??
        (form.remove_image ? null : (props.current?.image_mobile_url ?? null)),
    video:
        picked.video ??
        (form.remove_video ? null : (props.current?.video_url ?? null)),
}));
const empty = computed(() => !shown.value.image && !shown.value.video);
/** Forma de la ventana en la vista previa (en «Automática» la da el propio archivo). */
const popupShape = computed(
    () =>
        ({
            horizontal: { aspectRatio: '16 / 9', width: '72%' },
            vertical: { aspectRatio: '9 / 16', height: '84%' },
            square: { aspectRatio: '1 / 1', height: '76%' },
        })[form.shape as string] ?? {},
);
</script>

<template>
    <form class="ad-form" novalidate @submit.prevent="save">
        <div class="ad-form-main">
            <section class="ad-section">
                <h3>Ubicación</h3>
                <div class="ad-spots" role="radiogroup" aria-label="Ubicación">
                    <label
                        v-for="spot in spots"
                        :key="spot.value"
                        class="ad-spot"
                        :class="{
                            'is-selected': form.placement === spot.value,
                        }"
                    >
                        <input
                            v-model="form.placement"
                            type="radio"
                            name="placement"
                            :value="spot.value"
                            class="sr-only"
                        />
                        <span class="ad-spot-icon"
                            ><component
                                :is="spot.icon"
                                :size="18"
                                aria-hidden="true"
                        /></span>
                        <strong>{{ placements[spot.value] }}</strong>
                        <small>{{ spot.text }}</small>
                    </label>
                </div>
                <InputError :message="form.errors.placement" />
                <div v-if="form.placement !== 'carousel'" class="ad-row">
                    <span class="ad-label">Dónde aparece</span>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="(text, value) in pages"
                            :key="value"
                            class="portal-chip inline-flex h-9 cursor-pointer items-center text-sm"
                        >
                            <input
                                v-model="form.pages"
                                type="radio"
                                name="pages"
                                :value="value"
                                class="sr-only"
                            />{{ text }}
                        </label>
                    </div>
                </div>
            </section>

            <section class="ad-section">
                <h3>Contenido <small>Imagen, video o ambos</small></h3>
                <div class="ad-drops">
                    <div class="ad-drop">
                        <label
                            class="ad-drop-zone"
                            :class="{ 'has-media': shown.image }"
                        >
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="sr-only"
                                :aria-invalid="!!form.errors.image"
                                @change="pick('image', $event)"
                            />
                            <img v-if="shown.image" :src="shown.image" alt="" />
                            <span v-else class="ad-drop-empty"
                                ><ImagePlus :size="22" aria-hidden="true" />
                                Imagen</span
                            >
                        </label>
                        <div class="ad-drop-meta">
                            <span>{{ size.image }} px</span>
                            <button
                                v-if="shown.image"
                                type="button"
                                @click="clear('image')"
                            >
                                Quitar
                            </button>
                        </div>
                    </div>
                    <div class="ad-drop">
                        <label
                            class="ad-drop-zone"
                            :class="{ 'has-media': shown.mobile }"
                        >
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="sr-only"
                                :aria-invalid="!!form.errors.image_mobile"
                                @change="pick('image_mobile', $event)"
                            />
                            <img
                                v-if="shown.mobile"
                                :src="shown.mobile"
                                alt=""
                            />
                            <span v-else class="ad-drop-empty"
                                ><Smartphone :size="22" aria-hidden="true" />
                                Celular (opcional)</span
                            >
                        </label>
                        <div class="ad-drop-meta">
                            <span>{{ size.mobile }} px</span>
                        </div>
                    </div>
                    <div class="ad-drop">
                        <label
                            class="ad-drop-zone"
                            :class="{ 'has-media': shown.video }"
                        >
                            <input
                                type="file"
                                accept="video/mp4,video/webm"
                                class="sr-only"
                                :aria-invalid="!!form.errors.video"
                                @change="pick('video', $event)"
                            />
                            <video
                                v-if="shown.video"
                                :src="shown.video"
                                muted
                                autoplay
                                loop
                                playsinline
                            />
                            <span v-else class="ad-drop-empty"
                                ><Clapperboard :size="22" aria-hidden="true" />
                                Video (opcional)</span
                            >
                        </label>
                        <div class="ad-drop-meta">
                            <span>MP4 o WebM · 20 MB</span>
                            <button
                                v-if="shown.video"
                                type="button"
                                @click="clear('video')"
                            >
                                Quitar
                            </button>
                        </div>
                    </div>
                </div>
                <InputError :message="form.errors.image" />
                <InputError :message="form.errors.image_mobile" />
                <InputError :message="form.errors.video" />
                <p class="ad-hint">
                    El video empieza solo y en silencio; si trae audio, aparece
                    «Activar sonido». Con imagen y video, la imagen se ve
                    mientras carga.
                </p>
                <div class="ad-grid-2">
                    <label class="ad-field">
                        <span class="ad-label">Texto de la promoción</span>
                        <Input
                            v-model="form.alt"
                            name="alt"
                            placeholder="Laptops gamer con 15% de descuento"
                            :aria-invalid="!!form.errors.alt"
                        />
                        <small
                            >También lo leen Google y los lectores de
                            pantalla.</small
                        >
                        <InputError :message="form.errors.alt" />
                    </label>
                    <label class="ad-field">
                        <span class="ad-label">Enlace (opcional)</span>
                        <Input
                            v-model="form.link"
                            name="link"
                            placeholder="/tienda/laptops"
                            :aria-invalid="!!form.errors.link"
                        />
                        <small>A dónde lleva al hacer clic.</small>
                        <InputError :message="form.errors.link" />
                    </label>
                </div>
            </section>
        </div>

        <aside class="ad-form-side">
            <section class="ad-section">
                <h3>Vista previa</h3>
                <div class="ad-preview" :data-spot="form.placement">
                    <div class="ad-preview-bar" aria-hidden="true">
                        <i /><i /><i />
                    </div>
                    <div class="ad-preview-page" aria-hidden="true">
                        <div
                            v-if="form.placement === 'carousel'"
                            class="ad-preview-media is-carousel"
                        >
                            <video
                                v-if="shown.video"
                                :src="shown.video"
                                muted
                                autoplay
                                loop
                                playsinline
                            />
                            <img
                                v-else-if="shown.image"
                                :src="shown.image"
                                alt=""
                            />
                        </div>
                        <span class="ad-preview-line" style="width: 62%" />
                        <span class="ad-preview-line" style="width: 40%" />
                        <span class="ad-preview-cards"><i /><i /><i /></span>
                        <div
                            v-if="form.placement === 'footer'"
                            class="ad-preview-media is-footer"
                        >
                            <video
                                v-if="shown.video"
                                :src="shown.video"
                                muted
                                autoplay
                                loop
                                playsinline
                            />
                            <img
                                v-else-if="shown.image"
                                :src="shown.image"
                                alt=""
                            />
                        </div>
                        <span class="ad-preview-foot" />
                    </div>
                    <div
                        v-if="form.placement === 'popup'"
                        class="ad-preview-pop"
                        aria-hidden="true"
                    >
                        <div
                            class="ad-preview-media is-popup"
                            :class="{
                                'is-shaped':
                                    form.shape && form.shape !== 'auto',
                            }"
                            :style="popupShape"
                        >
                            <video
                                v-if="shown.video"
                                :src="shown.video"
                                muted
                                autoplay
                                loop
                                playsinline
                            />
                            <img
                                v-else-if="shown.image"
                                :src="shown.image"
                                alt=""
                            />
                        </div>
                    </div>
                    <p v-if="empty" class="ad-preview-empty">
                        Sube una imagen o un video para verlo aquí.
                    </p>
                </div>
            </section>

            <section class="ad-section">
                <h3>Programación</h3>
                <label class="ad-switch">
                    <input v-model="form.is_active" type="checkbox" />
                    <span>Anuncio activo</span>
                </label>
                <div class="ad-grid-2">
                    <label class="ad-field">
                        <span class="ad-label">Desde</span>
                        <Input v-model="form.starts_at" type="date" />
                    </label>
                    <label class="ad-field">
                        <span class="ad-label">Hasta</span>
                        <Input
                            v-model="form.ends_at"
                            type="date"
                            :aria-invalid="!!form.errors.ends_at"
                        />
                    </label>
                </div>
                <InputError :message="form.errors.ends_at" />
                <small class="ad-hint"
                    >Sin fechas, se muestra mientras esté activo.</small
                >
            </section>

            <section v-if="form.placement === 'popup'" class="ad-section">
                <h3>Ventana al entrar</h3>
                <div class="ad-grid-2">
                    <label class="ad-field">
                        <span class="ad-label">Aparece a los (s)</span>
                        <Input
                            v-model="form.delay_seconds"
                            type="number"
                            min="0"
                            max="30"
                            :aria-invalid="!!form.errors.delay_seconds"
                        />
                    </label>
                    <label class="ad-field">
                        <span class="ad-label">Visible (s)</span>
                        <Input
                            v-model="form.duration_seconds"
                            type="number"
                            min="0"
                            max="60"
                            :aria-invalid="!!form.errors.duration_seconds"
                        />
                    </label>
                </div>
                <InputError :message="form.errors.delay_seconds" />
                <InputError :message="form.errors.duration_seconds" />
                <small class="ad-hint"
                    >0 = hasta que la cierren. Con video, dura al menos el video
                    completo.</small
                >
                <div class="ad-row">
                    <span class="ad-label">Se vuelve a mostrar</span>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="(text, value) in frequencies"
                            :key="value"
                            class="portal-chip inline-flex h-9 cursor-pointer items-center text-sm"
                        >
                            <input
                                v-model="form.frequency"
                                type="radio"
                                name="frequency"
                                :value="value"
                                class="sr-only"
                            />{{ text }}
                        </label>
                    </div>
                </div>
                <div class="ad-row">
                    <span class="ad-label">Forma de la ventana</span>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="(text, value) in shapes"
                            :key="value"
                            class="portal-chip inline-flex h-9 cursor-pointer items-center text-sm"
                        >
                            <input
                                v-model="form.shape"
                                type="radio"
                                name="shape"
                                :value="value"
                                class="sr-only"
                            />{{ text }}
                        </label>
                    </div>
                    <small class="ad-hint"
                        >Automática: toma la forma del video (o de la imagen si
                        no hay video). Nada se recorta.</small
                    >
                    <InputError :message="form.errors.shape" />
                </div>
            </section>

            <section v-if="form.placement === 'carousel'" class="ad-section">
                <h3>Carrusel</h3>
                <label class="ad-switch">
                    <input v-model="form.show_text" type="checkbox" />
                    <span>Mostrar el texto encima de la imagen</span>
                </label>
            </section>
        </aside>

        <ModalFormError :message="message" class="ad-form-wide" />
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">
            Guardar
        </button>
    </form>
    <ModalActions :label="label" :processing="form.processing" @submit="save" />
</template>

<style scoped>
.ad-form {
    display: grid;
    gap: 18px;
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
    align-items: start;
}
.ad-form-wide {
    grid-column: 1 / -1;
}
.ad-form-main,
.ad-form-side {
    display: grid;
    gap: 16px;
}
.ad-section {
    display: grid;
    gap: 10px;
    padding: 16px;
    border: 1px solid var(--portal-line);
    border-radius: var(--portal-radius-panel, 16px);
    background: var(--portal-card);
}
.ad-section h3 {
    display: flex;
    align-items: baseline;
    gap: 8px;
    font-size: 13px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.ad-section h3 small {
    font-weight: 500;
    letter-spacing: 0;
    text-transform: none;
    color: var(--portal-muted);
}
.ad-label {
    font-size: 13px;
    font-weight: 600;
}
.ad-row,
.ad-field {
    display: grid;
    gap: 6px;
}
.ad-field small,
.ad-hint {
    color: var(--portal-muted);
    font-size: 12px;
}
.ad-grid-2 {
    display: grid;
    gap: 12px;
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

/* Ubicación en tarjetas */
.ad-spots {
    display: grid;
    gap: 10px;
    grid-template-columns: repeat(3, minmax(0, 1fr));
}
.ad-spot {
    position: relative;
    display: grid;
    gap: 4px;
    align-content: start;
    padding: 12px;
    border: 1px solid var(--portal-line-strong);
    border-radius: 14px;
    background: var(--portal-card);
    cursor: pointer;
    transition:
        border-color 200ms ease,
        box-shadow 200ms ease,
        transform 200ms var(--portal-spring);
}
.ad-spot:hover {
    transform: translateY(-1px);
}
.ad-spot:has(input:focus-visible) {
    outline: 2px solid var(--portal-focus);
    outline-offset: 2px;
}
.ad-spot.is-selected {
    border-color: color-mix(in srgb, var(--red) 60%, transparent);
    box-shadow:
        0 0 0 3px rgb(227 6 19 / 10%),
        var(--portal-shadow-lift);
    background: color-mix(in srgb, var(--red) 4%, var(--portal-card));
}
.ad-spot strong {
    font-size: 13px;
}
.ad-spot small {
    color: var(--portal-muted);
    font-size: 12px;
    line-height: 1.35;
}
.ad-spot-icon {
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    margin-bottom: 4px;
    border-radius: 10px;
    background: var(--portal-well);
    color: var(--portal-ink);
}
.ad-spot.is-selected .ad-spot-icon {
    background: var(--red);
    color: #fff;
}

/* Archivos */
.ad-drops {
    display: grid;
    gap: 10px;
    grid-template-columns: repeat(3, minmax(0, 1fr));
}
.ad-drop {
    display: grid;
    gap: 6px;
}
.ad-drop-zone {
    display: grid;
    place-items: center;
    aspect-ratio: 4 / 3;
    overflow: hidden;
    border: 1.5px dashed var(--portal-control-border);
    border-radius: 12px;
    background: var(--portal-well);
    cursor: pointer;
    transition:
        border-color 200ms ease,
        background 200ms ease;
}
.ad-drop-zone:hover,
.ad-drop-zone:has(input:focus-visible) {
    border-color: var(--red);
    background: color-mix(in srgb, var(--red) 5%, var(--portal-well));
}
.ad-drop-zone:has(input[aria-invalid='true']) {
    border-color: var(--portal-red-ink);
}
.ad-drop-zone.has-media {
    border-style: solid;
    border-color: var(--portal-line-strong);
    background: #0b0b0e;
}
.ad-drop-zone img,
.ad-drop-zone video {
    width: 100%;
    height: 100%;
    object-fit: contain;
}
.ad-drop-empty {
    display: grid;
    justify-items: center;
    gap: 6px;
    padding: 8px;
    color: var(--portal-muted);
    font-size: 12px;
    font-weight: 600;
    text-align: center;
}
.ad-drop-meta {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 6px;
    color: var(--portal-muted);
    font-size: 11px;
}
.ad-drop-meta button {
    color: var(--portal-red-ink);
    font-weight: 700;
}

/* Vista previa: navegador en miniatura */
.ad-preview {
    position: relative;
    overflow: hidden;
    border: 1px solid var(--portal-line-strong);
    border-radius: 12px;
    background: #0d0d11;
    aspect-ratio: 16 / 11;
}
.ad-preview-bar {
    display: flex;
    gap: 4px;
    padding: 7px 9px;
    background: #17171d;
}
.ad-preview-bar i {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #3a3a44;
}
.ad-preview-page {
    display: grid;
    gap: 7px;
    padding: 10px 12px;
}
.ad-preview-line {
    height: 7px;
    border-radius: 4px;
    background: #2a2a33;
}
.ad-preview-cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 6px;
}
.ad-preview-cards i {
    height: 34px;
    border-radius: 6px;
    background: #1d1d24;
}
.ad-preview-foot {
    height: 18px;
    border-radius: 4px;
    background: #17171d;
}
.ad-preview-media {
    overflow: hidden;
    background: #1d1d24;
}
.ad-preview-media img,
.ad-preview-media video {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.ad-preview-media.is-carousel {
    aspect-ratio: 3 / 1;
    border-radius: 6px;
}
.ad-preview-media.is-footer {
    aspect-ratio: 6 / 1;
    border-radius: 4px;
    box-shadow: 0 0 0 1px rgb(227 6 19 / 45%);
}
.ad-preview-pop {
    position: absolute;
    inset: 24px 0 0;
    display: grid;
    place-items: center;
    background: rgb(0 0 0 / 55%);
}
.ad-preview-media.is-popup {
    max-width: 62%;
    max-height: 82%;
    border-radius: 8px;
    box-shadow:
        0 0 0 1px rgb(227 6 19 / 55%),
        0 14px 30px rgb(0 0 0 / 60%);
}
.ad-preview-media.is-popup img,
.ad-preview-media.is-popup video {
    width: auto;
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
}
/* Forma forzada: el cuadro toma la proporción elegida y el archivo cabe completo. */
.ad-preview-media.is-popup.is-shaped {
    max-width: 86%;
    max-height: 86%;
    background: #000;
}
.ad-preview-media.is-popup.is-shaped img,
.ad-preview-media.is-popup.is-shaped video {
    width: 100%;
    height: 100%;
    max-width: none;
    max-height: none;
    object-fit: contain;
}
.ad-preview-empty {
    position: absolute;
    inset: auto 10px 10px;
    padding: 6px 8px;
    border-radius: 8px;
    background: rgb(0 0 0 / 60%);
    color: #cfd0d6;
    font-size: 11px;
    text-align: center;
}

.ad-switch {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}
.ad-switch input {
    width: 18px;
    height: 18px;
}

@media (max-width: 900px) {
    .ad-form {
        grid-template-columns: 1fr;
    }
    .ad-spots {
        grid-template-columns: 1fr;
    }
    .ad-drops {
        grid-template-columns: 1fr 1fr;
    }
}
</style>
