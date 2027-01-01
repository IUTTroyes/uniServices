<script setup lang="ts">
import { computed } from 'vue';
import { Kpi } from '@components';

const props = defineProps<{
  data?: {
    totalDocuments?: number;
    totalCategories?: number;
    favoriteCount?: number;
  };
}>();

const stats = computed(() => ({
  totalDocuments: props.data?.totalDocuments ?? 0,
  totalCategories: props.data?.totalCategories ?? 0,
  favoriteCount: props.data?.favoriteCount ?? 0,
}));
</script>

<template>
  <div class="grid grid-cols-3 gap-3">
    <Kpi label="Documents" :value="stats.totalDocuments" icon="pi pi-file" color="blue" to="/documents" />
    <Kpi label="Catégories" :value="stats.totalCategories" icon="pi pi-folder" color="purple" />
    <Kpi label="Favoris" :value="stats.favoriteCount" icon="pi pi-star" color="amber" />
  </div>
</template>
