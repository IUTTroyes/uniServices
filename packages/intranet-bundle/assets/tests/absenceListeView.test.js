import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, inject, nextTick, provide, toRef } from 'vue';

const mocks = vi.hoisted(() => ({
  apiGet: vi.fn(),
  route: null,
  routerReplace: vi.fn(),
  routerPush: vi.fn(),
  usersStore: null,
  anneeStore: null,
}));

vi.mock('@stores', () => ({
  useUsersStore: () => mocks.usersStore,
  useAnneeStore: () => mocks.anneeStore,
}));

vi.mock('@helpers/axios', () => ({
  default: {
    get: mocks.apiGet,
    post: vi.fn(),
    delete: vi.fn(),
  },
}));

vi.mock('@helpers/toast.js', () => ({
  showSuccess: vi.fn(),
  showDanger: vi.fn(),
}));

vi.mock('vue-router', () => ({
  useRoute: () => mocks.route,
  useRouter: () => ({ replace: mocks.routerReplace, push: mocks.routerPush }),
}));

vi.mock('@components', async () => {
  const { defineComponent, h } = await import('vue');
  const stub = defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) });
  return {
    EmptyState: stub,
    ErrorState: stub,
    ListSkeleton: stub,
    SimpleSkeleton: stub,
    HeaderComponent: stub,
    ButtonDelete: stub,
    Kpi: stub,
    EdtEventRow: stub,
    ButtonInfo: stub,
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

const DataTableStub = defineComponent({
  name: 'DataTableStub',
  props: {
    value: Array,
    filters: Object,
    filterDisplay: String,
    loading: Boolean,
    lazy: Boolean,
    stripedRows: Boolean,
    paginator: Boolean,
    first: Number,
    rows: Number,
    rowsPerPageOptions: Array,
    totalRecords: Number,
  },
  emits: ['page', 'update:filters'],
  setup(props, { emit, slots }) {
    provide('dtFilters', toRef(props, 'filters'));

    return () => h('div', {
      'data-testid': 'absences-datatable',
      'data-paginator': String(props.paginator),
      'data-filter-display': String(props.filterDisplay ?? ''),
      'data-loading': String(Boolean(props.loading)),
      'data-first': String(props.first),
      'data-rows': String(props.rows),
      'data-total-records': String(props.totalRecords),
      'data-row-options': JSON.stringify(props.rowsPerPageOptions),
    }, [
      h('div', { 'data-testid': 'datatable-columns' }, slots.default?.()),
      (!props.value || props.value.length === 0) ? slots.empty?.() : null,
      h('button', {
        type: 'button',
        'data-testid': 'next-page-btn',
        onClick: () => emit('page', { page: 1, rows: props.rows }),
      }, 'Next'),
      slots.footer?.(),
    ]);
  },
});

const SelectStub = defineComponent({
  props: {
    modelValue: null,
    options: Array,
    inputId: String,
    placeholder: String,
    optionLabel: String,
    optionValue: String,
    optionGroupChildren: String,
  },
  emits: ['update:modelValue', 'change'],
  setup(props, { emit }) {
    const flattenOptions = () => {
      const list = Array.isArray(props.options) ? props.options : [];
      if (!props.optionGroupChildren) {
        return list;
      }
      return list.flatMap((group) => group[props.optionGroupChildren] ?? []);
    };

    return () => h('select', {
      id: props.inputId,
      'data-options': JSON.stringify(props.options ?? []),
      value: props.modelValue === null || props.modelValue === undefined ? '' : String(props.modelValue),
      onChange: (event) => {
        const raw = event.target.value;
        let parsed = null;
        if (raw === 'true') parsed = true;
        else if (raw === 'false') parsed = false;
        else if (raw !== '') parsed = Number.isNaN(Number(raw)) ? raw : Number(raw);
        emit('update:modelValue', parsed);
        emit('change', { value: parsed });
      },
    }, [
      h('option', { value: '' }, props.placeholder ?? ''),
      ...flattenOptions().map((opt) => {
        const val = typeof opt === 'object' && opt !== null ? opt[props.optionValue ?? 'value'] : opt;
        const label = typeof opt === 'object' && opt !== null ? opt[props.optionLabel ?? 'label'] : opt;
        return h('option', { value: String(val) }, String(label ?? val));
      }),
    ]);
  },
});

const InputTextStub = defineComponent({
  props: {
    id: String,
    modelValue: String,
    placeholder: String,
    size: String,
  },
  emits: ['update:modelValue', 'input'],
  setup(props, { emit }) {
    return () => h('input', {
      id: props.id,
      value: props.modelValue ?? '',
      placeholder: props.placeholder,
      onInput: (event) => {
        emit('update:modelValue', event.target.value);
        emit('input', event);
      },
    });
  },
});

const ColumnStub = defineComponent({
  props: {
    field: String,
    header: String,
    showFilterMenu: Boolean,
  },
  setup(props, { slots }) {
    const dtFilters = inject('dtFilters', null);

    return () => {
      if (!slots.filter) {
        return null;
      }
      const filterModel = dtFilters?.value && props.field ? dtFilters.value[props.field] : undefined;
      return h('div', { 'data-column-filter': props.field ?? 'actions' }, [
        slots.filter({
          filterModel: filterModel ?? { value: null },
          filterCallback: () => {},
        }),
      ]);
    };
  },
});
const BadgeStub = defineComponent({ setup: (_, { slots }) => () => h('span', slots.default?.()) });
const DialogStub = defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) });
const ChartStub = defineComponent({ setup: () => () => h('div') });

import AbsenceListeView from '../views/Absence/AbsenceListeView.vue';

vi.mock('@requests', async () => {
  const actual = await vi.importActual('../../../../shared/requests/etudiant_services/etudiantAbsenceService.js');
  return {
    getAnneeService: vi.fn(),
    getEtudiantAbsencesService: actual.getEtudiantAbsencesService,
    deleteEtudiantAbsenceService: actual.deleteEtudiantAbsenceService,
    getSemestresService: vi.fn().mockResolvedValue([
      { id: 42, libelle: 'S3 - Dev FI' },
      { id: 43, libelle: 'S4-Dweb-FI' },
    ]),
    getGroupesService: vi.fn().mockImplementation(async ({ semestre }) => {
      if (semestre === 42) {
        return [
          { id: 310, libelle: 'CM S3', type: 'CM' },
          { id: 311, libelle: 'TD AB', type: 'TD' },
          { id: 313, libelle: 'TP A', type: 'TP' },
          { id: 314, libelle: 'LV', type: 'LV' },
        ];
      }
      return [
        { id: 318, libelle: 'TD AB', type: 'TD' },
        { id: 319, libelle: 'TP A', type: 'TP' },
      ];
    }),
  };
});

const flush = async () => {
  await nextTick();
  await Promise.resolve();
  await new Promise((resolve) => setTimeout(resolve, 0));
  await nextTick();
};

describe('AbsenceListeView - pagination et filtres des absences', () => {
  let container;
  let app;

  const mountView = async () => {
    const ContexteStub = defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) });

    app = createApp({
      render: () => h(AbsenceListeView),
    });
    app.component('DataTable', DataTableStub);
    app.component('Select', SelectStub);
    app.component('InputText', InputTextStub);
    app.component('Column', ColumnStub);
    app.component('Badge', BadgeStub);
    app.component('Dialog', DialogStub);
    app.component('Chart', ChartStub);
    app.component('ContexteSelection', ContexteStub);
    app.component('router-link', defineComponent({ setup: (_, { slots }) => () => h('a', slots.default?.()) }));

    app.mount(container);
    await flush();
    await flush();
  };

  beforeEach(() => {
    container = document.createElement('div');
    document.body.appendChild(container);
    localStorage.setItem('selectedAnneeUniv', JSON.stringify({ id: 9 }));

    mocks.route = {
      name: 'liste-absences',
      params: { anneeId: '38' },
      query: {},
    };
    mocks.usersStore = { departementDefaut: { id: 1 } };
    mocks.anneeStore = {
      annees: [{ id: 38, libelle: 'BUT 2 MMI' }],
      annee: { id: 38, libelle: 'BUT 2 MMI' },
      setSelectedAnnee: vi.fn().mockResolvedValue(undefined),
      getAnneesDepartement: vi.fn().mockResolvedValue(undefined),
    };

    mocks.apiGet.mockImplementation(async (url, config) => {
      if (url === '/api/administration/stats/etudiant_absences') {
        return { status: 200, data: { member: [] } };
      }

      const page = config?.params?.page ?? 1;
      const itemsPerPage = config?.params?.itemsPerPage ?? 50;
      return {
        status: 200,
        data: {
          totalItems: 161,
          member: Array.from({ length: page === 1 ? itemsPerPage : 11 }, (_, idx) => ({
            id: `episode-${page}-${idx}`,
            etudiantDisplay: `Étudiant ${idx}`,
            dateDebut: '2025-10-01',
            dateFin: '2025-10-01',
            joursCount: 1,
            creneauxCount: 1,
            justifiee: false,
            absences: [],
          })),
        },
      };
    });
  });

  afterEach(() => {
    if (app) {
      app.unmount();
      app = null;
    }
    container?.remove();
    localStorage.clear();
    vi.clearAllMocks();
  });

  it('charge 50 lignes par défaut, expose totalRecords réel et recharge sur changement de page', async () => {
    await mountView();

    expect(mocks.apiGet).toHaveBeenCalledWith('/api/administration/etudiant_absences', {
      params: {
        annee: 38,
        anneeUniversitaire: 9,
        itemsPerPage: 50,
        page: 1,
      },
    });

    const tableEl = container.querySelector('[data-testid="absences-datatable"]');
    expect(tableEl).not.toBeNull();
    expect(tableEl.getAttribute('data-paginator')).toBe('true');
    expect(tableEl.getAttribute('data-filter-display')).toBe('row');
    expect(tableEl.getAttribute('data-rows')).toBe('50');
    expect(tableEl.getAttribute('data-first')).toBe('0');
    expect(tableEl.getAttribute('data-total-records')).toBe('161');
    expect(tableEl.getAttribute('data-row-options')).toBe(JSON.stringify([10, 20, 50, 100]));

    await flush();
    container.querySelector('[data-testid="next-page-btn"]').click();
    await flush();
    await flush();

    expect(mocks.apiGet).toHaveBeenCalledWith('/api/administration/etudiant_absences', {
      params: {
        annee: 38,
        anneeUniversitaire: 9,
        itemsPerPage: 50,
        page: 2,
      },
    });
    expect(container.querySelector('[data-testid="absences-datatable"]').getAttribute('data-first')).toBe('50');
  });

  it('filtre les absences par nom/prénom, groupe TD/TP uniquement et justification avec remise en page 1', async () => {
    await mountView();

    const groupeSelect = container.querySelector('#filter-groupe');
    const groupeOptions = JSON.parse(groupeSelect.getAttribute('data-options'));
    expect(groupeOptions).toEqual([
      {
        label: 'S3 - Dev FI',
        items: [
          { label: 'TD AB', value: 311 },
          { label: 'TP A', value: 313 },
        ],
      },
      {
        label: 'S4-Dweb-FI',
        items: [
          { label: 'TD AB', value: 318 },
          { label: 'TP A', value: 319 },
        ],
      },
    ]);

    // Aller en page 2 d'abord pour vérifier la remise à zéro lors du filtrage
    container.querySelector('[data-testid="next-page-btn"]').click();
    await flush();
    expect(container.querySelector('[data-testid="absences-datatable"]').getAttribute('data-first')).toBe('50');

    // Sélectionner groupe TD AB (311)
    groupeSelect.value = '311';
    groupeSelect.dispatchEvent(new Event('change'));
    await new Promise((resolve) => setTimeout(resolve, 300));
    await flush();

    expect(mocks.apiGet).toHaveBeenLastCalledWith('/api/administration/etudiant_absences', {
      params: {
        annee: 38,
        anneeUniversitaire: 9,
        itemsPerPage: 50,
        page: 1,
        groupe: 311,
      },
    });
    expect(container.querySelector('[data-testid="absences-datatable"]').getAttribute('data-first')).toBe('0');

    // Sélectionner Non justifiée (false)
    const justifieeSelect = container.querySelector('#filter-justifiee');
    justifieeSelect.value = 'false';
    justifieeSelect.dispatchEvent(new Event('change'));
    await new Promise((resolve) => setTimeout(resolve, 300));
    await flush();

    expect(mocks.apiGet).toHaveBeenLastCalledWith('/api/administration/etudiant_absences', {
      params: {
        annee: 38,
        anneeUniversitaire: 9,
        itemsPerPage: 50,
        page: 1,
        groupe: 311,
        justifiee: false,
      },
    });

    // Saisir nom/prénom (debounced 250ms)
    const searchInput = container.querySelector('#filter-etudiant');
    searchInput.value = 'Dupont';
    searchInput.dispatchEvent(new Event('input'));
    await new Promise((resolve) => setTimeout(resolve, 300));
    await flush();

    expect(mocks.apiGet).toHaveBeenLastCalledWith('/api/administration/etudiant_absences', {
      params: {
        annee: 38,
        anneeUniversitaire: 9,
        itemsPerPage: 50,
        page: 1,
        etudiant: 'Dupont',
        groupe: 311,
        justifiee: false,
      },
    });

    // Réinitialiser les filtres
    const resetBtn = Array.from(container.querySelectorAll('button')).find((btn) => btn.textContent?.includes('Réinitialiser'));
    expect(resetBtn).toBeDefined();
    resetBtn.click();
    await flush();

    expect(mocks.apiGet).toHaveBeenLastCalledWith('/api/administration/etudiant_absences', {
      params: {
        annee: 38,
        anneeUniversitaire: 9,
        itemsPerPage: 50,
        page: 1,
      },
    });
  });
});
