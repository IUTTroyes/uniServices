<template>
  <div class="space-y-6">

    <HeaderComponent titre="Documents" description="Retrouvez, classez et partagez vos documents." icon="pi pi-folder" color="blue" :show-back="false" />
    <div class="flex flex-col lg:flex-row gap-4 items-start">
    <!-- Sidebar -->
    <Sidebar
        :categories="categories"
        :selected-category="selectedCategory"
        :show-favorites="showFavorites"
        :total-documents="totalDocuments"
        :favorite-count="favoriteCount"
        @selectCategory="selectCategory"
        @selectFavorites="selectFavorites"
        @search="handleSearch"
        @openUploadModal="openUploadModal"
        class="w-full lg:w-64 lg:shrink-0"
    />

    <!-- Main Content -->
    <div class="w-full min-w-0 flex-1 flex flex-col">
      <!-- Loading State with Shared Skeletons -->
      <div v-if="loading" class="flex-1 space-y-4">
        <div class="flex justify-between items-center mb-6">
          <div class="h-8 w-48 bg-gray-200 rounded animate-pulse"></div>
          <div class="h-8 w-32 bg-gray-200 rounded animate-pulse"></div>
        </div>
        <div v-if="viewMode === 'grid'" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
          <CardSkeleton v-for="i in 8" :key="i" />
        </div>
        <div v-else class="space-y-3">
          <ListSkeleton v-for="i in 6" :key="i" />
        </div>
      </div>

      <ErrorState v-else-if="hasError" message="Impossible de charger les documents. Veuillez réessayer plus tard." />

      <!-- Content -->
      <div v-else class="flex-1 min-w-0">
        <DocumentGrid
            v-if="viewMode === 'grid'"
            :documents="documentsList"
            :title="getTitle()"
            :sort-field="sortField"
            :sort-order="sortOrder"
            :pagination-info="paginationInfo"
            :view-mode="viewMode"
            :empty-message="getEmptyMessage()"
            @selectDocument="openDetailDrawer"
            @downloadDocument="handleDownloadDocument"
            @editDocument="openEditModal"
            @deleteDocument="deleteDocument"
            @toggleFavorite="toggleFavorite"
            @sort="handleSort"
            @pageChange="handlePageChange"
            @changeView="handleViewModeChange"
        />

        <DocumentList
            v-else
            :documents="documentsList"
            :title="getTitle()"
            :sort-field="sortField"
            :sort-order="sortOrder"
            :pagination-info="paginationInfo"
            :view-mode="viewMode"
            :empty-message="getEmptyMessage()"
            @selectDocument="openDetailDrawer"
            @downloadDocument="handleDownloadDocument"
            @editDocument="openEditModal"
            @deleteDocument="deleteDocument"
            @toggleFavorite="toggleFavorite"
            @sort="handleSort"
            @pageChange="handlePageChange"
            @changeView="handleViewModeChange"
        />
      </div>
    </div>

    </div>

    <!-- Detail Drawer -->
    <DocumentDetailDrawer
      v-model:visible="showDetailDrawer"
      :document="selectedDocument"
      :category-name="selectedDocumentCategoryName"
      @download="handleDownloadDocument"
      @delete="deleteDocument"
      @edit="openEditModal"
      @toggleFavorite="toggleFavorite"
    />

    <!-- Upload Modal -->
    <DocumentUploadModal
      v-model:visible="showUploadModal"
      :document="editedDocument"
      @submit="handleCreateDocument"
      @update="handleUpdateDocument"
      @fichierSupprime="refresh"
      @download="handleDownloadDocument"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { showDanger, showWarn } from '@helpers/toast.js';

import Sidebar from '@/components/Documents/Sidebar.vue';
import DocumentGrid from '@/components/Documents/DocumentGrid.vue';
import DocumentList from '@/components/Documents/DocumentList.vue';
import DocumentUploadModal from '@/components/Documents/DocumentUploadModal.vue';
import DocumentDetailDrawer from '@/components/Documents/DocumentDetailDrawer.vue';
import {
  getDocumentCategoriesService,
  getDocumentsService,
  getDocumentService,
  toggleFavoriteDocumentService,
  updateDocumentService,
  createDocumentService,
  getFichierDocumentService,
  deleteDocumentService,
  updateCategoryCounts,
  getCompteursDocumentsService,
} from '@/service/documentService';
import { HeaderComponent, CardSkeleton, ErrorState, ListSkeleton } from '@components';
import { useSecurity } from '@stores';
import type { Category, Document, SortField, SortOrder, PaginationInfo, ViewMode } from '@types';

const route = useRoute();
const security = useSecurity();
const router = useRouter();

const EXTENSIONS: Record<string, string> = {
  'application/pdf': 'pdf', 'image/png': 'png', 'image/jpeg': 'jpg', 'image/gif': 'gif', 'image/webp': 'webp', 'text/plain': 'txt', 'text/csv': 'csv',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'docx',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'xlsx',
  'application/vnd.openxmlformats-officedocument.presentationml.presentation': 'pptx',
  'application/vnd.oasis.opendocument.text': 'odt', 'application/vnd.oasis.opendocument.spreadsheet': 'ods',
  'application/vnd.oasis.opendocument.presentation': 'odp',
};

// State
const loading = ref(true);
const showUploadModal = ref(false);
const showDetailDrawer = ref(false);
const editedDocument = ref<Document | null>(null);
const selectedDocument = ref<Document | null>(null);

const categories = ref<Category[]>([]);
const documentsList = ref<Document[]>([]);
const selectedCategory = ref<string | null>(null);
const showFavorites = ref(false);
const searchQuery = ref('');
const sortField = ref<SortField>('lastModified');
const sortOrder = ref<SortOrder>('desc');
const currentPage = ref(1);
const itemsPerPage = ref(20);
const viewMode = ref<ViewMode>('grid');

const totalItems = ref(0);
const totalDocuments = ref(0);
const favoriteCount = ref(0);

// Computed

const selectedDocumentCategoryName = computed(() => {
  if (!selectedDocument.value?.categoryId) return undefined;
  const findCat = (cats: Category[]): Category | undefined => {
    for (const c of cats) {
      if (c.id === selectedDocument.value?.categoryId) return c;
      if (c.children) {
        const res = findCat(c.children);
        if (res) return res;
      }
    }
    return undefined;
  };
  return findCat(categories.value)?.name;
});

const paginationInfo = computed((): PaginationInfo => ({
  currentPage: currentPage.value,
  totalPages: Math.ceil(totalItems.value / itemsPerPage.value),
  totalItems: totalItems.value,
  itemsPerPage: itemsPerPage.value
}));

// Methods
const hasError = ref(false);

// Seule la réponse à la dernière demande est affichée.
let demande = 0;

const loadDocuments = async () => {
  const numero = ++demande;
  loading.value = true;
  hasError.value = false;
  try {
    const { documents, total } = await getDocumentsService({
      page: currentPage.value,
      itemsPerPage: itemsPerPage.value,
      categorie: selectedCategory.value,
      favori: showFavorites.value,
      q: searchQuery.value.trim(),
      tri: sortField.value,
      ordre: sortOrder.value,
      departement: security.currentDepartment?.id
    });
    if (numero !== demande) return;
    // Dernier élément de la page supprimé ou retiré des favoris : revenir à la page précédente.
    if (documents.length === 0 && currentPage.value > 1) {
      currentPage.value -= 1;
      return;
    }
    documentsList.value = documents;
    totalItems.value = total;
  } catch (e) {
    console.error('Error loading documents:', e);
    if (numero === demande) hasError.value = true;
  } finally {
    if (numero === demande) loading.value = false;
  }
};

const loadCounts = async () => {
  try {
    const compteurs = await getCompteursDocumentsService(security.currentDepartment?.id);
    totalDocuments.value = compteurs.total;
    favoriteCount.value = compteurs.favoris;
    updateCategoryCounts(categories.value, compteurs.categories);
  } catch (e) {
    console.error('Error loading document counts:', e);
  }
};

const loadCategories = async () => {
  try {
    const activePackages = security.activePackages || [];
    const currentDepartmentId = security.currentDepartment?.id ? String(security.currentDepartment.id) : undefined;
    categories.value = await getDocumentCategoriesService({ activePackages, currentDepartmentId });
    await loadCounts();
  } catch (e) {
    console.error('Error loading document categories:', e);
    hasError.value = true;
  }
};

const refresh = () => Promise.all([loadDocuments(), loadCounts()]);

// Changement de département : les catégories, la liste et les compteurs suivent.
watch(() => security.currentDepartment?.id, () => {
  selectedCategory.value = null;
  currentPage.value = 1;
  loadCategories();
  loadDocuments();
});

watch([currentPage, selectedCategory, showFavorites, sortField, sortOrder], loadDocuments);

let minuterie: ReturnType<typeof setTimeout>;
watch(searchQuery, () => {
  clearTimeout(minuterie);
  minuterie = setTimeout(() => {
    if (currentPage.value === 1) loadDocuments();
    else currentPage.value = 1;
  }, 300);
});

const openUploadModal = () => {
  editedDocument.value = null;
  showUploadModal.value = true;
};

const openEditModal = (doc: Document) => {
  editedDocument.value = doc;
  showDetailDrawer.value = false;
  showUploadModal.value = true;
};

const handleUpdateDocument = async (documentId: string, docData: Parameters<typeof updateDocumentService>[1]) => {
  try {
    await updateDocumentService(documentId, docData);
  } catch {
    // Erreur affichée par apiCall.
  }
  await refresh();
};

const openDetailDrawer = (doc: Document) => {
  selectedDocument.value = doc;
  showDetailDrawer.value = true;
};

const selectCategory = (categoryId: string | null) => {
  selectedCategory.value = categoryId;
  showFavorites.value = false;
  currentPage.value = 1;
};

const selectFavorites = () => {
  showFavorites.value = true;
  selectedCategory.value = null;
  currentPage.value = 1;
};

const handleSearch = (query: string) => {
  searchQuery.value = query;
};

const handleSort = ({ field, order }: { field: SortField; order: SortOrder }) => {
  sortField.value = field;
  sortOrder.value = order;
  currentPage.value = 1;
};

const handlePageChange = (page: number) => {
  currentPage.value = page;
};

const handleViewModeChange = (mode: ViewMode) => {
  viewMode.value = mode;
};

const toggleFavorite = async (documentId: string) => {
  const doc = documentsList.value.find(d => d.id === documentId);
  if (doc) {
    try {
      const newStatus = await toggleFavoriteDocumentService(documentId, doc.isFavorite);
      doc.isFavorite = newStatus;
      await (showFavorites.value ? refresh() : loadCounts());
    } catch {
      // Erreur affichée par apiCall.
    }
  }
};

const handleDownloadDocument = async (doc: Document) => {
  if (!(doc as any).fichierDisponible) {
    showWarn(`Aucun fichier n'est joint à « ${doc.title} ».`, 'Aucun fichier');
    return;
  }
  try {
    const blob = await getFichierDocumentService(doc.id, true);
    const url = URL.createObjectURL(blob);
    const lien = document.createElement('a');
    lien.href = url;
    lien.download = `${doc.title}.${EXTENSIONS[blob.type] ?? 'bin'}`;
    lien.click();
    URL.revokeObjectURL(url);
  } catch {
    // Erreur affichée par apiCall.
  }
};

/** La confirmation est portée par ButtonDelete dans la carte, la ligne ou le panneau de détail. */
const deleteDocument = async (doc: Document) => {
  try {
    await deleteDocumentService(doc.id);
    await refresh();
    if (selectedDocument.value?.id === doc.id) {
      showDetailDrawer.value = false;
      selectedDocument.value = null;
    }
  } catch {
    // Erreur affichée par apiCall.
  }
};

const handleCreateDocument = async (docData: { titre: string; description?: string; categoryId?: string; departementId?: string; semestres?: number[]; typesPersonnel?: string[]; tags?: string[]; partageInstance?: boolean; visibility: string; fichier: File }) => {
  try {
    await createDocumentService(docData);
    await refresh();
  } catch {
    // Erreur affichée par apiCall.
  }
};

const getTitle = () => {
  if (showFavorites.value) {
    return 'Documents favoris';
  }

  if (selectedCategory.value) {
    const findCategory = (cats: Category[]): Category | null => {
      for (const cat of cats) {
        if (cat.id === selectedCategory.value) {
          return cat;
        }
        if (cat.children) {
          const found = findCategory(cat.children);
          if (found) return found;
        }
      }
      return null;
    };

    const category = findCategory(categories.value);
    return category ? category.name : 'Catégorie inconnue';
  }

  return 'Tous les documents';
};

const getEmptyMessage = () => {
  if (searchQuery.value) {
    return `Aucun document ne correspond à "${searchQuery.value}"`;
  }

  if (showFavorites.value) {
    return 'Aucun document n\'est marqué comme favori';
  }

  return 'Aucun document dans cette catégorie';
};

// Fiche demandée par l'adresse (recherche globale) ; le paramètre est retiré pour pouvoir la redemander.
watch(() => route.query.document, async (id) => {
  if (typeof id !== 'string' || !/^\d+$/.test(id)) return;
  const { document: _, ...query } = route.query;
  router.replace({ query });
  try {
    openDetailDrawer(await getDocumentService(id));
  } catch {
    showDanger('Il n’existe plus ou ne vous est pas partagé.', 'Document introuvable');
  }
}, { immediate: true });

// Lifecycle
onMounted(() => {
  loadDocuments();
  loadCategories();
});
</script>
