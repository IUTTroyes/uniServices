import { getApplicationMeta } from './applicationColors';

// Catalogue partagé par les contrôles et la simulation de rôles.
// `calcule` : rôle déduit de la catégorie du personnel (et du prévisionnel pour Enseignant), jamais attribué.
export const  AVAILABLE_ROLES = [
  { property: 'isEnseignant', label: 'Enseignant', role: 'ROLE_TEACHER', scope: 'personnel', calcule: true },
  { property: 'isBiatss', label: 'BIATSS', role: 'ROLE_BIATSS', scope: 'personnel', calcule: true },
  { property: 'isSuperAdmin', label: 'Super administrateur', role: 'SUPER_ADMIN', scope: 'instance' },
  { property: 'isEtabAdmin', label: 'Administrateur de l’établissement', role: 'ROLE_ETAB_ADMIN', scope: 'etablissement' },
  { property: 'isDirecteurIut', label: 'Directeur de l’IUT', role: 'ROLE_DIRECTEUR_IUT', scope: 'etablissement' },
  { property: 'isChefServicesAdministratifs', label: 'Chef des services administratifs', role: 'ROLE_CHEF_SERVICES_ADMINISTRATIFS', scope: 'etablissement' },
  { property: 'isChefDepartement', label: 'Chef de département', role: 'ROLE_CHEF_DEPARTEMENT', scope: 'departement' },
  { property: 'isAdminDepartement', label: 'Administrateur de département', role: 'ROLE_ADMIN_DEPARTEMENT', scope: 'departement' },
  { property: 'isDirecteurEtudes', label: 'Directeur des études', role: 'ROLE_DIRECTEUR_ETUDES', scope: 'departement' },
  { property: 'isRespParcours', label: 'Responsable de parcours', role: 'ROLE_RESP_PARCOURS', scope: 'diplome' },
  { property: 'isRespService', label: 'Responsable de service', role: 'ROLE_RESP_SERVICE', scope: 'service' },
  { property: 'isScolarite', label: 'Service scolarité', role: 'ROLE_SCOLARITE', scope: 'etablissement' },
  { property: 'isAssistant', label: 'Assistant de formation', role: 'ROLE_ASSISTANT', scope: 'departement' },
  { property: 'isIntranetAdmin', label: 'Administrateur de l’intranet', role: 'ROLE_INTRANET_ADMIN', scope: 'departement' },
  { property: 'isNote', label: 'Responsable des notes', role: 'ROLE_NOTES_MANAGER', scope: 'departement' },
  { property: 'isAbsence', label: 'Responsable des absences', role: 'ROLE_ABSENCE', scope: 'departement' },
  { property: 'isEdt', label: 'Responsable des emplois du temps', role: 'ROLE_EDT', scope: 'departement' },
  { property: 'isRelaiComm', label: 'Référent communication', role: 'ROLE_RELAI_COMM', scope: 'etablissement' },
  { property: 'isEdusign', label: 'Référent Edusign', role: 'ROLE_EDUSIGN', scope: 'departement' },
  { property: 'isStage', label: 'Responsable des stages', role: 'ROLE_STAGE_MANAGER', scope: 'departement' },
  { property: 'isReferentPortfolio', label: 'Référent Portfolio', role: 'ROLE_REFERENT_PORTFOLIO', scope: 'departement' },
  { property: 'isPrevisionnelHrs', label: 'Heures du prévisionnel (HRS)', role: 'ROLE_PREVISIONNEL_HRS', scope: 'etablissement' },
  { property: 'isDocumentManager', label: 'Gestionnaire des documents', role: 'ROLE_DOCUMENT_MANAGER', scope: 'etablissement' },
];

export const ROLE_MAP = Object.fromEntries(AVAILABLE_ROLES.map(({ property, role }) => [property, role]));

// Fonctions de direction de l'établissement : attribuées sur le rattachement d'établissement (Configuration > Accès).
export const IUT_DIRECTION_ROLES = ['ROLE_DIRECTEUR_IUT', 'ROLE_CHEF_SERVICES_ADMINISTRATIFS'];

/** Niveaux d'attribution déclarés par le registre (PermissionDefinition::NIVEAUX), dans l'ordre d'affichage. */
export const NIVEAUX_ATTRIBUTION = [
  { cle: 'instance', libelle: 'Rôles d’instance' },
  { cle: 'etablissement', libelle: 'Rôles d’établissement' },
  { cle: 'service', libelle: 'Rôles de service' },
  { cle: 'departement', libelle: 'Rôles de département' },
];

/** Clés de package des rôles qui diffèrent de la clé de module de l'établissement (UserPackageResolver::ALIAS). */
const MODULE_DU_PACKAGE = { stages: 'stage' };

/**
 * Le module d'un rôle est-il actif ? `modulesEffectifs` : objet `{ cleModule: bool }` de l'établissement
 * (`/api/organisation/administration`) ; absent, tout est considéré actif. Le socle (`auth`) l'est toujours.
 */
export const moduleActif = (pkg, modulesEffectifs) => {
  if (!modulesEffectifs || pkg === 'auth') return true;
  return modulesEffectifs[MODULE_DU_PACKAGE[pkg] ?? pkg] !== false;
};

/**
 * Regroupe les rôles du catalogue serveur (`{ role, label, package, niveaux, calcule, groupe, groupeLibelle, groupeOrdre }`)
 * par niveau d'attribution, puis par fonction métier (`groupe`, déclaré par PermissionDefinition::GROUPES et trié dans
 * son ordre). Seuls les niveaux demandés sont retenus ; les rôles calculés n'apparaissent jamais. Le serveur refuse de
 * toute façon un rôle attribué à un niveau qu'il ne déclare pas.
 *
 * @param {Array|Object} roles liste, ou objet `{ module: roles[] }` (catalogue par module)
 * @param {string[]} niveaux clés de NIVEAUX_ATTRIBUTION
 * @param {(role: object) => boolean} [garder] filtre supplémentaire (rôles réservés, etc.)
 * @returns {{ cle: string, libelle: string, groupes: { cle: string, libelle: string, roles: object[] }[] }[]}
 */
export const grouperRolesParNiveau = (roles, niveaux, garder = () => true) => {
  const liste = Array.isArray(roles) ? roles : Object.values(roles ?? {}).flat();
  return NIVEAUX_ATTRIBUTION.filter(({ cle }) => niveaux.includes(cle)).map(({ cle, libelle }) => {
    const parGroupe = new Map();
    for (const role of liste) {
      if (role.calcule || !(role.niveaux ?? []).includes(cle) || !garder(role)) continue;
      // Un rôle sans groupe (catalogue ancien) retombe sur son module, après les fonctions déclarées.
      const cleGroupe = role.groupe ?? role.package;
      if (!parGroupe.has(cleGroupe)) {
        parGroupe.set(cleGroupe, {
          cle: cleGroupe,
          libelle: role.groupeLibelle ?? getApplicationMeta(role.package).shortLabel,
          ordre: role.groupeOrdre ?? Number.MAX_SAFE_INTEGER,
          roles: [],
        });
      }
      parGroupe.get(cleGroupe).roles.push(role);
    }
    const groupes = [...parGroupe.values()].sort((a, b) => a.ordre - b.ordre).map(({ ordre, ...groupe }) => groupe);
    return { cle, libelle, groupes };
  }).filter(niveau => niveau.groupes.length > 0);
};

/** Rôles inclus par héritage (transitif) dans `role`, d'après `inheritedRoles` du catalogue. */
export const rolesInclus = (role, roles) => {
  const liste = Array.isArray(roles) ? roles : Object.values(roles ?? {}).flat();
  const parRole = new Map(liste.map(r => [r.role, r]));
  const inclus = new Set();
  const parcourir = (code) => {
    for (const herite of parRole.get(code)?.inheritedRoles ?? []) {
      if (inclus.has(herite)) continue;
      inclus.add(herite);
      parcourir(herite);
    }
  };
  parcourir(role);
  return [...inclus];
};

/**
 * Rôles couverts par l'héritage des rôles cochés : `Map(rôle couvert → libellé du rôle coché qui l'inclut)`.
 * Un rôle couvert n'a pas à être coché en plus.
 */
export const rolesCouverts = (coches, roles) => {
  const liste = Array.isArray(roles) ? roles : Object.values(roles ?? {}).flat();
  const libelle = (code) => liste.find(r => r.role === code)?.label ?? code;
  const couverts = new Map();
  for (const code of coches ?? []) {
    for (const inclus of rolesInclus(code, liste)) {
      if (!couverts.has(inclus)) couverts.set(inclus, libelle(code));
    }
  }
  return couverts;
};
