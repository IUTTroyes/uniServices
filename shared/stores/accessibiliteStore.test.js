import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';

const lire = vi.fn();
const ecrire = vi.fn();
vi.mock('@requests/preferenceAffichageService.js', () => ({
  getPreferenceAffichageService: lire,
  updatePreferenceAffichageService: ecrire,
}));

const { useAccessibiliteStore } = await import('./accessibiliteStore.js');
const classes = () => document.documentElement.classList;
const nouvellePage = () => {
  document.documentElement.className = '';
  setActivePinia(createPinia());
  const store = useAccessibiliteStore();
  store.appliquer();
  return store;
};

describe('accessibiliteStore', () => {
  beforeEach(() => {
    localStorage.clear();
    lire.mockReset().mockResolvedValue({ enregistre: false });
    ecrire.mockReset().mockResolvedValue({});
  });

  it('applique et garde les réglages sans compte, sans appeler le serveur', async () => {
    await nouvellePage().modifier({ tailleTexte: 'grande', theme: 'sombre' });

    expect(classes().contains('a11y-texte-grand')).toBe(true);
    expect(ecrire).not.toHaveBeenCalled();
    nouvellePage();
    expect(classes().contains('a11y-texte-grand')).toBe(true);
  });

  it('reprend les réglages enregistrés sur le compte', async () => {
    lire.mockResolvedValue({ enregistre: true, tailleTexte: 'tres_grande', liensSoulignes: true });
    const store = nouvellePage();
    await store.synchroniser('personnels:1');

    expect(classes().contains('a11y-texte-tres-grand')).toBe(true);
    expect(classes().contains('a11y-liens')).toBe(true);
    expect(ecrire).not.toHaveBeenCalled();
  });

  it('enregistre sur le compte les réglages choisis avant la connexion', async () => {
    const store = nouvellePage();
    await store.modifier({ espacementTexte: true });
    await store.synchroniser('etudiants:2');

    expect(ecrire).toHaveBeenCalledWith(expect.objectContaining({ espacementTexte: true }));
  });

  it('ne transmet pas les réglages d’un compte au suivant', async () => {
    lire.mockResolvedValueOnce({ enregistre: true, reduireAnimations: true });
    const store = nouvellePage();
    await store.synchroniser('personnels:1');
    await store.synchroniser(null);
    expect(classes().contains('a11y-animations')).toBe(true);

    await store.synchroniser('etudiants:2');

    expect(classes().contains('a11y-animations')).toBe(false);
    expect(ecrire).not.toHaveBeenCalled();
  });

  it('signale un échec d’enregistrement en gardant le réglage', async () => {
    const store = nouvellePage();
    await store.synchroniser('personnels:1');
    ecrire.mockRejectedValue(new Error('hors ligne'));
    await store.modifier({ liensSoulignes: true });

    expect(store.nonEnregistre).toBe(true);
    expect(classes().contains('a11y-liens')).toBe(true);
  });
});
