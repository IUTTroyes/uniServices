// @vitest-environment jsdom
// Modale « Droits et affectations » : onglets par niveau, sous-onglets par affectation, badges, état conservé.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, reactive } from 'vue';
import PrimeVue from 'primevue/config';
import Dialog from 'primevue/dialog';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import Badge from 'primevue/badge';
import Checkbox from 'primevue/checkbox';
import Panel from 'primevue/panel';
import Message from 'primevue/message';
import Button from 'primevue/button';
import MultiSelect from 'primevue/multiselect';
import Tooltip from 'primevue/tooltip';

// jsdom n'a pas ResizeObserver, utilisé par la barre d'onglets PrimeVue.
globalThis.ResizeObserver ??= class { observe() {} unobserve() {} disconnect() {} };
vi.mock('@config/uniServices.js', () => ({ tools: [{ urlSlug: 'intranet' }] }));
vi.mock('@utils', () => ({ CATEGORIES_PERSONNEL: [{ label: 'Enseignant', value: 'ENSEIGNANT' }, { label: 'BIATSS', value: 'BIATSS' }] }));
vi.mock('@utils/permissions', () => ({ hasPermission: () => true }));
vi.mock('@components', async () => {
  const stub = (nom) => defineComponent({ setup: () => () => h('div', { 'data-stub': nom }) });
  return {
    ValidatedInput: stub('validated-input'),
    ApplicationBadge: defineComponent({ props: ['app'], setup: (p) => () => h('span', p.app) }),
    ErrorState: stub('error'),
    SimpleSkeleton: stub('skeleton'),
    HabilitationRoles: (await import('@components/components/Permission/HabilitationRoles.vue')).default,
  };
});

import AccessPersonnelDialog from '../views/configuration/components/AccessPersonnelDialog.vue';

const direction = { groupe: 'direction', groupeLibelle: 'Direction', groupeOrdre: 0 };
const catalogue = {
  intranet: [
    { role: 'ROLE_CHEF_DEPARTEMENT', label: 'Chef de département', package: 'intranet', niveaux: ['departement'], ...direction },
    { role: 'ROLE_DIRECTEUR_ETUDES', label: 'Directeur des études', package: 'intranet', niveaux: ['departement'], ...direction },
    { role: 'ROLE_SCOLARITE', label: 'Scolarité', package: 'intranet', niveaux: ['etablissement'], groupe: 'pedagogie', groupeLibelle: 'Pédagogie et scolarité', groupeOrdre: 1 },
    { role: 'ROLE_TEACHER', label: 'Enseignant', package: 'intranet', niveaux: [], calcule: true },
  ],
  auth: [{ role: 'ROLE_RESP_SERVICE', label: 'Responsable de service', package: 'auth', niveaux: ['service'], ...direction }],
};

const personnel = (departements) => reactive({
  id: 7, prenom: 'Ada', nom: 'Lovelace', categorie: 'ENSEIGNANT',
  departements,
  acces: {
    instance: { permissions: [], packages: [], existe: true },
    etablissement: { permissions: ['ROLE_SCOLARITE'], packages: ['intranet'], existe: true },
    services: [],
    modulesEffectifs: { intranet: true },
  },
});

let montages = [];
const monter = async (p) => {
  const el = document.createElement('div');
  document.body.appendChild(el);
  const app = createApp({ setup: () => () => h(AccessPersonnelDialog, { isVisible: true, personnel: p, permissionCatalog: catalogue }) });
  app.use(PrimeVue);
  for (const [nom, composant] of Object.entries({ Dialog, Tabs, TabList, Tab, TabPanels, TabPanel, Badge, Checkbox, Panel, Message, Button, MultiSelect })) app.component(nom, composant);
  app.directive('tooltip', Tooltip);
  app.mount(el);
  montages.push(app);
  await nextTick(); await nextTick();
  return document.body;
};
afterEach(() => { montages.forEach(app => app.unmount()); montages = []; document.body.innerHTML = ''; });

const q = (racine, test) => racine.querySelector(`[data-test="${test}"]`);
const cliquer = async (element) => { element.click(); await nextTick(); await nextTick(); };
const ongletActif = (racine) => racine.querySelector('[data-test^="onglet-"][data-p-active="true"]')?.dataset.test;

describe('Droits et affectations en onglets', () => {
  it('ouvre le département par défaut, présenté en premier et marqué', async () => {
    const body = await monter(personnel([
      { id: 1, libelle: 'GMP', defaut: false, permissions: [], packages: [] },
      { id: 2, libelle: 'MMI', defaut: true, permissions: ['ROLE_CHEF_DEPARTEMENT'], packages: ['intranet'] },
    ]));
    expect(ongletActif(body)).toBe('onglet-departements');
    const sousOnglets = [...body.querySelectorAll('[data-test^="sous-onglet-departement-"]')];
    expect(sousOnglets.map(t => t.textContent.trim())).toEqual([expect.stringContaining('MMI'), expect.stringContaining('GMP')]);
    expect(sousOnglets[0].querySelector('.pi-star-fill')).not.toBeNull();
    expect(q(body, 'affectation-departement-2')).not.toBeNull();
  });

  it('ouvre l’établissement sans département par défaut, sans sous-onglet pour une affectation unique', async () => {
    const body = await monter(personnel([{ id: 1, libelle: 'GMP', defaut: false, permissions: [], packages: [] }]));
    expect(ongletActif(body)).toBe('onglet-etablissement');
    expect(body.querySelector('[data-test^="sous-onglet-"]')).toBeNull();
    expect(q(body, 'affectation-etablissement')).not.toBeNull();
  });

  it('compte les rôles cochés par niveau et garde un onglet vide visible', async () => {
    const body = await monter(personnel([
      { id: 1, libelle: 'GMP', defaut: true, permissions: ['ROLE_CHEF_DEPARTEMENT', 'ROLE_DIRECTEUR_ETUDES'], packages: [] },
      { id: 2, libelle: 'MMI', defaut: false, permissions: ['ROLE_DIRECTEUR_ETUDES'], packages: [] },
    ]));
    expect(q(body, 'badge-departements').textContent).toBe('3');
    expect(q(body, 'badge-etablissement').textContent).toBe('1');
    expect(q(body, 'badge-services').textContent).toBe('0');
    await cliquer(q(body, 'onglet-services'));
    expect(q(body, 'vide').textContent).toContain('Aucune affectation de service');
  });

  it('conserve les modifications d’un onglet à l’autre et signale le niveau modifié', async () => {
    const p = personnel([{ id: 1, libelle: 'GMP', defaut: true, permissions: [], packages: [] }]);
    const body = await monter(p);
    expect(q(body, 'modifie-departements')).toBeNull();
    await cliquer(body.querySelector('#role-departement-1-ROLE_DIRECTEUR_ETUDES'));
    expect(q(body, 'modifie-departements')).not.toBeNull();
    expect(q(body, 'modifie-etablissement')).toBeNull();

    await cliquer(q(body, 'onglet-etablissement'));
    expect(ongletActif(body)).toBe('onglet-etablissement');
    await cliquer(q(body, 'onglet-departements'));
    expect(body.querySelector('#role-departement-1-ROLE_DIRECTEUR_ETUDES').checked).toBe(true);
    expect(p.departements[0].permissions).toEqual(['ROLE_DIRECTEUR_ETUDES']);
    expect(q(body, 'badge-departements').textContent).toBe('1');
  });
});
