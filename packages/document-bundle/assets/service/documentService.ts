import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';
import type { Category, Document, SortField, SortOrder } from '@types';

const defaultHeaders = {
  'Accept': 'application/ld+json, application/json'
};

/** apiCall dans un try/catch qui journalise puis relance. */
const appel = async (nom: string, methode: any, args: any[], succes: string, erreur: string, showToast: boolean): Promise<any> => {
  try {
    return await apiCall(methode, args, succes, erreur, showToast);
  } catch (error) {
    console.error(`Erreur dans ${nom}:`, error);
    throw error;
  }
};

/** Éléments d'une réponse de collection normalisée par apiCall (ou d'une réponse { data: [...] }). */
const elements = (reponse: any): any[] => reponse?.member ?? reponse?.data ?? [];

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

export const getDocumentCategoriesService = async (options?: { activePackages?: string[]; currentDepartmentId?: string }, showToast = false): Promise<Category[]> => {
      const rawItems = elements(await appel('getDocumentCategoriesService', api.get, ['/api/document_categories', { params: { pagination: false }, headers: defaultHeaders }], 'Catégories récupérées', 'Impossible de charger les catégories', showToast));

      if (!Array.isArray(rawItems)) return [];

      const activePackages = options?.activePackages || [];
      const currentDeptId = options?.currentDepartmentId ? options.currentDepartmentId.toString() : undefined;

      const categoryMap = new Map<string, Category>();

      // Step 1: Create Category objects for matching items
      for (const item of rawItems) {
        const id = item.id
          ? item.id.toString()
          : item['@id']
            ? item['@id'].split('/').pop()
            : '';

        if (!id) continue;

        const packageKey = item.packageKey || undefined;
        const isSystem = !!item.isSystem;
        let departementId: string | undefined = undefined;
        if (item.departement) {
          if (typeof item.departement === 'object' && item.departement.id) {
            departementId = item.departement.id.toString();
          } else if (typeof item.departement === 'string') {
            departementId = item.departement.split('/').pop();
          }
        }

        // Package filtering: If category has packageKey, package must be active
        if (packageKey && activePackages.length > 0 && !activePackages.includes(packageKey) && !activePackages.includes('core')) {
          continue;
        }

        // Department filtering: If category has departementId, it must match current department
        if (departementId && currentDeptId && departementId !== currentDeptId) {
          continue;
        }

        let parentId: string | undefined = undefined;
        if (item.parent) {
          if (typeof item.parent === 'object' && item.parent.id) {
            parentId = item.parent.id.toString();
          } else if (typeof item.parent === 'string') {
            parentId = item.parent.split('/').pop();
          }
        }

        categoryMap.set(id, {
          id,
          name: item.libelle || item.name || 'Sans nom',
          parentId,
          icon: item.icon || 'pi pi-folder',
          color: item.color || '#3b82f6',
          packageKey,
          isSystem,
          departementId,
          documentCount: item.documentCount || 0,
          children: []
        });
      }

      // Step 2: Build tree (attach children to parents) & collect root categories
      const rootCategories: Category[] = [];
      for (const category of categoryMap.values()) {
        if (category.parentId && categoryMap.has(category.parentId)) {
          const parent = categoryMap.get(category.parentId)!;
          parent.children!.push(category);
        } else {
          rootCategories.push(category);
        }
      }

      return rootCategories;
};

const versDocument = (item: any) => {
  const id = item.id
    ? item.id.toString()
    : item['@id']
      ? item['@id'].split('/').pop()
      : Date.now().toString();

  let categoryId = '';
  if (item.category) {
    if (typeof item.category === 'object' && item.category.id) {
      categoryId = item.category.id.toString();
    } else if (typeof item.category === 'string') {
      categoryId = item.category.split('/').pop() || '';
    }
  }

  let departementId: string | undefined = undefined;
  if (item.departement) {
    if (typeof item.departement === 'object' && item.departement.id) {
      departementId = item.departement.id.toString();
    } else if (typeof item.departement === 'string') {
      departementId = item.departement.split('/').pop();
    }
  }

  return {
    id,
    title: item.titre || item.title || 'Document sans titre',
    type: item.type || 'pdf',
    size: item.fileSize || item.size || 0,
    lastModified: new Date(item.updatedAt || item.createdAt || Date.now()),
    description: item.description,
    categoryId,
    departementId,
    isFavorite: !!item.isFavorite,
    author: item.author || 'Inconnu',
    visibility: item.visibility,
    ciblage: Array.isArray(item.ciblage) ? item.ciblage : [],
    modifiable: !!item.modifiable,
    partageInstance: !!item.partageInstance,
    typesPersonnel: item.typesPersonnel ?? [],
    semestresIds: item.semestresIds ?? [],
    version: item.version || 'v1.0',
    tags: Array.isArray(item.tags) ? item.tags : [],
    fichierDisponible: !!item.fichierDisponible
  };
};

export interface FiltresDocuments {
  page: number;
  itemsPerPage: number;
  categorie?: string | null;
  favori?: boolean;
  q?: string;
  /** Département sélectionné : ses documents et les documents communs. */
  departement?: string | number | null;
  tri: SortField;
  ordre: SortOrder;
}

const CHAMPS_TRI: Record<SortField, string> = { title: 'titre', lastModified: 'updatedAt', size: 'fileSize', type: 'type' };

/** Une page de documents ; filtres et tri sont appliqués par le serveur. */
export const getDocumentsService = async (filtres: FiltresDocuments, showToast = false): Promise<{ documents: Document[]; total: number }> => {
  const params = {
    page: filtres.page,
    itemsPerPage: filtres.itemsPerPage,
    ...(filtres.categorie ? { categorie: filtres.categorie } : {}),
    ...(filtres.favori ? { favori: true } : {}),
    ...(filtres.q ? { q: filtres.q } : {}),
    ...(filtres.departement ? { departement: filtres.departement } : {}),
    [`order[${CHAMPS_TRI[filtres.tri]}]`]: filtres.ordre
  };
  const reponse = await appel('getDocumentsService', api.get, ['/api/documents', { params, headers: defaultHeaders }], 'Documents récupérés', 'Impossible de charger les documents', showToast);

  return { documents: elements(reponse).map(versDocument), total: reponse?.totalItems ?? 0 };
};

export const getCiblageDocumentsService = async (showToast = false): Promise<{ semestres: { id: number; libelle: string; departement: number }[]; typesPersonnel: { value: string; label: string }[] }> =>
  appel('getCiblageDocumentsService', api.get, ['/api/documents/ciblage', { headers: defaultHeaders }], 'Publics récupérés', 'Impossible de charger les publics', showToast);

export const getCompteursDocumentsService = async (departement?: string | number | null, showToast = false): Promise<{ total: number; favoris: number; categories: Record<string, number> }> =>
  appel('getCompteursDocumentsService', api.get, ['/api/documents/compteurs', { params: departement ? { departement } : {}, headers: defaultHeaders }], 'Compteurs récupérés', 'Impossible de compter les documents', showToast);

export const getDocumentService = async (documentId: string, showToast = false): Promise<Document> =>
  versDocument(await appel('getDocumentService', api.get, [`/api/documents/${documentId}`, { headers: defaultHeaders }], 'Document récupéré', 'Document introuvable', showToast));

/** Contenu du fichier : les droits sont vérifiés par le serveur, qui ne le sert qu'en téléchargement. */
export const getFichierDocumentService = async (documentId: string, showToast = false): Promise<Blob> =>
  appel('getFichierDocumentService', api.get, [`/api/documents/${documentId}/fichier`, { responseType: 'blob' }], 'Fichier récupéré', 'Fichier indisponible', showToast);

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

export const toggleFavoriteDocumentService = async (documentId: string, currentStatus: boolean, showToast = true): Promise<boolean> => {
    const reponse = await appel('toggleFavoriteDocumentService', currentStatus ? api.delete : api.put, currentStatus
      ? [`/api/documents/${documentId}/favori`, { headers: defaultHeaders }]
      : [`/api/documents/${documentId}/favori`, {}, { headers: defaultHeaders }],
    currentStatus ? 'Document retiré des favoris' : 'Document ajouté aux favoris', 'Échec de la mise à jour des favoris', showToast);
    return !!reponse.isFavorite;
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

export const createDocumentService = async (newDoc: {
    titre: string;
    description?: string;
    categoryId?: string;
    departementId?: string;
    tags?: string[];
    author?: string;
    partageInstance?: boolean;
    visibility?: string;
    semestres?: number[];
    typesPersonnel?: string[];
    fichier: File;
  }, showToast = true): Promise<Document> => {
    const item = await appel('createDocumentService', api.post, ['/api/documents', {
      titre: newDoc.titre,
      description: newDoc.description || '',
      author: newDoc.author || '',
      tags: newDoc.tags || [],
      visibility: newDoc.visibility || 'PUBLIC',
      partageInstance: newDoc.partageInstance ?? false,
      semestres: (newDoc.semestres ?? []).map(id => `/api/structure_semestres/${id}`),
      typesPersonnel: newDoc.typesPersonnel ?? [],
      category: newDoc.categoryId ? `/api/document_categories/${newDoc.categoryId}` : null,
      departement: newDoc.departementId ? `/api/structure_departements/${newDoc.departementId}` : null
    }, {
      headers: { ...defaultHeaders, 'Content-Type': 'application/ld+json' }
    }], 'Fiche créée', 'Impossible de créer le document', false);

    // Sans fichier accepté, la fiche n'a pas lieu d'être.
    const donnees = new FormData();
    donnees.append('file', newDoc.fichier);
    let depot: any;
    try {
      depot = await appel('deposerFichierDocumentService', api.post, [`/api/documents/${item.id}/fichier`, donnees, { headers: { 'Content-Type': 'multipart/form-data' } }], 'Document déposé', 'Impossible de déposer le fichier', showToast);
    } catch (error) {
      await deleteDocumentService(String(item.id), false);
      throw error;
    }
    Object.assign(item, depot, { fichierDisponible: true });

    let categoryId = newDoc.categoryId || '';
    if (item.category) {
      if (typeof item.category === 'object' && item.category.id) {
        categoryId = item.category.id.toString();
      } else if (typeof item.category === 'string') {
        categoryId = item.category.split('/').pop() || '';
      }
    }

    return {
      id: item.id ? item.id.toString() : item['@id'].split('/').pop(),
      title: item.titre,
      type: item.type,
      size: item.fileSize,
      lastModified: new Date(item.createdAt || Date.now()),
      description: item.description,
      categoryId,
      departementId: newDoc.departementId,
      isFavorite: item.isFavorite,
      author: item.author,
      version: item.version ?? 'v1.0',
      tags: item.tags || [],
      fichierDisponible: !!item.fichierDisponible
    } as Document;
};

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

/** Modifie la fiche d'un document, puis remplace son fichier s'il en est fourni un. */
export const updateDocumentService = async (documentId: string, doc: {
    titre: string;
    description?: string;
    categoryId?: string;
    departementId?: string;
    tags?: string[];
    partageInstance?: boolean;
    visibility: string;
    semestres?: number[];
    typesPersonnel?: string[];
    fichier?: File | null;
  }, showToast = true): Promise<void> => {
    await appel('updateDocumentService', api.patch, [`/api/documents/${documentId}`, {
      titre: doc.titre,
      description: doc.description || '',
      tags: doc.tags ?? [],
      visibility: doc.visibility,
      partageInstance: doc.partageInstance ?? false,
      semestres: (doc.semestres ?? []).map(id => `/api/structure_semestres/${id}`),
      typesPersonnel: doc.typesPersonnel ?? [],
      category: doc.categoryId ? `/api/document_categories/${doc.categoryId}` : null,
      departement: doc.departementId ? `/api/structure_departements/${doc.departementId}` : null
    }, {
      headers: { ...defaultHeaders, 'Content-Type': 'application/merge-patch+json' }
    }], 'Document modifié', 'Impossible de modifier le document', showToast && !doc.fichier);

    if (!doc.fichier) return;
    const donnees = new FormData();
    donnees.append('file', doc.fichier);
    await appel('deposerFichierDocumentService', api.post, [`/api/documents/${documentId}/fichier`, donnees, { headers: { 'Content-Type': 'multipart/form-data' } }], 'Document modifié', 'La fiche est modifiée, mais le fichier n’a pas été remplacé', showToast);
};

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

export const deleteFichierDocumentService = async (documentId: string, showToast = true): Promise<void> => {
    await appel('deleteFichierDocumentService', api.delete, [`/api/documents/${documentId}/fichier`, { headers: defaultHeaders }], 'Fichier supprimé', 'Impossible de supprimer le fichier', showToast);
};

export const deleteDocumentService = async (documentId: string, showToast = true): Promise<void> => {
    await appel('deleteDocumentService', api.delete, [`/api/documents/${documentId}`, { headers: defaultHeaders }], 'Document supprimé', 'Impossible de supprimer le document', showToast);
};

/** Reporte sur chaque catégorie le nombre de documents visibles, sous-catégories comprises. */
export const updateCategoryCounts = (categories: Category[], comptes: Record<string, number>): void => {
  const compter = (categorie: Category): number => {
    categorie.documentCount = (categorie.children ?? []).reduce((total, enfant) => total + compter(enfant), comptes[categorie.id] ?? 0);
    return categorie.documentCount;
  };
  categories.forEach(compter);
};
