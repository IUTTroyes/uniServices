<?php

namespace App\Pilotage\Controle;

use App\Pilotage\ResultatControle;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 70)]
final class BaseDeDonneesControle implements ControleServiceInterface
{
    public function __construct(private readonly Connection $connexion)
    {
    }

    public function getCle(): string
    {
        return 'base';
    }

    public function getLibelle(): string
    {
        return 'Base de données';
    }

    public function controler(): ResultatControle
    {
        $this->connexion->executeQuery('SELECT 1')->fetchOne();

        return ResultatControle::ok('La base répond.');
    }
}
