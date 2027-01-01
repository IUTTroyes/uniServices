/**
 * Pages et actions proposées par la recherche globale, tirées des menus des modules et de leurs routes.
 * Mêmes refus que le garde du routeur (module désactivé, permission) : on ne propose pas un écran inaccessible.
 */

export const normaliser = (texte) => String(texte ?? '').normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim();

const cheminNormalise = (chemin) => chemin.length > 1 ? chemin.replace(/\/+$/, '') : chemin;

const elementsDeMenu = (menu) => {
  const aplatir = (items) => (items ?? []).flatMap((item) => [item, ...aplatir(item.items)]);
  return (Array.isArray(menu) ? menu : [menu])
    .filter(Boolean)
    .flatMap((section) => aplatir([...(section.items ?? []), ...(section.bottomItems ?? [])])
      .map((item) => ({ ...item, section: section.label })));
};

/**
 * @param {Object} options
 * @param {Array} options.bundles manifestes des modules
 * @param {Object} options.router
 * @param {(permission: any) => boolean} options.hasPermission
 * @param {(nom: string) => boolean} options.hasPackage
 * @param {boolean} options.isPersonnel les routes hors menu ne sont proposées qu'au personnel
 */
export const construirePages = ({ bundles, router, hasPermission, hasPackage, isPersonnel }) => {
  const pages = new Map();

  const ajouter = ({ chemin, titre, module, icone, paquet, permission }) => {
    const lien = cheminNormalise(chemin);
    if (pages.has(lien) || !titre) return;
    const route = router.resolve(chemin);
    // Adresse inconnue : la route générique redirige vers la page 404.
    if (!route.matched.length || route.matched.at(-1).path.includes('pathMatch')) return;
    const paquetRequis = route.meta.package ?? paquet;
    if (paquetRequis && !hasPackage(paquetRequis)) return;
    if (route.meta.permission && !hasPermission(route.meta.permission)) return;
    if (permission && !hasPermission(permission)) return;
    pages.set(lien, { type: 'page', id: lien, titre, sousTitre: module, icone: icone ?? 'pi pi-file', lien: chemin });
  };

  bundles.forEach((bundle) => {
    elementsDeMenu(bundle.menu).forEach((item) => {
      if (typeof item.to !== 'string') return;
      ajouter({
        chemin: item.to,
        titre: item.label,
        module: item.section,
        icone: item.icon,
        paquet: bundle.name === 'auth' ? null : bundle.name,
        permission: item.permission,
      });
    });
  });

  if (isPersonnel) {
    // Sous-pages hors menu (configuration, administration) : seulement celles dont la route déclare une permission.
    router.getRoutes().forEach((record) => {
      if (record.path.includes(':') || record.redirect) return;
      const { meta } = router.resolve(record.path);
      if (!meta.permission || meta.public) return;
      const miettes = Array.isArray(meta.breadcrumb) ? meta.breadcrumb : [];
      const titre = meta.titre ?? meta.title ?? miettes.at(-1)?.label;
      const module = miettes.length > 1 ? miettes.at(-2).label : 'Page';
      ajouter({ chemin: record.path, titre, module });
    });
  }

  return [...pages.values()];
};

/** Mots d'usage d'un même sujet : saisir l'un mène aux pages nommées avec un autre. */
export const SYNONYMES = [
  ['absence', 'assiduite', 'presence', 'retard'],
  ['note', 'evaluation', 'resultat', 'bulletin'],
  ['stage', 'convention', 'alternance', 'entreprise'],
  ['edt', 'emploi du temps', 'planning', 'agenda', 'horaire'],
  ['ticket', 'assistance', 'helpdesk', 'panne', 'incident', 'support'],
  ['trombinoscope', 'trombi', 'annuaire', 'photo'],
  ['previsionnel', 'heures', 'charge'],
  ['salle', 'reservation'],
  ['document', 'fichier'],
  ['profil', 'compte', 'mot de passe'],
  ['maquette', 'pn', 'programme', 'referentiel'],
  ['vehicule', 'voiture', 'parc auto'],
  ['facture', 'commande', 'budget', 'achat', 'finance'],
];

const contientMot = (texte, mot) => new RegExp(`\\b${mot}s?\\b`).test(texte);

const synonymesDe = (texte) => SYNONYMES.filter((groupe) => groupe.some((mot) => contientMot(texte, mot))).flat().join(' ');

/** Chaque mot saisi doit figurer dans le titre, le module ou leurs synonymes ; les titres correspondants passent devant. */
export const filtrerPages = (pages, saisie) => {
  const mots = normaliser(saisie).split(/\s+/).filter(Boolean);
  if (!mots.length) return [];
  return pages
    .filter((page) => {
      const texte = normaliser(`${page.titre} ${page.sousTitre}`);
      const proches = synonymesDe(texte);
      // Un synonyme se reconnaît à son début, sur trois lettres au moins (« no » ne désigne pas « note »).
      return mots.every((mot) => texte.includes(mot) || (mot.length >= 3 && ` ${proches}`.includes(` ${mot}`)));
    })
    .map((page) => ({ page, rang: normaliser(page.titre).startsWith(mots[0]) ? 0 : normaliser(page.titre).includes(mots[0]) ? 1 : 2 }))
    .sort((a, b) => a.rang - b.rang)
    .map(({ page }) => page);
};
