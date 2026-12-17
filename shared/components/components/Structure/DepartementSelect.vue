<script setup lang="ts">
import { computed, onMounted, ref, watch, type PropType } from 'vue';
import Select from 'primevue/select';
import { getAllDepartementsService } from '@requests';
import { useEtablissementStore, useUsersStore } from '@stores';

export interface DepartementSelectItem {
  id: number | string;
  libelle?: string;
  sigle?: string;
  couleur?: string | null;
  [key: string]: any;
}

export interface DepartementSelectOption {
  label: string;
  value: string | number | Record<string, any> | null;
  couleur: string;
  disabled?: boolean;
  isSpecial?: boolean;
  departement?: DepartementSelectItem;
}

export interface DepartementSelectExtraOption {
  label: string;
  value: string | number | null;
  couleur?: string | null;
  disabled?: boolean;
}

const DEFAULT_DEPT_COLOR = '#3b82f6';
const DEFAULT_SPECIAL_COLOR = '#64748b';

function normalizeColor(color?: string | null, fallback = DEFAULT_DEPT_COLOR): string {
  if (!color || typeof color !== 'string') return fallback;
  const trimmed = color.trim();
  if (!trimmed) return fallback;
  if (/^[0-9a-fA-F]{3,8}$/.test(trimmed)) return `#${trimmed}`;
  return trimmed;
}

const props = defineProps({
  modelValue: {
    type: [String, Number, Object] as PropType<string | number | Record<string, any> | null>,
    default: null,
  },
  /** Liste fournie par le parent ; si absente (null), le composant charge les départements automatiquement. */
  departements: {
    type: Array as PropType<DepartementSelectItem[] | null>,
    default: null,
  },
  /** Source utilisée lors du chargement automatique (quand `departements` est null). */
  source: {
    type: String as PropType<'all' | 'user' | 'administration'>,
    default: 'all',
  },
  optionValue: {
    type: String as PropType<'id' | 'iri' | 'object'>,
    default: 'id',
  },
  placeholder: {
    type: String,
    default: 'Sélectionner un département',
  },
  showClear: {
    type: Boolean,
    default: false,
  },
  filter: {
    type: Boolean,
    default: false,
  },
  filterPlaceholder: {
    type: String,
    default: 'Rechercher un département...',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  loading: {
    type: Boolean,
    default: false,
  },
  invalid: {
    type: Boolean,
    default: false,
  },
  size: {
    type: String as PropType<'small' | 'large' | undefined>,
    default: undefined,
  },
  inputId: {
    type: String,
    default: undefined,
  },
  name: {
    type: String,
    default: undefined,
  },
  ariaLabel: {
    type: String,
    default: undefined,
  },
  emptyMessage: {
    type: String,
    default: 'Aucun département disponible',
  },
  includeAll: {
    type: Boolean,
    default: false,
  },
  allLabel: {
    type: String,
    default: 'Tous les départements',
  },
  allValue: {
    type: [String, Number] as PropType<string | number>,
    default: 'all',
  },
  allColor: {
    type: String,
    default: DEFAULT_SPECIAL_COLOR,
  },
  includeGlobal: {
    type: Boolean,
    default: false,
  },
  globalLabel: {
    type: String,
    default: undefined,
  },
  globalValue: {
    type: [String, Number, Object] as PropType<string | number | null>,
    default: null,
  },
  globalColor: {
    type: String,
    default: DEFAULT_SPECIAL_COLOR,
  },
  extraOptions: {
    type: Array as PropType<DepartementSelectExtraOption[]>,
    default: () => [],
  },
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: any): void;
  (e: 'change', event: any): void;
  (e: 'blur', event: Event): void;
  (e: 'loaded', departements: DepartementSelectItem[]): void;
}>();

const loadedDepartements = ref<DepartementSelectItem[]>([]);
const internalLoading = ref(false);

const getUsersStoreSafe = () => {
  try {
    return useUsersStore();
  } catch {
    return null;
  }
};

const getEtablissementStoreSafe = () => {
  try {
    return useEtablissementStore();
  } catch {
    return null;
  }
};

const resolvedDepartements = computed<DepartementSelectItem[]>(() => {
  if (Array.isArray(props.departements)) {
    return props.departements;
  }
  if (props.source === 'user') {
    const userStore = getUsersStoreSafe();
    return Array.isArray(userStore?.departements) ? userStore.departements : [];
  }
  return loadedDepartements.value;
});

const resolvedGlobalLabel = computed(() => {
  if (props.globalLabel) return props.globalLabel;
  const store = getEtablissementStoreSafe();
  const raw = store?.etablissement;
  const etab = Array.isArray(raw) ? raw[0] : raw;
  const libelle = etab?.libelle || etab?.sigle || 'Établissement';
  return `${libelle} (tous départements)`;
});

const resolveDepartementValue = (dept: DepartementSelectItem) => {
  if (props.optionValue === 'object') return dept;
  if (props.optionValue === 'iri') return dept['@id'] || `/api/structure_departements/${dept.id}`;
  return dept.id;
};

const selectOptions = computed<DepartementSelectOption[]>(() => {
  const options: DepartementSelectOption[] = [];

  if (props.includeAll) {
    options.push({
      label: props.allLabel,
      value: props.allValue,
      couleur: normalizeColor(props.allColor, DEFAULT_SPECIAL_COLOR),
      isSpecial: true,
    });
  }

  if (props.includeGlobal) {
    options.push({
      label: resolvedGlobalLabel.value,
      value: props.globalValue,
      couleur: normalizeColor(props.globalColor, DEFAULT_SPECIAL_COLOR),
      isSpecial: true,
    });
  }

  for (const extra of props.extraOptions) {
    options.push({
      label: extra.label,
      value: extra.value,
      couleur: normalizeColor(extra.couleur, DEFAULT_SPECIAL_COLOR),
      disabled: extra.disabled,
      isSpecial: true,
    });
  }

  for (const dept of resolvedDepartements.value) {
    if (!dept) continue;
    options.push({
      label: dept.libelle || dept.sigle || `Département ${dept.id}`,
      value: resolveDepartementValue(dept),
      couleur: normalizeColor(dept.couleur, DEFAULT_DEPT_COLOR),
      isSpecial: false,
      departement: dept,
    });
  }

  return options;
});

const hasNullOption = computed(() => selectOptions.value.some((opt) => opt.value === null));

const findSelectedOption = (val: any): DepartementSelectOption | null => {
  if (val === undefined) return null;
  if (val === null && !hasNullOption.value) return null;

  const matched = selectOptions.value.find((opt) => {
    if (
      props.optionValue === 'object' &&
      opt.value &&
      typeof opt.value === 'object' &&
      val &&
      typeof val === 'object'
    ) {
      return (opt.value as any).id === val.id;
    }
    return opt.value === val;
  });

  if (matched) return matched;

  if (val !== null) {
    if (typeof val === 'object') {
      return {
        label: val.libelle || val.sigle || (val.id ? `Département ${val.id}` : ''),
        value: val,
        couleur: normalizeColor(val.couleur, DEFAULT_DEPT_COLOR),
        isSpecial: false,
      };
    }
    return {
      label: `Département ${val}`,
      value: val,
      couleur: DEFAULT_DEPT_COLOR,
      isSpecial: false,
    };
  }

  return null;
};

const isLoading = computed(() => props.loading || internalLoading.value);

const loadDepartements = async () => {
  if (props.source === 'user') {
    const userStore = getUsersStoreSafe();
    const list = Array.isArray(userStore?.departements) ? userStore.departements : [];
    emit('loaded', list);
    return;
  }

  internalLoading.value = true;
  try {
    const scope = props.source === 'administration' ? '/administration' : '';
    const list = await getAllDepartementsService(scope);
    if (Array.isArray(list) && list.length > 0) {
      loadedDepartements.value = list;
    } else {
      const userStore = getUsersStoreSafe();
      loadedDepartements.value = Array.isArray(userStore?.departements) ? userStore.departements : [];
    }
    emit('loaded', loadedDepartements.value);
  } catch (error) {
    console.warn('Impossible de charger les départements, repli sur le store utilisateur :', error);
    const userStore = getUsersStoreSafe();
    loadedDepartements.value = Array.isArray(userStore?.departements) ? userStore.departements : [];
    emit('loaded', loadedDepartements.value);
  } finally {
    internalLoading.value = false;
  }
};

onMounted(async () => {
  if (props.includeGlobal && !props.globalLabel) {
    const etabStore = getEtablissementStoreSafe();
    if (etabStore && !etabStore.etablissement && typeof etabStore.getEtablissement === 'function') {
      etabStore.getEtablissement();
    }
  }

  if (props.departements === null) {
    await loadDepartements();
  }
});

watch(
  () => props.source,
  async () => {
    if (props.departements === null) {
      await loadDepartements();
    }
  }
);

const onUpdateModelValue = (value: any) => {
  emit('update:modelValue', value);
};

const onChange = (event: any) => {
  emit('change', event);
};

const onBlur = (event: Event) => {
  emit('blur', event);
};
</script>

<template>
  <Select
    :model-value="modelValue"
    :options="selectOptions"
    option-label="label"
    option-value="value"
    option-disabled="disabled"
    :placeholder="placeholder"
    :show-clear="showClear"
    :filter="filter"
    :filter-placeholder="filterPlaceholder"
    :disabled="disabled"
    :loading="isLoading"
    :invalid="invalid"
    :size="size"
    :input-id="inputId"
    :name="name"
    :aria-label="ariaLabel"
    :empty-message="emptyMessage"
    @update:model-value="onUpdateModelValue"
    @change="onChange"
    @blur="onBlur"
  >
    <template #value="slotProps">
      <div v-if="findSelectedOption(modelValue)" class="flex items-center gap-2 min-w-0">
        <span
          class="w-2.5 h-2.5 rounded-full shrink-0"
          :style="{ backgroundColor: findSelectedOption(modelValue)!.couleur }"
        />
        <span
          class="truncate text-sm"
          :class="findSelectedOption(modelValue)!.isSpecial
            ? 'font-semibold text-slate-700 dark:text-slate-300'
            : 'font-semibold'"
        >
          {{ findSelectedOption(modelValue)!.label }}
        </span>
      </div>
      <span v-else class="text-sm text-surface-500 dark:text-surface-400">
        {{ slotProps.placeholder || placeholder }}
      </span>
    </template>

    <template #option="slotProps">
      <div class="flex items-center gap-2 text-sm py-0.5 min-w-0">
        <span
          class="w-2.5 h-2.5 rounded-full shrink-0"
          :style="{ backgroundColor: slotProps.option.couleur }"
        />
        <span
          class="truncate"
          :class="slotProps.option.isSpecial
            ? 'font-medium text-slate-600 dark:text-slate-400'
            : 'font-semibold text-slate-800 dark:text-slate-200'"
        >
          {{ slotProps.option.label }}
        </span>
      </div>
    </template>
  </Select>
</template>
