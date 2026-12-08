<?php

namespace App\Controller;

use App\Entity\Dashboard\DashboardLayout;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Domain\Dashboard\DashboardDefinitionInterface;
use App\Domain\Dashboard\DashboardEspace;
use App\Security\DashboardLayoutVoter;
use App\Service\Dashboard\Core\DashboardEspaceResolver;
use App\Service\Dashboard\Core\DashboardLayouts;
use App\Service\Dashboard\Core\DashboardRegistry;
use App\Service\Dashboard\Core\WidgetAccessChecker;
use App\Service\Dashboard\Core\WidgetDataRegistry;
use App\Service\Dashboard\Core\WidgetRegistry as CoreWidgetRegistry;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Agrégats du Portail : disposition affichée dans un espace, widgets disponibles, données d'un widget et copie
 * d'une disposition vers les autres espaces. L'écriture d'une disposition passe par la ressource DashboardLayout.
 * Le paramètre « espace » choisit l'un des espaces proposés ; un espace inconnu revient à l'espace par défaut.
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Identité, paramétrage partagé ou données sans année universitaire.')]
class DashboardController extends AbstractController
{
    private const PORTAIL = 'portail';

    public function __construct(
        private readonly CoreWidgetRegistry $coreWidgetRegistry,
        private readonly WidgetDataRegistry $widgetDataRegistry,
        private readonly DashboardRegistry $dashboardRegistry,
        private readonly WidgetAccessChecker $widgetAccessChecker,
        private readonly DashboardEspaceResolver $espaces,
        private readonly DashboardLayouts $layouts,
    ) {}

    #[Route('/api/widgets/catalog', name: 'api_widgets_catalog', methods: ['GET'])]
    public function getWidgetsCatalog(Request $request): JsonResponse
    {
        $user = $this->getCurrentUser();
        $dashboard = $this->getPortail((string) $request->query->get('dashboardCode', self::PORTAIL));
        $espace = $this->espaces->actif($user, $request->query->get('espace'));
        $layout = $this->layouts->find($user, $espace, self::PORTAIL);

        return new JsonResponse([
            ...$this->describe($user, $espace, $layout),
            'bundles' => array_values(array_filter($this->coreWidgetRegistry->getBundles(), fn ($bundle) => count(array_filter(
                $this->coreWidgetRegistry->all(),
                fn ($widget) => $widget->getBundle() === $bundle['code'] && $this->widgetAccessChecker->isGranted($widget, $user, $espace)
            )) > 0)),
            'widgets' => $this->layouts->affiches($user, $espace, $dashboard, $layout),
        ]);
    }

    #[Route('/api/widgets/available/{dashboardCode}', name: 'api_widgets_available', methods: ['GET'])]
    public function getWidgetsAvailable(Request $request, string $dashboardCode): JsonResponse
    {
        $user = $this->getCurrentUser();
        $dashboard = $this->getPortail($dashboardCode);
        $espace = $this->espaces->actif($user, $request->query->get('espace'));
        $layout = $this->layouts->find($user, $espace, self::PORTAIL);

        return new JsonResponse([
            ...$this->describe($user, $espace, $layout),
            'widgets' => $this->layouts->disponibles($user, $espace, $dashboard, $layout),
        ]);
    }

    /** Copie une disposition dans tous les autres espaces de sa propriétaire (écrase leurs dispositions). */
    #[Route('/api/dashboard_layouts/{id}/copier', name: 'api_dashboard_layout_copier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function copierLayout(#[MapEntity(id: 'id')] DashboardLayout $layout): JsonResponse
    {
        $this->denyAccessUnlessGranted(DashboardLayoutVoter::EDIT, $layout);
        $copies = $this->layouts->copier($layout, $this->getPortail($layout->getDashboardCode()));

        return new JsonResponse([
            'message' => count($copies) > 0 ? 'Disposition appliquée à vos autres espaces' : 'Aucun autre espace à mettre à jour',
            'espaces' => array_map(static fn (DashboardEspace $e) => $e->toArray(), $copies),
        ]);
    }

    #[Route('/api/widgets/{code}/data', name: 'api_widgets_data', methods: ['GET'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('annuel', 'Données des widgets dans le contexte annuel de travail.')]
    public function getWidgetData(Request $request, string $code): JsonResponse
    {
        $user = $this->getCurrentUser();
        $espace = $this->espaces->actif($user, $request->query->get('espace'));

        $widgetDefinition = $this->coreWidgetRegistry->get($code);
        if (null === $widgetDefinition) {
            return new JsonResponse(['message' => 'Widget introuvable'], JsonResponse::HTTP_NOT_FOUND);
        }

        if (!$this->widgetAccessChecker->isGranted($widgetDefinition, $user, $espace)) {
            return new JsonResponse(['message' => 'Widget non autorisé pour cet utilisateur'], JsonResponse::HTTP_FORBIDDEN);
        }

        $data = $this->widgetDataRegistry->get($code, $user, $espace);

        if (null === $data) {
            return new JsonResponse(['message' => 'Aucune donnée disponible pour ce widget'], JsonResponse::HTTP_NOT_FOUND);
        }

        return new JsonResponse($data);
    }

    /** Espace affiché, espaces proposés et disposition personnelle éventuelle. */
    private function describe(Personnel|Etudiant $user, DashboardEspace $espace, ?DashboardLayout $layout): array
    {
        return [
            'dashboardCode' => self::PORTAIL,
            'espace' => $espace->toArray(),
            'espaces' => array_map(static fn (DashboardEspace $e) => $e->toArray(), $this->espaces->selectionnables($user)),
            'autresEspaces' => count(array_filter($this->espaces->tous($user), static fn (DashboardEspace $e) => $e->cle !== $espace->cle)),
            'layoutId' => $layout?->getId(),
            'personnalise' => $layout !== null,
        ];
    }

    private function getPortail(string $dashboardCode): DashboardDefinitionInterface
    {
        if ($dashboardCode !== self::PORTAIL) throw $this->createNotFoundException('La personnalisation des widgets est réservée au Portail');
        return $this->dashboardRegistry->get($dashboardCode) ?? throw $this->createNotFoundException('Tableau de bord introuvable');
    }

    private function getCurrentUser(): Personnel|Etudiant
    {
        $user = $this->getUser();
        if (!$user instanceof Personnel && !$user instanceof Etudiant) throw $this->createAccessDeniedException('Utilisateur non autorisé');

        return $user;
    }
}
