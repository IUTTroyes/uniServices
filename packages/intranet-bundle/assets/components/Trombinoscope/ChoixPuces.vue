<script setup>
defineProps({
  libelle: { type: String, required: true },
  options: { type: Array, required: true },
  modelValue: { type: [Number, String], default: null },
  tous: { type: String, default: 'Tous' },
});

defineEmits(['update:modelValue']);
</script>

<template>
  <div role="group" :aria-label="libelle" class="flex items-center gap-2 min-w-0">
    <span class="w-20 shrink-0 text-xs font-semibold text-gray-600">{{ libelle }}</span>
    <div class="flex gap-1.5 overflow-x-auto p-0.5">
      <button
        v-for="option in [...options, { id: null, libelle: tous }]"
        :key="option.id ?? 'tous'"
        type="button"
        :aria-pressed="modelValue === option.id"
        :class="[
          'shrink-0 whitespace-nowrap rounded-lg border px-3 py-1.5 text-xs cursor-pointer',
          modelValue === option.id
            ? 'border-primary-500 bg-primary-50 text-primary-800 font-bold'
            : 'border-gray-200 bg-white text-gray-700 hover:border-gray-400',
        ]"
        @click="$emit('update:modelValue', option.id)"
      >
        {{ option.libelle }}
      </button>
    </div>
  </div>
</template>
