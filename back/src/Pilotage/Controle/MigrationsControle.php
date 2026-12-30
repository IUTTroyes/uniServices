<?php

namespace App\Pilotage\Controle;

use App\Pilotage\ResultatControle;
use Doctrine\Migrations\DependencyFactory;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsTaggedItem(priority: 60)]
final class MigrationsControle implements ControleServiceInterface
{
    public function __construct(
        #[Autowire(service: 'doctrine.migrations.dependency_factory')] private readonly DependencyFactory $migrations,
    ) {
    }

    public function getCle(): string
    {
        return 'migrations';
    }

    public function getLibelle(): string
    {
        return 'Migrations';
    }

    public function controler(): ResultatControle
    {
        $enAttente = \count($this->migrations->getMigrationStatusCalculator()->getNewMigrations());

        return $enAttente === 0
            ? ResultatControle::ok('Le schéma est à jour.')
            : ResultatControle::erreur(sprintf('%d migration(s) à appliquer.', $enAttente));
    }
}
