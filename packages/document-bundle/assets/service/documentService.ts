import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';
import type { Category, Document } from '@types';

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
      const rawItems = elements(await appel('getDocumentCategoriesService', api.get, ['/api/document_categories', { headers: defaultHeaders }], 'Catégories récupérées', 'Impossible de charger les catégories', showToast));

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
          icon: item.icon || '📁',
          color: item.color || 'bg-blue-500',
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
    version: item.version || 'v1.0',
    tags: Array.isArray(item.tags) ? item.tags : [],
    fichierDisponible: !!item.fichierDisponible
  };
};

export const getDocumentsService = async (params?: { categoryId?: string; isFavorite?: boolean; query?: string }, showToast = false): Promise<Document[]> => {
      const rawItems = elements(await appel('getDocumentsService', api.get, ['/api/documents', { headers: defaultHeaders }], 'Documents récupérés', 'Impossible de charger les documents', showToast));

      if (!Array.isArray(rawItems)) return [];

      let docs: Document[] = rawItems.map(versDocument);

      if (params?.categoryId) {
        docs = docs.filter(d => d.categoryId === params.categoryId);
      }
      if (params?.isFavorite) {
        docs = docs.filter(d => d.isFavorite);
      }
      if (params?.query) {
        const q = params.query.toLowerCase();
        docs = docs.filter(d =>
          d.title.toLowerCase().includes(q) ||
          d.description?.toLowerCase().includes(q) ||
          d.author.toLowerCase().includes(q) ||
          d.tags.some(t => t.toLowerCase().includes(q))
        );
      }
      return docs;
};

export const getDocumentService = async (documentId: string, showToast = false): Promise<Document> =>
  versDocument(await appel('getDocumentService', api.get, [`/api/documents/${documentId}`, { headers: defaultHeaders }], 'Document récupéré', 'Document introuvable', showToast));

/** Contenu du fichier : les droits sont vérifiés par le serveur, qui ne le sert qu'en téléchargement. */
export const getFichierDocumentService = async (documentId: string, showToast = false): Promise<Blob> =>
  appel('getFichierDocumentService', api.get, [`/api/documents/${documentId}/fichier`, { responseType: 'blob' }], 'Fichier récupéré', 'Fichier indisponible', showToast);

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

/** Toast laissé à l'écran (ajouté ou retiré des favoris). */
export const toggleFavoriteDocumentService = async (documentId: string, currentStatus: boolean, showToast = false): Promise<boolean> => {
    const document = await appel('toggleFavoriteDocumentService', api.patch, [`/api/documents/${documentId}`, {
      isFavorite: !currentStatus
    }, {
      headers: { ...defaultHeaders, 'Content-Type': 'application/merge-patch+json' }
    }], 'Favoris mis à jour', 'Échec de la mise à jour des favoris', showToast);
    return !!document.isFavorite;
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
    fichier: File;
  }, showToast = true): Promise<Document> => {
    const item = await appel('createDocumentService', api.post, ['/api/documents', {
      titre: newDoc.titre,
      description: newDoc.description || '',
      author: newDoc.author || '',
      version: 'v1.0',
      tags: newDoc.tags || [],
      isFavorite: false,
      visibility: newDoc.visibility || 'PUBLIC',
      partageInstance: newDoc.partageInstance ?? false,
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
      version: item.version,
      tags: item.tags || [],
      fichierDisponible: !!item.fichierDisponible
    } as Document;
};

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

export const deleteDocumentService = async (documentId: string, showToast = true): Promise<void> => {
    await appel('deleteDocumentService', api.delete, [`/api/documents/${documentId}`, { headers: defaultHeaders }], 'Document supprimé', 'Impossible de supprimer le document', showToast);
};

/** Recalcule le nombre de documents de chaque catégorie (sous-catégories comprises). */
export const updateCategoryCounts = (categories: Category[], documents: Document[]): void => {
    const computeCount = (cat: Category): number => {
      const categoryIds = new Set<string>([cat.id]);
      const collectSubIds = (subs?: Category[]) => {
        if (!subs) return;
        for (const sub of subs) {
          categoryIds.add(sub.id);
          collectSubIds(sub.children);
        }
      };
      collectSubIds(cat.children);

      const total = documents.filter(d => categoryIds.has(d.categoryId)).length;
      cat.documentCount = total;

      if (cat.children) {
        for (const child of cat.children) {
          computeCount(child);
        }
      }
      return total;
    };

    for (const category of categories) {
      computeCount(category);
    }
};
