<template>
  <IconField>
    <InputIcon class="pi pi-search" aria-hidden="true" />
    <InputText
      v-model="searchQuery"
      type="search"
      placeholder="Rechercher…"
      aria-label="Rechercher des documents"
      class="w-full [&::-webkit-search-cancel-button]:appearance-none"
      @input="handleSearch"
      @keydown.esc="clearSearch"
    />
    <InputIcon v-if="searchQuery">
      <button type="button" aria-label="Effacer la recherche" class="pi pi-times cursor-pointer text-muted-color hover:text-color" @click="clearSearch" />
    </InputIcon>
  </IconField>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';

interface Props {
  modelValue: string;
}

const props = defineProps<Props>();

const emit = defineEmits<{
  'update:modelValue': [value: string];
  search: [query: string];
}>();

const searchQuery = ref(props.modelValue);

watch(() => props.modelValue, (newValue) => {
  searchQuery.value = newValue;
});

const handleSearch = () => {
  emit('update:modelValue', searchQuery.value);
  emit('search', searchQuery.value);
};

const clearSearch = () => {
  searchQuery.value = '';
  emit('update:modelValue', '');
  emit('search', '');
};
</script>
