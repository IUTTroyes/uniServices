<?php

namespace DocumentBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Etablissement;
use App\Entity\Users\Personnel;
use App\Enum\StatutEnum;
use App\Organisation\ContexteEtablissement;
use App\Security\UserEffectivePermissionService;
use Symfony\Bundle\SecurityBundle\Security;
use DocumentBundle\Entity\Document;
use DocumentBundle\Entity\DocumentCategory;
use Doctrine\ORM\EntityManagerInterface;
use DocumentBundle\Security\DocumentVoter;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final readonly class DocumentProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private ContexteEtablissement $contexte,
        private Security $security,
        private UserEffectivePermissionService $permissions,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$data instanceof Document && !$data instanceof DocumentCategory) throw new BadRequestHttpException('Document invalide.');
        $e = $data->getEtablissement() ?? $data->getDepartement()?->getEtablissement() ?? $this->contexte->courant();
        if ($e === null) throw new BadRequestHttpException('Établissement requis.');
        $data->setEtablissement($e);
        if ($data instanceof Document) {
            if (!in_array($data->getVisibility(), Document::VISIBILITES, true)) throw new BadRequestHttpException('Visibilité inconnue.');
            if ($data->getVisibility() === 'DEPARTEMENT' && $data->getDepartement() === null) throw new BadRequestHttpException('Choisissez le département concerné.');
        }
        if ($data->getDepartement() !== null && $data->getDepartement()->getEtablissement() !== $e) throw new BadRequestHttpException('Département hors établissement.');
        $parent = $data instanceof Document ? $data->getCategory() : $data->getParent();
        if ($parent !== null && ((!$parent->isPartageInstance() && $parent->getEtablissement() !== $e) || ($data->isPartageInstance() && !$parent->isPartageInstance()))) {
            throw new BadRequestHttpException('Le périmètre de la catégorie ne permet pas ce rattachement.');
        }
        if ($data instanceof Document) {
            $this->controlerCiblage($data, $e);
            $avant = $context['previous_data'] ?? null;
            // Le déposant qui ne gère plus le périmètre modifie son document sans le déplacer.
            if ($avant instanceof Document && ($avant->getDepartement() !== $data->getDepartement() || $avant->isPartageInstance() !== $data->isPartageInstance())
                && !$this->security->isGranted(DocumentVoter::MANAGE, $data)) {
                throw new AccessDeniedHttpException('Vous ne pouvez pas changer le périmètre de ce document.');
            }
            // Les documents déjà rangés (reprise V3) restent modifiables tant qu'on ne les déplace pas.
            if (!$avant instanceof Document || $avant->getCategory() !== $data->getCategory() || $avant->getDepartement() !== $data->getDepartement() || $avant->getVisibility() !== $data->getVisibility()) {
                $this->controlerCategorie($data, $e);
            }
        }
        if ($data instanceof DocumentCategory && $parent !== null) $this->controlerHierarchie($data, $parent);
        if ($data instanceof DocumentCategory) $this->controlerSousCategories($data);
        if ($data instanceof Document && $data->getId() === null) {
            $user = $this->security->getUser();
            $data->setDeposePar($user instanceof Personnel ? $user : null);
        }
        // L'auteur affiché est la personne qui dépose, sauf mention explicite (un service, par exemple).
        if ($data instanceof Document && $data->getId() === null && trim((string) $data->getAuthor()) === '') {
            $data->setAuthor($this->nomDuDeposant());
        }
        $this->em->persist($data);
        $this->em->flush();
        return $data;
    }

    private function nomDuDeposant(): ?string
    {
        $user = $this->security->getUser();
        if (!$user instanceof Personnel) return null;
        return mb_substr(trim($user->getPrenom().' '.$user->getNom()), 0, 150) ?: null;
    }

    /** Le ciblage n'a de sens que pour son audience, et reste dans le périmètre du document. */
    private function controlerCiblage(Document $document, Etablissement $etablissement): void
    {
        if ($document->getVisibility() !== 'PERSONNEL') $document->setTypesPersonnel(null);
        foreach ($document->getTypesPersonnel() ?? [] as $type) {
            if (StatutEnum::tryFrom($type) === null) throw new BadRequestHttpException('Type de personnel inconnu.');
        }
        if ($document->getVisibility() !== 'ETUDIANT') $document->getSemestres()->clear();
        foreach ($document->getSemestres() as $semestre) {
            $departement = $semestre->getAnnee()?->getDepartement();
            if ($departement === null || $departement->getEtablissement() !== $etablissement
                || ($document->getDepartement() !== null && $departement !== $document->getDepartement())) {
                throw new BadRequestHttpException('Semestre hors du périmètre du document.');
            }
        }
    }

    /** Hors gestion documentaire de l'établissement, un document se range dans une catégorie de son département. */
    private function controlerCategorie(Document $document, Etablissement $etablissement): void
    {
        $categorie = $document->getCategory();
        if ($categorie === null) return;
        if ($categorie->getDepartement() !== null && $document->getVisibility() === 'PUBLIC') {
            throw new BadRequestHttpException('Un document de département ne peut pas être visible de tout l’établissement.');
        }
        if ($categorie->getDepartement() === null && $document->getVisibility() === 'DEPARTEMENT') {
            throw new BadRequestHttpException('Une catégorie commune ne permet pas de limiter un document à un département.');
        }
        if ($categorie->getDepartement() !== null) {
            if ($categorie->getDepartement() !== $document->getDepartement()) {
                throw new BadRequestHttpException('La catégorie appartient à un autre département que le document.');
            }
            return;
        }
        $user = $this->security->getUser();
        $partout = $user instanceof Personnel && ($this->permissions->isSuperAdmin($user)
            || $this->permissions->hasAnyInstancePermission($user, ['ROLE_DOCUMENT_MANAGER'])
            || $this->permissions->hasAnyPermissionInEtablissement($user, ['ROLE_DOCUMENT_MANAGER'], $etablissement));
        if (!$partout) {
            throw new BadRequestHttpException('Choisissez une catégorie de votre département.');
        }
    }

    /** Rattacher un parent à un département ne doit pas y laisser des sous-catégories d'un autre périmètre. */
    private function controlerSousCategories(DocumentCategory $categorie): void
    {
        if ($categorie->getDepartement() === null) return;
        foreach ($categorie->getChildren() as $enfant) {
            if ($enfant->getDepartement() !== $categorie->getDepartement()) {
                throw new BadRequestHttpException(sprintf('La sous-catégorie « %s » est d’un autre département : modifiez-la d’abord.', $enfant->getLibelle()));
            }
        }
    }

    /** Une boucle ferait tourner sans fin le comptage récursif des documents. */
    private function controlerHierarchie(DocumentCategory $categorie, DocumentCategory $parent): void
    {
        if ($parent->getDepartement() !== null && $parent->getDepartement() !== $categorie->getDepartement()) {
            throw new BadRequestHttpException('La catégorie parente appartient à un autre département.');
        }
        $vues = [];
        for ($ancetre = $parent; $ancetre !== null && !in_array($ancetre, $vues, true); $ancetre = $ancetre->getParent()) {
            if ($ancetre === $categorie) throw new BadRequestHttpException('Une catégorie ne peut pas être placée sous elle-même.');
            $vues[] = $ancetre;
        }
    }
}
