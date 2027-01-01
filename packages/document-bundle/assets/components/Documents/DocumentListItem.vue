<template>
  <div
    @click="$emit('selectDocument', document)"
    class="card p-3 hover:shadow-md border border-surface-200 dark:border-surface-700 hover:border-primary-300 transition-all duration-200 group cursor-pointer bg-white dark:bg-surface-900 rounded-lg"
  >
    <div class="flex items-center space-x-4">
      <div :class="['w-12 h-12 shrink-0 rounded-xl flex items-center justify-center', getFileIconFond(document.type), getFileIconColor(document.type)]">
        <i :class="[getFileIcon(document.type), '!text-2xl']" aria-hidden="true" />
      </div>

      <div class="flex-1 min-w-0">
        <div class="flex items-center justify-between">
          <h3 class="!m-0 text-base leading-snug font-medium text-surface-900 dark:text-surface-0 truncate group-hover:text-primary-600 transition-colors">
            {{ document.title }}
          </h3>
          <div class="flex items-center space-x-2">
            <Button
              icon="pi pi-download" text rounded size="small" severity="secondary"
              aria-label="Télécharger" title="Télécharger"
              @click.stop="$emit('downloadDocument', document)"
            />
            <Button
              v-if="document.modifiable"
              icon="pi pi-pencil" text rounded size="small" severity="secondary"
              aria-label="Modifier" title="Modifier"
              @click.stop="$emit('editDocument', document)"
            />
            <span v-permission="'isPersonnel'" @click.stop>
              <ButtonDelete
                size="small"
                tooltip="Supprimer"
                :message="`Voulez-vous vraiment supprimer définitivement « ${document.title} » ?`"
                @confirm-delete="$emit('deleteDocument', document)"
              />
            </span>
            <button
              @click.stop="$emit('toggleFavorite', document.id)"
              class="p-1 hover:bg-surface-100 dark:hover:bg-surface-700 rounded transition-colors"
              :title="document.isFavorite ? 'Retirer des favoris' : 'Ajouter aux favoris'"
            >
              <span :class="document.isFavorite ? 'text-yellow-500' : 'text-gray-300 group-hover:text-gray-400'">
                <i :class="document.isFavorite ? 'pi pi-star-fill' : 'pi pi-star'" aria-hidden="true" />
              </span>
            </button>
          </div>
        </div>

        <div class="flex items-center space-x-4 text-xs text-surface-500 dark:text-surface-400 mt-1">
          <span class="font-semibold uppercase text-surface-700 dark:text-surface-200">{{ getFileExtension(document.type) }}</span>
          <span>{{ formatFileSize(document.size) }}</span>
          <span><i class="pi pi-user me-1 text-[10px]" aria-hidden="true" />{{ document.author }}</span>
          <span><i class="pi pi-calendar me-1 text-[10px]" aria-hidden="true" />{{ formatDate(document.lastModified) }}</span>
          <span class="bg-surface-100 dark:bg-surface-800 text-surface-700 dark:text-surface-200 px-1.5 py-0.5 rounded font-mono">{{ document.version }}</span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import type { Document } from '@types';
import Button from 'primevue/button';
import { ButtonDelete } from '@components';
import { getFileIcon, getFileIconColor, getFileIconFond, formatFileSize, formatDate, getFileExtension } from '@/service/utils/fileUtils';

interface Props {
  document: Document;
}

defineProps<Props>();

defineEmits<{
  selectDocument: [document: Document];
  downloadDocument: [document: Document];
  editDocument: [document: Document];
  deleteDocument: [document: Document];
  toggleFavorite: [documentId: string];
}>();
</script>
