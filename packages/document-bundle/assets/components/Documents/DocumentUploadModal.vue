<template>
  <Dialog
    :visible="visible"
    modal
    :header="document ? 'Modifier le document' : 'Ajouter un nouveau document'"
    :style="{ width: '50rem' }"
    :breakpoints="{ '960px': '75vw', '641px': '90vw' }"
    @update:visible="$emit('update:visible', $event)"
  >
    <form @submit.prevent="handleSubmit" class="space-y-4 pt-2">
      <!-- La catégorie fixe le département et les audiences possibles : elle se choisit en premier. -->
      <ListSkeleton v-if="chargement" :count="1" />
      <ErrorState v-else-if="erreurCategories" message="Impossible de charger les catégories." />
      <EmptyState
        v-else-if="optionsCategories.length === 0"
        compact
        icon="pi pi-folder-open"
        title="Aucune catégorie disponible"
        description="Créez d’abord une catégorie pour votre département."
      />
      <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <ValidatedInput v-model="form.categoryId" name="document-category" label="Catégorie" type="select" :options="optionsCategories" placeholder="Choisir une catégorie" filter />
          <DepartementBadge v-if="categorie" :departement="departementCategorie" />
        </div>
        <ValidatedInput v-model="form.visibility" name="document-visibilite" label="Visible par" type="select" :options="optionsVisibilite" :disabled="!categorie" placeholder="Choisir d’abord la catégorie" />
      </div>

      <ValidatedInput
        v-if="form.visibility === 'ETUDIANT'"
        v-model="form.semestres"
        name="document-semestres"
        label="Semestres concernés"
        type="multiselect"
        display="chip"
        filter
        :options="optionsSemestres"
        placeholder="Tous les étudiants"
        help-text="Sans choix, tous les étudiants du périmètre voient le document."
      />
      <ValidatedInput
        v-if="form.visibility === 'PERSONNEL'"
        v-model="form.typesPersonnel"
        name="document-types-personnel"
        label="Types de personnel concernés"
        type="multiselect"
        display="chip"
        filter
        :options="ciblage.typesPersonnel"
        placeholder="Tous les personnels"
        help-text="Sans choix, tous les personnels du périmètre voient le document."
      />

      <!-- Title -->
      <div>
        <ValidatedInput v-model="form.titre" name="document-titre" label="Titre du document" placeholder="ex: Guide de rentrée 2024-2025" :rules="[validationRules.required]" @validation="r => handleValidation('document-titre', r)" />
      </div>

      <!-- Description -->
      <div>
        <ValidatedInput v-model="form.description" name="document-description" label="Description" type="textarea" :rows="3" placeholder="Brève description du contenu..." />
      </div>

      <PermissionGuard v-if="categorie?.partageInstance" permission="instance:ROLE_DOCUMENT_MANAGER">
        <ValidatedInput v-model="form.partageInstance" name="document-partage-instance" type="toggle" label="Partager avec tous les établissements" compact />
      </PermissionGuard>
      <!-- Tags -->
      <div>
        <ValidatedInput v-model="tagInput" name="document-tag-input" label="Tags (séparés par des virgules)" placeholder="important, RH, stage" />
      </div>

      <div v-if="document" class="flex items-center gap-3 rounded-lg border border-surface-200 dark:border-surface-700 p-3">
        <i :class="[getFileIcon(document.type), getFileIconColor(document.type), '!text-2xl']" aria-hidden="true" />
        <div class="flex-1 min-w-0">
          <p class="text-sm font-medium truncate">{{ aUnFichier ? 'Fichier actuel' : 'Aucun fichier joint' }}</p>
          <p v-if="aUnFichier" class="text-xs text-muted-color">{{ getFileExtension(document.type) }} • {{ formatFileSize(document.size) }}</p>
        </div>
        <template v-if="aUnFichier">
          <Button type="button" icon="pi pi-download" label="Télécharger" severity="secondary" text @click="$emit('download', document)" />
          <ButtonDelete
            tooltip="Supprimer le fichier"
            :message="`Supprimer définitivement le fichier joint à « ${document.title} » ? La fiche est conservée.`"
            @confirm-delete="supprimerFichier"
          />
        </template>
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
        <p class="text-sm font-medium text-gray-700">{{ fichier ? fichier.name : aUnFichier ? 'Déposez un fichier pour remplacer l’actuel (facultatif)' : 'Glissez-déposez votre fichier ici, ou parcourez vos dossiers' }}</p>
        <p class="text-xs text-gray-500 mt-1">PDF, images, documents bureautiques, texte et CSV (10 Mo). Pour le reste, utilisez un outil de transfert (FileSender, par exemple).</p>
      </button>
      <p v-if="erreurFichier" class="text-sm text-red-600" role="alert">{{ erreurFichier }}</p>

      <!-- Actions -->
      <div class="flex justify-end space-x-3 pt-4 border-t border-gray-200">
        <Button type="button" label="Annuler" severity="secondary" outlined @click="$emit('update:visible', false)" />
        <Button type="submit" label="Enregistrer le document" icon="pi pi-save" :loading="loading" :disabled="loading || !formValid || !categorie || (!document && !fichier)" />
      </div>
    </form>
  </Dialog>
</template>

<script setup lang="ts">
import { ref, computed, watch, nextTick } from 'vue';
import type { Document } from '@types';
import Button from 'primevue/button';
import { getFileIcon, getFileIconColor, formatFileSize, getFileExtension } from '../../service/utils/fileUtils';
import { PermissionGuard, ValidatedInput, validationRules, DepartementBadge, EmptyState, ErrorState, ListSkeleton, ButtonDelete } from '@components';
import { getAllDepartementsService } from '@requests';
import { useSecurity } from '@stores';
import { hasPermission } from '@utils/permissions';
import { getCategoriesGestionService } from '@/service/documentCategorieService';
import { getCiblageDocumentsService, deleteFichierDocumentService } from '@/service/documentService';

interface Props {
  visible: boolean;
  /** Renseigné : le formulaire modifie ce document au lieu d'en créer un. */
  document?: Document | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
  'update:visible': [value: boolean];
  download: [document: Document];
  fichierSupprime: [];
  submit: [docData: { titre: string; description?: string; categoryId?: string; departementId?: string; semestres?: number[]; typesPersonnel?: string[]; tags?: string[]; partageInstance?: boolean; visibility: string; fichier: File }];
  update: [documentId: string, docData: { titre: string; description?: string; categoryId?: string; departementId?: string; semestres?: number[]; typesPersonnel?: string[]; tags?: string[]; partageInstance?: boolean; visibility: string; fichier: File | null }];
}>();

const loading = ref(false);
const tagInput = ref('');

const form = ref({
  titre: '',
  description: '',
  visibility: '',
  categoryId: '', partageInstance: false,
  semestres: [] as number[], typesPersonnel: [] as string[]
});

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

// ---------- Catégorie, département et audience ----------
const security = useSecurity();
const categories = ref<any[]>([]);
const departements = ref<any[]>([]);
const chargement = ref(false);
const erreurCategories = ref(false);

/** Super administrateur et gestionnaire documentaire de l'établissement : toutes les catégories. */
const partout = computed(() => hasPermission(['isSuperAdmin', 'etablissement:ROLE_DOCUMENT_MANAGER']));

const idDe = (relation: any): string | null => {
  if (!relation) return null;
  return String(typeof relation === 'string' ? relation.split('/').pop() : relation.id);
};

const departementDe = (id: string | null) => (id ? departements.value.find(d => String(d.id) === id) ?? { libelle: `Département ${id}` } : null);

const chemin = (categorie: any): string => {
  const vus = new Set<number>();
  const noms: string[] = [];
  for (let c = categorie; c && !vus.has(c.id); c = categories.value.find(p => String(p.id) === idDe(c.parent))) {
    vus.add(c.id);
    noms.unshift(c.libelle);
  }
  return noms.join(' / ');
};

const optionsCategories = computed(() => categories.value
  // La catégorie déjà choisie reste proposée, même hors du département courant.
  .filter(c => partout.value || idDe(c.departement) === String(security.currentDepartment?.id) || String(c.id) === props.document?.categoryId)
  .map(c => ({
    label: partout.value ? `${chemin(c)} — ${departementDe(idDe(c.departement))?.libelle ?? 'Tout l’établissement'}` : chemin(c),
    value: String(c.id)
  }))
  .sort((a, b) => a.label.localeCompare(b.label, 'fr')));

const categorie = computed(() => categories.value.find(c => String(c.id) === form.value.categoryId));
// Tant que la catégorie ne change pas, le document garde son département (documents repris de la V3).
const departementId = computed(() => (props.document && form.value.categoryId === props.document.categoryId
  ? props.document.departementId ?? null
  : idDe(categorie.value?.departement)));
const departementCategorie = computed(() => departementDe(departementId.value));

// Un document de département reste dans le département ; un document commun vise tout l'établissement.
const optionsVisibilite = computed(() => (departementCategorie.value
  ? [
    { label: 'Tous les membres du département', value: 'DEPARTEMENT' },
    { label: 'Les personnels du département', value: 'PERSONNEL' },
    { label: 'Les étudiants du département', value: 'ETUDIANT' },
  ]
  : [
    { label: 'Tout l’établissement', value: 'PUBLIC' },
    { label: 'Les personnels', value: 'PERSONNEL' },
    { label: 'Les étudiants', value: 'ETUDIANT' },
  ]));

const ciblage = ref<{ semestres: { id: number; libelle: string; departement: number }[]; typesPersonnel: { value: string; label: string }[] }>({ semestres: [], typesPersonnel: [] });

const optionsSemestres = computed(() => {
  const departement = departementId.value;
  return ciblage.value.semestres
    .filter(s => !departement || String(s.departement) === departement)
    .map(s => ({ label: departement ? s.libelle : `${s.libelle} — ${departementDe(String(s.departement))?.libelle}`, value: s.id }));
});

// Audience proposée : le département pour une catégorie de département, sinon tout l'établissement.
watch(() => form.value.categoryId, () => {
  form.value.visibility = categorie.value ? (departementCategorie.value ? 'DEPARTEMENT' : 'PUBLIC') : '';
  form.value.partageInstance = false;
  form.value.semestres = [];
  form.value.typesPersonnel = [];
});

watch(() => props.visible, async (visible) => {
  if (!visible) return;
  chargement.value = true;
  erreurCategories.value = false;
  try {
    const [liste, listeDepartements, publics] = await Promise.all([
      getCategoriesGestionService(),
      getAllDepartementsService(),
      getCiblageDocumentsService()
    ]);
    ciblage.value = publics;
    categories.value = liste;
    departements.value = listeDepartements;
    await preremplir();
  } catch (error) {
    console.error('Erreur chargement des catégories du formulaire:', error);
    erreurCategories.value = true;
  } finally {
    chargement.value = false;
  }
});

const vide = () => ({ titre: '', description: '', visibility: '', categoryId: '', partageInstance: false, semestres: [] as number[], typesPersonnel: [] as string[] });

/** Le document reçu n'est pas modifié : la suppression est mémorisée jusqu'à la réouverture. */
const fichierSupprime = ref(false);
const aUnFichier = computed(() => !!props.document?.fichierDisponible && !fichierSupprime.value);
const supprimerFichier = async () => {
  try {
    await deleteFichierDocumentService(props.document!.id);
    fichierSupprime.value = true;
    emit('fichierSupprime');
  } catch {
    // Erreur affichée par apiCall.
  }
};

const preremplir = async () => {
  const doc = props.document;
  fichierSupprime.value = false;
  fichier.value = null;
  erreurFichier.value = '';
  formErrors.value = {};
  form.value = vide();
  tagInput.value = '';
  if (!doc) return;
  form.value.titre = doc.title;
  form.value.description = doc.description ?? '';
  tagInput.value = doc.tags.join(', ');
  form.value.categoryId = doc.categoryId;
  // Le changement de catégorie réinitialise l'audience : elle se reprend ensuite.
  await nextTick();
  form.value.visibility = doc.visibility ?? '';
  form.value.partageInstance = !!doc.partageInstance;
  form.value.semestres = [...(doc.semestresIds ?? [])];
  form.value.typesPersonnel = [...(doc.typesPersonnel ?? [])];
};

const formErrors = ref<Record<string, string | null>>({});
const formValid = computed(() => Object.values(formErrors.value).every(error => error === null));
const handleValidation = (field: string, result: { isValid: boolean; errorMessage?: string }) => {
  formErrors.value = { ...formErrors.value, [field]: result.isValid ? null : (result.errorMessage ?? null) };
};

const handleSubmit = async () => {
  if (!formValid.value || !categorie.value || !form.value.titre.trim() || (!props.document && !fichier.value)) return;

  loading.value = true;
  const tags = tagInput.value
    .split(',')
    .map(t => t.trim())
    .filter(t => t.length > 0);

  const donnees = {
    ...form.value,
    departementId: departementId.value ?? undefined,
    tags,
    semestres: form.value.visibility === 'ETUDIANT' ? form.value.semestres : [],
    typesPersonnel: form.value.visibility === 'PERSONNEL' ? form.value.typesPersonnel : [],
  };
  if (props.document) emit('update', props.document.id, { ...donnees, fichier: fichier.value });
  else emit('submit', { ...donnees, fichier: fichier.value! });
  fichier.value = null;

  loading.value = false;
  form.value = vide();
  tagInput.value = '';
  emit('update:visible', false);
};
</script>
