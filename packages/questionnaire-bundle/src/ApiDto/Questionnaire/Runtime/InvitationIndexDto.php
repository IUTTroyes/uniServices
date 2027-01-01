<?php

namespace QuestionnaireBundle\ApiDto\Questionnaire\Runtime;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use QuestionnaireBundle\State\Provider\Questionnaire\Runtime\InvitationIndexProvider;

#[ApiResource(
    operations: [
        new Get(
            uriTemplate: '/invitations/{token}',
            security: "is_granted('PUBLIC_ACCESS')",
            provider: InvitationIndexProvider::class
        ),
    ],
)]
final class InvitationIndexDto
{
    /** @param list<SectionIndexDto> $sections */
    public function __construct(
        public string              $questionnaireTitle,
        public string              $invitationStatus,
        public ?\DateTimeImmutable $startedAt,
        /** Le répondant peut (encore) enregistrer ou modifier ses réponses. */
        public bool                $modifiable,
        public ?\DateTimeImmutable $submittedAt,
        public array               $sections,
        public ?string             $description = null,
        /** Durée estimée en secondes (calculée par l'éditeur), null si inconnue. */
        public ?int                $estimatedTime = null,
        public ?string             $startText = null,
        public ?string             $endText = null,
        /** @var array{etudiant: string, tuteur: string, semestre: ?string, departement: ?string, entreprise: ?string}|null enquête tuteur : au sujet de qui répondre */
        public ?array              $sujet = null,
        /** @var array{nom: string, email: string, referent: bool}|null personne à contacter en cas de besoin */
        public ?array              $contact = null,
    )
    {
    }
}
