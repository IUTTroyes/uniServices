// @vitest-environment jsdom
// Rôles d'un niveau dans la modale « Droits et affectations » : fonctions, héritage, réservés, modules inactifs.
import { afterEach, describe, expect, it } from 'vitest';
import { createApp, h, nextTick, ref } from 'vue';
import PrimeVue from 'primevue/config';
import Checkbox from 'primevue/checkbox';
import Tooltip from 'primevue/tooltip';
import Panel from 'primevue/panel';
import HabilitationRoles from './HabilitationRoles.vue';

const direction = { groupe: 'direction', groupeLibelle: 'Direction', groupeOrdre: 0 };
const catalogue = [
  { role: 'ROLE_ETAB_ADMIN', label: 'Administrateur de l’établissement', package: 'auth', niveaux: ['etablissement'], inheritedRoles: ['ROLE_CHEF_DEPARTEMENT'], reserveSuperAdmin: true, ...direction },
  { role: 'ROLE_CHEF_DEPARTEMENT', label: 'Chef de département', package: 'intranet', niveaux: ['departement'], inheritedRoles: ['ROLE_DIRECTEUR_ETUDES'], reserveDirection: true, ...direction },
  { role: 'ROLE_DIRECTEUR_ETUDES', label: 'Directeur des études', package: 'intranet', niveaux: ['departement'], ...direction },
  { role: 'ROLE_SCOLARITE', label: 'Scolarité', package: 'intranet', niveaux: ['etablissement'], groupe: 'pedagogie', groupeLibelle: 'Pédagogie et scolarité', groupeOrdre: 1 },
  { role: 'ROLE_STAGE_MANAGER', label: 'Responsable des stages', package: 'stages', niveaux: ['departement', 'etablissement'], groupe: 'stages', groupeLibelle: 'Stages', groupeOrdre: 4 },
  { role: 'ROLE_TEACHER', label: 'Enseignant', package: 'intranet', niveaux: [], calcule: true },
];

let montages = [];
const monter = async (props) => {
  const permissions = ref(props.permissions ?? []);
  const el = document.createElement('div');
  document.body.appendChild(el);
  const app = createApp({
    setup: () => () => h(HabilitationRoles, {
      catalogue, ...props, permissions: permissions.value,
      'onUpdate:permissions': (valeur) => { permissions.value = valeur; },
    }),
  });
  app.use(PrimeVue).component('Checkbox', Checkbox).component('Panel', Panel).directive('tooltip', Tooltip);
  app.mount(el);
  montages.push(app);
  await nextTick();
  return { el, permissions };
};
afterEach(() => { montages.forEach(app => app.unmount()); montages = []; document.body.innerHTML = ''; });

const role = (el, code) => el.querySelector(`[data-test="role-${code}"]`);
const caseDe = (el, code) => role(el, code).querySelector('input');

describe('HabilitationRoles', () => {
  it('ne montre que les rôles du niveau, groupés par fonction, sans rôle calculé', async () => {
    const { el } = await monter({ niveau: 'etablissement' });
    expect([...el.querySelectorAll('[data-test^="groupe-"]')].map(s => s.dataset.test)).toEqual(['groupe-direction', 'groupe-pedagogie', 'groupe-stages']);
    expect(role(el, 'ROLE_CHEF_DEPARTEMENT')).toBeNull();
    expect(role(el, 'ROLE_TEACHER')).toBeNull();
    expect(role(el, 'ROLE_ETAB_ADMIN').textContent).toContain('inclut : Chef de département');
  });

  it('affiche un rôle hérité comme couvert et non cochable', async () => {
    const { el } = await monter({ niveau: 'departement', permissions: ['ROLE_CHEF_DEPARTEMENT'] });
    expect(caseDe(el, 'ROLE_DIRECTEUR_ETUDES').disabled).toBe(true);
    expect(caseDe(el, 'ROLE_DIRECTEUR_ETUDES').checked).toBe(true);
    expect(role(el, 'ROLE_DIRECTEUR_ETUDES').querySelector('[data-test="couvert"]').textContent).toContain('Chef de département');
  });

  it('cocher un rôle retire les rôles qu’il inclut de la liste enregistrée', async () => {
    const { el, permissions } = await monter({ niveau: 'departement', permissions: ['ROLE_DIRECTEUR_ETUDES'] });
    caseDe(el, 'ROLE_CHEF_DEPARTEMENT').click();
    await nextTick();
    expect(permissions.value).toEqual(['ROLE_CHEF_DEPARTEMENT']);
  });

  it('désactive avec la raison un rôle réservé ou d’un module inactif', async () => {
    const { el } = await monter({ niveau: 'etablissement', peutAttribuerReserves: false, modulesEffectifs: { stage: false, intranet: true } });
    expect(caseDe(el, 'ROLE_ETAB_ADMIN').disabled).toBe(true);
    expect(role(el, 'ROLE_ETAB_ADMIN').textContent).toContain('Attribué par le super administrateur');
    expect(caseDe(el, 'ROLE_STAGE_MANAGER').disabled).toBe(true);
    expect(el.querySelector('[data-test="groupe-stages"]').textContent).toContain('module non activé');
    expect(caseDe(el, 'ROLE_SCOLARITE').disabled).toBe(false);
  });

  it('ouvre Direction et les groupes qui contiennent un rôle coché, replie les autres', async () => {
    const { el } = await monter({ niveau: 'etablissement', permissions: ['ROLE_STAGE_MANAGER'] });
    const replie = (cle) => el.querySelector(`[data-test="groupe-${cle}"]`).dataset.replie;
    expect([replie('direction'), replie('pedagogie'), replie('stages')]).toEqual(['false', 'true', 'false']);
  });

  it('réserve les rôles de direction quand l’écran l’exige', async () => {
    const { el } = await monter({ niveau: 'departement', restreindreDirection: true });
    expect(caseDe(el, 'ROLE_CHEF_DEPARTEMENT').disabled).toBe(true);
    expect(caseDe(el, 'ROLE_DIRECTEUR_ETUDES').disabled).toBe(false);
  });
});
