<template>
  <Dialog
    :visible="visible"
    modal
    header="Ajouter un nouveau document"
    :style="{ width: '50rem' }"
    :breakpoints="{ '960px': '75vw', '641px': '90vw' }"
    @update:visible="$emit('update:visible', $event)"
  >
    <form @submit.prevent="handleSubmit" class="space-y-4 pt-2">
      <!-- Title -->
      <div>
        <ValidatedInput v-model="form.titre" name="document-titre" label="Titre du document" placeholder="ex: Guide de rentrée 2024-2025" :rules="[validationRules.required]" @validation="r => handleValidation('document-titre', r)" />
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <!-- Type -->
        <div>
          <ValidatedInput v-model="form.type" name="document-type" label="Type de fichier" type="select" :options="[{ label: '📄 PDF', value: 'pdf' }, { label: '📝 Document Word', value: 'word' }, { label: '📊 Tableur Excel', value: 'excel' }, { label: '📊 Présentation PowerPoint', value: 'powerpoint' }, { label: '🖼️ Image', value: 'image' }, { label: '📦 Archive ZIP', value: 'archive' }, { label: '📄 Texte', value: 'text' }]" />
        </div>

        <!-- Category -->
        <div>
          <ValidatedInput v-model="form.categoryId" name="document-category" label="Catégorie" type="select" :options="optionsCategories" placeholder="-- Sans catégorie --" show-clear filter />
        </div>
      </div>

      <!-- Description -->
      <div>
        <ValidatedInput v-model="form.description" name="document-description" label="Description" type="textarea" :rows="3" placeholder="Brève description du contenu..." />
      </div>

      <PermissionGuard permission="instance:ROLE_DOCUMENT_MANAGER">
        <ValidatedInput v-model="form.partageInstance" name="document-partage-instance" type="toggle" label="Partager avec tous les établissements" compact />
      </PermissionGuard>
      <!-- Tags -->
      <div>
        <ValidatedInput v-model="tagInput" name="document-tag-input" label="Tags (séparés par des virgules)" placeholder="important, RH, stage" />
      </div>

      <!-- Drag and Drop Dropzone Mock -->
      <div
        class="border-2 border-dashed border-gray-300 hover:border-primary-400 rounded-lg p-6 text-center cursor-pointer transition-colors bg-gray-50 hover:bg-gray-100"
      >
        <div class="text-3xl mb-2">📁</div>
        <p class="text-sm font-medium text-gray-700">Glissez-déposez votre fichier ici, ou parcourez vos dossiers</p>
        <p class="text-xs text-gray-500 mt-1">Formats acceptés : PDF, DOCX, XLSX, PNG, ZIP (Max 50 Mo)</p>
      </div>

      <!-- Actions -->
      <div class="flex justify-end space-x-3 pt-4 border-t border-gray-200">
        <button
          type="button"
          @click="$emit('update:visible', false)"
          class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50"
        >
          Annuler
        </button>
        <button
          type="submit"
          :disabled="loading || !formValid"
          class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-md hover:bg-primary-700 disabled:opacity-50 flex items-center space-x-2"
        >
          <span v-if="loading" class="animate-spin">⏳</span>
          <span>Enregistrer le document</span>
        </button>
      </div>
    </form>
  </Dialog>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue';
import { PermissionGuard, ValidatedInput, validationRules } from '@components';
import type { Category } from '@types';

interface Props {
  visible: boolean;
  categories: Category[];
}

const props = defineProps<Props>();

const emit = defineEmits<{
  'update:visible': [value: boolean];
  submit: [docData: { titre: string; description?: string; type: string; categoryId?: string; tags?: string[]; partageInstance?: boolean }];
}>();

const loading = ref(false);
const tagInput = ref('');

const form = ref({
  titre: '',
  description: '',
  type: 'pdf',
  categoryId: '', partageInstance: false
});

const flatCategories = computed(() => {
  const result: Category[] = [];
  const walk = (cats: Category[]) => {
    for (const c of cats) {
      result.push(c);
      if (c.children) walk(c.children);
    }
  };
  walk(props.categories);
  return result;
});

const optionsCategories = computed(() => flatCategories.value.map(c => ({ label: c.name, value: c.id })));

const formErrors = ref<Record<string, string | null>>({});
const formValid = computed(() => Object.values(formErrors.value).every(error => error === null));
const handleValidation = (field: string, result: { isValid: boolean; errorMessage?: string }) => {
  formErrors.value = { ...formErrors.value, [field]: result.isValid ? null : (result.errorMessage ?? null) };
};

const handleSubmit = async () => {
  if (!formValid.value || !form.value.titre.trim()) return;

  loading.value = true;
  const tags = tagInput.value
    .split(',')
    .map(t => t.trim())
    .filter(t => t.length > 0);

  emit('submit', {
    ...form.value,
    tags
  });

  loading.value = false;
  form.value = { titre: '', description: '', type: 'pdf', categoryId: '', partageInstance: false };
  tagInput.value = '';
  emit('update:visible', false);
};
</script>
