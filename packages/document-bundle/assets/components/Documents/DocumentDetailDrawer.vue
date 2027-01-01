<template>
  <Sidebar
    :visible="visible"
    position="right"
    class="w-full md:w-96 p-sidebar-md"
    @update:visible="$emit('update:visible', $event)"
  >
    <template #header>
      <div class="flex items-center space-x-3">
        <i :class="[getFileIcon(document?.type || 'pdf'), getFileIconColor(document?.type || 'pdf'), 'text-2xl']" aria-hidden="true" />
        <div class="min-w-0">
          <h3 class="font-bold text-gray-900 truncate">{{ document?.title }}</h3>
          <p class="text-xs text-gray-500">{{ getFileExtension(document?.type || 'pdf') }}</p>
        </div>
      </div>
    </template>

    <div v-if="document" class="space-y-6 pt-4">
      <!-- File Preview Box -->
      <div class="bg-gray-50 border border-gray-200 rounded-lg p-6 text-center">
        <div :class="['text-5xl mb-2', getFileIconColor(document.type)]">
          <i :class="getFileIcon(document.type)" class="!text-5xl" aria-hidden="true" />
        </div>
        <p class="font-semibold text-gray-800 text-sm truncate">{{ document.title }}</p>
        <p class="text-xs text-gray-500 mt-1">{{ formatFileSize(document.size) }}</p>
      </div>

      <!-- Aperçu : PDF et images seulement, lus depuis une copie locale au navigateur. -->
      <div v-if="apercuPossible" class="space-y-2">
        <button v-if="!apercu" type="button" class="w-full py-2 px-3 border border-gray-300 rounded-lg text-sm hover:bg-gray-50" @click="afficherApercu">
          Afficher un aperçu
        </button>
        <img v-else-if="document.type === 'image'" :src="apercu" :alt="document.title" class="max-w-full rounded-lg border border-gray-200" />
        <iframe v-else :src="apercu" :title="document.title" class="w-full h-96 rounded-lg border border-gray-200" />
      </div>

      <!-- Quick Actions -->
      <div class="flex space-x-2">
        <button
          @click="$emit('download', document)"
          class="flex-1 bg-primary-600 hover:bg-primary-700 text-white font-medium py-2 px-3 rounded-lg text-sm transition-colors flex items-center justify-center space-x-2 shadow-sm"
        >
          <i class="pi pi-download" aria-hidden="true" />
          <span>Télécharger</span>
        </button>

        <Button
          v-if="document.modifiable"
          icon="pi pi-pencil" severity="secondary" outlined
          aria-label="Modifier le document" title="Modifier le document"
          @click="$emit('edit', document)"
        />

        <button
          @click="$emit('toggleFavorite', document.id)"
          :class="[
            'px-3 py-2 border rounded-lg text-sm transition-colors flex items-center justify-center',
            document.isFavorite
              ? 'bg-yellow-50 text-yellow-700 border-yellow-300 hover:bg-yellow-100'
              : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'
          ]"
          :title="document.isFavorite ? 'Retirer des favoris' : 'Ajouter aux favoris'"
        >
          <i :class="document.isFavorite ? 'pi pi-star-fill' : 'pi pi-star'" aria-hidden="true" />
        </button>

        <ButtonDelete
          v-permission="'isPersonnel'"
          tooltip="Supprimer le document"
          :message="`Voulez-vous vraiment supprimer définitivement « ${document.title} » ?`"
          @confirm-delete="$emit('delete', document)"
        />
      </div>

      <!-- Metadata List -->
      <div class="space-y-3 pt-2 text-sm border-t border-gray-100">
        <h4 class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Informations</h4>

        <div class="flex justify-between py-1 border-b border-gray-50">
          <span class="text-gray-500">Auteur</span>
          <span class="font-medium text-gray-800">{{ document.author }}</span>
        </div>

        <div class="flex justify-between py-1 border-b border-gray-50">
          <span class="text-gray-500">Dernière modification</span>
          <span class="font-medium text-gray-800">{{ formatDate(document.lastModified) }}</span>
        </div>

        <div class="flex justify-between py-1 border-b border-gray-50">
          <span class="text-gray-500">Version</span>
          <span class="font-medium text-gray-800">{{ document.version }}</span>
        </div>

        <div class="flex justify-between py-1 border-b border-gray-50">
          <span class="text-gray-500">Taille</span>
          <span class="font-medium text-gray-800">{{ formatFileSize(document.size) }}</span>
        </div>

        <div v-if="document.visibility" class="flex justify-between gap-3 py-1 border-b border-surface-100 dark:border-surface-800">
          <span class="text-muted-color">Visible par</span>
          <span class="font-medium text-right">{{ libelleAudience }}</span>
        </div>
        <div v-if="categoryName" class="flex justify-between py-1 border-b border-gray-50">
          <span class="text-gray-500">Catégorie</span>
          <span class="font-medium text-primary-700 bg-primary-50 px-2 py-0.5 rounded text-xs">{{ categoryName }}</span>
        </div>
      </div>

      <!-- Description -->
      <div v-if="document.description" class="pt-2 border-t border-gray-100">
        <h4 class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-2">Description</h4>
        <p class="text-sm text-gray-700 bg-gray-50 p-3 rounded-lg border border-gray-200">
          {{ document.description }}
        </p>
      </div>

      <!-- Tags -->
      <div v-if="document.tags.length > 0" class="pt-2 border-t border-gray-100">
        <h4 class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-2">Étiquettes</h4>
        <div class="flex flex-wrap gap-1.5">
          <span
            v-for="tag in document.tags"
            :key="tag"
            class="px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-700 border border-gray-200"
          >
            #{{ tag }}
          </span>
        </div>
      </div>
    </div>
  </Sidebar>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Sidebar from 'primevue/sidebar';
import Button from 'primevue/button';
import { getFichierDocumentService } from '@/service/documentService';
import type { Document } from '@types';
import { ButtonDelete } from '@components';
import { getFileIcon, getFileIconColor, formatFileSize, formatDate, getFileExtension } from '@/service/utils/fileUtils';

interface Props {
  visible: boolean;
  document: Document | null;
  categoryName?: string;
}

const props = defineProps<Props>();

const apercu = ref('');
const apercuPossible = computed(() => !!(props.document as any)?.fichierDisponible && ['pdf', 'image'].includes(props.document!.type));

const liberer = () => {
  if (apercu.value) URL.revokeObjectURL(apercu.value);
  apercu.value = '';
};

const afficherApercu = async () => {
  try {
    const blob = await getFichierDocumentService(props.document!.id, false);
    // Seuls ces contenus sont affichés ; tout autre type reste un téléchargement.
    if (blob.type === 'application/pdf' || /^image\/(png|jpeg|gif|webp)$/.test(blob.type)) apercu.value = URL.createObjectURL(blob);
  } catch {
    // Erreur affichée par apiCall.
  }
};

watch(() => props.document?.id, liberer);
onBeforeUnmount(liberer);

const AUDIENCES: Record<string, string> = {
  PUBLIC: 'Tout l’établissement', DEPARTEMENT: 'Les membres du département', PERSONNEL: 'Les personnels', ETUDIANT: 'Les étudiants',
};
const libelleAudience = computed(() => {
  const audience = AUDIENCES[props.document?.visibility ?? ''] ?? '';
  return props.document?.ciblage?.length ? `${audience} : ${props.document.ciblage.join(', ')}` : audience;
});

defineEmits<{
  'update:visible': [value: boolean];
  download: [document: Document];
  edit: [document: Document];
  delete: [document: Document];
  toggleFavorite: [documentId: string];
}>();
</script>
