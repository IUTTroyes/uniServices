import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, reactive } from 'vue';

const mocks = vi.hoisted(() => ({
  getEtudiantsScolariteService: vi.fn(),
  demissionEtudiantScolariteService: vi.fn(),
  getAnneesService: vi.fn(),
  apiGet: vi.fn(),
  route: null,
  routerReplace: vi.fn(),
  usersStore: null,
  anneeUnivStore: null,
}));

vi.mock('@stores', () => ({
  useUsersStore: () => mocks.usersStore,
  useAnneeUnivStore: () => mocks.anneeUnivStore,
}));

vi.mock('@requests', () => ({
  getEtudiantsScolariteService: mocks.getEtudiantsScolariteService,
  demissionEtudiantScolariteService: mocks.demissionEtudiantScolariteService,
  getAnneesService: mocks.getAnneesService,
}));

vi.mock('@helpers/axios', () => ({
  default: {
    get: mocks.apiGet,
    patch: vi.fn(),
    post: vi.fn(),
  },
}));

vi.mock('@helpers/apiCall', () => ({
  default: async (fn, args) => fn(...args),
}));

vi.mock('vue-router', () => ({
  useRoute: () => mocks.route,
  useRouter: () => ({ replace: mocks.routerReplace }),
}));

vi.mock('primevue/usetoast', () => ({
  useToast: () => ({ add: vi.fn() }),
}));

vi.mock('@utils', () => ({
  getAppTagInfo: vi.fn(),
}));

vi.mock('@components/components/Buttons/ButtonInfo.vue', async () => {
  const { defineComponent, h } = await import('vue');
  return { default: defineComponent({ setup: () => () => h('button') }) };
});
vi.mock('@components/components/Buttons/ButtonEdit.vue', async () => {
  const { defineComponent, h } = await import('vue');
  return { default: defineComponent({ setup: () => () => h('button') }) };
});
vi.mock('@components/components/Buttons/ButtonDelete.vue', async () => {
  const { defineComponent, h } = await import('vue');
  return { default: defineComponent({ setup: () => () => h('button') }) };
});

vi.mock('@components', async () => {
  const { defineComponent, h } = await import('vue');
  const stub = defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) });
  return {
    EmptyState: stub,
    ErrorState: stub,
    ProfilEtudiant: stub,
    SimpleSkeleton: stub,
    HeaderComponent: stub,
    ApplicationBadge: stub,
    EtudiantApplicationsDialog: stub,
  };
});

vi.mock('primevue', async () => {
  const { defineComponent, h } = await import('vue');
  return {
    Button: defineComponent({
      props: { label: String },
      setup: (props) => () => h('button', props.label),
    }),
  };
});

vi.mock('primevue/toggleswitch', async () => {
  const { defineComponent, h } = await import('vue');
  return {
    default: defineComponent({
      props: { modelValue: Boolean, inputId: String },
      emits: ['update:modelValue'],
      setup: (props, { emit }) => () => h('input', {
        id: props.inputId,
        type: 'checkbox',
        checked: props.modelValue,
        onChange: (event) => emit('update:modelValue', event.target.checked),
      }),
    }),
  };
});

import EtudiantsListeView from '../views/Etudiants/EtudiantsListeView.vue';
import { getEtudiantsScolariteService } from '../../../../shared/requests/etudiant_services/etudiantScolariteService.js';

const DataTableStub = defineComponent({
  props: {
    value: Array,
    totalRecords: Number,
    filters: Object,
    selection: Array,
    scrollHeight: String,
    scrollable: Boolean,
    lazy: Boolean,
    stripedRows: Boolean,
    paginator: Boolean,
    first: Number,
    rows: Number,
    rowsPerPageOptions: Array,
    dataKey: String,
    filterDisplay: String,
    loading: Boolean,
    globalFilterFields: Array,
  },
  setup: (props, { slots }) => () => h('div', { 'data-total': String(props.totalRecords ?? 0) }, [
    slots.header?.(),
    slots.default?.(),
    slots.footer?.(),
  ]),
});

const ColumnStub = defineComponent({ setup: () => () => h('div') });
const SelectStub = defineComponent({ setup: () => () => h('select') });
const InputTextStub = defineComponent({ setup: () => () => h('input') });
const DialogStub = defineComponent({
  props: { visible: Boolean },
  setup: (props, { slots }) => () => (props.visible ? h('div', slots.default?.()) : null),
});
const RouterLinkStub = defineComponent({ setup: (_, { slots }) => () => h('a', slots.default?.()) });

const flush = async () => {
  await Promise.resolve();
  await nextTick();
  await Promise.resolve();
  await nextTick();
};

const mountView = async () => {
  const container = document.createElement('div');
  document.body.appendChild(container);
  const app = createApp(EtudiantsListeView);
  app.config.globalProperties.$route = mocks.route;
  app.directive('tooltip', {});
  app.component('DataTable', DataTableStub);
  app.component('Column', ColumnStub);
  app.component('Select', SelectStub);
  app.component('InputText', InputTextStub);
  app.component('Dialog', DialogStub);
  app.component('RouterLink', RouterLinkStub);
  app.mount(container);
  await flush();
  await flush();
  return {
    container,
    unmount: () => {
      app.unmount();
      container.remove();
    },
  };
};

describe('EtudiantsListeView - filtre étudiants en formation', () => {
  beforeEach(() => {
    mocks.route = reactive({ name: 'etudiants-liste', params: {}, query: {} });
    mocks.usersStore = reactive({ departementDefaut: { id: 10 } });
    mocks.anneeUnivStore = reactive({ selectedAnneeUniv: { id: 2 } });
    mocks.getAnneesService.mockResolvedValue([{ id: 3, libelle: 'BUT 1' }]);

    const listeAvecTotal = [{ id: 1, etudiant: { id: 100, nom: 'Doe', prenom: 'Jane', mailUniv: 'jane@univ.fr' }, annee: [] }];
    listeAvecTotal.totalItems = 1;
    mocks.getEtudiantsScolariteService.mockResolvedValue(listeAvecTotal);
  });

  afterEach(() => {
    vi.clearAllMocks();
  });

  it('active le filtre enFormation par défaut au chargement initial', async () => {
    const { container, unmount } = await mountView();

    const toggle = container.querySelector('#en-formation-filter');
    expect(toggle).not.toBeNull();
    expect(toggle.checked).toBe(true);

    expect(mocks.getEtudiantsScolariteService).toHaveBeenCalledWith(
      expect.objectContaining({
        departement: 10,
        anneeUniversitaire: 2,
        actif: true,
        enFormation: true,
        page: 1,
      }),
      '/liste'
    );

    unmount();
  });

  it('recharge la liste avec enFormation=false lorsque le filtre est désactivé', async () => {
    const { container, unmount } = await mountView();
    mocks.getEtudiantsScolariteService.mockClear();

    const listeTous = [
      { id: 1, etudiant: { id: 100, nom: 'Doe', prenom: 'Jane', mailUniv: 'jane@univ.fr' }, annee: [] },
      { id: 2, etudiant: { id: 101, nom: 'Sorti', prenom: 'John', mailUniv: 'john@univ.fr' }, annee: [] },
    ];
    listeTous.totalItems = 2;
    mocks.getEtudiantsScolariteService.mockResolvedValueOnce(listeTous);

    const toggle = container.querySelector('#en-formation-filter');
    toggle.checked = false;
    toggle.dispatchEvent(new Event('change'));
    await flush();

    expect(mocks.getEtudiantsScolariteService).toHaveBeenCalledWith(
      expect.objectContaining({
        enFormation: false,
        page: 1,
      }),
      '/liste'
    );
    expect(container.querySelector('[data-total]')?.getAttribute('data-total')).toBe('2');

    unmount();
  });

  it('transmet enFormation=true et enFormation=false dans etudiantScolariteService sans muter params', async () => {
    mocks.apiGet.mockResolvedValue({ member: [], totalItems: 0 });
    const params = {
      departement: 10,
      enFormation: false,
      filters: { nom: { value: 'Dupont' } },
    };

    await getEtudiantsScolariteService(params, '/liste');

    expect(mocks.apiGet).toHaveBeenCalledWith('/api/liste/etudiant_scolarites', {
      params: {
        departement: 10,
        enFormation: false,
        nom: 'Dupont',
      },
    });
    expect(params.filters).toBeDefined();
    expect(params.nom).toBeUndefined();
  });
});
