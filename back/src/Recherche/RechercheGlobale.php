<?php

namespace App\Recherche;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\UserPackageResolver;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class RechercheGlobale
{
    public const LONGUEUR_MINIMALE = 2;
    private const LONGUEUR_MAXIMALE = 100;
    private const TERMES_MAXIMUM = 5;
    /** Résultats par catégorie dans la vue d'ensemble, puis dans une catégorie dépliée. */
    private const LIMITE_APERCU = 5;
    private const LIMITE_CATEGORIE = 50;

    /** @param iterable<RechercheFournisseurInterface> $fournisseurs */
    public function __construct(
        #[AutowireIterator('app.recherche_fournisseur')]
        private iterable $fournisseurs,
        private UserPackageResolver $packages,
    ) {
    }

    /**
     * @param list<int>|null $departements voir PorteeRecherche
     *
     * @return list<GroupeRecherche> catégories ayant au moins un résultat
     */
    public function rechercher(Personnel|Etudiant $user, string $saisie, ?string $type = null, ?array $departements = null): array
    {
        $saisie = trim(mb_substr($saisie, 0, self::LONGUEUR_MAXIMALE));
        if (mb_strlen($saisie) < self::LONGUEUR_MINIMALE) {
            return [];
        }
        /** @var non-empty-list<string> $termes */
        $termes = \array_slice(preg_split('/\s+/u', $saisie) ?: [$saisie], 0, self::TERMES_MAXIMUM);

        $groupes = [];
        foreach ($this->fournisseurs as $fournisseur) {
            if (($type !== null && $fournisseur->type() !== $type)
                || !$this->packages->hasPackage($user, $fournisseur->module())
                || !$fournisseur->accessible($user)) {
                continue;
            }
            $groupe = $fournisseur->rechercher($user, $termes, $type === null ? self::LIMITE_APERCU : self::LIMITE_CATEGORIE, $departements);
            if ($groupe->total > 0) {
                $groupes[] = $groupe;
            }
        }

        return $groupes;
    }
}
