/**
 * Catalogue d'aide : rôles et accès expliqués aux utilisateurs.
 * À tenir synchronisé avec docs/ROLES_ET_ACCES.md et les providers de rôles (*PermissionProvider.php).
 */

import { getApplicationMeta } from './applicationColors';

const nom = (application) => getApplicationMeta(application).name;
const icone = (application) => getApplicationMeta(application).icon;

export const PRINCIPES = [
    { icone: 'pi pi-building', titre: 'Un rôle vaut pour un département', texte: 'Vos rôles sont attribués par département, par service ou pour tout l\'établissement. Un rôle donné dans un autre département ne vous donne rien ici, sauf cas précisé (finances). Enseignant et BIATSS ne s\'attribuent pas : ils découlent de votre catégorie et de votre prévisionnel.' },
    { icone: 'pi pi-th-large', titre: 'Un module doit être actif', texte: `Un rôle n'a d'effet que si le module correspondant (${['finance', 'stage', 'helpdesk', 'questionnaire', 'unifolio'].map(nom).join(', ')}) est activé sur votre affectation.` },
    { icone: 'pi pi-sync', titre: 'Département actif', texte: 'Le portail travaille dans un département à la fois (sélecteur en haut de page). Changez-le pour voir ce que vous pouvez faire ailleurs.' },
    { icone: 'pi pi-lock', titre: 'Le serveur décide', texte: 'Un bouton absent signifie que l\'action vous est refusée. Pour obtenir un droit, demandez-le au chef de votre département ou à l\'administrateur de l\'établissement.' },
];

export const GROUPES = [
    { id: 'direction', titre: 'Direction et administration', icone: 'pi pi-shield' },
    { id: 'scolarite', titre: 'Scolarité et enseignement', icone: 'pi pi-book' },
    { id: 'services', titre: 'Services et référents', icone: 'pi pi-users' },
    { id: 'finance', titre: `${nom('finance')} (demandes d'achat)`, icone: icone('finance') },
    { id: 'stages', titre: nom('stage'), icone: icone('stage') },
    { id: 'helpdesk', titre: nom('helpdesk'), icone: icone('helpdesk') },
    { id: 'questionnaires', titre: nom('questionnaire'), icone: icone('questionnaire') },
    { id: 'portfolio', titre: nom('unifolio'), icone: icone('unifolio') },
    { id: 'parcauto', titre: 'Parc automobile', icone: 'pi pi-car' },
];

/** role : identifiant technique ; portee : où il s'applique ; permet : ce qu'il permet. */
export const ROLES = [
    { groupe: 'direction', role: 'SUPER_ADMIN', libelle: 'Super administrateur', portee: 'Instance', permet: 'Tout : configuration du portail, établissements, services, référentiels globaux, imports, suppressions. Attribué seulement au niveau de l\'instance.' },
    { groupe: 'direction', role: 'ROLE_ETAB_ADMIN', libelle: 'Administrateur de l\'établissement', portee: 'Établissement', permet: 'Configuration de son établissement : identité, départements et services, direction, membres, rattachements et habilitations (hors rôles réservés au super administrateur), applications et intégrations (hors URL et clés API). Vaut aussi Chef de département sur tout l\'établissement et Gestion des documents.' },
    { groupe: 'direction', role: 'ROLE_DIRECTEUR_IUT', libelle: 'Directeur de l\'IUT', portee: 'Établissement', permet: 'Inclut Administrateur de l\'établissement. Section « IUT » du tableau de bord ; parc automobile : arbitre les demandes des enseignants, ses propres demandes sont validées d\'office.' },
    { groupe: 'direction', role: 'ROLE_CHEF_SERVICES_ADMINISTRATIFS', libelle: 'Chef des services administratifs', portee: 'Établissement', permet: 'Inclut Administrateur de l\'établissement. Section « IUT » du tableau de bord ; parc automobile : gestion, entretien et arbitrage des demandes des BIATSS.' },
    { groupe: 'direction', role: 'ROLE_CHEF_DEPARTEMENT', libelle: 'Chef de département', portee: 'Département', permet: 'Direction du département. Inclut Administrateur de département (structure, personnel, étudiants, scolarité, enseignements, prévisionnel, évaluations, stages, documents, actualités, suppressions). Consulte les questionnaires du département et leurs résultats.' },
    { groupe: 'direction', role: 'ROLE_ADMIN_DEPARTEMENT', libelle: 'Administrateur de département', portee: 'Département', permet: 'Administration du département déléguée par le chef, sans être la direction : structure, personnel, étudiants, scolarité, enseignements, prévisionnel, évaluations, stages, documents, actualités, suppressions, rôles du département dans « Ma structure ». Inclut directeur des études, assistant, notes, absences et emplois du temps.' },
    { groupe: 'direction', role: 'ROLE_DIRECTEUR_ETUDES', libelle: 'Directeur des études', portee: 'Département', permet: 'Scolarité, absences, emplois du temps, prévisionnel, plans de cours ; consulte les notes du département. Consulte les questionnaires du département et leurs résultats.' },
    { groupe: 'direction', role: 'ROLE_RESP_PARCOURS', libelle: 'Responsable de parcours', portee: 'Diplômes désignés', permet: 'Scolarité, référentiels APC, notes, évaluations, prévisionnel et plans de cours, uniquement pour ses diplômes. Consulte les résultats des questionnaires qui évaluent des enseignements de ses diplômes.' },
    { groupe: 'direction', role: 'ROLE_RESP_SERVICE', libelle: 'Responsable de service', portee: 'Service', permet: 'Dirige son service : gère ses membres. Désigné par le super administrateur ou l\'administrateur de l\'établissement.' },

    { groupe: 'scolarite', role: 'ROLE_SCOLARITE', libelle: 'Scolarité', portee: 'Établissement', permet: 'Consulte, sans les modifier, les dossiers des étudiants de tous les départements de l\'établissement : fiche, scolarité, inscriptions, groupes, absences et justificatifs. Ni notes, ni sous-commissions, ni écriture.' },
    { groupe: 'scolarite', role: 'ROLE_ASSISTANT', libelle: 'Assistant de formation', portee: 'Département', permet: 'Poste administratif du département. Administre l\'intranet du département : maquette, configuration, actualités, fiches des étudiants et des personnels, scolarité, groupes, enseignements, notes, absences, emplois du temps, prévisionnel ; lance les synchronisations ORéOF. Attribue tous les rôles du département dans « Ma structure ». Ni stages, ni documents, ni résultats des questionnaires.' },
    { groupe: 'scolarite', role: 'ROLE_INTRANET_ADMIN', libelle: 'Administrateur de l\'intranet', portee: 'Département', permet: 'Fonction facultative d\'un enseignant, mêmes droits que l\'assistant de formation dans l\'intranet du département. Dans « Ma structure », n\'attribue que les rôles de l\'intranet : ni la direction, ni l\'administrateur de département, ni les rôles des autres modules.' },
    { groupe: 'scolarite', role: 'ROLE_NOTES_MANAGER', libelle: 'Responsable des notes', portee: 'Département', permet: 'Voit et saisit toutes les évaluations et notes du département.' },
    { groupe: 'scolarite', role: 'ROLE_ABSENCE', libelle: 'Responsable des absences', portee: 'Département', permet: 'Consulte, saisit et modifie les absences et les justificatifs de son département, sans pouvoir les supprimer.' },
    { groupe: 'scolarite', role: 'ROLE_EDT', libelle: 'Responsable des emplois du temps', portee: 'Département', permet: 'Crée et modifie les cours, contraintes, créneaux et progression de l\'emploi du temps.' },
    { groupe: 'scolarite', role: 'ROLE_EDUSIGN', libelle: 'Référent Edusign', portee: 'Département', permet: 'Repère de référent, sans droit propre aujourd\'hui. La configuration d\'Edusign relève de l\'administration de l\'établissement.' },
    { groupe: 'scolarite', role: 'ROLE_TEACHER', libelle: 'Enseignant (calculé)', portee: 'Personnel', permet: 'Saisit les notes de ses évaluations, consulte son service et ses plans de cours. Non attribuable : catégorie Enseignant ou prévisionnel sur l\'année active.' },
    { groupe: 'scolarite', role: 'ROLE_BIATSS', libelle: 'BIATSS (calculé)', portee: 'Personnel', permet: 'Personnel administratif et technique (repère de profil). Non attribuable : catégorie BIATSS du personnel.' },

    { groupe: 'services', role: 'ROLE_RELAI_COMM', libelle: 'Référent communication', portee: 'Établissement', permet: 'Gère les actualités de tous les départements de l\'établissement.' },
    { groupe: 'services', role: 'ROLE_PREVISIONNEL_HRS', libelle: 'Heures du prévisionnel (HRS)', portee: 'Établissement', permet: 'Consulte et corrige les heures du prévisionnel de l\'établissement. À ne pas confondre avec le service financier du module Finances.' },
    { groupe: 'services', role: 'ROLE_DOCUMENT_MANAGER', libelle: 'Gestion des documents', portee: 'Établissement', permet: 'Gère les documents de l\'établissement.' },

    { groupe: 'finance', role: 'ROLE_FINANCE_VIEW', libelle: 'Accès aux finances', portee: 'Avec le module', permet: 'Accordé avec le module Finances, non attribuable : ouvre le module et permet de suivre ses propres demandes.' },
    { groupe: 'finance', role: 'ROLE_FINANCE_DEMANDEUR', libelle: 'Demandeur', portee: 'Département, service ou établissement', permet: 'Crée des demandes d\'achat dans son département (ou pour un service), dépose le PDF signé, constate le service fait avec le bon de livraison, supprime son brouillon.' },
    { groupe: 'finance', role: 'ROLE_FINANCE_VALIDEUR', libelle: 'Valideur', portee: 'Département ou établissement', permet: 'Voit les demandes de son département et rend l\'avis de l\'étape 1.' },
    { groupe: 'finance', role: 'ROLE_FINANCE_MANAGER', libelle: 'Gestionnaire (service financier)', portee: 'Tout l\'établissement', permet: 'Voit et traite toutes les demandes, quel que soit le département ou le service : vérification, engagement, visa des réceptions (code MIGO), facture, paiement, clôture, suppression. Gère les fournisseurs et la TVA.' },

    { groupe: 'stages', role: 'ROLE_STAGE_VIEW', libelle: 'Voir les stages', portee: 'Avec le module', permet: 'Accordé avec le module Stages, non attribuable : consulte les stages du département.' },
    { groupe: 'stages', role: 'ROLE_STAGE_MANAGER', libelle: 'Responsable des stages', portee: 'Département ou établissement', permet: 'Gère périodes, dossiers, avenants et soutenances de son département.' },

    { groupe: 'helpdesk', role: 'ROLE_HELPDESK_AGENT', libelle: 'Agent de support', portee: 'Département, service ou établissement', permet: 'Traite les tickets. Tout compte connecté peut créer un ticket.' },
    { groupe: 'helpdesk', role: 'ROLE_HELPDESK_ADMIN', libelle: `Administrateur ${nom('helpdesk')}`, portee: 'Département, service ou établissement', permet: `Administre ${nom('helpdesk')} (inclut le rôle d'agent).` },

    { groupe: 'questionnaires', role: 'ROLE_QUESTIONNAIRE_MANAGER', libelle: `Administrateur ${nom('questionnaire')}`, portee: 'Département ou établissement', permet: 'Seul rôle qui crée, modifie, publie et supprime les questionnaires, et en consulte les résultats.' },

    { groupe: 'portfolio', role: 'ROLE_REFERENT_PORTFOLIO', libelle: 'Référent Portfolio', portee: 'Département ou établissement', permet: 'Pilote les campagnes et les modèles de portfolio.' },
    { groupe: 'portfolio', role: 'ROLE_PORTFOLIO_CORRECTOR', libelle: 'Correcteur de portfolios', portee: 'Département ou établissement', permet: 'Évalue les portfolios.' },
    { groupe: 'portfolio', role: 'ROLE_PORTFOLIO_PUBLISHER', libelle: 'Responsable publication', portee: 'Département ou établissement', permet: 'Publie les portfolios.' },

    { groupe: 'parcauto', role: 'ROLE_PARCAUTO_VIEW', libelle: 'Accès au parc automobile', portee: 'Avec le module', permet: 'Accordé avec le module Parc auto, non attribuable : consulte les véhicules et fait ses demandes de réservation.' },
    { groupe: 'parcauto', role: 'ROLE_PARCAUTO_MANAGER', libelle: 'Gestionnaire du parc automobile', portee: 'Établissement', permet: 'Gestion complète du parc : véhicules, réservations, entretien.' },
    { groupe: 'parcauto', role: 'ROLE_PARCAUTO_ENTRETIEN', libelle: 'Entretien du parc automobile', portee: 'Établissement', permet: 'Suit l\'entretien des véhicules.' },
];

/** Circuit des demandes d'achat : qui peut faire quoi. */
export const FINANCE_ACTIONS = [
    { action: 'Créer une demande', demandeur: 'Oui, dans ses départements', valideur: 'Non', financier: 'S\'il est aussi demandeur du département' },
    { action: 'Voir une demande', demandeur: 'Les siennes', valideur: 'Celles de ses départements', financier: 'Toutes' },
    { action: 'Déposer le PDF signé', demandeur: 'Brouillon, soumise', valideur: 'Non', financier: 'Jusqu\'à la clôture' },
    { action: 'Avis de l\'étape 1', demandeur: 'Non', valideur: 'Son département', financier: 'Demandes de service' },
    { action: 'Constater le service fait', demandeur: 'Oui, avec le bon de livraison', valideur: 'Non', financier: 'Oui' },
    { action: 'Viser les réceptions, code MIGO', demandeur: 'Non', valideur: 'Non', financier: 'Oui' },
    { action: 'Vérifier, engager, transmettre, facturer, payer, clôturer', demandeur: 'Non', valideur: 'Non', financier: 'Oui' },
    { action: 'Supprimer', demandeur: 'Son brouillon', valideur: 'Non', financier: 'À tout statut' },
];

export const libelleRole = (role) => ROLES.find(r => r.role === role)?.libelle ?? role;

/** Info-bulle d'un rôle dans les écrans d'attribution : première phrase de « ce qu'il permet ». */
export const resumeRole = (role) => {
  const permet = ROLES.find(r => r.role === role)?.permet ?? '';
  return permet.match(/^.*?[.;](?=\s|$)/)?.[0] ?? permet;
};

/** Rôles du catalogue, filtrés par texte (libellé, identifiant, description). */
export function filtrerRoles(texte) {
    const q = String(texte ?? '').trim().toLowerCase();
    if (!q) return ROLES;
    return ROLES.filter(r => [r.libelle, r.role, r.permet, r.portee].some(v => v.toLowerCase().includes(q)));
}

/** Vue d'ensemble (super administrateur) : domaines x rôles. ● écriture, ○ lecture, — aucun accès. */
export const MATRICE_COLONNES = ['Chef dépt', 'Dir. études', 'Resp. parcours', 'Scolarité (étab.)', 'Assistant, admin. intranet', 'Notes', 'Enseignant'];
export const MATRICE = [
    { domaine: 'Structure du département', valeurs: ['●', '● années, semestres, groupes', '● ses diplômes', '○', '●', '○', '○'] },
    { domaine: 'Fiche d\'un personnel', valeurs: ['●', '—', '—', '—', '● sans catégorie', '—', '—'] },
    { domaine: 'Étudiants (fiche)', valeurs: ['●', '○', '○', '○', '●', '○', '○'] },
    { domaine: 'Scolarité', valeurs: ['●', '●', '●', '○', '●', '—', '—'] },
    { domaine: 'Évaluations', valeurs: ['●', '○', '●', '—', '●', '●', 'les siennes'] },
    { domaine: 'Notes', valeurs: ['●', '○', '●', '—', '●', '●', 'les siennes'] },
    { domaine: 'Absences et justificatifs', valeurs: ['●', '●', '—', '○', '●', '—', '—'] },
    { domaine: 'Enseignements, UE', valeurs: ['●', '●', '●', '—', '●', '—', '—'] },
    { domaine: 'APC (référentiels)', valeurs: ['●', '—', '●', '—', '●', '—', '—'] },
    { domaine: 'Prévisionnel', valeurs: ['●', '●', '●', '—', '●', '—', 'ses heures'] },
    { domaine: 'Plans de cours', valeurs: ['●', '●', '●', '—', '●', '—', 'les siens'] },
    { domaine: `${nom('questionnaire')} (résultats)`, valeurs: ['○', '○', '○ ses diplômes', '—', '—', '—', '—'] },
    { domaine: 'Documents', valeurs: ['●', '—', '—', '—', '—', '—', '—'] },
    { domaine: 'Actualités du département', valeurs: ['●', '—', '—', '—', '●', '—', '—'] },
];

export const RESERVE_SUPER_ADMIN = [
    'Configuration commune à tous les établissements, création et suppression d\'établissements, URL et clés API des intégrations, années universitaires, modèles de mails, planificateur.',
    'Import CSV d\'étudiants et opérations globales.',
    'Suppression des ressources institutionnelles sans département, et du contenu alimenté par la synchronisation avec les outils externes : diplômes, PN, années, semestres, UE, enseignements, groupes, référentiels de compétences.',
    'Simulation de rôles (aide à la vérification : le serveur applique toujours les droits réels).',
    'Habilitations d\'instance, attribution des rôles Super administrateur, Administrateur de l\'établissement, Directeur de l\'IUT et Chef des services administratifs. La Gestion des accès est aussi ouverte à l\'administrateur de l\'établissement, pour son établissement seulement.',
];

export const POINTS_VIGILANCE = [
    `Le rôle « Gestionnaire » du module ${nom('finance')}, même donné dans un seul département, ouvre toutes les demandes de l'établissement : à réserver à l'équipe financière.`,
    'Un rôle n\'agit que si le module est actif sur l\'affectation : vérifier les packages en cas de « droit manquant ».',
    '« Heures du prévisionnel (HRS) » et « service financier » (demandes d\'achat) sont deux notions distinctes.',
    'Le super administrateur ne s\'attribue qu\'au niveau de l\'instance ; chaque rôle ne s\'attribue qu\'aux niveaux indiqués dans sa portée.',
    'Scolarité et Référent communication s\'attribuent sur le rattachement à l\'établissement et valent dans tous ses départements.',
    'Chef de département, directeur des études, assistant et responsables (notes, absences, EDT) ne s\'attribuent qu\'à un département. Pour agir sur tous les départements d\'un établissement, il faut le rôle Administrateur de l\'établissement.',
    'Dans les membres d\'une structure, cocher Chef de département ou Responsable de service désigne la direction de la structure. Responsable de parcours exige d\'y choisir au moins un diplôme du département.',
    'Le chef, l\'administrateur de département, le directeur des études et l\'assistant d\'un département attribuent tous les rôles de ce département dans « Ma structure », y compris à eux-mêmes : un assistant peut se nommer chef de département. Ils peuvent aussi retirer du département n\'importe quel membre, direction comprise, même le dernier chef. L\'administrateur de l\'intranet n\'y attribue que les rôles de l\'intranet.',
];
