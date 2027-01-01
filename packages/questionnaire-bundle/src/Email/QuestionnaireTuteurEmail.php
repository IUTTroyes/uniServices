<?php

namespace QuestionnaireBundle\Email;

use App\Service\Email\AbstractEmailDefinition;

/** Envoyé à un tuteur d'entreprise : un seul e-mail pour tous ses étudiants concernés par un questionnaire. */
class QuestionnaireTuteurEmail extends AbstractEmailDefinition
{
    public function getKey(): string
    {
        return 'questionnaire.tuteur';
    }

    public function getLabel(): string
    {
        return 'Questionnaires — enquête aux tuteurs d\'entreprise';
    }

    public function getDescription(): string
    {
        return 'Invitation ou relance d\'un tuteur d\'entreprise, avec le lien vers la liste de ses étudiants.';
    }

    public function getDefaultSubject(): string
    {
        return '{% if objet %}{{ objet }}{% else %}{% if relance %}Rappel : {% endif %}votre avis sur « {{ questionnaire_titre }} »{% endif %}';
    }

    public function getHtmlTemplatePath(): string
    {
        return '@Questionnaire/emails/questionnaire/tuteur.html.twig';
    }

    public function getTxtTemplatePath(): string
    {
        return '@Questionnaire/emails/questionnaire/tuteur.txt.twig';
    }

    public function getAvailableVariables(): array
    {
        return [
            'tuteur_nom' => 'Nom du tuteur',
            'questionnaire_titre' => 'Titre du questionnaire',
            'etudiants' => 'Noms des étudiants concernés (liste)',
            'date_cloture' => 'Date de clôture (jj/mm/aaaa, vide si aucune)',
            'relance' => 'Il s\'agit d\'une relance (booléen)',
            'objet' => 'Objet saisi pour une relance manuelle (peut être vide)',
            'message' => 'Message saisi pour une relance manuelle (peut être vide)',
            'lien' => 'Lien vers la page du tuteur',
        ];
    }
}
