<script setup lang="ts">
import { useModalHost } from '@/composables/useModal';
import ModalLayer from './ModalLayer.vue';

const { stack, topEntry, requestClose, forget } = useModalHost();
</script>

<template>
    <ModalLayer
        v-for="(entry, index) in stack"
        :key="entry.id"
        :entry="entry"
        :index="index"
        :active="entry === topEntry"
        @dismiss="requestClose(entry)"
        @left="forget(entry)"
    />
</template>
