<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Etablissement;
use App\Entity\InstanceConfiguration;
use App\Organisation\IntegrationCatalog;
use App\Organisation\SecretCipher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Chiffre les clés API encore stockées en clair (configuration commune et établissements). */
#[AsCommand(name: 'app:configuration:chiffrer-secrets', description: 'Chiffre les secrets des intégrations encore stockés en clair.')]
final class ChiffrerSecretsConfigurationCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly SecretCipher $cipher)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte les secrets à chiffrer sans rien enregistrer.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->cipher->disponible()) {
            $io->error('APP_SETTINGS_KEY absente ou invalide (32 octets en base64 attendus).');
            return Command::FAILURE;
        }
        $total = 0;
        $chiffrer = function (array $settings) use (&$total): array {
            foreach (IntegrationCatalog::cheminsSecrets() as [$cle, $nom]) {
                $valeur = $settings['integrations'][$cle][$nom] ?? null;
                if (is_string($valeur) && $valeur !== '' && !SecretCipher::estChiffre($valeur)) {
                    $settings['integrations'][$cle][$nom] = $this->cipher->chiffrer($valeur);
                    ++$total;
                }
            }
            return $settings;
        };
        if ($instance = $this->em->find(InstanceConfiguration::class, 1)) $instance->setSettings($chiffrer($instance->getSettings()));
        foreach ($this->em->getRepository(Etablissement::class)->findAll() as $etablissement) {
            $etablissement->setSettings($chiffrer($etablissement->getSettingsOverrides()));
        }
        if ($input->getOption('dry-run')) {
            $io->note(sprintf('%d secret(s) à chiffrer. Rien n’a été enregistré.', $total));
            return Command::SUCCESS;
        }
        $this->em->flush();
        $io->success(sprintf('%d secret(s) chiffré(s).', $total));
        return Command::SUCCESS;
    }
}
