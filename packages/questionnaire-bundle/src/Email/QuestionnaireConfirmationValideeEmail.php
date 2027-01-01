<?php

namespace QuestionnaireBundle\Email;

use App\Service\Email\AbstractEmailDefinition;
use QuestionnaireBundle\Enum\TypeNotificationEnum;

/** Prévient le référent qualité qu'un semestre a été confirmé. */
final class QuestionnaireConfirmationValideeEmail extends AbstractEmailDefinition
{
    public function getKey(): string
    {
        return TypeNotificationEnum::CONFIRMATION_VALIDEE->cle();
    }

    public function getLabel(): string
    {
        return 'Questionnaires — matières confirmées';
    }

    public function getDescription(): string
    {
        return 'Envoyé au référent qualité (à défaut à l\'auteur) quand les matières d\'un semestre sont confirmées.';
    }

    public function getDefaultSubject(): string
    {
        return 'Matières confirmées en {{ semestre }} — {{ questionnaire_titre }}';
    }

    public function getHtmlTemplatePath(): string
    {
        return '@Questionnaire/emails/questionnaire/confirmation_validee.html.twig';
    }

    public function getTxtTemplatePath(): string
    {
        return '@Questionnaire/emails/questionnaire/confirmation_validee.txt.twig';
    }

    public function getAvailableVariables(): array
    {
        return [
            'destinataire_nom' => 'Nom du destinataire',
            'questionnaire_titre' => 'Titre du questionnaire',
            'semestre' => 'Semestre concerné',
            'confirme_par' => 'Personne ayant confirmé',
            'nb_retenus' => 'Nombre d\'enseignements retenus',
            'commentaire' => 'Commentaire du responsable',
            'lien' => 'Lien vers le suivi des confirmations',
        ];
    }

    public function getCategorie(): string
    {
        return self::CATEGORIE_NOTIFICATION;
    }
}
