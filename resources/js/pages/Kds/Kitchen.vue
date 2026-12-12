<script setup lang="ts">
import KdsStationBoard from '@/components/kds/KdsStationBoard.vue';
import type { KdsOrder, KdsPermissions } from '@/types/pos';

defineProps<{
    station: string;
    orders: KdsOrder[];
    permissions?: KdsPermissions;
}>();
</script>

<template>
    <KdsStationBoard
        :station="station"
        :orders="orders"
        :permissions="permissions"
    />
</template>
