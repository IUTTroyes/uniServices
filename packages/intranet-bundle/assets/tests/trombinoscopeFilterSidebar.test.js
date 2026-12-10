import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, ref } from 'vue';

const mocks = vi.hoisted(() => ({
  getSemestresService: vi.fn(),
  getGroupesService: vi.fn(),
  usersStore: { departementDefaut: { id: 1, libelle: 'MMI' } },
  anneeUnivStore: { selectedAnneeUniv: { id: 9, libelle: '2026-2027' }, anneeUniv: { id: 9 } },
}));

vi.mock('@stores', () => ({
  useUsersStore: () => mocks.usersStore,
  useAnneeUnivStore: () => mocks.anneeUnivStore,
}));

vi.mock('@requests', () => ({
  getSemestresService: mocks.getSemestresService,
  getGroupesService: mocks.getGroupesService,
}));

vi.mock('primevue/inputtext', async () => {
  const { defineComponent, h } = await import('vue');
  return {
    default: defineComponent({
      props: { modelValue: String },
      emits: ['update:modelValue'],
      setup: (props, { emit }) => () => h('input', {
        value: props.modelValue,
        onInput: (e) => emit('update:modelValue', e.target.value),
      }),
    }),
  };
});

vi.mock('primevue/select', async () => {
  const { defineComponent, h } = await import('vue');
  return {
    default: defineComponent({
      props: {
        modelValue: [String, Number, Object],
        options: Array,
        ariaLabel: String,
      },
      emits: ['update:modelValue'],
      setup: (props) => () => h('select', {
        'aria-label': props.ariaLabel,
        'data-options': JSON.stringify(props.options || []),
      }),
    }),
  };
});

import FilterSidebar from '../components/Trombinoscope/FilterSidebar.vue';

const flushPromises = async () => {
  for (let i = 0; i < 6; i += 1) {
    await Promise.resolve();
    await nextTick();
  }
};

describe('FilterSidebar - listes de groupes TD/TP', () => {
  let host;
  let app;

  beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    mocks.getSemestresService.mockResolvedValue([{ id: 30, libelle: 'S1' }]);
    mocks.getGroupesService.mockImplementation(async (params) => {
      if (params.type === 'TD') {
        return [
          { id: 83, libelle: 'TD AB', type: 'TD' },
          { id: 84, libelle: 'TD CD', type: 'TD' },
        ];
      }
      if (params.type === 'TP') {
        return [
          { id: 87, libelle: 'TP A', type: 'TP' },
          { id: 88, libelle: 'TP B', type: 'TP' },
        ];
      }
      return [];
    });
  });

  afterEach(() => {
    app?.unmount();
    host.remove();
    vi.clearAllMocks();
  });

  it('charge immédiatement les groupes du bon type lors des clics TD puis TP sans inversion', async () => {
    const Wrapper = defineComponent({
      setup() {
        const filters = ref({
          mode: 'students',
          searchTerm: '',
          studentFilters: {
            semester: 30,
            groupType: null,
            group: null,
          },
          staffFilters: {
            statut: null,
            department: null,
          },
          sortBy: 'nom',
          sortOrder: 'asc',
          viewMode: 'grid',
        });

        const onUpdateFilters = (patch) => {
          filters.value = { ...filters.value, ...patch };
        };

        return () => h(FilterSidebar, {
          filters: filters.value,
          students: [],
          staff: [],
          onUpdateFilters,
        });
      },
    });

    app = createApp(Wrapper);
    app.mount(host);
    await flushPromises();

    const findButton = (label) => Array.from(host.querySelectorAll('button'))
      .find((b) => b.textContent.trim() === label);
    const getGroupOptions = () => {
      const sel = host.querySelector('select[aria-label="Groupe spécifique"]');
      return sel ? JSON.parse(sel.getAttribute('data-options') || '[]') : [];
    };

    // 1er clic sur TD (depuis Tous/null) -> doit immédiatement charger les groupes TD
    findButton('TD').click();
    await flushPromises();

    expect(mocks.getGroupesService).toHaveBeenCalledWith(
      { semestre: 30, type: 'TD', pagination: false },
      '/mini'
    );
    expect(getGroupOptions().map((g) => g.libelle)).toEqual(['TD AB', 'TD CD']);

    // Clic sur TP -> doit charger les groupes TP et non garder/charger TD
    findButton('TP').click();
    await flushPromises();

    expect(mocks.getGroupesService).toHaveBeenLastCalledWith(
      { semestre: 30, type: 'TP', pagination: false },
      '/mini'
    );
    expect(getGroupOptions().map((g) => g.libelle)).toEqual(['TP A', 'TP B']);

    // Retour sur TD -> doit recharger TD
    findButton('TD').click();
    await flushPromises();

    expect(mocks.getGroupesService).toHaveBeenLastCalledWith(
      { semestre: 30, type: 'TD', pagination: false },
      '/mini'
    );
    expect(getGroupOptions().map((g) => g.libelle)).toEqual(['TD AB', 'TD CD']);

    // Clic sur Tous -> masque le sélecteur de groupe spécifique
    findButton('Tous').click();
    await flushPromises();

    expect(host.querySelector('select[aria-label="Groupe spécifique"]')).toBeNull();
  });
});
