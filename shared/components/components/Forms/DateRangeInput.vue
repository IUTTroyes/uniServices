<script setup>
import { computed, watch } from 'vue';
import ValidatedInput from './ValidatedInput.vue';
import { validationRules } from '../../utils/formValidation';
import { dateRangeError, dateToIso, isoToDate } from '../../utils/dateRange';

const props = defineProps({
  // Dates au format 'AAAA-MM-JJ' (v-model:start et v-model:end).
  start: { type: String, default: '' },
  end: { type: String, default: '' },
  name: { type: String, required: true },
  startLabel: { type: String, default: 'Date de début' },
  endLabel: { type: String, default: 'Date de fin' },
  required: { type: Boolean, default: false },
  allowSameDay: { type: Boolean, default: false },
  // Bornes facultatives, même format.
  min: { type: String, default: '' },
  max: { type: String, default: '' },
  compact: { type: Boolean, default: false },
});

const emit = defineEmits(['update:start', 'update:end', 'validation']);

const startDate = computed(() => isoToDate(props.start));
const endDate = computed(() => isoToDate(props.end));
const minDate = computed(() => isoToDate(props.min));
const maxDate = computed(() => isoToDate(props.max));
const endMinDate = computed(() => {
  if (!props.start || (props.min && props.min > props.start)) return minDate.value;
  const date = isoToDate(props.start);
  if (!props.allowSameDay) date.setDate(date.getDate() + 1);
  return date;
});

const rules = computed(() => (props.required ? validationRules.required : []));
const error = computed(() => dateRangeError(props));
// Les champs vides sont signalés par chaque saisie : ici, seulement les incohérences.
const displayedError = computed(() => dateRangeError({ ...props, required: false }));

watch(error, (message) => emit('validation', { isValid: !message, errorMessage: message }), { immediate: true });
</script>

<template>
  <div class="flex flex-col gap-1">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <ValidatedInput
        :model-value="startDate"
        :name="`${name}-start`"
        :label="startLabel"
        type="date"
        placeholder="jj/mm/aaaa"
        :min-date="minDate || undefined"
        :max-date="maxDate || undefined"
        :rules="rules"
        :compact="compact"
        @update:model-value="(date) => emit('update:start', dateToIso(date))"
      />
      <ValidatedInput
        :model-value="endDate"
        :name="`${name}-end`"
        :label="endLabel"
        type="date"
        placeholder="jj/mm/aaaa"
        :min-date="endMinDate || undefined"
        :max-date="maxDate || undefined"
        :rules="rules"
        :compact="compact"
        @update:model-value="(date) => emit('update:end', dateToIso(date))"
      />
    </div>
    <small v-if="displayedError" role="alert" class="text-red-600 dark:text-red-400">{{ displayedError }}</small>
  </div>
</template>
