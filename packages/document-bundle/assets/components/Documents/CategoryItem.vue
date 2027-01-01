<template>
  <div>
    <div
      :class="[
        'flex items-center rounded-md text-sm font-medium transition-colors',
        selectedCategory === category.id
          ? 'bg-primary-50 dark:bg-primary-950 text-primary-700 dark:text-primary-200 border border-primary-200 dark:border-primary-800'
          : 'text-surface-700 dark:text-surface-200 hover:bg-surface-100 dark:hover:bg-surface-800'
      ]"
    >
      <button
        type="button"
        class="flex flex-1 min-w-0 items-center gap-2 px-3 py-2"
        :aria-current="selectedCategory === category.id ? 'true' : undefined"
        @click="selectCategory"
      >
        <CategorieIcone :icon="category.icon" :color="category.color" />
        <span class="flex-1 text-left truncate">{{ category.name }}</span>
        <span class="text-xs bg-surface-100 dark:bg-surface-800 text-surface-600 dark:text-surface-300 px-2 py-1 rounded-full">
          {{ category.documentCount }}
        </span>
      </button>
      <button
        v-if="category.children && category.children.length > 0"
        type="button"
        class="mr-1 p-2 rounded hover:bg-surface-200 dark:hover:bg-surface-700"
        :aria-label="`Sous-catégories de ${category.name}`"
        :aria-expanded="expanded"
        @click="toggleExpanded"
      >
        <i :class="['pi text-xs', expanded ? 'pi-chevron-down' : 'pi-chevron-right']" aria-hidden="true" />
      </button>
    </div>

    <div
      v-if="expanded && category.children"
      class="ml-4 mt-1 space-y-1"
    >
      <CategoryItem
        v-for="child in category.children"
        :key="child.id"
        :category="child"
        :selected-category="selectedCategory"
        @select="$emit('select', $event)"
      />
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import type { Category } from '@types';
import CategorieIcone from './CategorieIcone.vue';

interface Props {
  category: Category;
  selectedCategory: string | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
  select: [categoryId: string];
}>();

const expanded = ref(false);

const toggleExpanded = () => {
  expanded.value = !expanded.value;
};

const selectCategory = () => {
  emit('select', props.category.id);
};
</script>
