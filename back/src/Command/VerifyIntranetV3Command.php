<?php

declare(strict_types=1);

namespace App\Command;

use App\Migration\IntranetV3\Rapprochement\RapprochementV3;
use App\Migration\IntranetV3\Rapprochement\ResultatControle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:verify-intranet-v3',
    description: 'Rapproche les données V3 et V4 après l’import, sans rien modifier.',
)]
final class VerifyIntranetV3Command extends Command
{
    public function __construct(
        private readonly RapprochementV3 $rapprochement,
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('rapport', null, InputOption::VALUE_REQUIRED, 'Dossier des fichiers CSV détaillés (par défaut sous var/migration-v3).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dossier = $input->getOption('rapport') ?: $this->projectDir.'/var/migration-v3/rapprochement-'.date('Ymd-His');
        if (!is_dir($dossier) && !mkdir($dossier, 0700, true) && !is_dir($dossier)) {
            $io->error(sprintf('Impossible de créer le dossier %s.', $dossier));

            return Command::FAILURE;
        }

        $io->title('Rapprochement V3 → V4');
        $lignes = $motifs = [];
        $conforme = true;
        foreach ($this->rapprochement->controler() as $resultat) {
            $conforme = $conforme && $resultat->estConforme();
            $lignes[] = [
                $resultat->estConforme() ? 'OK' : 'ÉCART',
                $resultat->domaine,
                $resultat->attendus,
                $resultat->conformes,
                \count($resultat->absents),
                $resultat->nbDifferents(),
            ];
            foreach ($resultat->motifs() as $motif => $nombre) {
                $motifs[] = [$resultat->domaine, $motif, $nombre];
            }
            $this->ecrire($dossier, $resultat);
        }

        $io->section('Données');
        $io->table(['État', 'Domaine', 'Attendus V3', 'Conformes', 'Absents', 'Différents'], $lignes);
        if ([] !== $motifs) {
            $io->section('Motifs des absences');
            $io->table(['Domaine', 'Motif', 'Lignes'], $motifs);
        }
        $io->writeln(sprintf('Détail ligne par ligne (identifiants V3, données personnelles) : %s', $dossier));

        if (!$conforme) {
            $io->warning('Des écarts restent à corriger ou à faire accepter.');

            return Command::FAILURE;
        }
        $io->success('Toutes les données contrôlées sont présentes et identiques.');

        return Command::SUCCESS;
    }

    private function ecrire(string $dossier, ResultatControle $resultat): void
    {
        if ($resultat->estConforme()) {
            return;
        }
        $nom = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT', $resultat->domaine))), '-');
        $fichier = fopen(sprintf('%s/%s.csv', $dossier, $nom), 'w');
        fputcsv($fichier, ['cle_v3', 'ecart', 'champ_ou_motif', 'valeur_v3', 'valeur_v4'], ';', '"', '');
        foreach ($resultat->absents as $absent) {
            fputcsv($fichier, [$absent['cle'], 'absent', $absent['motif'], '', ''], ';', '"', '');
        }
        foreach ($resultat->differences as $difference) {
            fputcsv($fichier, [$difference['cle'], 'different', $difference['champ'], $difference['v3'], $difference['v4']], ';', '"', '');
        }
        fclose($fichier);
    }
}
