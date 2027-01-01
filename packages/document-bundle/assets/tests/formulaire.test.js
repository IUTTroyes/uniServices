// @vitest-environment jsdom
// Le formulaire d'un document déjà déposé reprend ses valeurs.
import { describe, it, expect, vi } from 'vitest';
import { createApp, h, nextTick, ref } from 'vue';
import PrimeVue from 'primevue/config';
import ToastService from 'primevue/toastservice';

window.matchMedia ??= () => ({ matches: false, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} });

vi.mock('@components', async () => ({
  ValidatedInput: (await import('../../../../shared/components/components/Forms/ValidatedInput.vue')).default,
  validationRules: (await import('../../../../shared/components/utils/formValidation')).validationRules,
  PermissionGuard: { render: () => null },
  DepartementBadge: { render: () => null },
  EmptyState: { render: () => h('p', 'vide') },
  ErrorState: { render: () => h('p', 'erreur') },
  ListSkeleton: { render: () => h('p', 'chargement') },
  ButtonDelete: { emits: ['confirm-delete'], setup: (_, { emit }) => () => h('button', { class: 'suppression', type: 'button', onClick: () => emit('confirm-delete') }) },
}));
vi.mock('@requests', () => ({ getAllDepartementsService: async () => [{ id: 3, libelle: 'MMI' }] }));
vi.mock('@stores', () => ({ useSecurity: () => ({ currentDepartment: { id: 3 } }) }));
vi.mock('@utils/permissions', () => ({ hasPermission: () => true }));
vi.mock('../service/documentCategorieService', () => ({
  getCategoriesGestionService: async () => [{ id: 7, libelle: 'Rentrée', departement: { id: 3 } }],
}));
vi.mock('../service/documentService', () => ({
  deleteFichierDocumentService: vi.fn(async () => {}),
  getCiblageDocumentsService: async () => ({ semestres: [], typesPersonnel: [] }),
}));

import DocumentUploadModal from '../components/Documents/DocumentUploadModal.vue';

const attendre = async () => { for (let i = 0; i < 10; i++) { await new Promise(r => setTimeout(r, 0)); await nextTick(); } };

describe('Modification d’un document', () => {
  it('préremplit le formulaire à chaque ouverture', async () => {
    const visible = ref(false);
    const document = ref(null);
    const racine = window.document.createElement('div');
    window.document.body.appendChild(racine);
    const app = createApp({ render: () => h(DocumentUploadModal, { visible: visible.value, document: document.value }) });
    app.use(PrimeVue).use(ToastService);
    app.mount(racine);

    const titre = () => window.document.querySelector('input[name="document-titre"], #document-titre')?.value;
    for (const ouverture of [1, 2]) {
      document.value = { id: '1', title: 'Guide', description: 'Résumé', tags: ['a', 'b'], categoryId: '7', departementId: '3', type: 'pdf', size: 2048, fichierDisponible: true, visibility: 'PERSONNEL', typesPersonnel: [], semestresIds: [] };
      visible.value = true;
      await attendre();
      const texte = window.document.body.textContent;
      expect(titre(), `ouverture ${ouverture}`).toBe('Guide');
      expect(window.document.querySelector('textarea')?.value).toBe('Résumé');
      expect(texte).toContain('Rentrée');
      expect(texte).toContain('Les personnels du département');
      expect(texte).toContain('Fichier actuel');
      expect(texte).toContain('2 KB');
      window.document.querySelector('button.suppression').click();
      await attendre();
      expect(window.document.body.textContent).toContain('Aucun fichier joint');
      visible.value = false;
      await attendre();
    }
    app.unmount();
  });
});
