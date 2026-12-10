<?php

namespace App\Security;

class CorePermissionProvider implements PermissionProviderInterface
{
    public function getPermissions(): array
    {
        return [
            new PermissionDefinition('documents.gestion', 'ROLE_DOCUMENT_MANAGER', 'Gestion des documents', 'documents'),
            new PermissionDefinition('parcauto.acces', 'ROLE_PARCAUTO_VIEW', 'Accès au parc automobile', 'parcauto', [], true),
            new PermissionDefinition('parcauto.gestion', 'ROLE_PARCAUTO_MANAGER', 'Gestionnaire du parc automobile', 'parcauto', ['ROLE_PARCAUTO_VIEW']),
            new PermissionDefinition('parcauto.entretien', 'ROLE_PARCAUTO_ENTRETIEN', 'Entretien du parc automobile', 'parcauto', ['ROLE_PARCAUTO_VIEW']),
            new PermissionDefinition('institution.directeur', 'ROLE_DIRECTEUR_IUT', 'Directeur de l’IUT', 'intranet', []),
            new PermissionDefinition('institution.directeur_adjoint', 'ROLE_DIRECTEUR_ADJOINT_IUT', 'Directeur adjoint de l’IUT', 'intranet', []),
            new PermissionDefinition('institution.chef_services', 'ROLE_CHEF_SERVICES_ADMINISTRATIFS', 'Chef des services administratifs', 'intranet', []),
            new PermissionDefinition('institution.chef_service_general', 'ROLE_CHEF_SERVICE_GENERAL', 'Responsable du service général', 'intranet', []),
            // Direction d'un service : rôle porté par une affectation de service (PersonnelService), jamais global.
            new PermissionDefinition('structure.resp_service', 'ROLE_RESP_SERVICE', 'Responsable de service', 'auth', []),
            new PermissionDefinition('intranet.super_admin', 'SUPER_ADMIN', 'Super Administrateur', 'intranet', []),
            new PermissionDefinition('intranet.admin', 'ROLE_ADMIN', 'Administrateur', 'intranet', [
                'ROLE_DIRECTION',
                'ROLE_CHEF_DEPARTEMENT',
                'ROLE_CHEF_DEPT',
                'ROLE_DIRECTEUR_ETUDES',
                'ROLE_SCOLARITE',
                'ROLE_ASSISTANT',
                'ROLE_NOTES_MANAGER',
                'ROLE_EMAIL_ADMIN',
                'ROLE_PERMANENT',
            ]),
            new PermissionDefinition('intranet.permanent', 'ROLE_PERMANENT', 'Personnel permanent', 'intranet', []),
            // Rôles calculés depuis la catégorie du personnel et son prévisionnel (UserEffectivePermissionService).
            new PermissionDefinition('intranet.teacher', 'ROLE_TEACHER', 'Enseignant', 'intranet', [], false, true),
            new PermissionDefinition('intranet.biatss', 'ROLE_BIATSS', 'BIATSS', 'intranet', [], false, true),
            new PermissionDefinition('intranet.assistant', 'ROLE_ASSISTANT', 'Assistant de formation', 'intranet', []),
            new PermissionDefinition('intranet.scolarite', 'ROLE_SCOLARITE', 'Scolarité', 'intranet', []),
            new PermissionDefinition('intranet.direction', 'ROLE_DIRECTION', 'Direction (historique)', 'intranet', []),
            new PermissionDefinition('intranet.chef_departement', 'ROLE_CHEF_DEPARTEMENT', 'Chef Département', 'intranet', ['ROLE_CHEF_DEPT']),
            new PermissionDefinition('intranet.chef_dept', 'ROLE_CHEF_DEPT', 'Chef Département', 'intranet', []),
            new PermissionDefinition('intranet.directeur_etudes', 'ROLE_DIRECTEUR_ETUDES', 'Directeur Études', 'intranet', []),
            new PermissionDefinition('intranet.resp_parcours', 'ROLE_RESP_PARCOURS', 'Responsable de parcours', 'intranet', []),
            new PermissionDefinition('intranet.referent', 'ROLE_REFERENT', 'Référent UniServices', 'intranet', []),
            new PermissionDefinition('intranet.notes_manager', 'ROLE_NOTES_MANAGER', 'Responsable des notes', 'intranet', []),
            new PermissionDefinition('intranet.absences', 'ROLE_ABSENCE', 'Responsable des absences', 'intranet', []),
            new PermissionDefinition('intranet.edt', 'ROLE_EDT', 'Responsable des emplois du temps', 'intranet', []),
            new PermissionDefinition('intranet.edusign', 'ROLE_EDUSIGN', 'Référent Edusign', 'intranet', []),
            new PermissionDefinition('intranet.communication', 'ROLE_RELAI_COMM', 'Référent communication', 'intranet', []),
            new PermissionDefinition('intranet.referent_intranet', 'ROLE_REFERENT_INTRANET', 'Référent Intranet', 'intranet', []),
            new PermissionDefinition('intranet.referent_projet', 'ROLE_REFERENT_PROJET', 'Référent Projet', 'intranet', []),
            new PermissionDefinition('intranet.informatique', 'ROLE_INFORMATIQUE', 'Service informatique', 'intranet', []),
            new PermissionDefinition('intranet.compta', 'ROLE_COMPTA', 'Service comptabilité', 'intranet', ['ROLE_COMPTABILITE']),
            new PermissionDefinition('intranet.comptabilite', 'ROLE_COMPTABILITE', 'Service comptabilité (compatibilité)', 'intranet', []),
            new PermissionDefinition('intranet.qualite', 'ROLE_QUALITE', 'Service qualité', 'intranet', []),
            new PermissionDefinition('intranet.email_admin', 'ROLE_EMAIL_ADMIN', 'Gestionnaire des emails', 'intranet', []),
        ];
    }
}
