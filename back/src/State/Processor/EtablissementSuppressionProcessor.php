<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Etablissement;
use App\Entity\Users\Personnel;
use App\Organisation\SuppressionEtablissement;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Suppression définitive d'un établissement (droits vérifiés par ETABLISSEMENT_SUPPRIMER).
 * Exige `?confirmation=<libellé exact>` ; au-delà de SEUIL_API lignes, renvoie vers la commande console.
 *
 * @implements ProcessorInterface<Etablissement, null>
 */
final class EtablissementSuppressionProcessor implements ProcessorInterface
{
    public function __construct(private readonly SuppressionEtablissement $suppression, private readonly Security $security) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$data instanceof Etablissement) throw new BadRequestHttpException('Établissement attendu.');
        $confirmation = $context['request']?->query->get('confirmation');
        if (!is_string($confirmation) || $confirmation !== $data->getLibelle()) {
            throw new BadRequestHttpException('Confirmez la suppression en saisissant le libellé exact de l’établissement.');
        }
        $user = $this->security->getUser();
        $courant = $user instanceof Personnel ? $user->getId() : null;
        $total = $this->suppression->inventaire($data, $courant)['total'];
        if ($total > SuppressionEtablissement::SEUIL_API) {
            throw new ConflictHttpException(sprintf('%d lignes à supprimer (seuil : %d). Lancez sur le serveur : %s %d', $total, SuppressionEtablissement::SEUIL_API, SuppressionEtablissement::COMMANDE, $data->getId()));
        }
        $this->suppression->supprimer($data, $courant);
        return null;
    }
}
