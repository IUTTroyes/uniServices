export interface Question {
    id?: number;
    uuid?: string;
    typeQuestion: QuestionType;
    label: string;
    sortOrder: number;
    help?: string;
    required: boolean;
    choices?: QuestionOption[];
    validation?: QuestionValidation;
    conditional?: ConditionalRule;
    conditionalRules?: ConditionalRule[];
    opt?: Record<string, any>;
    /** Grille (page de réponse) : lignes et colonnes saisies dans l'éditeur (opt.rows, opt.columns). */
    rows?: string[];
    columns?: string[];
}

export interface QuestionOption {
    id: string;
    text: string;
    value: string;
}

export interface QuestionValidation {
    minLength?: number;
    maxLength?: number;
    min?: number;
    max?: number;
    pattern?: string;
}

export interface RuleCondition {
    dependsOn: string;
    operator: string;
    value: any;
}

export interface ConditionalRule {
    dependsOn?: string; // fallback single condition
    operator?: string;  // fallback single condition
    value?: any;        // fallback single condition

    logicalOperator?: 'AND' | 'OR';
    conditions?: RuleCondition[];

    action?: string;
    targetQuestionIds?: string[];
    targetSectionId?: string;
    endMessage?: string;
    type?: string;
}

export type QuestionType =
    | 'single_choice'
    | 'multiple_choice'
    | 'text_short'
    | 'text_long'
    | 'scale'
    | 'matrix'
    | 'ranking';

export interface Section {
    id?: number;
    uuid: string;
    sortOrder: number;
    title: string;
    description?: string;
    questions: Question[];
    conditional?: ConditionalRule;
    typeSection: 'normal' | 'configurable';
    opt?: {
        sourceType: 'matiere' | 'ressource' | 'sae' | 'previsionnel';
        sourceLabel: string; // Label for the source type (e.g., "Matières", "Départements")
        elements: ConfigurableElement[];
        titleTemplate: string; // Template for section title (e.g., "Évaluation de {element}"),
        selectedSemesters: { id: number; libelle: string }[];
    };
}

export interface ConfigurableElement {
    id: string;
    name: string;
    code?: string;
    semesters?: number[];
    /** Enseignement évalué (matière, ressource, SAÉ, ligne de prévisionnel) : sert à la diffusion des résultats. */
    enseignementId?: number | null;
    /** Intervenant évalué (ligne de prévisionnel). */
    personnelId?: number | null;
    isCustom?: boolean;
    description?: string;
    metadata?: Record<string, any>;
}

export interface DepartementLight {
    id: number;
    libelle: string;
    couleur?: string;
    [key: string]: any;
}

export interface Survey {
    uuid: string;
    title: string;
    description?: string;
    departement?: DepartementLight | null;
    startText?: string;
    endText?: string;
    estimatedTime?: number;
    sections: Section[];
    opt: SurveySettings;
    status: 'draft' | 'published' | 'closed';
    createdBy: string;
    updatedAt?: Date;
    createdAt?: Date;
    publishedAt?: Date;
    openingDate?: Date;
    closingDate?: Date;
}

export interface SurveySettings {
    anonymous: boolean;
    autoSave: boolean;
    allowBack: boolean;
    showProgress: boolean;
    requireCompletion: boolean;
    /** Modifier ses réponses envoyées tant que le questionnaire est ouvert (réglage du département par défaut). */
    modificationReponses?: boolean;
    /** Questionnaire anonyme : résultats masqués sous ce nombre de réponses (0 = aucun seuil). */
    seuilMinReponses?: number;
}

export interface ReminderHistoryItem {
    id: string;
    sentAt: Date;
    subject?: string;
    message?: string;
    type?: 'manual' | 'bulk' | 'automatic';
    sender?: string;
}

export interface Answer {
    id: string;
    surveyId: string;
    participantId?: string;
    answers: Record<string, any>;
    completed: boolean;
    submittedAt?: Date;
    startedAt: Date;
    lastActivity: Date;
    remindedAt?: Date;
    remindersCount?: number;
    remindersHistory?: ReminderHistoryItem[];
    metadata?: Record<string, any>;
}

export interface Participant {
    id: string;
    email?: string;
    name?: string;
    group?: string;
    customFields?: Record<string, any>;
    /** Jamais exposé à l'équipe : clé d'accès personnelle du répondant. */
    inviteToken?: string;
    invitedAt?: Date;
    respondedAt?: Date;
}

export interface SurveyInvitation {
    id: string;
    surveyId: string;
    participants: Participant[];
    template: EmailTemplate;
    sentAt?: Date;
    status: 'draft' | 'sent' | 'scheduled';
}

export interface EmailTemplate {
    subject: string;
    body: string;
    variables: string[];
}

export interface SurveyAnalytics {
    surveyId: string;
    totalInvited: number;
    totalResponses: number;
    completionRate: number;
    averageTimeSpent: number;
    responsesByDate: Record<string, number>;
    questionAnalytics: Record<string, QuestionAnalytics>;
}

export interface QuestionAnalytics {
    questionId: string;
    type: QuestionType;
    totalResponses: number;
    responseDistribution: Record<string, number>;
    averageRating?: number;
    textResponses?: string[];
}

export type Response = Answer;
