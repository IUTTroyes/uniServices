<?php

namespace MessageBundle\Command;

use MessageBundle\Services\EnvoiEmailsMessage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:message:envoyer-emails', description: 'Expédie les copies e-mail en attente de la messagerie.')]
class EnvoyerEmailsCommand extends Command
{
    public function __construct(private readonly EnvoiEmailsMessage $envoi)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limite', 'l', InputOption::VALUE_REQUIRED, 'Nombre maximal d’e-mails par exécution', 200);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $bilan = $this->envoi->envoyer(max(1, (int) $input->getOption('limite')));
        (new SymfonyStyle($input, $output))->writeln(sprintf('%d e-mail(s) envoyé(s), %d échec(s).', $bilan['envoyes'], $bilan['echecs']));

        return $bilan['echecs'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
