import { describe, it, expect, vi, afterEach } from 'vitest';
import { createApp, defineComponent, h, nextTick } from 'vue';

const api = vi.hoisted(() => ({ get: vi.fn() }));
vi.mock('@helpers/axios', () => ({ default: api }));
vi.mock('@components', () => ({
  HeaderComponent: defineComponent({ setup: () => () => h('header') }),
  ListSkeleton: defineComponent({ setup: () => () => h('div', 'Chargement') }),
}));
vi.mock('primevue/message', () => ({ default: defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) }) }));
vi.mock('../views/configuration/OrganisationStructures.vue', () => ({
  default: defineComponent({ props: ['organisation'], emits: ['saved'], setup: (props, { emit }) => () => h('button', { onClick: () => emit('saved') }, props.organisation.services.map(s => s.libelle).join(',')) }),
}));
vi.mock('../views/configuration/OrganisationAcces.vue', () => ({
  default: defineComponent({ props: ['organisation'], setup: props => () => h('div', { class: 'acces' }, props.organisation.services.map(s => s.libelle).join(',')) }),
}));

import OrganisationPersonnelsView from '../views/configuration/OrganisationPersonnelsView.vue';
import routes from '../router/modules/configurationRoutes.js';

let app;
let el;
const attendre = async () => { await new Promise(resolve => setTimeout(resolve, 0)); await nextTick(); };
const monter = () => {
  el = document.createElement('div');
  document.body.appendChild(el);
  app = createApp(OrganisationPersonnelsView);
  app.mount(el);
};
afterEach(() => { app?.unmount(); el?.remove(); app = null; el = null; api.get.mockReset(); });

describe('Structures et personnels', () => {
  it('protège la route', () => {
    expect(routes.find(route => route.name === 'organisation-personnels')).toMatchObject({ path: 'organisation-personnels', meta: { permission: 'isSuperAdmin' } });
  });

  it('charge et actualise les données des deux composants après un enregistrement', async () => {
    api.get.mockResolvedValueOnce({ data: { etablissements: [], services: [{ libelle: 'Initial' }] } })
      .mockResolvedValueOnce({ data: { etablissements: [], services: [{ libelle: 'Actualisé' }] } });
    monter();
    await attendre();
    expect(api.get).toHaveBeenCalledWith('/api/organisation/administration');
    expect(el.querySelector('.acces').textContent).toBe('Initial');
    el.querySelector('button').click();
    await attendre();
    expect(api.get).toHaveBeenCalledTimes(2);
    expect(el.querySelector('button').textContent).toBe('Actualisé');
    expect(el.querySelector('.acces').textContent).toBe('Actualisé');
  });

  it('affiche une erreur de chargement', async () => {
    api.get.mockRejectedValueOnce({ response: { data: { detail: 'Accès refusé' } } });
    monter();
    await attendre();
    expect(el.textContent).toContain('Accès refusé');
    expect(el.querySelector('.acces')).toBeNull();
  });
});