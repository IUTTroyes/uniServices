/**
 * Logique de l'assistant d'installation, sans dépendance à Vue : étapes, contrôles avant passage à l'étape suivante
 * et corps de la requête. Le serveur refait tous ces contrôles.
 */

export const ETAPES = [
  { cle: 'bienvenue', label: 'Accueil' },
  { cle: 'etablissement', label: 'Établissement' },
  { cle: 'structures', label: 'Structures' },
  { cle: 'annee', label: 'Année' },
  { cle: 'applications', label: 'Applications' },
  { cle: 'administrateur', label: 'Administrateur' },
  { cle: 'recapitulatif', label: 'Validation' },
];

export const LONGUEUR_MIN_MOT_DE_PASSE = 12;
export const MAX_STRUCTURES = 30;

/** Mêmes exigences que le serveur (Installateur::erreursMotDePasse). */
export const regleMotDePasse = {
  validate: (valeur) => typeof valeur === 'string' && valeur.length >= LONGUEUR_MIN_MOT_DE_PASSE
    && /[a-z]/.test(valeur) && /[A-Z]/.test(valeur) && /[0-9]/.test(valeur) && /[^A-Za-z0-9]/.test(valeur),
  message: `Au moins ${LONGUEUR_MIN_MOT_DE_PASSE} caractères, avec une minuscule, une majuscule, un chiffre et un caractère spécial.`,
};

export const regleLogin = {
  validate: (valeur) => /^[A-Za-z0-9._@-]{3,75}$/.test(valeur ?? ''),
  message: 'De 3 à 75 caractères : lettres, chiffres, point, tiret ou @.',
};

const texte = (valeur) => (typeof valeur === 'string' ? valeur.trim() : '');

/** Année de début de l'année universitaire en cours : à partir d'août, l'année civile ; avant, la précédente. */
export const anneeCourante = (date = new Date()) => (date.getMonth() >= 7 ? date.getFullYear() : date.getFullYear() - 1);

/** État initial du formulaire, complété par les valeurs proposées par le serveur (variables du .env). */
export const etatInitial = (prerempli = {}) => {
  const e = prerempli.etablissement ?? {};
  const annee = prerempli.anneeUniversitaire?.annee ?? anneeCourante();
  return {
    etablissement: {
      libelle: e.libelle ?? '', pedagogique: true, universite: e.universite ?? '', adresse: e.adresse ?? '',
      codePostal: e.codePostal ?? '', ville: e.ville ?? '', pays: e.pays ?? 'France', siteWeb: e.siteWeb ?? '', telephone: e.telephone ?? '',
    },
    structures: [{ type: 'departement', libelle: '' }],
    annee: { annee, libelle: prerempli.anneeUniversitaire?.libelle ?? `${annee}-${annee + 1}`, dateDebutSemaineFormation: '' },
    modules: {},
    administrateur: { nom: '', prenom: '', mail: '', username: '', password: '', confirmation: '' },
  };
};

/** Un établissement administratif n'a pas de département : ses lignes « département » deviennent des services. */
export const adapterStructures = (structures, pedagogique) => (pedagogique
  ? structures
  : structures.map((s) => (s.type === 'departement' ? { ...s, type: 'service' } : s)));

/** Erreurs bloquant le passage à l'étape suivante. */
export const erreursEtape = (etape, etat) => {
  const erreurs = [];
  if (etape === 'etablissement') {
    if (!texte(etat.etablissement.libelle)) erreurs.push('Le nom de l’établissement est obligatoire.');
  }
  if (etape === 'structures') {
    const lignes = etat.structures.filter((s) => texte(s.libelle));
    if (lignes.length === 0) erreurs.push('Ajoutez au moins un service ou un département.');
    if (lignes.length > MAX_STRUCTURES) erreurs.push(`Pas plus de ${MAX_STRUCTURES} structures lors de l’installation.`);
    if (!etat.etablissement.pedagogique && lignes.some((s) => s.type === 'departement')) {
      erreurs.push('Un établissement administratif ne comporte pas de département.');
    }
    const cles = lignes.map((s) => `${s.type}|${texte(s.libelle).toLowerCase()}`);
    if (new Set(cles).size !== cles.length) erreurs.push('Une structure est saisie deux fois.');
  }
  if (etape === 'annee') {
    const annee = Number(etat.annee.annee);
    if (!Number.isInteger(annee) || annee < 2000 || annee > 2100) erreurs.push('L’année de début doit être comprise entre 2000 et 2100.');
    if (etat.annee.dateDebutSemaineFormation && new Date(`${etat.annee.dateDebutSemaineFormation}T12:00:00`).getDay() !== 1) {
      erreurs.push('La semaine de formation n°1 doit commencer un lundi.');
    }
  }
  if (etape === 'administrateur') {
    const a = etat.administrateur;
    if (!texte(a.nom) || !texte(a.prenom)) erreurs.push('Le nom et le prénom sont obligatoires.');
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(texte(a.mail))) erreurs.push('L’adresse e-mail est invalide.');
    if (!regleLogin.validate(texte(a.username))) erreurs.push(regleLogin.message);
    if (!regleMotDePasse.validate(a.password)) erreurs.push(regleMotDePasse.message);
    if (a.password !== a.confirmation) erreurs.push('Les deux mots de passe ne correspondent pas.');
  }
  return erreurs;
};

/** Corps de POST /api/installation. */
export const construirePayload = (etat, jeton) => ({
  jeton,
  etablissement: { ...etat.etablissement, libelle: texte(etat.etablissement.libelle) },
  structures: etat.structures
    .filter((s) => texte(s.libelle))
    .map((s) => ({ type: s.type, libelle: texte(s.libelle) })),
  anneeUniversitaire: {
    annee: Number(etat.annee.annee),
    libelle: texte(etat.annee.libelle) || `${etat.annee.annee}-${Number(etat.annee.annee) + 1}`,
    dateDebutSemaineFormation: etat.annee.dateDebutSemaineFormation || null,
  },
  modules: { ...etat.modules },
  administrateur: {
    nom: texte(etat.administrateur.nom),
    prenom: texte(etat.administrateur.prenom),
    mail: texte(etat.administrateur.mail),
    username: texte(etat.administrateur.username),
    password: etat.administrateur.password,
  },
});

/** Motif lisible d'un refus du jeton (403, 429, 503) ou de l'assistant (404). */
export const motifRefusJeton = (error) => {
  const statut = error?.response?.status;
  if (statut === 404) return 'L’application est déjà installée : connectez-vous.';
  return error?.response?.data?.message ?? 'Impossible de vérifier le jeton. Réessayez plus tard.';
};
