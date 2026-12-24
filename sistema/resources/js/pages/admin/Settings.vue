<script setup lang="ts">
import { Textarea } from '@/components/ui/textarea';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import LogoSetting from '@/components/LogoSetting.vue';
import { Head, useForm } from '@inertiajs/vue3';
type Logo = { url: string; custom: boolean };
const props = defineProps<{
    settings: Record<string, string | null>;
    logos: Record<'site' | 'pdf' | 'icon' | 'ticket', Logo>;
}>();
const logoCards = [
    {
        type: 'ticket',
        title: 'Logo del ticket',
        usage: 'Tickets de venta y cortes de caja. Sin logo propio se usa el del PDF en escala de grises y alto contraste.',
        hint: 'PNG en blanco y negro, de unos 400 px de ancho. Máximo 2 MB.',
    },
    {
        type: 'site',
        title: 'Logo del sitio',
        usage: 'Encabezado y pie de la tienda, y pantalla de inicio de sesión.',
        hint: 'PNG con fondo transparente, de 300 px de ancho o más. Máximo 2 MB.',
    },
    {
        type: 'pdf',
        title: 'Logo de cotizaciones',
        usage: 'Cotizaciones, órdenes de servicio y garantías en PDF.',
        hint: 'PNG o JPG que se lea sobre fondo blanco, de 300 px de ancho o más. Máximo 2 MB.',
    },
    {
        type: 'icon',
        title: 'Ícono',
        usage: 'Pestaña del navegador, acceso directo en celular y emblema del panel.',
        hint: 'Imagen cuadrada de 256 × 256 px o más, con fondo transparente. Máximo 2 MB.',
    },
] as const;
const fields = [
    ['exchange_rate', 'Tipo de cambio USD → MXN'],
    ['quote_validity_days', 'Vigencia de cotización (días)'],
    ['business_name', 'Nombre comercial'],
    ['location_name', 'Nombre de la sucursal / plaza'],
    ['phone', 'Teléfono'],
    ['legal_name', 'Razón social'],
    ['rfc', 'RFC'],
    ['address', 'Domicilio'],
    ['whatsapp', 'WhatsApp'],
    ['email', 'Correo'],
    ['website', 'Sitio web'],
    ['bank_details', 'Datos de transferencia'],
    ['warranty_terms', 'Condiciones de garantía'],
    ['quote_terms', 'Condiciones de cotización'],
];
const form = useForm({
    ...Object.fromEntries(fields.map(([k]) => [k, props.settings[k] ?? ''])),
    ticket_codepage: props.settings.ticket_codepage ?? '1252',
    cash_drawer_enabled: props.settings.cash_drawer_enabled ?? '1',
    ticket_width: props.settings.ticket_width ?? '80',
    ticket_footer:
        props.settings.ticket_footer === undefined
            ? '¡Gracias por tu compra!'
            : (props.settings.ticket_footer ?? ''),
    ticket_auto_print: props.settings.ticket_auto_print ?? '0',
    outlet_visible: props.settings.outlet_visible ?? '1',
    assistant_knowledge: props.settings.assistant_knowledge ?? '',
    assistant_model: props.settings.assistant_model ?? '',
    assistant_reasoning: props.settings.assistant_reasoning ?? '',
    assistant_tone: props.settings.assistant_tone ?? '',
    assistant_max_words: props.settings.assistant_max_words ?? '',
    assistant_questions: props.settings.assistant_questions ?? '',
    assistant_options: props.settings.assistant_options ?? '',
} as Record<string, string>);
/** Parámetros de "entrenamiento" del asistente. Vacío = valor recomendado. */
const assistantControls: {
    key: string;
    label: string;
    hint: string;
    options: [string, string][];
}[] = [
    {
        key: 'assistant_model',
        label: 'Modelo',
        hint: 'mini entiende y recomienda mejor, pero cuesta unas 5 veces más que nano.',
        options: [
            ['', 'Del servidor (.env)'],
            ['gpt-5-nano', 'gpt-5-nano · el más económico'],
            ['gpt-5-mini', 'gpt-5-mini · más listo'],
        ],
    },
    {
        key: 'assistant_reasoning',
        label: 'Cuánto piensa antes de responder',
        hint: 'Más razonamiento = mejores armados y menos errores, pero más lento y caro.',
        options: [
            ['', 'Del servidor (.env)'],
            ['minimal', 'Mínimo · rápido y barato'],
            ['low', 'Bajo · recomendado si se equivoca'],
            ['medium', 'Medio · el más cuidadoso'],
        ],
    },
    {
        key: 'assistant_tone',
        label: 'Tono',
        hint: 'Cómo le habla al cliente.',
        options: [
            ['', 'Cercano (recomendado)'],
            ['cercano', 'Cercano, de tú'],
            ['formal', 'Formal, de usted'],
            ['gamer', 'Gamer, con energía'],
        ],
    },
    {
        key: 'assistant_max_words',
        label: 'Largo máximo de cada respuesta',
        hint: 'Respuestas cortas se leen mejor en celular y gastan menos.',
        options: [
            ['', '80 palabras (recomendado)'],
            ['50', '50 palabras · muy breve'],
            ['80', '80 palabras'],
            ['120', '120 palabras'],
            ['160', '160 palabras · detallado'],
        ],
    },
    {
        key: 'assistant_questions',
        label: 'Preguntas antes de proponer una PC',
        hint: 'Menos preguntas = propone más rápido; más = propuestas más exactas.',
        options: [
            ['', '2 (recomendado)'],
            ['0', 'Ninguna · propone de inmediato'],
            ['1', '1'],
            ['2', '2'],
            ['3', '3'],
        ],
    },
    {
        key: 'assistant_options',
        label: 'Opciones que propone',
        hint: 'Cuántas PCs o armados ofrece a la vez.',
        options: [
            ['', '3 (recomendado)'],
            ['1', '1 · la mejor'],
            ['2', '2'],
            ['3', '3 · accesible, media y potente'],
        ],
    },
];
const knowledgeExample = `Horario: lunes a sábado de 10:00 a 19:00.
Formas de pago: efectivo, transferencia, tarjeta de débito y crédito.
Envíos: a todo México por paquetería; costo según destino.
Armado: incluye armado, pruebas y cable management.
Promociones: …`;
function save() {
    form.put('/admin/settings');
}
</script>
<template>
    <Head title="Configuración" />
    <section class="p-6">
        <h1 class="mb-5 text-3xl font-bold">Configuración</h1>
        <section class="mb-8 max-w-5xl" aria-labelledby="logos-title">
            <h2 id="logos-title" class="text-lg font-semibold">Logotipos</h2>
            <p class="mb-3 text-sm text-muted-foreground">
                Se aplican al momento en el sitio, el panel y los PDF. Formatos:
                PNG, JPG o WebP (no se aceptan SVG).
            </p>
            <div class="grid gap-3 md:grid-cols-2">
                <LogoSetting
                    v-for="card in logoCards"
                    :key="card.type"
                    v-bind="card"
                    :url="props.logos[card.type].url"
                    :custom="props.logos[card.type].custom"
                />
            </div>
        </section>
        <h2 class="mb-3 text-lg font-semibold">Datos del negocio</h2>
        <form
            class="grid max-w-4xl gap-4 md:grid-cols-2"
            @submit.prevent="save"
        >
            <label v-for="[key, label] in fields" class="grid gap-1"
                >{{ label
                }}<Textarea
                    v-if="
                        [
                            'bank_details',
                            'warranty_terms',
                            'quote_terms',
                            'address',
                        ].includes(key)
                    "
                    v-model="form[key]"
                    rows="3"
                    class="rounded border p-2"
                /><Input
                    v-else
                    v-model="form[key]"
                    class="rounded border p-2"
                /><small
                    v-if="form.errors[key]"
                    class="text-sm text-destructive"
                    >{{ form.errors[key] }}</small
                ></label
            >
            <section
                class="grid gap-3 rounded-lg border p-4 md:col-span-2"
                aria-labelledby="store-title"
            >
                <h2 id="store-title" class="text-lg font-semibold">
                    Tienda en línea
                </h2>
                <label class="grid max-w-xl gap-1"
                    >Remates y caja abierta
                    <select
                        v-model="form.outlet_visible"
                        class="rounded-md border bg-background p-2 text-sm"
                    >
                        <option value="1">Mostrarlos</option>
                        <option value="0">Ocultarlos</option>
                    </select>
                    <small class="text-muted-foreground"
                        >Ocultos, no aparecen en la tienda, la búsqueda, el
                        carrito, las cotizaciones en línea, Arma tu PC ni en las
                        respuestas del asistente IA. En el portal y en el punto
                        de venta siguen disponibles. Se detectan por su SKU
                        (OB…, REM…) o porque su nota o nombre dice «caja
                        abierta», «remate» u «open box».</small
                    >
                    <small
                        v-if="form.errors.outlet_visible"
                        class="text-destructive"
                        >{{ form.errors.outlet_visible }}</small
                    >
                </label>
            </section>
            <section
                class="grid gap-4 rounded-lg border p-4 md:col-span-2"
                aria-labelledby="ticket-title"
            >
                <h2 id="ticket-title" class="text-lg font-semibold">Ticket</h2>
                <div class="space-y-2 text-sm">
                    <a
                        href="/descargas/TechComputerImpresion.exe"
                        class="underline"
                        download
                        >Descargar agente de impresión (Windows)</a
                    >
                    <p>
                        Guarda y ejecuta el agente. En SmartScreen: Más
                        información → Ejecutar de todas formas. Elige la
                        impresora y el papel, guarda e imprime la prueba.
                        Selecciona abajo la página de códigos que muestre bien
                        los acentos. Activa Iniciar con Windows en el agente y
                        permite el acceso a la red local cuando el navegador lo
                        pida.
                    </p>
                </div>
                <label class="grid gap-1"
                    >Página de códigos
                    <select
                        v-model="form.ticket_codepage"
                        class="rounded-md border bg-background p-2 text-sm"
                    >
                        <option value="1252">
                            1252 (Windows, predeterminada)
                        </option>
                        <option value="850">850 (Multilingüe)</option>
                        <option value="858">858 (Multilingüe con euro)</option>
                    </select>
                    <small
                        v-if="form.errors.ticket_codepage"
                        class="text-destructive"
                        >{{ form.errors.ticket_codepage }}</small
                    >
                </label>
                <label class="grid gap-1"
                    >Abrir cajón al cobrar en efectivo
                    <select
                        v-model="form.cash_drawer_enabled"
                        class="rounded-md border bg-background p-2 text-sm"
                    >
                        <option value="1">Sí</option>
                        <option value="0">No</option>
                    </select>
                    <small
                        v-if="form.errors.cash_drawer_enabled"
                        class="text-destructive"
                        >{{ form.errors.cash_drawer_enabled }}</small
                    >
                </label>
                <label class="grid gap-1"
                    >Ancho del papel
                    <select
                        v-model="form.ticket_width"
                        class="rounded-md border bg-background p-2 text-sm"
                    >
                        <option value="80">80 mm</option>
                        <option value="58">58 mm</option>
                    </select>
                    <small
                        v-if="form.errors.ticket_width"
                        class="text-destructive"
                        >{{ form.errors.ticket_width }}</small
                    >
                </label>
                <label class="grid gap-1"
                    >Pie del ticket
                    <Textarea
                        v-model="form.ticket_footer"
                        rows="3"
                        maxlength="2000"
                    />
                    <small
                        v-if="form.errors.ticket_footer"
                        class="text-destructive"
                        >{{ form.errors.ticket_footer }}</small
                    >
                </label>
                <label class="grid gap-1"
                    >Imprimir automáticamente al cobrar
                    <select
                        v-model="form.ticket_auto_print"
                        class="rounded-md border bg-background p-2 text-sm"
                    >
                        <option value="0">No</option>
                        <option value="1">Sí</option>
                    </select>
                    <small
                        v-if="form.errors.ticket_auto_print"
                        class="text-destructive"
                        >{{ form.errors.ticket_auto_print }}</small
                    >
                </label>
            </section>
            <section
                class="grid gap-3 rounded-lg border p-4 md:col-span-2"
                aria-labelledby="assistant-title"
            >
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <h2 id="assistant-title" class="text-lg font-semibold">
                        Asistente IA del sitio
                    </h2>
                    <a
                        href="/admin/asistente"
                        class="text-sm underline underline-offset-4"
                        >Revisar conversaciones</a
                    >
                </div>
                <p class="text-sm text-muted-foreground">
                    Lo que escribas aquí lo usa el asistente al responder:
                    horario, formas de pago, envíos, apartados, garantías,
                    servicios, promociones y cómo quieres que atienda. Escribe
                    solo información cierta y vigente; lo que no esté aquí ni en
                    el catálogo, el asistente lo manda a WhatsApp. Cada palabra
                    se envía en cada mensaje, así que mejor breve y concreto.
                </p>
                <label class="grid gap-1"
                    >Información del negocio para el asistente
                    <Textarea
                        v-model="form.assistant_knowledge"
                        rows="12"
                        maxlength="6000"
                        :placeholder="knowledgeExample"
                    />
                    <small class="text-xs text-muted-foreground"
                        >{{ form.assistant_knowledge.length }} / 6000</small
                    >
                    <small
                        v-if="form.errors.assistant_knowledge"
                        class="text-destructive"
                        >{{ form.errors.assistant_knowledge }}</small
                    >
                </label>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <label
                        v-for="control in assistantControls"
                        :key="control.key"
                        class="grid gap-1 text-sm"
                        >{{ control.label }}
                        <select
                            v-model="form[control.key]"
                            class="rounded-md border bg-background p-2 text-sm"
                        >
                            <option
                                v-for="[value, text] in control.options"
                                :key="value"
                                :value="value"
                            >
                                {{ text }}
                            </option>
                        </select>
                        <small class="text-xs text-muted-foreground">{{
                            control.hint
                        }}</small>
                        <small
                            v-if="form.errors[control.key]"
                            class="text-destructive"
                            >{{ form.errors[control.key] }}</small
                        >
                    </label>
                </div>
            </section>
            <Button
                class="rounded bg-primary p-2 text-primary-foreground md:col-span-2"
            >
                Guardar configuración
            </Button>
        </form>
    </section>
</template>
