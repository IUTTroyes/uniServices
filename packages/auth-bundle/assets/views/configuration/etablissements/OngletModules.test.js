// @vitest-environment jsdom
// Onglet Applications d'un établissement : état affiché, valeur par défaut, configuration commune et enregistrement.
import { afterEach, describe, expect, it } from 'vitest';
import { createApp, h, nextTick } from 'vue';
import PrimeVue from 'primevue/config';
import OngletModules from './OngletModules.vue';

const organisation = {
  modules: [{ cle: 'intranet', libelle: 'Intranet' }, { cle: 'finance', libelle: 'Finances' }, { cle: 'stage', libelle: 'Stages' }],
  instance: { bundles: { stage: false } },
};

let montages = [];
const monter = async (etablissement) => {
  const enregistrements = [];
  const el = document.createElement('div');
  document.body.appendChild(el);
  const app = createApp({ setup: () => () => h(OngletModules, { organisation, etablissement, onEnregistrer: (d) => enregistrements.push(d) }) });
  app.use(PrimeVue);
  app.mount(el);
  montages.push(app);
  await nextTick();
  return { el, enregistrements };
};
afterEach(() => { montages.forEach(app => app.unmount()); montages = []; document.body.innerHTML = ''; });

const interrupteur = (el, cle) => el.querySelector(`#module-${cle}`);
const bouton = (el) => [...el.querySelectorAll('button')].find(b => b.textContent.includes('Enregistrer'));

describe('onglet Applications', () => {
  it('affiche l’état de chaque application, y compris sans choix de l’établissement', async () => {
    const { el } = await monter({ libelle: 'Administratif', bundles: {}, modulesParDefaut: { intranet: false, finance: true, stage: true } });
    expect(interrupteur(el, 'intranet').checked).toBe(false);
    expect(interrupteur(el, 'finance').checked).toBe(true);
    expect(interrupteur(el, 'stage').disabled).toBe(true);
    expect(el.textContent).toContain('Par défaut : désactivée (établissement administratif)');
    expect(el.textContent).toContain('Désactivée dans la configuration commune');
    expect(bouton(el).disabled).toBe(true);
  });

  it('n’enregistre que les écarts avec la valeur par défaut', async () => {
    const { el, enregistrements } = await monter({ libelle: 'IUT', bundles: { finance: false }, modulesParDefaut: { intranet: true, finance: true, stage: true } });
    expect(el.textContent).toContain('Propre à l’établissement');
    interrupteur(el, 'finance').click();
    interrupteur(el, 'intranet').click();
    await nextTick();
    expect(bouton(el).disabled).toBe(false);
    bouton(el).click();
    expect(enregistrements).toEqual([{ bundles: { intranet: false } }]);
  });
});
