<script setup>
const props = defineProps({
  libelle: { type: String, required: true },
  options: { type: Array, required: true },
  // Tableau en sélection multiple ; « Tous » le vide.
  modelValue: { type: [Number, String, Array], default: null },
  multiple: { type: Boolean, default: false },
  tous: { type: String, default: 'Tous' },
});

const emit = defineEmits(['update:modelValue']);

const estChoisi = (id) => {
  if (!props.multiple) return props.modelValue === id;
  return id === null ? !props.modelValue?.length : Boolean(props.modelValue?.includes(id));
};

const choisir = (id) => {
  if (!props.multiple) return emit('update:modelValue', id);
  const actuels = props.modelValue ?? [];
  if (id === null) return emit('update:modelValue', []);
  return emit('update:modelValue', actuels.includes(id) ? actuels.filter((v) => v !== id) : [...actuels, id]);
};
</script>

<template>
  <div role="group" :aria-label="libelle" class="flex items-center gap-2 min-w-0">
    <span class="w-20 shrink-0 text-xs font-semibold text-gray-600">{{ libelle }}</span>
    <div class="flex gap-1.5 overflow-x-auto p-0.5">
      <button
        v-for="option in [...options, { id: null, libelle: tous }]"
        :key="option.id ?? 'tous'"
        type="button"
        :aria-pressed="estChoisi(option.id)"
        :class="[
          'shrink-0 whitespace-nowrap rounded-lg border px-3 py-1.5 text-xs cursor-pointer',
          estChoisi(option.id)
            ? 'border-primary-500 bg-primary-50 text-primary-800 font-bold'
            : 'border-gray-200 bg-white text-gray-700 hover:border-gray-400',
        ]"
        @click="choisir(option.id)"
      >
        {{ option.libelle }}
      </button>
    </div>
  </div>
</template>
