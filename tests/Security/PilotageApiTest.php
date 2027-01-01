<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Scheduler\SchedulerTask;
use StageBundle\Tests\Api\StageApiTestCase;

/** La page de pilotage est réservée au super administrateur ; son API n'expose ni secret ni détail technique. */
final class PilotageApiTest extends StageApiTestCase
{
    private const ADRESSES = ['/api/pilotage/services', '/api/pilotage/services/base', '/api/pilotage/taches', '/api/pilotage/alertes'];

    public function testReserveAuSuperAdministrateur(): void
    {
        $dept = $this->departement();
        $admin = $this->personnel($dept, ['ROLE_ADMIN_DEPARTEMENT']);
        $etabAdmin = $this->personnel($dept, ['ROLE_ETAB_ADMIN']);
        $etudiant = $this->etudiant();
        $this->enregistrer();

        foreach (self::ADRESSES as $adresse) {
            self::assertSame(401, $this->requete('GET', $adresse)->getStatusCode(), $adresse);
            foreach ([$admin, $etabAdmin, $etudiant] as $qui) {
                self::assertSame(403, $this->requete('GET', $adresse, $qui)->getStatusCode(), $adresse);
            }
        }
    }

    public function testContratDesServices(): void
    {
        $super = $this->personnel($this->departement(), ['SUPER_ADMIN']);
        $this->enregistrer();

        $reponse = $this->requete('GET', '/api/pilotage/services', $super);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        self::assertSame(
            ['base', 'migrations', 'email', 'gotenberg', 'ldap', 'stockage', 'configuration'],
            array_column($this->json($reponse), 'cle'),
        );

        // LDAP et Gotenberg dépendent de la machine : leur contrat est vérifié par les tests unitaires.
        foreach (['base', 'migrations', 'email', 'stockage', 'configuration'] as $cle) {
            $reponse = $this->requete('GET', '/api/pilotage/services/'.$cle, $super);
            self::assertSame(200, $reponse->getStatusCode(), $cle);
            $json = $this->json($reponse);
            self::assertSame(['cle', 'libelle', 'etat', 'message'], array_keys($json), $cle);
            self::assertContains($json['etat'], ['ok', 'avertissement', 'erreur', 'neutre'], $cle);
        }
        self::assertSame(404, $this->requete('GET', '/api/pilotage/services/inconnu', $super)->getStatusCode());
    }

    public function testTachesEtAlertes(): void
    {
        $dept = $this->departement();
        $super = $this->personnel($dept, ['SUPER_ADMIN']);
        $sansRole = $this->personnel($dept);
        $this->periode($dept)->addCoResponsable($sansRole);
        $this->em->persist((new SchedulerTask())->setName('Tâche de test')->setCommand('app:test'));
        $this->enregistrer();

        $taches = $this->json($this->requete('GET', '/api/pilotage/taches', $super));
        $tache = array_values(array_filter($taches, static fn (array $t) => $t['nom'] === 'Tâche de test'))[0];
        self::assertSame(['id', 'nom', 'etat', 'derniereExecution', 'dernierEchec'], array_keys($tache));
        self::assertSame('jamais', $tache['etat']);

        $alertes = $this->json($this->requete('GET', '/api/pilotage/alertes', $super));
        self::assertSame([], $alertes['indisponibles']);
        $stage = array_values(array_filter($alertes['alertes'], static fn (array $a) => $a['lien'] === '/stage/responsable'));
        self::assertCount(1, $stage);
        self::assertStringContainsString($sansRole->getDisplay(), $stage[0]['elements'][0]);
    }
}
