<?php

namespace App\Security;

use App\Security\PermissionDefinition as D;

/**
 * Rôles du noyau. Un code = un sens : pas d'alias. Chaque rôle déclare ses niveaux d'attribution (D::NIVEAUX),
 * contrôlés par OrganisationController, StructureMembres et la gestion des accès.
 * Les rôles de département ne s'attribuent qu'à un département ; l'admin d'établissement en hérite pour tous. Catalogue commenté : docs/ROLES_ET_ACCES.md §5.
 */
class CorePermissionProvider implements PermissionProviderInterface
{
    /**
     * Administration de l'intranet d'un département (décision du 16/12/2026) : l'administrateur de département (et le chef,
     * qui en hérite), l'assistant de formation et l'administrateur de l'intranet. Les voters de l'intranet testent cette
     * liste ; les autres modules (stages, documents, questionnaires…) testent ROLE_ADMIN_DEPARTEMENT seul.
     * L'assistant et l'administrateur de l'intranet sont deux rôles distincts, aux droits identiques pour l'instant.
     */
    public const ROLES_ADMINISTRATION_INTRANET = ['ROLE_ADMIN_DEPARTEMENT', 'ROLE_ASSISTANT', 'ROLE_INTRANET_ADMIN'];

    public function getPermissions(): array
    {
        return [
            // Instance
            new D('intranet.super_admin', 'SUPER_ADMIN', 'Super administrateur', 'intranet', niveaux: [D::INSTANCE], groupe: 'direction'),

            // Établissement : direction
            new D('institution.etab_admin', 'ROLE_ETAB_ADMIN', 'Administrateur de l’établissement', 'auth',
                ['ROLE_CHEF_DEPARTEMENT', 'ROLE_DOCUMENT_MANAGER'], niveaux: [D::ETABLISSEMENT], groupe: 'direction'),
            new D('institution.directeur', 'ROLE_DIRECTEUR_IUT', 'Directeur de l’IUT', 'intranet', ['ROLE_ETAB_ADMIN'], niveaux: [D::ETABLISSEMENT], groupe: 'direction'),
            new D('institution.chef_services', 'ROLE_CHEF_SERVICES_ADMINISTRATIFS', 'Chef des services administratifs', 'intranet', ['ROLE_ETAB_ADMIN'], niveaux: [D::ETABLISSEMENT], groupe: 'direction'),

            // Département uniquement (décision du 14/12/2026). Le chef n'hérite pas de SCOLARITE
            // (lecture d'établissement) : les écritures sur les dossiers étudiants lui sont accordées nommément par les voters.
            // La direction du département (StructureMembres::ROLE_DIRECTION_DEPARTEMENT) : tous les droits de
            // l'administrateur de département, plus la qualité de direction.
            new D('intranet.chef_departement', 'ROLE_CHEF_DEPARTEMENT', 'Chef de département', 'intranet', [
                'ROLE_ADMIN_DEPARTEMENT',
            ], niveaux: [D::DEPARTEMENT], groupe: 'direction'),
            // Administration du département déléguée par le chef (décision du 16/12/2026) : mêmes droits que le chef,
            // sans être la direction. Les voters testent ce rôle pour les droits d'administration du département.
            new D('intranet.admin_departement', 'ROLE_ADMIN_DEPARTEMENT', 'Administrateur de département', 'intranet', [
                'ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT', 'ROLE_NOTES_MANAGER', 'ROLE_ABSENCE', 'ROLE_EDT',
            ], niveaux: [D::DEPARTEMENT], groupe: 'direction'),
            // Lectures du département (scolarité, notes, absences, prévisionnel, progression EDT) : reprises de l'ancien ROLE_PERMANENT.
            new D('intranet.directeur_etudes', 'ROLE_DIRECTEUR_ETUDES', 'Directeur des études', 'intranet', niveaux: [D::DEPARTEMENT], groupe: 'direction'),
            // Limité aux diplômes désignés sur l'affectation de département.
            new D('intranet.resp_parcours', 'ROLE_RESP_PARCOURS', 'Responsable de parcours', 'intranet', niveaux: [D::DEPARTEMENT], groupe: 'direction'),
            // Administration de l'intranet du département (ROLES_ADMINISTRATION_INTRANET) : poste BIATSS du département.
            // Attribue tous les rôles du département dans « Ma structure ».
            new D('intranet.assistant', 'ROLE_ASSISTANT', 'Assistant de formation', 'intranet', [
                'ROLE_NOTES_MANAGER', 'ROLE_ABSENCE', 'ROLE_EDT',
            ], niveaux: [D::DEPARTEMENT], groupe: 'pedagogie'),
            // Administration de l'intranet du département (ROLES_ADMINISTRATION_INTRANET) : fonction facultative d'un enseignant.
            // N'attribue dans « Ma structure » que les rôles de l'intranet, hors direction et administrateur de département.
            new D('intranet.intranet_admin', 'ROLE_INTRANET_ADMIN', 'Administrateur de l’intranet', 'intranet', [
                'ROLE_NOTES_MANAGER', 'ROLE_ABSENCE', 'ROLE_EDT',
            ], niveaux: [D::DEPARTEMENT], groupe: 'pedagogie'),
            new D('intranet.notes_manager', 'ROLE_NOTES_MANAGER', 'Responsable des notes', 'intranet', niveaux: [D::DEPARTEMENT], groupe: 'pedagogie'),
            new D('intranet.absences', 'ROLE_ABSENCE', 'Responsable des absences', 'intranet', niveaux: [D::DEPARTEMENT], groupe: 'pedagogie'),
            new D('intranet.edt', 'ROLE_EDT', 'Responsable des emplois du temps', 'intranet', niveaux: [D::DEPARTEMENT], groupe: 'pedagogie'),
            // Conservé sans effet serveur jusqu'à la fonctionnalité Edusign (décision du 14/12/2026).
            new D('intranet.edusign', 'ROLE_EDUSIGN', 'Référent Edusign', 'intranet', niveaux: [D::DEPARTEMENT], groupe: 'pedagogie'),

            // Établissement : fonctions transverses, valables dans tous les départements de l'établissement (décisions du 14/12/2026).
            // Lecture seule des dossiers étudiants (fiche, scolarité, inscriptions, groupes, absences, justificatifs) de tous
            // les départements de l'établissement ; ni notes, ni résultats, ni écriture (décision du 14/12/2026).
            new D('intranet.scolarite', 'ROLE_SCOLARITE', 'Scolarité', 'intranet', niveaux: [D::ETABLISSEMENT], groupe: 'pedagogie'),
            new D('intranet.communication', 'ROLE_RELAI_COMM', 'Référent communication', 'intranet', niveaux: [D::ETABLISSEMENT], groupe: 'communication'),
            new D('intranet.previsionnel_hrs', 'ROLE_PREVISIONNEL_HRS', 'Heures du prévisionnel (HRS)', 'intranet', niveaux: [D::ETABLISSEMENT], groupe: 'previsionnel'),
            new D('documents.gestion', 'ROLE_DOCUMENT_MANAGER', 'Gestion des documents', 'documents', niveaux: [D::ETABLISSEMENT], groupe: 'documents'),

            // Service
            new D('structure.resp_service', 'ROLE_RESP_SERVICE', 'Responsable de service', 'auth', niveaux: [D::SERVICE], groupe: 'direction'),

            // Parc automobile (établissement)
            // Accès de base : accordé avec le module (packages de l'habilitation), jamais coché.
            new D('parcauto.acces', 'ROLE_PARCAUTO_VIEW', 'Accès au parc automobile', 'parcauto', [], true, groupe: 'parcauto'),
            new D('parcauto.gestion', 'ROLE_PARCAUTO_MANAGER', 'Gestionnaire du parc automobile', 'parcauto', ['ROLE_PARCAUTO_VIEW'], niveaux: [D::ETABLISSEMENT], groupe: 'parcauto'),
            new D('parcauto.entretien', 'ROLE_PARCAUTO_ENTRETIEN', 'Entretien du parc automobile', 'parcauto', ['ROLE_PARCAUTO_VIEW'], niveaux: [D::ETABLISSEMENT], groupe: 'parcauto'),

            // Calculés depuis la catégorie du personnel et son prévisionnel (UserEffectivePermissionService) : jamais attribués.
            new D('intranet.teacher', 'ROLE_TEACHER', 'Enseignant', 'intranet', [], false, true),
            new D('intranet.biatss', 'ROLE_BIATSS', 'BIATSS', 'intranet', [], false, true),
        ];
    }
}
