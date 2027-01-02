<script setup lang="ts">
import { nextTick, computed, useId } from 'vue';
import FormValidator from './FormValidator.vue';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';
import ToggleSwitch from 'primevue/toggleswitch';
import Checkbox from 'primevue/checkbox';
import AutoComplete from 'primevue/autocomplete';
import InputNumber from 'primevue/inputnumber';
import Select from 'primevue/select';
import MultiSelect from 'primevue/multiselect';
import DatePicker from 'primevue/datepicker';
import Textarea from 'primevue/textarea';
import RadioButton from 'primevue/radiobutton';
import FileUpload from 'primevue/fileupload';
import AddressAutocomplete from './AddressAutocomplete.vue';
import { validationRules } from '../../utils/formValidation';

const props = defineProps({
  modelValue: {
    type: [String, Number, Boolean, Array, Object],
    default: null
  },
  value: {
    type: [String, Number, Boolean, Object],
    default: null
  },
  rules: {
    type: [Array, Object, String],
    default: null
  },
  validateOnInput: {
    type: Boolean,
    default: false
  },
  validateOnBlur: {
    type: Boolean,
    default: true
  },
  name: {
    type: String,
    default: ''
  },
  label: {
    type: String,
    default: ''
  },
  placeholder: {
    type: String,
    default: ''
  },
  type: {
    type: String,
    default: 'text'
  },
  inputClass: {
    type: String,
    default: 'w-full'
  },
  helpText: {
    type: String,
    default: ''
  },
  feedback: {
    type: Boolean,
    default: false
  },
  toggleMask: {
    type: Boolean,
    default: true
  },
  options : {
    type: Array,
    default: () => []
  },
  optionDisabled: {
    type: [String, Function],
    default: undefined
  },
  step: {
    type: [Number, String],
    default: undefined
  },
  filter: {
    type: Boolean,
    default: false
  },
  inputId: {
    type: String,
    default: null
  },
  min: {
    type: [Number, String],
    default: null
  },
  max: {
    type: [Number, String],
    default: null
  },
  minfractiondigits: {
    type: Number,
    default: null
  },
  maxfractiondigits: {
    type: Number,
    default: null
  },
  disabled: {
    type: Boolean,
    default: false
  },
  selectionMode: {
    type: String,
    default: 'single' // or 'range', 'multiple'
  },
  manualInput: {
    type: Boolean,
    default: false
  },
  minDate: {
    type: Date,
    default: null
  },
  maxDate: {
    type: Date,
    default: null
  },
  showClear: {
    type: Boolean,
    default: false
  },
  multiple: {
    type: Boolean,
    default: false
  },
  accept: {
    type: String,
    default: '*'
  },
  auto: {
    type: Boolean,
    default: false
  },
  maxFileSize: {
    type: Number,
    default: null
  },
  chooseLabel: {
    type: String,
    default: 'Choisir'
  },
  uploadLabel: {
    type: String,
    default: 'Uploader'
  },
  cancelLabel: {
    type: String,
    default: 'Annuler'
  },
  mode: {
    type: String,
    default: 'basic'
  },
  country: {
    type: String,
    default: 'fr'
  },
  // Attributs transmis au champ lui-même (aria-label, autocomplete, spellcheck…) ; les attributs
  // non déclarés restent sur le conteneur, comme auparavant (class, écouteurs natifs).
  inputAttrs: {
    type: Object,
    default: () => ({})
  },
  // Affichage des valeurs d'une liste multiple : 'comma' (défaut PrimeVue) ou 'chip'.
  display: {
    type: String,
    default: 'comma'
  },
  rows: {
    type: [Number, String],
    default: undefined
  },
  // Supprime la marge basse du conteneur (champ dans un tableau, une ligne de formulaire…).
  compact: {
    type: Boolean,
    default: false
  },
  // Type autocomplete : propositions, propriété affichée et sélection imposée.
  suggestions: {
    type: Array,
    default: () => []
  },
  // Propriété affichée ou fonction (suggestion) => libellé, comme optionLabel de PrimeVue.
  suggestionLabel: {
    type: [String, Function],
    default: undefined
  },
  forceSelection: {
    type: Boolean,
    default: false
  },

});

const emit = defineEmits<{
  (e: 'update:modelValue', value: any): void;
  (e: 'blur', event?: Event): void;
  (e: 'validation', result: any): void;
  (e: 'complete', event: any): void;
}>();

const updateValue = (eventOrValue: any) => {
  const value =
      eventOrValue && typeof eventOrValue === 'object' && 'target' in eventOrValue
          ? eventOrValue.target.value
          : eventOrValue;
  emit('update:modelValue', value);
};

const updateModelValue = (value: any) => {
  // utilisé par InputNumber/Select qui émettent la valeur directement
  updateValue(value);
};

const handleBlur = (event?: Event) => {
  emit('blur', event);
};

const onValidation = (result) => {
  emit('validation', result);
};

// Wrapper utilisé dans le template pour attendre que le modelValue soit mis à jour
const onBlurModelValue = async (event: Event, handleBlurFn: Function) => {
  await nextTick();
  handleBlurFn(event);
  if (event?.type === 'blur') emit('blur', event);
};

// La validation du slot (FormValidator) et l'événement blur du composant, pour le parent (@blur).
const relayBlur = (event: Event, handleBlurFn: Function) => {
  handleBlurFn(event);
  emit('blur', event);
};
// Un <label for> ne nomme pas les listes PrimeVue : elles sont reliées par aria-labelledby.
const labelId = `libelle-${useId()}`;
const nommeParLibelle = computed(() => (props.label && !props.inputAttrs['aria-label'] ? labelId : undefined));

const isRequired = computed(() => {
  if (!props.rules) return false;
  if (props.rules === 'required' || props.rules === validationRules.required) return true;
  if (Array.isArray(props.rules)) {
    return props.rules.some(r => r === 'required' || r === validationRules.required || (r && r.message === validationRules.required.message));
  }
  return false;
});
</script>

<template>
  <div class="validated-input" :class="{ 'validated-input--compact': compact }">
    <label v-if="label && !['toggle', 'checkbox'].includes(type)" :id="labelId" :for="name" class="q-label">
      {{ label }}
      <span v-if="isRequired" class="text-red-600 dark:text-red-400 ml-0.5" title="Champ obligatoire">*</span>
    </label>
    <FormValidator
        :model-value="modelValue"
        :rules="rules"
        :validate-on-input="validateOnInput"
        :validate-on-blur="validateOnBlur"
        :name="name"
        @validation="onValidation"
    >
      <template #default="{ handleBlur, showError }">
        <InputText
            v-if="['text', 'email', 'native-date', 'datetime-local'].includes(type)"
            :id="name"
            :name="name"
            :value="modelValue"
            :placeholder="placeholder"
            :type="type === 'native-date' ? 'date' : type"
            :step="step"
            :disabled="disabled"
            :class="[inputClass, { 'p-invalid': showError }]"
            v-bind="inputAttrs"
            @input="updateValue"
            @blur="e => relayBlur(e, handleBlur)"
        />

        <InputNumber
            v-if="type === 'number'"
            :input-id="inputId || name"
            :name="name"
            :placeholder="placeholder"
            :modelValue="modelValue"
            :class="[inputClass]"
            @update:modelValue="updateModelValue"
            @blur="e => onBlurModelValue(e, handleBlur)"
            :min="min"
            :max="max"
            :min-fraction-digits="minfractiondigits"
            :max-fraction-digits="maxfractiondigits"
            :invalid="showError"
            :disabled="disabled"
            v-bind="inputAttrs"
        />

        <Password
            v-else-if="type === 'password'"
            :inputId="name"
            :name="name"
            :placeholder="placeholder"
            :class="[inputClass, { 'p-invalid': showError }, 'pwd']"
            :feedback="feedback"
            :toggleMask="toggleMask"
            :modelValue="modelValue"
            :disabled="disabled"
            :inputProps="inputAttrs"
            @input="updateValue"
            @blur="e => relayBlur(e, handleBlur)"
        />

        <Select
            v-else-if="type === 'select'"
            :show-clear="showClear"
            :aria-labelledby="nommeParLibelle"
            :name="name"
            :options="options"
            :modelValue="modelValue"
            :placeholder="placeholder"
            :class="[inputClass, { 'p-invalid': showError }]"
            optionLabel="label"
            optionValue="value"
            :option-disabled="optionDisabled"
            :input-id="name"
            @update:modelValue="updateModelValue"
            @blur="e => onBlurModelValue(e, handleBlur)"
            :filter="filter"
            :disabled="disabled"
            v-bind="inputAttrs"
        />

        <MultiSelect
            v-else-if="type === 'multiselect'"
            :show-clear="showClear"
            :input-id="name"
            :aria-labelledby="nommeParLibelle"
            :name="name"
            :options="options"
            :modelValue="modelValue"
            :placeholder="placeholder"
            :class="[inputClass, { 'p-invalid': showError }]"
            optionLabel="label"
            optionValue="value"
            :display="display"
            :disabled="disabled"
            @update:modelValue="updateModelValue"
            @blur="e => onBlurModelValue(e, handleBlur)"
            :filter="filter"
            v-bind="inputAttrs"
        />

        <DatePicker
          v-else-if="type === 'date'"
          showIcon
          iconDisplay="input"
          fluid
          :showButtonBar="true"
          :input-id="name"
          :name="name"
          :modelValue="modelValue"
          :placeholder="placeholder"
          :class="[inputClass, { 'p-invalid': showError }]"
          @update:modelValue="updateModelValue"
          dateFormat="dd/mm/yy"
          @blur="e => onBlurModelValue(e, handleBlur)"
          :selectionMode="selectionMode"
          :manualInput="manualInput"
          :minDate="minDate"
          :maxDate="maxDate"
          :disabled="disabled"
          v-bind="inputAttrs"
        />

        <Textarea
          v-else-if="type === 'textarea'"
          :id="name"
          :name="name"
          :value="modelValue"
          :placeholder="placeholder"
          :class="[inputClass, { 'p-invalid': showError }]"
          @input="updateValue"
          @blur="e => relayBlur(e, handleBlur)"
          :disabled="disabled"
          :rows="rows"
          v-bind="inputAttrs"
        />

        <div v-else-if="type === 'toggle'" class="flex items-center gap-3">
          <ToggleSwitch
              :input-id="name"
              :name="name"
              :modelValue="!!modelValue"
              :disabled="disabled"
              :invalid="showError"
              v-bind="inputAttrs"
              @update:modelValue="updateModelValue"
              @blur="e => onBlurModelValue(e, handleBlur)"
          />
          <label v-if="label" :for="name" class="cursor-pointer">
            {{ label }}
            <span v-if="isRequired" class="text-red-600 dark:text-red-400 ml-0.5" title="Champ obligatoire">*</span>
          </label>
        </div>

        <div v-else-if="type === 'checkbox'" class="flex items-center gap-2">
          <Checkbox
              :input-id="name"
              :name="name"
              :modelValue="!!modelValue"
              binary
              :disabled="disabled"
              :invalid="showError"
              v-bind="inputAttrs"
              @update:modelValue="updateModelValue"
              @change="e => onBlurModelValue(e, handleBlur)"
          />
          <label v-if="label" :for="name" class="cursor-pointer">
            {{ label }}
            <span v-if="isRequired" class="text-red-600 dark:text-red-400 ml-0.5" title="Champ obligatoire">*</span>
          </label>
        </div>

        <div v-else-if="type === 'checkbox-group'" class="flex flex-col gap-2">
          <div
              v-for="option in options"
              :key="option.value"
              class="flex items-center gap-2"
          >
            <Checkbox
                :inputId="`${name}-${option.value}`"
                :name="name"
                :modelValue="Array.isArray(modelValue) ? modelValue : []"
                :value="option.value"
                :disabled="disabled || !!option.disabled"
                :invalid="showError"
                @update:modelValue="updateModelValue"
                @change="e => onBlurModelValue(e, handleBlur)"
            />
            <label :for="`${name}-${option.value}`" class="cursor-pointer">
              {{ option.label }}
            </label>
          </div>
        </div>

        <AutoComplete
            v-else-if="type === 'autocomplete'"
            :input-id="name"
            :name="name"
            :modelValue="modelValue"
            :suggestions="suggestions"
            :optionLabel="suggestionLabel"
            :multiple="multiple"
            :forceSelection="forceSelection"
            :placeholder="placeholder"
            :disabled="disabled"
            :invalid="showError"
            :class="inputClass"
            :inputClass="inputClass"
            v-bind="inputAttrs"
            @update:modelValue="updateModelValue"
            @complete="e => emit('complete', e)"
            @blur="e => onBlurModelValue(e, handleBlur)"
        />

        <div v-else-if="type === 'radio'">
          <div
              v-for="option in options"
              :key="option.value"
              class="flex items-center gap-2"
          >
            <RadioButton
                :inputId="`${name}-${option.value}`"
                :name="name"
                :modelValue="modelValue"
                :value="option.value"
                :class="[inputClass, { 'p-invalid': showError }]"
                @update:modelValue="updateModelValue"
                @change="e => onBlurModelValue(e, handleBlur)"
            />
            <label :for="`${name}-${option.value}`" class="cursor-pointer">
              {{ option.label }}
            </label>
          </div>
        </div>

        <AddressAutocomplete
            v-else-if="type === 'address'"
            :modelValue="modelValue"
            :placeholder="placeholder"
            :inputClass="[inputClass, { 'p-invalid': showError }].join(' ')"
            :country="country"
            :showError="showError"
            :disabled="disabled"
            @update:modelValue="updateModelValue"
            @blur="e => relayBlur(e, handleBlur)"
            class="w-full"
        />

        <FileUpload
            v-else-if="type === 'file'"
            :id="name"
            :name="name"
            :mode="mode"
            :multiple="multiple"
            :accept="accept"
            :maxFileSize="maxFileSize"
            :auto="false"
            choose-label="Choisir"
            upload-label="Uploader"
            cancel-label="Annuler"
            @select="e => {
              const files = multiple ? e.files : e.files[0];
              updateValue(files);
            }"
            @clear="() => updateValue(null)"
            :class="[inputClass,{'p-invalid':showError}]"
        />

        <small v-if="helpText && !showError" class="text-sm text-muted-color mt-1">{{ helpText }}</small>
      </template>
    </FormValidator>
  </div>
</template>

<style scoped>
.validated-input {
  margin-bottom: 1rem;
}

.validated-input--compact {
  margin-bottom: 0;
}
</style>
