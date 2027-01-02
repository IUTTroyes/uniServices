<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Structure\StructurePn;
use App\Service\OReOF\SynchroRefFormation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:oreof:synchro-maquettes',
    description: 'Synchronise depuis ORéOF les maquettes de tous les PN d’une année universitaire qui ont un identifiant ORéOF (cleOreof).',
)]
final class OreofSynchroMaquettesCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SynchroRefFormation $synchro,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('annee', InputArgument::REQUIRED, 'Identifiant de l’année universitaire cible')
            ->addOption('diplome', null, InputOption::VALUE_REQUIRED, 'Limiter à un diplôme (identifiant)')
            ->addOption('simulation', null, InputOption::VALUE_NONE, 'Ne rien enregistrer : afficher seulement ce qui serait fait');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $annee = (int) $input->getArgument('annee');
        $simulation = (bool) $input->getOption('simulation');

        $qb = $this->entityManager->getRepository(StructurePn::class)->createQueryBuilder('p')
            ->join('p.diplome', 'd')
            ->select('d.id AS id', 'd.libelle AS libelle', 'p.cleOreof AS cleOreof')
            ->andWhere('p.cleOreof IS NOT NULL')
            ->andWhere('IDENTITY(p.anneeUniversitaire) = :annee')
            ->setParameter('annee', $annee)
            ->orderBy('d.libelle');
        if ($input->getOption('diplome')) {
            $qb->andWhere('d.id = :id')->setParameter('id', (int) $input->getOption('diplome'));
        }
        $cibles = $qb->getQuery()->getArrayResult();

        if ($cibles === []) {
            $io->warning('Aucun PN de cette année n’a d’identifiant ORéOF (cleOreof).');

            return Command::SUCCESS;
        }

        $io->title(sprintf('Synchronisation ORéOF — année universitaire #%d%s', $annee, $simulation ? ' (simulation)' : ''));
        $lignes = [];
        $echecs = 0;
        foreach ($cibles as $c) {
            try {
                $r = $this->synchro->synchroniser((int) $c['id'], $annee, (int) $c['cleOreof'], $simulation)->toArray();
                $k = $r['compteurs'];
                $lignes[] = [
                    $c['libelle'],
                    $c['cleOreof'],
                    sprintf('+%d / ~%d', $k['enseignements']['crees'], $k['enseignements']['maj']),
                    sprintf('+%d / ~%d', $k['ues']['crees'], $k['ues']['maj']),
                    count($r['avertissements']),
                    count($r['absentsOreof']),
                ];
            } catch (\Throwable $e) {
                ++$echecs;
                $lignes[] = [$c['libelle'], $c['cleOreof'], '<error>' . $e->getMessage() . '</error>', '', '', ''];
            }
        }

        $io->table(['Diplôme', 'ORéOF', 'Enseignements (+créés / ~maj)', 'UE', 'Avertissements', 'Absents d’ORéOF'], $lignes);

        return $echecs > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
