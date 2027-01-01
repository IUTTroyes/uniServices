/** Icônes proposées pour une catégorie (PrimeIcons). */
export const ICONES = [
  ['pi-folder', 'Dossier'], ['pi-folder-open', 'Dossier ouvert'], ['pi-file', 'Fichier'], ['pi-file-pdf', 'PDF'],
  ['pi-file-edit', 'Rédaction'], ['pi-book', 'Livre'], ['pi-graduation-cap', 'Formation'], ['pi-users', 'Groupe'],
  ['pi-user', 'Personne'], ['pi-briefcase', 'Professionnel'], ['pi-building', 'Bâtiment'], ['pi-calendar', 'Calendrier'],
  ['pi-clock', 'Horaires'], ['pi-euro', 'Finances'], ['pi-chart-bar', 'Statistiques'], ['pi-cog', 'Réglages'],
  ['pi-wrench', 'Technique'], ['pi-shield', 'Sécurité'], ['pi-bell', 'Annonces'], ['pi-envelope', 'Courrier'],
  ['pi-info-circle', 'Information'], ['pi-question-circle', 'Aide'], ['pi-globe', 'International'], ['pi-star', 'Important'],
].map(([classe, libelle]) => ({ value: `pi ${classe}`, libelle }));

export const COULEUR_DEFAUT = '#3b82f6';

// Anciennes valeurs enregistrées sous forme de classes CSS (reprise V3, jeux d'essai).
const ANCIENNES = { blue: '#3b82f6', green: '#22c55e', emerald: '#10b981', orange: '#f97316', purple: '#a855f7', red: '#ef4444', gray: '#6b7280', teal: '#14b8a6' };

export const couleurHex = (couleur) => {
  if (/^#[0-9a-f]{6}$/i.test(couleur ?? '')) return couleur;
  return ANCIENNES[/^bg-([a-z]+)-\d+$/.exec(couleur ?? '')?.[1]] ?? COULEUR_DEFAUT;
};
