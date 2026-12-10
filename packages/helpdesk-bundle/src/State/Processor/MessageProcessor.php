<?php

namespace HelpdeskBundle\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;
use HelpdeskBundle\Entity\HelpdeskMessage;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final readonly class MessageProcessor implements ProcessorInterface
{
    public function __construct(private EntityManagerInterface $em, private Security $security) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $user = $this->security->getUser();
        if (!$data instanceof HelpdeskMessage || !$user instanceof Personnel || !$this->security->isGranted('CAN_EDIT_TICKET', $data->getTicket())) throw new AccessDeniedHttpException();
        $data->setAuteur($user);
        $this->em->persist($data);
        $this->em->flush();
        return $data;
    }
}
