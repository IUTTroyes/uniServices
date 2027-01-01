<?php

namespace QuestionnaireBundle\Email;

use App\Service\Email\AbstractEmailDefinition;
use QuestionnaireBundle\Enum\TypeNotificationEnum;

/** Demande (ou relance) de confirmation des matières à évaluer, au responsable et aux personnes en copie. */
final class QuestionnaireConfirmationDemandeEmail extends AbstractEmailDefinition
{
    public function getKey(): string
    {
        return TypeNotificationEnum::CONFIRMATION_DEMANDE->cle();
    }

    public function getLabel(): string
    {
        return 'Questionnaires — matières à confirmer';
    }

    public function getDescription(): string
    {
        return 'Envoyé avant une campagne au responsable du semestre, avec copie à la direction et aux assistants.';
    }

    public function getDefaultSubject(): string
    {
        return '{% if relance %}Rappel : {% endif %}Matières à évaluer en {{ semestre }} — {{ questionnaire_titre }}';
    }

    public function getHtmlTemplatePath(): string
    {
        return '@Questionnaire/emails/questionnaire/confirmation_demande.html.twig';
    }

    public function getTxtTemplatePath(): string
    {
        return '@Questionnaire/emails/questionnaire/confirmation_demande.txt.twig';
    }

    public function getAvailableVariables(): array
    {
        return [
            'destinataire_nom' => 'Nom du destinataire',
            'questionnaire_titre' => 'Titre du questionnaire',
            'semestre' => 'Semestre concerné',
            'echeance' => 'Date limite de confirmation',
            'copie' => 'Envoyé pour information (booléen)',
            'relance' => 'Il s\'agit d\'une relance (booléen)',
            'lien' => 'Lien vers la liste à confirmer',
        ];
    }

    public function getCategorie(): string
    {
        return self::CATEGORIE_NOTIFICATION;
    }
}
