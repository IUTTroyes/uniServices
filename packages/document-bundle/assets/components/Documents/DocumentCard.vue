<template>
  <div
    @click="$emit('selectDocument', document)"
    class="card p-4 hover:shadow-md border border-surface-200 dark:border-surface-700 hover:border-primary-300 transition-all duration-200 group cursor-pointer flex flex-col justify-between relative bg-white dark:bg-surface-900"
  >
    <div>
      <!-- Header -->
      <div class="flex items-start justify-between mb-3">
        <div class="flex items-center space-x-3 min-w-0">
          <div :class="['w-14 h-14 shrink-0 rounded-xl flex items-center justify-center', getFileIconFond(document.type), getFileIconColor(document.type)]">
            <i :class="[getFileIcon(document.type), '!text-3xl']" aria-hidden="true" />
          </div>
          <div class="flex-1 min-w-0">
            <h3 class="!m-0 text-base leading-snug font-semibold text-surface-900 dark:text-surface-0 truncate group-hover:text-primary-600 transition-colors">
              {{ document.title }}
            </h3>
            <p class="!m-0 text-xs text-surface-500 dark:text-surface-400 truncate">
              {{ getFileExtension(document.type) }} • {{ formatFileSize(document.size) }}
            </p>
          </div>
        </div>

        <button
          @click.stop="$emit('toggleFavorite', document.id)"
          class="p-1 hover:bg-surface-100 dark:hover:bg-surface-700 rounded transition-colors"
          :title="document.isFavorite ? 'Retirer des favoris' : 'Ajouter aux favoris'"
        >
          <span :class="['text-lg', document.isFavorite ? 'text-yellow-500' : 'text-gray-300 group-hover:text-gray-400']">
            <i :class="document.isFavorite ? 'pi pi-star-fill' : 'pi pi-star'" aria-hidden="true" />
          </span>
        </button>
      </div>

      <!-- Info badges -->
      <div class="space-y-1.5 text-xs text-surface-500 dark:text-surface-400 my-2">
        <div class="flex items-center">
          <i class="pi pi-user w-4 me-1 opacity-70" aria-hidden="true" />
          <span class="truncate">{{ document.author }}</span>
        </div>

        <div class="flex items-center">
          <i class="pi pi-calendar w-4 me-1 opacity-70" aria-hidden="true" />
          <span>{{ formatDate(document.lastModified) }}</span>
        </div>
      </div>

      <div v-if="document.description" class="mt-2 text-xs text-surface-600 dark:text-surface-300 line-clamp-2">
        {{ document.description }}
      </div>

      <!-- Tags -->
      <div v-if="document.tags.length > 0" class="mt-3 flex flex-wrap gap-1">
        <span
          v-for="tag in document.tags.slice(0, 3)"
          :key="tag"
          class="inline-flex items-center px-2 py-0.5 rounded-full text-xs bg-surface-100 dark:bg-surface-800 text-surface-600 dark:text-surface-300"
        >
          #{{ tag }}
        </span>
        <span
          v-if="document.tags.length > 3"
          class="inline-flex items-center px-2 py-0.5 rounded-full text-xs bg-surface-100 dark:bg-surface-800 text-surface-600 dark:text-surface-300 font-medium"
        >
          +{{ document.tags.length - 3 }}
        </span>
      </div>
    </div>

    <!-- Quick Footer Actions -->
    <div class="mt-4 pt-3 border-t border-surface-100 dark:border-surface-700 flex items-center justify-between opacity-100 transition-opacity">
      <span class="text-xs font-medium text-primary-600 hover:underline">Voir détails →</span>
      <div class="flex items-center space-x-1">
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
