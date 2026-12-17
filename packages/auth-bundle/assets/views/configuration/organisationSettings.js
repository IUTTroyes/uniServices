/** Copie profonde de données JSON ; contrairement à structuredClone, accepte les objets réactifs Vue (Proxy). */
export const cloner = (valeur) => JSON.parse(JSON.stringify(valeur ?? {}));

/** PHP renvoie un objet vide sous forme de tableau (`[]`) : une propriété posée dessus serait perdue à la copie suivante. */
const estObjet = (valeur) => valeur !== null && typeof valeur === 'object' && !Array.isArray(valeur);

/** Copie des settings où `integrations.<integration>` est un objet modifiable. */
const avecIntegration = (settings, integration) => {
  const result = estObjet(settings) ? cloner(settings) : {};
  if (!estObjet(result.integrations)) result.integrations = {};
  if (!estObjet(result.integrations[integration])) result.integrations[integration] = {};
  return result;
};

/** Règles complémentaires de validationRules : `required` accepte une saisie faite d'espaces. */
export const regleNonVide = { validate: valeur => typeof valeur !== 'string' || valeur.trim() !== '', message: 'Ce champ est obligatoire' };

export const parseOrganisationSettings = (text) => {
  const settings = JSON.parse(text);
  if (settings === null || Array.isArray(settings) || typeof settings !== 'object') {
    throw new Error('La configuration doit être un objet JSON.');
  }
  return settings;
};

/**
 * Modifie ou retire (value === undefined) une surcharge `integrations.<integration>.<champ>`.
 * Les objets devenus vides sont retirés : la valeur commune s'applique de nouveau.
 */
export const setIntegrationValue = (settings, integration, champ, value) => {
  const result = cloner(settings);
  if (value === undefined) {
    if (result.integrations?.[integration]) {
      delete result.integrations[integration][champ];
      if (!Object.keys(result.integrations[integration]).length) delete result.integrations[integration];
      if (!Object.keys(result.integrations).length) delete result.integrations;
    }
    return result;
  }
  const modifie = avecIntegration(settings, integration);
  modifie.integrations[integration][champ] = value;
  return modifie;
};

/** État d'un champ d'intégration : valeur propre (surcharge) ou héritée de la configuration commune. */
export const integrationField = (local, commun, integration, champ, defaut = null) => {
  const surcharge = local?.integrations?.[integration] ?? {};
  const herite = !Object.hasOwn(surcharge, champ);
  const valeurCommune = commun?.integrations?.[integration]?.[champ];
  return {
    herite,
    valeur: herite ? (valeurCommune ?? defaut) : surcharge[champ],
    valeurCommune: valeurCommune ?? defaut,
  };
};

/**
 * Lignes de l'onglet Applications. `commun` : activations de la configuration commune (absente = active) ;
 * `local` : choix de l'établissement (absent = valeur par défaut) ; `parDefaut` : activation sans choix, calculée par le
 * serveur selon le type d'établissement (absente = active). `actif` : état affiché, `modifie` : choix différent du défaut.
 */
export const moduleRows = (modules, commun = {}, local = {}, parDefaut = {}) => (modules ?? []).map(({ cle, libelle }) => {
  const disponible = commun?.[cle] !== false;
  const defaut = parDefaut?.[cle] !== false;
  const choix = Object.hasOwn(local ?? {}, cle) ? local[cle] : null;
  return { cle, libelle, disponible, parDefaut: defaut, actif: disponible && (choix ?? defaut), modifie: choix !== null && choix !== defaut };
});

/**
 * Choix d'un établissement après bascule d'une application : seul un écart avec la valeur par défaut est conservé,
 * pour que l'application suive de nouveau le défaut lorsqu'on y revient.
 */
export const definirModule = (local, parDefaut, cle, actif) => {
  const suivant = { ...(estObjet(local) ? local : {}) };
  if (actif === (parDefaut?.[cle] !== false)) delete suivant[cle]; else suivant[cle] = actif;
  return suivant;
};

/** Règle de l'onglet Avancé : le texte doit décrire un objet JSON. */
export const regleObjetJson = {
  validate: (texte) => { try { parseOrganisationSettings(texte); return true; } catch { return false; } },
  message: 'Le JSON est invalide ou ne décrit pas un objet.',
};
