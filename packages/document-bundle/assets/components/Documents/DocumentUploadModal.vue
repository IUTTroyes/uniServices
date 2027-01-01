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
        <ValidatedInput v-model="form.visibility" name="document-visibilite" label="Visible par" type="select" :options="VISIBILITES" />
        <ValidatedInput v-model="form.categoryId" name="document-category" label="Catégorie" type="select" :options="optionsCategories" placeholder="-- Sans catégorie --" show-clear filter />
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

      <!-- Exception ValidatedInput : champ fichier caché, déclenché par la zone de dépôt. -->
      <input ref="champFichier" type="file" class="hidden" :accept="ACCEPTES" @change="e => choisir((e.target as HTMLInputElement).files)" />
      <button
        type="button"
        class="w-full border-2 border-dashed border-gray-300 hover:border-primary-400 rounded-lg p-6 text-center transition-colors bg-gray-50 hover:bg-gray-100"
        @click="champFichier?.click()"
        @dragover.prevent
        @drop.prevent="e => choisir(e.dataTransfer?.files ?? null)"
      >
        <p class="text-sm font-medium text-gray-700">{{ fichier ? fichier.name : 'Glissez-déposez votre fichier ici, ou parcourez vos dossiers' }}</p>
        <p class="text-xs text-gray-500 mt-1">PDF, images, documents bureautiques, texte et CSV (10 Mo). Pour le reste, utilisez un outil de transfert (FileSender, par exemple).</p>
      </button>
      <p v-if="erreurFichier" class="text-sm text-red-600" role="alert">{{ erreurFichier }}</p>

      <!-- Actions -->
      <div class="flex justify-end space-x-3 pt-4 border-t border-gray-200">
        <Button type="button" label="Annuler" severity="secondary" outlined @click="$emit('update:visible', false)" />
        <Button type="submit" label="Enregistrer le document" icon="pi pi-save" :loading="loading" :disabled="loading || !formValid || !fichier" />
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
  submit: [docData: { titre: string; description?: string; categoryId?: string; tags?: string[]; partageInstance?: boolean; visibility: string; fichier: File }];
}>();

const loading = ref(false);
const tagInput = ref('');

const form = ref({
  titre: '',
  description: '',
  visibility: 'PUBLIC',
  categoryId: '', partageInstance: false
});

const VISIBILITES = [
  { label: 'Tout l\'établissement', value: 'PUBLIC' },
  { label: 'Les membres du département', value: 'DEPARTEMENT' },
  { label: 'Les personnels', value: 'PERSONNEL' },
  { label: 'Les étudiants', value: 'ETUDIANT' },
];
const ACCEPTES = '.pdf,.png,.jpg,.jpeg,.gif,.webp,.docx,.xlsx,.pptx,.odt,.ods,.odp,.txt,.csv';
const champFichier = ref<HTMLInputElement | null>(null);
const fichier = ref<File | null>(null);
const erreurFichier = ref('');

const choisir = (fichiers: FileList | null) => {
  const choisi = fichiers?.[0];
  if (!choisi) return;
  const accepte = ACCEPTES.split(',').some(ext => choisi.name.toLowerCase().endsWith(ext)) && choisi.size <= 10 * 1024 * 1024;
  fichier.value = accepte ? choisi : null;
  erreurFichier.value = accepte ? '' : `« ${choisi.name} » est refusé (format ou taille). Utilisez un outil de transfert (FileSender, par exemple) et partagez le lien.`;
};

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
  if (!formValid.value || !form.value.titre.trim() || !fichier.value) return;

  loading.value = true;
  const tags = tagInput.value
    .split(',')
    .map(t => t.trim())
    .filter(t => t.length > 0);

  emit('submit', {
    ...form.value,
    tags,
    fichier: fichier.value
  });
  fichier.value = null;

  loading.value = false;
  form.value = { titre: '', description: '', visibility: 'PUBLIC', categoryId: '', partageInstance: false };
  tagInput.value = '';
  emit('update:visible', false);
};
</script>
