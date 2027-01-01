// Filtrage du trombinoscope : fonctions pures sur la réponse de l'API.

export const NIVEAUX = ['CM', 'TD', 'TP'];

const normaliser = (texte) => String(texte ?? '').normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

const parOrdre = (a, b) => a.libelle.localeCompare(b.libelle, 'fr', { numeric: true });

export const indexer = (groupes) => new Map(groupes.map((groupe) => [groupe.id, groupe]));

/** Groupes d'un étudiant et leurs parents, pour un semestre ou pour tous. */
export const groupesDe = (etudiant, index, semestre = null) => {
  const trouves = new Map();
  for (const inscription of etudiant.inscriptions) {
    if (semestre && inscription.semestre !== semestre) continue;
    for (const id of inscription.groupes) {
      for (let groupe = index.get(id); groupe && !trouves.has(groupe.id); groupe = index.get(groupe.parent)) {
        trouves.set(groupe.id, groupe);
      }
    }
  }
  return [...trouves.values()];
};

/** Étudiants d'un semestre et de tous les groupes choisis ({ CM, TD, TP, autre }). */
export const filtrer = (etudiants, index, semestre, choix) => etudiants.filter((etudiant) => {
  if (semestre && !etudiant.inscriptions.some((i) => i.semestre === semestre)) return false;
  const ids = new Set(groupesDe(etudiant, index, semestre).map((g) => g.id));
  return Object.values(choix).every((id) => !id || ids.has(id));
});

/**
 * Rangées de choix en cascade : chaque niveau ne propose que les groupes des étudiants retenus par les niveaux
 * précédents. Le TP n'apparaît qu'après un TD, le CM seulement s'il y en a plusieurs.
 */
export const rangees = (etudiants, index, semestre, choix) => {
  if (!semestre) return [];
  const resultat = [];
  const precedents = {};
  for (const type of [...NIVEAUX, 'autre']) {
    const groupes = new Map();
    for (const etudiant of filtrer(etudiants, index, semestre, precedents)) {
      for (const groupe of groupesDe(etudiant, index, semestre)) {
        const autre = !NIVEAUX.includes(groupe.type);
        if (type === 'autre' ? autre : groupe.type === type) groupes.set(groupe.id, groupe);
      }
    }
    const options = [...groupes.values()].sort(parOrdre);
    const attendLeTd = type === 'TP' && !choix.TD && resultat.some((r) => r.type === 'TD');
    if (options.length >= (type === 'CM' ? 2 : 1) && !attendLeTd) resultat.push({ type, options });
    precedents[type] = choix[type];
  }
  return resultat;
};

/**
 * Sections affichées : un découpage au niveau situé sous le choix le plus fin (par semestre puis TD sans semestre
 * choisi).
 */
export const sections = (etudiants, index, semestres, semestre, choix) => {
  const liste = semestre ? semestres.filter((s) => s.id === semestre) : [...semestres].sort((a, b) => a.ordre - b.ordre);
  const resultat = [];
  for (const courant of liste) {
    const retenus = filtrer(etudiants, index, courant.id, semestre ? choix : {});
    const niveau = !semestre || !choix.TD ? 'TD' : 'TP';
    const parGroupe = new Map();
    const sansGroupe = [];
    for (const etudiant of retenus) {
      const groupes = groupesDe(etudiant, index, courant.id).filter((g) => g.type === niveau);
      if (!groupes.length) sansGroupe.push(etudiant);
      for (const groupe of groupes) {
        if (!parGroupe.has(groupe.id)) parGroupe.set(groupe.id, { groupe, personnes: [] });
        parGroupe.get(groupe.id).personnes.push(etudiant);
      }
    }
    const prefixe = semestre ? '' : `${courant.libelle} · `;
    for (const { groupe, personnes } of [...parGroupe.values()].sort((a, b) => parOrdre(a.groupe, b.groupe))) {
      resultat.push({ cle: `${courant.id}-${groupe.id}`, groupe: groupe.id, titre: `${prefixe}${groupe.libelle}`, personnes });
    }
    if (sansGroupe.length) {
      resultat.push({ cle: `${courant.id}-0`, titre: `${prefixe}Sans groupe ${niveau}`, personnes: sansGroupe });
    }
  }
  if (!semestre) {
    const sansSemestre = etudiants.filter((e) => !e.inscriptions.length);
    if (sansSemestre.length) resultat.push({ cle: 'sans-semestre', titre: 'Sans semestre', personnes: sansSemestre });
  }
  return resultat;
};

/** Recherche globale : chaque mot saisi doit figurer dans le nom, le prénom, le mail, le numéro ou le bureau. */
export const rechercher = (personnes, saisie) => {
  const termes = normaliser(saisie).split(/\s+/).filter(Boolean);
  if (!termes.length) return [];
  return personnes.filter((p) => {
    const texte = normaliser([p.prenom, p.nom, p.mail, p.numEtudiant, p.bureau].filter(Boolean).join(' '));
    return termes.every((terme) => texte.includes(terme));
  });
};

/** « S1 · TD1 · TP A » pour le semestre donné, ou pour le plus avancé. */
export const situation = (etudiant, index, semestres, semestre = null) => {
  const inscrits = semestres
    .filter((s) => etudiant.inscriptions.some((i) => i.semestre === s.id))
    .sort((a, b) => b.ordre - a.ordre);
  const courant = inscrits.find((s) => s.id === semestre) ?? inscrits[0];
  if (!courant) return '';
  const groupes = groupesDe(etudiant, index, courant.id)
    .filter((g) => g.type === 'TD' || g.type === 'TP')
    .sort((a, b) => NIVEAUX.indexOf(a.type) - NIVEAUX.indexOf(b.type));
  return [courant.libelle, ...groupes.map((g) => g.libelle)].join(' · ');
};

const NIVEAUX_ADRESSE = { CM: 'cm', TD: 'td', TP: 'tp', autre: 'autre' };

const entier = (valeur) => (/^\d+$/.test(String(valeur)) ? Number(valeur) : null);

/** Paramètres d'adresse des filtres, pour partager un lien vers la vue affichée. */
export const versAdresse = ({ onglet, semestre, choix, statuts }) => ({
  vue: onglet === 'personnels' ? 'personnel' : undefined,
  semestre: String(semestre ?? 'tous'),
  ...Object.fromEntries(Object.entries(NIVEAUX_ADRESSE).map(([type, cle]) => [cle, choix[type] ? String(choix[type]) : undefined])),
  statut: statuts.length ? statuts.join(',') : undefined,
});

/** Filtres lus dans l'adresse. `semestre` vaut undefined quand elle n'en désigne aucun. */
export const depuisAdresse = (query) => {
  const semestre = query.semestre === 'tous' ? null : entier(query.semestre) ?? undefined;
  const choix = {};
  for (const [type, cle] of Object.entries(NIVEAUX_ADRESSE)) {
    if (entier(query[cle])) choix[type] = entier(query[cle]);
  }
  return {
    onglet: query.vue === 'personnel' ? 'personnels' : 'etudiants',
    semestre,
    choix,
    statuts: query.statut ? String(query.statut).split(',') : [],
  };
};

const cellule = (valeur) => {
  let texte = String(valeur ?? '');
  // Une cellule qui commence par un opérateur serait lue comme une formule par le tableur.
  if (/^[=+\-@\t\r]/.test(texte)) texte = `'${texte}`;
  return `"${texte.replace(/"/g, '""')}"`;
};

export const versCsv = (entetes, lignes) => `\uFEFF${[entetes, ...lignes].map((l) => l.map(cellule).join(',')).join('\n')}\n`;
