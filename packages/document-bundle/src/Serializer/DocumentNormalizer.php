<?php

namespace DocumentBundle\Serializer;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use DocumentBundle\Entity\Document;
use DocumentBundle\Repository\DocumentFavoriRepository;
use DocumentBundle\Security\DocumentVoter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/** Ajoute à un document lu le favori de la personne connectée, son droit de modifier (calculé par le serveur) et le ciblage à préremplir. */
final class DocumentNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const DEJA_APPELE = 'document_droits';
    private const FAVORIS = '_documents_favoris';

    public function __construct(
        private readonly Security $security,
        private readonly DocumentFavoriRepository $favoris,
        private readonly RequestStack $requetes,
    ) {}

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $context[self::DEJA_APPELE][spl_object_id($data)] = true;
        $normalise = $this->normalizer->normalize($data, $format, $context);
        if (!is_array($normalise)) return $normalise;

        $normalise['isFavorite'] = isset($this->mesFavoris()[$data->getId()]);
        $normalise['modifiable'] = $this->security->isGranted(DocumentVoter::EDIT, $data);
        if ($normalise['modifiable']) {
            $normalise['semestresIds'] = array_values($data->getSemestres()->map(static fn ($s) => $s->getId())->toArray());
        }

        return $normalise;
    }

    /** @return array<int, true> */
    private function mesFavoris(): array
    {
        $compte = $this->security->getUser();
        if (!$compte instanceof Personnel && !$compte instanceof Etudiant) return [];
        $requete = $this->requetes->getCurrentRequest();
        $favoris = $requete?->attributes->get(self::FAVORIS);
        if ($favoris === null) {
            $favoris = $this->favoris->idsFavoris($compte);
            $requete?->attributes->set(self::FAVORIS, $favoris);
        }

        return $favoris;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Document && !isset($context[self::DEJA_APPELE][spl_object_id($data)]);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [Document::class => false];
    }
}
