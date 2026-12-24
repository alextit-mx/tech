<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';

type Message = {
    role: 'user' | 'assistant';
    text: string;
    tools?: string[];
    quote?: string | null;
    at?: string;
};
type Conversation = {
    id: number;
    updated_at: string;
    message_count: number;
    cost: number;
    quote: { id: number; folio: string } | null;
    preview: string;
    messages: Message[];
};
const props = defineProps<{
    conversations: {
        data: Conversation[];
        links: { url: string | null; label: string; active: boolean }[];
        last_page: number;
    };
    filters: { con_cotizacion: boolean };
    stats: {
        total: number;
        with_quote: number;
        cost_month: number;
        spent_today: number;
        daily_budget: number;
        model: string;
        retention_days: number;
    };
}>();

const toolLabels: Record<string, string> = {
    buscar_productos: 'Buscó en el catálogo',
    ver_producto: 'Vio un producto',
    equipos_armados: 'Consultó PCs armadas',
    sugerir_armado: 'Sugirió un armado',
    crear_cotizacion: 'Creó cotización',
};
const dateTime = (value?: string) =>
    value
        ? new Intl.DateTimeFormat('es-MX', {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(new Date(value))
        : '';
const usd = (value: number) =>
    new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
        maximumFractionDigits: 4,
    }).format(value);

function filter(withQuote: boolean) {
    router.get('/admin/asistente', withQuote ? { con_cotizacion: 1 } : {}, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Asistente IA" />
    <section class="space-y-5 p-4 lg:p-6">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">
                    Conversaciones del asistente
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Lo que pregunta la gente en el sitio y cómo respondió el
                    asistente. Se borran solas a los
                    {{ props.stats.retention_days }} días. Para corregir
                    respuestas, edita la información del asistente en
                    <Link href="/admin/settings" class="underline"
                        >Configuración</Link
                    >.
                </p>
            </div>
            <div class="flex gap-2" role="group" aria-label="Filtro">
                <button
                    type="button"
                    class="rounded-md border px-3 py-1.5 text-sm"
                    :class="{
                        'bg-primary text-primary-foreground':
                            !props.filters.con_cotizacion,
                    }"
                    @click="filter(false)"
                >
                    Todas
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-1.5 text-sm"
                    :class="{
                        'bg-primary text-primary-foreground':
                            props.filters.con_cotizacion,
                    }"
                    @click="filter(true)"
                >
                    Con cotización
                </button>
            </div>
        </header>

        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-lg border p-3">
                <dt class="text-xs text-muted-foreground">
                    Conversaciones ({{ props.stats.retention_days }} días)
                </dt>
                <dd class="text-xl font-semibold">{{ props.stats.total }}</dd>
            </div>
            <div class="rounded-lg border p-3">
                <dt class="text-xs text-muted-foreground">
                    Terminaron en cotización
                </dt>
                <dd class="text-xl font-semibold">
                    {{ props.stats.with_quote }}
                </dd>
            </div>
            <div class="rounded-lg border p-3">
                <dt class="text-xs text-muted-foreground">
                    Gasto de hoy / límite
                </dt>
                <dd class="text-xl font-semibold">
                    {{ usd(props.stats.spent_today) }}
                    <span class="text-sm font-normal text-muted-foreground"
                        >/ {{ usd(props.stats.daily_budget) }}</span
                    >
                </dd>
            </div>
            <div class="rounded-lg border p-3">
                <dt class="text-xs text-muted-foreground">
                    Gasto {{ props.stats.retention_days }} días ·
                    {{ props.stats.model }}
                </dt>
                <dd class="text-xl font-semibold">
                    {{ usd(props.stats.cost_month) }}
                </dd>
            </div>
        </dl>

        <p
            v-if="!props.conversations.data.length"
            class="rounded-lg border p-6 text-center text-sm text-muted-foreground"
        >
            Todavía no hay conversaciones.
        </p>

        <ul class="space-y-2">
            <li
                v-for="conversation in props.conversations.data"
                :key="conversation.id"
            >
                <details class="group rounded-lg border">
                    <summary
                        class="flex cursor-pointer flex-wrap items-center gap-x-4 gap-y-1 p-3"
                    >
                        <span class="min-w-0 flex-1 truncate font-medium">{{
                            conversation.preview || '(sin mensajes)'
                        }}</span>
                        <span class="text-xs text-muted-foreground">{{
                            dateTime(conversation.updated_at)
                        }}</span>
                        <span class="text-xs text-muted-foreground"
                            >{{ conversation.message_count }} mensajes ·
                            {{ usd(conversation.cost) }}</span
                        >
                        <Link
                            v-if="conversation.quote"
                            :href="`/admin/quotes/${conversation.quote.id}/edit`"
                            class="rounded bg-primary px-2 py-0.5 text-xs text-primary-foreground"
                            @click.stop
                            >{{ conversation.quote.folio }}</Link
                        >
                    </summary>
                    <ol class="space-y-2 border-t p-3">
                        <li
                            v-for="(message, index) in conversation.messages"
                            :key="index"
                            class="max-w-3xl rounded-md p-2.5 text-sm whitespace-pre-line"
                            :class="
                                message.role === 'user'
                                    ? 'ml-auto bg-primary/10'
                                    : 'bg-muted'
                            "
                        >
                            <p
                                class="mb-1 text-xs font-medium text-muted-foreground"
                            >
                                {{
                                    message.role === 'user'
                                        ? 'Cliente'
                                        : 'Asistente'
                                }}
                                · {{ dateTime(message.at) }}
                                <template v-if="message.tools?.length">
                                    ·
                                    {{
                                        message.tools
                                            .map((t) => toolLabels[t] ?? t)
                                            .join(', ')
                                    }}
                                </template>
                                <template v-if="message.quote">
                                    · Folio {{ message.quote }}</template
                                >
                            </p>
                            {{ message.text }}
                        </li>
                    </ol>
                </details>
            </li>
        </ul>

        <nav
            v-if="props.conversations.last_page > 1"
            class="flex flex-wrap gap-1"
            aria-label="Páginas"
        >
            <template
                v-for="link in props.conversations.links"
                :key="link.label"
            >
                <Link
                    v-if="link.url"
                    :href="link.url"
                    class="rounded border px-3 py-1 text-sm"
                    :class="{
                        'bg-primary text-primary-foreground': link.active,
                    }"
                    preserve-scroll
                    ><span v-html="link.label"
                /></Link>
            </template>
        </nav>
    </section>
</template>
