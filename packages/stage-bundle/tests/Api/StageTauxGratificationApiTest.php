<?php

namespace StageBundle\Tests\Api;

final class StageTauxGratificationApiTest extends StageApiTestCase
{
    private const URI = '/api/stage/taux-gratification';

    public function testLeTauxDeLEtablissementEstLuParLEtudiantEtModifieParUnSuperAdministrateurSeulement(): void
    {
        $departement = $this->departement();
        $periode = $this->periode($departement);
        $alice = $this->etudiant();
        $this->inscrire($alice, $periode);
        $responsable = $this->personnel($departement, ['ROLE_STAGE_MANAGER']);
        $admin = $this->personnel($departement, ['SUPER_ADMIN']);
        $this->enregistrer();
        $uri = self::URI.'?periode='.$periode->getId();

        self::assertSame(4.35, $this->json($this->requete('GET', $uri, $alice))['taux']);
        self::assertSame(403, $this->requete('PUT', self::URI, $responsable, ['taux' => 5])->getStatusCode());
        self::assertSame(422, $this->requete('PUT', self::URI, $admin, ['taux' => 0])->getStatusCode());
        self::assertSame(200, $this->requete('PUT', self::URI, $admin, ['taux' => 4.5])->getStatusCode());

        $lecture = $this->json($this->requete('GET', $uri, $alice));
        self::assertSame(4.5, $lecture['taux']);
        self::assertFalse($lecture['modifiable']);

        // Le taux réglé s'applique au contrôle des dépôts et à la convention.
        $dossier = $this->dossier($this->em->find(\StageBundle\Entity\Stages\StagePeriode::class, $periode->getId()), $this->em->find(\App\Entity\Users\Etudiant::class, $alice->getId()));
        self::assertSame(4.5, $this->service(\StageBundle\Service\StageReglesLegales::class)->tauxHoraireMinimal($dossier));
    }
}
