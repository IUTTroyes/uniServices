// Mêmes règles que les contraintes de StructureAnneeUniversitaire ; le serveur reste seul juge.
// Les doublons ne sont vérifiés que par le serveur.

const vide = value => value === null || value === undefined || value === '';

export const libelleRules = [
  {
    validate: value => !vide(value),
    message: 'Le libellé est obligatoire.',
  },
  {
    validate: value => vide(value) || /^\d{4}-\d{4}$/.test(value),
    message: 'Le libellé doit être au format 2026-2027.',
  },
  {
    validate: value => {
      const annees = /^(\d{4})-(\d{4})$/.exec(value ?? '');
      return !annees || Number(annees[2]) === Number(annees[1]) + 1;
    },
    message: 'Le libellé doit porter deux années consécutives.',
  },
];

export const anneeRules = [
  {
    validate: value => !vide(value),
    message: 'L’année est obligatoire.',
  },
  {
    validate: value => vide(value) || (Number.isInteger(value) && value >= 2000 && value <= 2100),
    message: 'L’année doit être comprise entre 2000 et 2100.',
  },
];

// La date est facultative ; sa borne dépend de l'année saisie.
export const dateDebutRules = annee => [
  {
    validate: value => vide(value) || new Date(`${value}T00:00:00Z`).getUTCDay() === 1,
    message: 'La semaine de formation n°1 doit commencer un lundi.',
  },
  {
    validate: value => vide(value) || vide(annee) || value <= `${annee + 1}-08-31`,
    message: 'Le début doit précéder la fin de l’année universitaire au 31 août N+1.',
  },
];

const respecte = (rules, value) => rules.every(rule => rule.validate(value));

export const anneeUnivValide = ({ libelle, annee, dateDebutSemaineFormation }) =>
  respecte(libelleRules, libelle)
  && respecte(anneeRules, annee)
  && respecte(dateDebutRules(annee), dateDebutSemaineFormation);
