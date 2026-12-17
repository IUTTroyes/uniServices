import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, reactive } from 'vue';

const mocks = vi.hoisted(() => ({
  getAnneesService: vi.fn(),
  getSemestresService: vi.fn(),
  getCommissionSemestre: vi.fn(),
  validerCommission: vi.fn(),
  rouvrirCommission: vi.fn(),
  restaurerCommission: vi.fn(),
  getHistoriqueCommission: vi.fn(),
  route: null,
  routerReplace: vi.fn(),
  anneeStore: null,
  anneeUnivStore: null,
  usersStore: null,
}));

vi.mock('@stores', () => ({
  useAnneeStore: () => mocks.anneeStore,
  useAnneeUnivStore: () => mocks.anneeUnivStore,
  useUsersStore: () => mocks.usersStore,
}));

vi.mock('@requests', () => ({
  getAnneesService: mocks.getAnneesService,
  getSemestresService: mocks.getSemestresService,
}));

vi.mock('vue-router', () => ({
  useRoute: () => mocks.route,
  useRouter: () => ({ replace: mocks.routerReplace }),
}));

vi.mock('@/service/commissionService', () => ({
  getCommissionSemestreService: mocks.getCommissionSemestre,
  validerCommissionService: mocks.validerCommission,
  rouvrirCommissionService: mocks.rouvrirCommission,
  restaurerCommissionService: mocks.restaurerCommission,
  getHistoriqueCommissionService: mocks.getHistoriqueCommission,
}));

vi.mock('@components', async () => {
  const { defineComponent, h } = await import('vue');
  const stub = defineComponent({ setup: () => () => h('div') });
  // ValidatedInput simplifié : un champ natif portant l'id (= name) et relayant la saisie.
  const ValidatedInput = defineComponent({
    props: { modelValue: null, name: String, type: String, disabled: Boolean },
    emits: ['update:modelValue'],
    setup: (props, { emit }) => () => h(props.type === 'textarea' ? 'textarea' : 'input', {
      id: props.name,
      value: props.modelValue,
      disabled: props.disabled,
      onInput: (event) => emit('update:modelValue', event.target.value),
    }),
  });
  return { ErrorState: stub, HeaderComponent: stub, ListSkeleton: stub, SimpleSkeleton: stub, Kpi: stub, ValidatedInput, validationRules: { required: {} } };
});

vi.mock('@heroicons/vue/24/outline', () => ({
  UsersIcon: {},
  ChartBarIcon: {},
  ArrowsRightLeftIcon: {},
  CheckCircleIcon: {},
  AcademicCapIcon: {},
}));

vi.mock('../views/Administration/SousCommission/components/SousCommissionApcTable.vue', async () => {
  const { defineComponent, h } = await import('vue');
  return {
    default: defineComponent({
      props: { rows: { type: Array, default: () => [] } },
      setup: (props) => () => h('div', { 'data-testid': 'commission-apc-table', 'data-rows': String(props.rows.length) }),
    }),
  };
});

vi.mock('../views/Administration/SousCommission/components/SousCommissionClassiqueTable.vue', async () => {
  const { defineComponent, h } = await import('vue');
  return {
    default: defineComponent({
      props: { rows: { type: Array, default: () => [] } },
      setup: (props) => () => h('div', { 'data-testid': 'commission-classique-table', 'data-rows': String(props.rows.length) }),
    }),
  };
});

import SousCommissionView from '../views/Administration/SousCommission/SousCommissionView.vue';

const SelectStub = defineComponent({
  props: {
    modelValue: Object,
    options: { type: Array, default: () => [] },
    inputId: String,
    optionLabel: String,
    placeholder: String,
    disabled: Boolean,
  },
  emits: ['update:modelValue'],
  setup(props, { emit }) {
    return () => h('select', {
      id: props.inputId,
      value: String(props.modelValue?.id ?? ''),
      disabled: props.disabled,
      onChange: (event) => emit('update:modelValue', props.options.find((item) => String(item.id) === event.target.value) ?? null),
    }, [
      h('option', { value: '' }, props.placeholder),
      ...props.options.map((item) => h('option', { key: item.id, value: String(item.id) }, item[props.optionLabel])),
    ]);
  },
});

const annees = [
  { id: 1, libelle: 'Première année' },
  { id: 2, libelle: 'Deuxième année' },
];

const commission = {
  rows: [],
  columns: [],
  mode: 'classique',
  statistiques: {},
  validation: {},
  erreurs: [],
};

let mountedApps;

const flushUpdates = async () => {
  for (let index = 0; index < 8; index++) {
    await Promise.resolve();
    await nextTick();
  }
};

const mountView = () => {
  const container = document.createElement('div');
  document.body.appendChild(container);
  const app = createApp(SousCommissionView);
  app.component('Select', SelectStub);
  app.component('Tag', defineComponent({ setup: () => () => h('div') }));
  app.component('Message', defineComponent({
    props: { severity: String },
    setup: (props, { slots }) => () => h('div', { 'data-testid': 'commission-message', 'data-severity': props.severity }, slots.default?.()),
  }));
  app.component('Button', defineComponent({
    props: { label: String, disabled: Boolean },
    setup: (props) => () => h('button', { type: 'button', disabled: props.disabled }, props.label),
  }));
  app.component('Dialog', defineComponent({
    props: { visible: Boolean },
    setup: (props, { slots }) => () => props.visible ? h('section', slots.default?.()) : null,
  }));
  app.component('InputText', defineComponent({
    props: { modelValue: String },
    emits: ['update:modelValue'],
    setup: (props, { emit }) => () => h('input', {
      value: props.modelValue,
      onInput: (event) => emit('update:modelValue', event.target.value),
    }),
  }));
  app.mount(container);
  mountedApps.push({ app, container });
  return container;
};

describe('SousCommissionView - contexte de sélection', () => {
  beforeEach(() => {
    mountedApps = [];
    vi.clearAllMocks();
    mocks.route = reactive({ name: 'sous-commission', params: { anneeId: '2' }, query: {} });
    mocks.routerReplace.mockImplementation(async ({ params }) => {
      Object.assign(mocks.route.params, params);
    });
    mocks.anneeStore = reactive({ annee: null });
    mocks.anneeUnivStore = reactive({ selectedAnneeUniv: { id: 10 } });
    mocks.usersStore = reactive({ departementDefaut: { id: 5 } });
    mocks.getAnneesService.mockResolvedValue(annees);
    mocks.getSemestresService.mockImplementation(async ({ annee: anneeId }) => [{
      id: anneeId * 10,
      libelle: `Semestre ${anneeId}`,
    }]);
    mocks.getCommissionSemestre.mockResolvedValue(commission);
  });

  afterEach(() => {
    mountedApps.forEach(({ app, container }) => {
      app.unmount();
      container.remove();
    });
  });

  it('initialise le contexte depuis l’année de la route', async () => {
    const container = mountView();
    await flushUpdates();

    expect(mocks.getAnneesService).toHaveBeenCalledWith({ departement: 5, anneeUniversitaire: 10, actif: true }, '/liste', false);
    expect(mocks.getSemestresService).toHaveBeenCalledWith({ annee: 2, anneeUniversitaire: 10 });
    expect(mocks.getCommissionSemestre).toHaveBeenCalledWith(20);
    expect(container.querySelector('[aria-live="polite"]').textContent).toBe('Deuxième année · Semestre 2');
  });

  it('synchronise le changement d’année et recharge les semestres et la commission', async () => {
    const container = mountView();
    await flushUpdates();

    const selectAnnee = container.querySelector('#contexte-annee');
    selectAnnee.value = '1';
    selectAnnee.dispatchEvent(new Event('change', { bubbles: true }));
    await flushUpdates();

    expect(mocks.routerReplace).toHaveBeenCalledWith({
      name: 'sous-commission',
      params: { anneeId: '1' },
      query: {},
    });
    expect(mocks.getSemestresService).toHaveBeenLastCalledWith({ annee: 1, anneeUniversitaire: 10 });
    expect(mocks.getCommissionSemestre).toHaveBeenLastCalledWith(10);
    expect(container.querySelector('[aria-live="polite"]').textContent).toBe('Première année · Semestre 1');
  });

  it('vide le contexte si aucune année n’est disponible', async () => {
    mocks.getAnneesService.mockResolvedValueOnce([]);
    const container = mountView();
    await flushUpdates();

    expect(mocks.getSemestresService).not.toHaveBeenCalled();
    expect(mocks.getCommissionSemestre).not.toHaveBeenCalled();
    expect(container.querySelector('[aria-live="polite"]').textContent).toBe('Sélectionnez votre contexte');
  });

  it('recharge les données quand l’année universitaire change en externe', async () => {
    const container = mountView();
    await flushUpdates();
    mocks.getAnneesService.mockResolvedValueOnce([{ id: 3, libelle: 'Troisième année' }]);

    mocks.anneeUnivStore.selectedAnneeUniv = { id: 20 };
    await flushUpdates();

    expect(mocks.getAnneesService).toHaveBeenLastCalledWith({ departement: 5, anneeUniversitaire: 20, actif: true }, '/liste', false);
    expect(mocks.getSemestresService).toHaveBeenLastCalledWith({ annee: 3, anneeUniversitaire: 20 });
    expect(mocks.getCommissionSemestre).toHaveBeenLastCalledWith(30);
    expect(mocks.routerReplace).toHaveBeenLastCalledWith({
      name: 'sous-commission',
      params: { anneeId: '3' },
      query: {},
    });
    expect(container.querySelector('[aria-live="polite"]').textContent).toBe('Troisième année · Semestre 3');
  });
  it('restaure la révision choisie avec un motif et le numéro de la dernière révision', async () => {
    const validePar = { prenom: 'Camille', nom: 'Martin' };
    const source = { id: 1, numero: 1, validePar, invalideeLe: '2026-11-18', vue: commission };
    const courante = { id: 2, numero: 2, validePar, vue: commission };
    mocks.getHistoriqueCommission.mockResolvedValue([courante, source]);
    mocks.restaurerCommission.mockResolvedValue({
      ...commission,
      validation: { etat: 'validee', revision: { ...courante, numero: 3 } },
    });

    const container = mountView();
    await flushUpdates();
    const boutons = (label) => [...container.querySelectorAll('button')].filter((button) => button.textContent === label);
    boutons('Historique des validations')[0].click();
    await flushUpdates();

    expect(boutons('Restaurer cette révision')).toHaveLength(1);
    boutons('Restaurer cette révision')[0].click();
    await flushUpdates();
    expect(boutons('Confirmer la restauration')[0].disabled).toBe(true);

    const motif = container.querySelector('#motif-restauration');
    motif.value = '  Décision réexaminée  ';
    motif.dispatchEvent(new Event('input', { bubbles: true }));
    await flushUpdates();
    expect(boutons('Confirmer la restauration')[0].disabled).toBe(false);
    motif.form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    await flushUpdates();

    expect(mocks.restaurerCommission).toHaveBeenCalledWith(20, 1, 2, 'Décision réexaminée');
    expect(container.querySelector('#motif-restauration')).toBeNull();
  });

  it('affiche le tableau des résultats même si la validation est impossible à cause d’erreurs', async () => {
    mocks.getCommissionSemestre.mockResolvedValueOnce({
      ...commission,
      mode: 'apc',
      rows: [
        { scolariteSemestreId: 101, nom: 'Durand', prenom: 'Alice', cells: {}, moyenne: null, decision: null, decisionLibelle: 'Incomplet', uesValidees: 0 },
      ],
      erreurs: ['Note manquante : inscription 101, évaluation 5.'],
      validation: { etat: 'ouverte', numeroRevision: 0 },
    });

    const container = mountView();
    await flushUpdates();

    const table = container.querySelector('[data-testid="commission-apc-table"]');
    expect(table).not.toBeNull();
    expect(table.getAttribute('data-rows')).toBe('1');
    const message = container.querySelector('[data-testid="commission-message"]');
    expect(message).not.toBeNull();
    expect(message.textContent).toContain('Note manquante : inscription 101, évaluation 5.');
    const validerBtn = [...container.querySelectorAll('button')].find((button) => button.textContent === 'Valider le semestre');
    expect(validerBtn).toBeDefined();
    expect(validerBtn.disabled).toBe(true);
  });

  it('affiche le tableau classique quand des résultats sont chargés sans erreur', async () => {
    mocks.getCommissionSemestre.mockResolvedValueOnce({
      ...commission,
      mode: 'classique',
      rows: [
        { scolariteSemestreId: 102, nom: 'Dupont', prenom: 'Jean', cells: {}, moyenne: 12.5, decision: true, decisionLibelle: 'Semestre validé', uesValidees: 2 },
      ],
      erreurs: [],
      validation: { etat: 'ouverte', numeroRevision: 0 },
    });

    const container = mountView();
    await flushUpdates();

    const table = container.querySelector('[data-testid="commission-classique-table"]');
    expect(table).not.toBeNull();
    expect(table.getAttribute('data-rows')).toBe('1');
    expect(container.querySelector('[data-testid="commission-message"]')).toBeNull();
    const validerBtn = [...container.querySelectorAll('button')].find((button) => button.textContent === 'Valider le semestre');
    expect(validerBtn.disabled).toBe(false);
  });
});