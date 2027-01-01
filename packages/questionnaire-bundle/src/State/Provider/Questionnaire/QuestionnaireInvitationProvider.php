<?php

namespace QuestionnaireBundle\State\Provider\Questionnaire;

use ApiPlatform\Doctrine\Orm\State\CollectionProvider;
use ApiPlatform\Doctrine\Orm\State\ItemProvider;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\PaginatorInterface;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireInvitation;
use QuestionnaireBundle\Services\Analytics\AccesReponses;
use QuestionnaireBundle\Services\Notification\DestinataireResolver;

/**
 * Enrichit les invitations lues via l'API avec le nom complet (« Prénom Nom ») du participant
 * lorsqu'un compte étudiant ou personnel correspond à son adresse e-mail.
 *
 * @implements ProviderInterface<QuestionnaireInvitation>
 */
final class QuestionnaireInvitationProvider implements ProviderInterface
{
    public function __construct(
        private readonly CollectionProvider $collectionProvider,
        private readonly ItemProvider $itemProvider,
        private readonly DestinataireResolver $destinataires,
        private readonly AccesReponses $acces,
        private readonly \QuestionnaireBundle\Services\Tuteur\TuteurService $tuteurs,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof GetCollection) {
            $data = $this->collectionProvider->provide($operation, $uriVariables, $context);
            if ($data instanceof PaginatorInterface) {
                $items = iterator_to_array($data);
                $this->remplirNoms($items);

                return new TraversablePaginator(
                    new \ArrayIterator($items),
                    $data->getCurrentPage(),
                    $data->getItemsPerPage(),
                    $data->getTotalItems(),
                );
            }

            $items = \is_array($data) ? $data : iterator_to_array($data);
            $this->remplirNoms($items);

            return $items;
        }

        $item = $this->itemProvider->provide($operation, $uriVariables, $context);
        if ($item instanceof QuestionnaireInvitation) {
            $this->remplirNoms([$item]);
        }

        return $item;
    }

    /** @param iterable<mixed> $invitations */
    private function remplirNoms(iterable $invitations): void
    {
        $liste = [];
        $emails = [];
        foreach ($invitations as $invitation) {
            if ($invitation instanceof QuestionnaireInvitation) {
                $liste[] = $invitation;
                if ($invitation->getEmail() !== null && $invitation->getEmail() !== '') {
                    $emails[] = $invitation->getEmail();
                }
            }
        }

        if ($liste === []) {
            return;
        }

        foreach ($liste as $invitation) {
            $q = $invitation->getQuestionnaire();
            if ($q !== null && $this->acces->sontMasquees($q)) {
                $invitation->masquerReponses();
            }
        }

        $noms = $this->destinataires->nomsParAdresses($emails);
        foreach ($liste as $invitation) {
            $email = $invitation->getEmail();
            $cle = $email !== null ? mb_strtolower(trim($email)) : '';
            $sujet = $this->tuteurs->sujetDe($invitation);
            $invitation->setParticipantName($sujet !== null
                ? sprintf('%s (au sujet de %s)', $sujet->getTuteur(), $sujet->getEtudiant())
                : ($cle !== '' ? ($noms[$cle] ?? null) : null));
        }
    }
}
