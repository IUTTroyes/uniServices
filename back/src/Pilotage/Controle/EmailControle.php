<?php

namespace App\Pilotage\Controle;

use App\Pilotage\ResultatControle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Transport\Dsn;

/** Vérifie la configuration d'envoi et, en SMTP, l'ouverture du port. Aucun message n'est envoyé. */
#[AsTaggedItem(priority: 50)]
final class EmailControle implements ControleServiceInterface
{
    private const DELAI = 2;

    public function __construct(#[\SensitiveParameter] #[Autowire('%env(MAILER_DSN)%')] private readonly string $dsn)
    {
    }

    public function getCle(): string
    {
        return 'email';
    }

    public function getLibelle(): string
    {
        return 'Envoi des e-mails';
    }

    public function controler(): ResultatControle
    {
        if (trim($this->dsn) === '') {
            return ResultatControle::erreur('Aucun serveur d’envoi n’est configuré.');
        }
        $dsn = Dsn::fromString($this->dsn);
        if ($dsn->getScheme() === 'null') {
            return ResultatControle::avertissement('L’envoi est désactivé : aucun e-mail n’est expédié.');
        }
        if (!\in_array($dsn->getScheme(), ['smtp', 'smtps'], true)) {
            return ResultatControle::neutre('Envoi configuré ; ce mode ne peut pas être vérifié sans envoyer un message.');
        }

        $port = $dsn->getPort() ?? ($dsn->getScheme() === 'smtps' ? 465 : 25);
        $connexion = @fsockopen($dsn->getHost(), $port, $code, $erreur, self::DELAI);
        if ($connexion === false) {
            return ResultatControle::erreur('Le serveur d’envoi ne répond pas.');
        }
        fclose($connexion);

        return ResultatControle::ok('Le serveur d’envoi accepte les connexions.');
    }
}
