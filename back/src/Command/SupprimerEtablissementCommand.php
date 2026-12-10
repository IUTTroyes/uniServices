<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Etablissement;
use App\Organisation\SuppressionEtablissement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Suppression définitive d'un établissement et de ses données, sans seuil de volume (mêmes règles que l'interface). */
#[AsCommand(name: 'app:etablissement:supprimer', description: 'Supprime définitivement un établissement désactivé et toutes ses données.')]
final class SupprimerEtablissementCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly SuppressionEtablissement $suppression)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Identifiant de l’établissement.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche l’inventaire sans rien supprimer.')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Supprime sans demander la saisie du libellé (non interactif).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $etablissement = $this->em->find(Etablissement::class, (int) $input->getArgument('id'));
        if (!$etablissement) {
            $io->error('Établissement introuvable.');
            return Command::FAILURE;
        }
        $inventaire = $this->suppression->inventaire($etablissement);
        $io->title(sprintf('Suppression de « %s » (#%d)', $etablissement->getLibelle(), $etablissement->getId()));
        $io->table(['Supprimé', 'Lignes'], array_map(static fn (array $l) => [$l['libelle'], $l['nombre']], $inventaire['supprimes']));
        $io->table(['Conservé et détaché', 'Nombre'], array_map(static fn (array $l) => [$l['libelle'], $l['nombre']], $inventaire['conserves']));
        $io->text(sprintf('Total : %d ligne(s).', $inventaire['total']));

        if ($raison = $this->suppression->raisonRefus($etablissement)) {
            $io->error($raison);
            return Command::FAILURE;
        }
        if ($input->getOption('dry-run')) {
            $io->note('Simulation : rien n’a été supprimé.');
            return Command::SUCCESS;
        }
        if (!$input->getOption('force')) {
            if (!$input->isInteractive()) {
                $io->error('Mode non interactif : ajoutez --force pour confirmer.');
                return Command::FAILURE;
            }
            $io->warning('Suppression irréversible. Vérifiez qu’une sauvegarde de la base existe.');
            if ($io->ask('Saisissez le libellé exact de l’établissement pour confirmer') !== $etablissement->getLibelle()) {
                $io->error('Libellé incorrect : rien n’a été supprimé.');
                return Command::FAILURE;
            }
        }
        $supprimes = $this->suppression->supprimer($etablissement);
        $io->success(sprintf('Établissement supprimé (%d ligne(s)).', array_sum($supprimes)));
        return Command::SUCCESS;
    }
}
