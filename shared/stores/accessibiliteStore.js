import { defineStore } from 'pinia';
import { ref } from 'vue';
import { getPreferenceAffichageService, updatePreferenceAffichageService } from '@requests/preferenceAffichageService.js';
import { useLayout } from '@components/components/layout/composables/layout.js';
import { REGLAGES_PAR_DEFAUT, appliquerAuDocument, ecrireCache, estParDefaut, lireCache, normaliser } from '@utils/affichage.js';

/**
 * Réglages d'affichage : appliqués aussitôt, gardés dans le navigateur (page de connexion comprise),
 * puis sur le compte une fois la personne connectée.
 */
export const useAccessibiliteStore = defineStore('accessibilite', () => {
  const cache = lireCache();
  const reglages = ref(cache.reglages);
  const origine = ref(cache.origine);
  const compte = ref(null);
  const panneauOuvert = ref(false);
  const nonEnregistre = ref(false);
  let modifications = 0;
  let file = Promise.resolve();

  const appliquer = (animer = false) => {
    appliquerAuDocument(reglages.value);
    useLayout().setDarkMode(reglages.value.theme === 'sombre', animer === true);
  };

  const conserver = (animer = false) => {
    appliquer(animer);
    ecrireCache(reglages.value, origine.value);
  };

  // Les écritures partent l'une après l'autre : la dernière reçue par le serveur est la dernière choisie.
  const enregistrer = () => {
    const destinataire = compte.value;
    file = file.then(async () => {
      if (!destinataire || destinataire !== compte.value) return;
      try {
        await updatePreferenceAffichageService({ ...reglages.value });
        nonEnregistre.value = false;
      } catch {
        nonEnregistre.value = true;
      }
    });
    return file;
  };

  const modifier = (changements) => {
    modifications++;
    reglages.value = normaliser({ ...reglages.value, ...changements });
    conserver(true);
    return enregistrer();
  };

  const reinitialiser = () => modifier({ ...REGLAGES_PAR_DEFAUT });

  /** À appeler à chaque changement de personne connectée (null à la déconnexion, qui conserve l'affichage). */
  const synchroniser = async (cle) => {
    compte.value = cle;
    nonEnregistre.value = false;
    if (!cle) return;

    const avant = modifications;
    let distant;
    try {
      distant = await getPreferenceAffichageService();
    } catch {
      return;
    }
    if (compte.value !== cle) return;

    const venaitDunAutre = origine.value !== null && origine.value !== cle;
    origine.value = cle;
    if (modifications !== avant) {
      conserver();
      await enregistrer();
    } else if (distant.enregistre) {
      reglages.value = normaliser(distant);
      conserver();
    } else if (venaitDunAutre) {
      // Poste partagé : on ne transmet pas l'affichage d'une personne à la suivante.
      reglages.value = { ...REGLAGES_PAR_DEFAUT };
      conserver();
    } else {
      conserver();
      if (!estParDefaut(reglages.value)) await enregistrer();
    }
  };

  return { reglages, panneauOuvert, nonEnregistre, appliquer, modifier, reinitialiser, synchroniser };
});
