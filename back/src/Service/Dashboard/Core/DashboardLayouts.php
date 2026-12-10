<?php

namespace App\Service\Dashboard\Core;

use App\Domain\Dashboard\DashboardDefinitionInterface;
use App\Domain\Dashboard\DashboardEspace;
use App\Entity\Dashboard\DashboardLayout;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Repository\Dashboard\DashboardLayoutRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Disposition affichée dans un espace (celle de la personne, sinon celle par défaut du tableau de bord),
 * nettoyage d'une disposition envoyée par le front et copie vers les autres espaces de la personne.
 */
final class DashboardLayouts
{
    public const MAX_COLONNES = 4;

    public function __construct(
        private readonly DashboardLayoutRepository $layouts,
        private readonly WidgetRegistry $widgets,
        private readonly WidgetAccessChecker $access,
        private readonly DashboardEspaceResolver $espaces,
        private readonly EntityManagerInterface $em,
    ) {}

    public function find(Personnel|Etudiant $user, DashboardEspace $espace, string $dashboardCode): ?DashboardLayout
    {
        return $this->layouts->findOneForEspace($user, $espace, $dashboardCode);
    }

    /**
     * Widgets affichés, dans l'ordre, avec leur définition et leur taille.
     *
     * @return list<array<string, mixed>>
     */
    public function affiches(Personnel|Etudiant $user, DashboardEspace $espace, DashboardDefinitionInterface $dashboard, ?DashboardLayout $layout): array
    {
        $source = $layout?->getWidgets() ?? array_map(static fn ($l) => [
            'code' => $l->widgetCode, 'colSpan' => $l->colSpan, 'rowSpan' => $l->rowSpan, 'enabled' => $l->enabled,
        ], self::trier($dashboard->getDefaultLayout()));
        $affiches = [];
        foreach ($source as $item) {
            if (($item['enabled'] ?? true) === false) continue;
            $definition = $this->widgets->get((string) ($item['code'] ?? ''));
            if (!$this->disponible($dashboard, (string) ($item['code'] ?? '')) || !$this->access->isGranted($definition, $user, $espace)) continue;
            $affiches[] = [...$definition->toArray(),
                'key' => $definition->getCode(),
                'colSpan' => self::colonnes($item['colSpan'] ?? 1),
                'rowSpan' => self::lignes($item['rowSpan'] ?? 1),
                'enabled' => true,
                'position' => count($affiches),
            ];
        }
        return $affiches;
    }

    /**
     * Tous les widgets disponibles dans l'espace : les widgets affichés d'abord, puis les autres (masqués).
     *
     * @return list<array<string, mixed>>
     */
    public function disponibles(Personnel|Etudiant $user, DashboardEspace $espace, DashboardDefinitionInterface $dashboard, ?DashboardLayout $layout): array
    {
        $resultat = $this->affiches($user, $espace, $dashboard, $layout);
        $presents = array_column($resultat, 'code');
        foreach ($dashboard->getAvailableWidgets() as $disponible) {
            $definition = $this->widgets->get($disponible->widgetCode);
            if (in_array($disponible->widgetCode, $presents, true) || !$this->access->isGranted($definition, $user, $espace)) continue;
            $resultat[] = [...$definition->toArray(),
                'key' => $definition->getCode(),
                'colSpan' => self::colonnes($disponible->colSpan),
                'rowSpan' => self::lignes($disponible->rowSpan),
                'enabled' => false,
                'position' => null,
            ];
        }
        return $resultat;
    }

    /**
     * Garde les widgets connus, disponibles sur ce tableau de bord et autorisés dans l'espace, une seule fois
     * chacun, avec une taille dans la grille.
     *
     * @return list<array{code: string, colSpan: int, rowSpan: int}>
     */
    public function nettoyer(array $widgets, Personnel|Etudiant $user, DashboardEspace $espace, DashboardDefinitionInterface $dashboard): array
    {
        $resultat = [];
        foreach ($widgets as $item) {
            if (!is_array($item) || !is_string($item['code'] ?? null) || isset($resultat[$item['code']])) continue;
            if (($item['enabled'] ?? true) === false || !$this->disponible($dashboard, $item['code'])) continue;
            if (!$this->access->isGranted($this->widgets->get($item['code']), $user, $espace)) continue;
            $resultat[$item['code']] = [
                'code' => $item['code'],
                'colSpan' => self::colonnes($item['colSpan'] ?? 1),
                'rowSpan' => self::lignes($item['rowSpan'] ?? 1),
            ];
        }
        return array_values($resultat);
    }

    /**
     * Copie la disposition dans tous les autres espaces de sa propriétaire, en écrasant leurs dispositions.
     * Dans chaque espace, seuls les widgets qui y sont autorisés sont gardés.
     *
     * @return list<DashboardEspace> espaces mis à jour
     */
    public function copier(DashboardLayout $source, DashboardDefinitionInterface $dashboard): array
    {
        $user = $source->getProprietaire() ?? throw new \LogicException('Disposition sans propriétaire.');
        $copies = [];
        foreach ($this->espaces->tous($user) as $espace) {
            if ($espace->cle === $source->getEspace()) continue;
            $cible = $this->find($user, $espace, $source->getDashboardCode())
                ?? (new DashboardLayout())->setProprietaire($user)->setDashboardCode($source->getDashboardCode());
            $cible->rattacher($espace->cle, $espace->departement, $espace->service, $espace->etablissement)
                ->setWidgets($this->nettoyer($source->getWidgets(), $user, $espace, $dashboard))
                ->touch();
            $this->em->persist($cible);
            $copies[] = $espace;
        }
        $this->em->flush();
        return $copies;
    }

    private function disponible(DashboardDefinitionInterface $dashboard, string $code): bool
    {
        foreach ($dashboard->getAvailableWidgets() as $disponible) {
            if ($disponible->widgetCode === $code) return true;
        }
        return false;
    }

    /** @param list<\App\Domain\Dashboard\DashboardWidgetLayout> $layouts */
    private static function trier(array $layouts): array
    {
        usort($layouts, static fn ($a, $b) => $a->position <=> $b->position);
        return $layouts;
    }

    private static function colonnes(mixed $valeur): int
    {
        return max(1, min(self::MAX_COLONNES, (int) $valeur));
    }

    private static function lignes(mixed $valeur): int
    {
        return max(1, (int) $valeur);
    }
}
