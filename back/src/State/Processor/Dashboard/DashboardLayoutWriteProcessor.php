<?php

namespace App\State\Processor\Dashboard;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Dashboard\DashboardLayout;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Service\Dashboard\Core\DashboardEspaceResolver;
use App\Service\Dashboard\Core\DashboardLayouts;
use App\Service\Dashboard\Core\DashboardRegistry;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Écriture d'une disposition de Portail. À la création, la propriétaire est l'utilisatrice connectée et l'espace
 * doit être l'un des siens ; ils ne changent plus ensuite. Les widgets sont nettoyés selon les droits dans l'espace.
 */
final readonly class DashboardLayoutWriteProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DashboardEspaceResolver $espaces,
        private DashboardLayouts $layouts,
        private DashboardRegistry $dashboards,
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persist,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$data instanceof DashboardLayout) return $this->persist->process($data, $operation, $uriVariables, $context);

        $user = $this->security->getUser();
        if (!$user instanceof Personnel && !$user instanceof Etudiant) throw new AccessDeniedHttpException();
        $dashboard = $this->dashboards->get($data->getDashboardCode());
        if ($dashboard === null || $data->getDashboardCode() !== 'portail') {
            throw new NotFoundHttpException('La personnalisation des widgets est réservée au Portail.');
        }

        $espace = $this->espaces->trouver($user, $data->getEspace())
            ?? throw new AccessDeniedHttpException('Cet espace ne fait pas partie des vôtres.');
        if ($data->getId() === null) {
            $data->setProprietaire($user)->rattacher($espace->cle, $espace->departement, $espace->service, $espace->etablissement);
            if ($this->layouts->find($user, $espace, $data->getDashboardCode()) !== null) {
                throw new ConflictHttpException('Une disposition existe déjà pour cet espace.');
            }
        }
        $data->setWidgets($this->layouts->nettoyer($data->getWidgets(), $user, $espace, $dashboard))->touch();

        return $this->persist->process($data, $operation, $uriVariables, $context);
    }
}
