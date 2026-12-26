import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, reactive } from 'vue';

const mocks = vi.hoisted(() => ({ etat: vi.fn(), envoyer: vi.fn(), store: null }));

vi.mock('@/service/assistantService.js', () => ({
  getAssistantService: mocks.etat,
  envoyerMessageAssistantService: mocks.envoyer,
}));
vi.mock('@stores', () => ({ useAnneeUnivStore: () => mocks.store }));
vi.mock('@helpers/apiCall', () => ({ messageErreur: (e, defaut) => e?.response?.data?.message ?? defaut }));
vi.mock('@components', async () => {
  const { h } = await import('vue');
  const bloc = (nom) => (props, { slots }) => h('div', { 'data-bloc': nom }, [props.title, props.message, slots.default?.(), slots.action?.(), slots.actions?.()]);
  const creer = (nom) => Object.assign(bloc(nom), { props: ['title', 'message'] });
  return { Card: creer('card'), EmptyState: creer('vide'), ErrorState: creer('erreur'), HeaderComponent: creer('entete'), SimpleSkeleton: creer('squelette') };
});
vi.mock('primevue/button', async () => {
  const { h } = await import('vue');
  return { default: Object.assign((props, { attrs }) => h('button', { type: 'button', ...attrs }, props.label), { props: ['label'] }) };
});
vi.mock('primevue/textarea', async () => {
  const { defineComponent, h } = await import('vue');
  return { default: defineComponent({
    props: ['modelValue', 'autoResize'], emits: ['update:modelValue'],
    setup: (props, { emit }) => () => h('textarea', { value: props.modelValue, onInput: (e) => emit('update:modelValue', e.target.value) }),
  }) };
});

import AssistantView from '@/views/AssistantView.vue';

const attendre = async () => { for (let i = 0; i < 6; i += 1) { await Promise.resolve(); await nextTick(); } };

describe('AssistantView', () => {
  let app;
  let racine;

  const monter = async () => {
    racine = document.createElement('div');
    document.body.appendChild(racine);
    app = createApp(defineComponent({ render: () => h(AssistantView) }));
    app.mount(racine);
    await attendre();
  };
  const demander = async (texte) => {
    const champ = racine.querySelector('textarea');
    champ.value = texte;
    champ.dispatchEvent(new Event('input'));
    await nextTick();
    racine.querySelector('form').dispatchEvent(new Event('submit', { cancelable: true }));
    await attendre();
  };

  beforeEach(() => {
    mocks.store = reactive({ selectedAnneeUniv: { id: 1 } });
    mocks.etat.mockReset().mockResolvedValue({ actif: true, outils: [] });
    mocks.envoyer.mockReset();
  });
  afterEach(() => { app.unmount(); racine.remove(); });

  it('ne propose aucune saisie sans modèle local', async () => {
    mocks.etat.mockResolvedValue({ actif: false, outils: [] });
    await monter();
    expect(racine.textContent).toContain('Assistant non activé');
    expect(racine.querySelector('textarea')).toBeNull();
  });

  it('affiche la réponse en texte brut avec les données consultées', async () => {
    mocks.envoyer.mockResolvedValue({ reponse: '<img src=x> Il manque 8 h.', sources: [
      { libelle: 'Synthèse du prévisionnel', statut: 'ok', contexte: { ressource: 'BUT S3', anneeUniversitaire: '2026/2027' } },
      { libelle: 'État des stages', statut: 'refus', contexte: null },
    ] });
    await monter();
    await demander('Où en est le S3 ?');

    expect(mocks.envoyer).toHaveBeenCalledWith([{ role: 'user', content: 'Où en est le S3 ?' }]);
    expect(racine.querySelector('img')).toBeNull();
    expect(racine.textContent).toContain('Il manque 8 h.');
    expect(racine.textContent).toContain('Synthèse du prévisionnel · BUT S3 · 2026/2027');
    expect(racine.textContent).not.toContain('État des stages');
  });

  it('rend la question après un échec', async () => {
    mocks.envoyer.mockRejectedValue({ response: { data: { message: 'Indisponible.' } } });
    await monter();
    await demander('Où en est le S3 ?');
    expect(racine.querySelector('[role="alert"]').textContent).toBe('Indisponible.');
    expect(racine.querySelector('textarea').value).toBe('Où en est le S3 ?');
  });

  it('envoie toujours un historique qui commence par une question', async () => {
    mocks.envoyer.mockResolvedValue({ reponse: 'Réponse', sources: [] });
    await monter();
    for (let i = 1; i <= 12; i += 1) await demander(`Question ${i}`);
    const historiques = mocks.envoyer.mock.calls.map(([historique]) => historique);
    expect(historiques.every((h) => h[0].role === 'user' && h.length <= 20)).toBe(true);
    expect(historiques.at(-1).at(-1).content).toBe('Question 12');
  });

  it('ignore une réponse arrivée après un changement d’année', async () => {
    let repondre;
    mocks.envoyer.mockReturnValue(new Promise((resolve) => { repondre = resolve; }));
    await monter();
    await demander('Où en est le S3 ?');
    mocks.store.selectedAnneeUniv = { id: 2 };
    await nextTick();
    repondre({ reponse: 'Ancienne réponse', sources: [] });
    await attendre();
    expect(racine.textContent).not.toContain('Ancienne réponse');
    expect(racine.textContent).toContain('Posez une question');
  });
});
