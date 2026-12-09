<?php

namespace QuestionnaireBundle\Services\Dashboard\Provider;

use QuestionnaireBundle\Security\QuestionnaireVoter;
use App\Domain\Dashboard\WidgetDefinition;
use App\Domain\Dashboard\WidgetProviderInterface;

class QuestionnaireWidgetProvider implements WidgetProviderInterface
{
    public function getBundleCode(): string
    {
        return 'questionnaire';
    }

    public function getBundleLabel(): string
    {
        return 'Questionnaire';
    }

    public function getWidgets(): array
    {
        return [
            new WidgetDefinition('questionnaire.pending', 'questionnaire', 'Mes questionnaires à remplir', 'pi pi-inbox', 'QuestionnairePendingWidget', 'medium'),
            new WidgetDefinition('questionnaire.stats', 'questionnaire', 'Statistiques questionnaires', 'pi pi-chart-bar', 'QuestionnaireStatsWidget', 'small', allowedProfiles: [WidgetDefinition::PROFILE_PERSONNEL], requiredPermissions: QuestionnaireVoter::ROLES_GESTION),
            new WidgetDefinition('questionnaire.last_answers', 'questionnaire', 'Dernières réponses reçues', 'pi pi-history', 'QuestionnaireLastAnswersWidget', 'large', allowedProfiles: [WidgetDefinition::PROFILE_PERSONNEL], requiredPermissions: QuestionnaireVoter::ROLES_GESTION),
        ];
    }
}
