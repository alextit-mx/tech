<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { useModal, useModalEntry } from '@/composables/useModal';
import type { AlertButton, AlertOptions } from '@/portal/alert';

const props = defineProps<{
    buttons: NonNullable<AlertOptions['buttons']>;
    duration?: number;
    facts?: AlertOptions['facts'];
    select: (id: string) => void;
}>();
const { entry, footer, complete } = useModalEntry();
const { requestClose } = useModal();
const working = ref(false);
const timed = ref(!!props.duration);
let timer: ReturnType<typeof setTimeout>;

async function choose(button: AlertButton) {
    if (!entry || working.value) return;
    clearTimeout(timer);
    timed.value = false;
    if (button.keepOpen) {
        working.value = true;
        try {
            await button.run?.();
        } finally {
            working.value = false;
        }
        return;
    }
    props.select(button.id);
    complete();
    await button.run?.();
}

if (entry) entry.submit = () => void choose(props.buttons[0]);
onMounted(() => {
    if (props.duration && entry)
        timer = setTimeout(() => requestClose(entry), props.duration);
});
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <dl v-if="facts?.length" class="portal-alert-facts">
        <div
            v-for="fact in facts"
            :key="fact.label"
            :data-prominent="fact.prominent || undefined"
        >
            <dt>{{ fact.label }}</dt>
            <dd>{{ fact.value }}</dd>
        </div>
    </dl>
    <Teleport v-if="footer" :to="'#' + footer" defer>
        <div class="portal-alert-actions">
            <template v-for="(button, index) in buttons" :key="button?.id">
                <Button
                    v-if="button"
                    type="button"
                    :variant="index === 0 ? 'default' : 'outline'"
                    :class="{ 'portal-primary': index === 0 }"
                    :aria-keyshortcuts="index === 0 ? 'Enter' : undefined"
                    :disabled="working"
                    @click="choose(button)"
                    >{{ button.label }}</Button
                >
            </template>
        </div>
        <div
            v-if="timed"
            class="portal-alert-timer"
            aria-hidden="true"
            :style="{ animationDuration: duration + 'ms' }"
        />
    </Teleport>
</template>
