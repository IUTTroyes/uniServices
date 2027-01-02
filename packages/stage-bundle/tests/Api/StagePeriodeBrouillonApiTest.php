<?php

namespace StageBundle\Tests\Api;

use StageBundle\Entity\Stages\StageEtudiant;
use StageBundle\Entity\Stages\StagePeriode;

class StagePeriodeBrouillonApiTest extends StageApiTestCase
{
    public function testUnBrouillonSEnregistreSansDatesEtNeSePublieQuAvecElles(): void
    {
        $departement = $this->departement();
        $responsable = $this->personnel($departement, ['ROLE_STAGE_MANAGER']);
        $modele = $this->periode($departement, $responsable);
        $this->enregistrer();
        $semestre = '/api/structure_semestres/'.$modele->getSemestreProgramme()->getId();

        $reponse = $this->requete('POST', '/api/stage_periodes', $responsable, [
            'libelle' => 'Brouillon', 'semestreProgramme' => $semestre, 'nbSemaines' => 8, 'nbJours' => 40, 'brouillon' => true,
        ], [], 'application/ld+json');
        self::assertSame(201, $reponse->getStatusCode(), (string) $reponse->getContent());
        $id = $this->json($reponse)['id'];
        self::assertSame($responsable->getId(), $this->em->find(StagePeriode::class, $id)->getAuteur()?->getId());

        $reponse = $this->requete('PATCH', '/api/stage_periodes/'.$id, $responsable, ['brouillon' => false]);
        self::assertSame(422, $reponse->getStatusCode(), (string) $reponse->getContent());

        $reponse = $this->requete('PATCH', '/api/stage_periodes/'.$id, $responsable, [
            'brouillon' => false, 'dateDebut' => '2027-04-05', 'dateFin' => '2027-06-25',
        ]);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
    }

    public function testUnBrouillonNEstLuQueParSonAuteurEtSonResponsable(): void
    {
        $departement = $this->departement();
        $responsable = $this->personnel($departement, ['ROLE_STAGE_MANAGER']);
        $collegue = $this->personnel($departement, ['ROLE_STAGE_MANAGER']);
        $administrateur = $this->personnel(null, ['SUPER_ADMIN']);
        $periode = $this->periode($departement, $responsable)->setBrouillon(true);
        $this->enregistrer();
        $url = '/api/stage_periodes/'.$periode->getId();
        $id = $periode->getId();

        $lue = $this->requete('GET', $url, $responsable);
        self::assertSame(200, $lue->getStatusCode());
        self::assertSame($responsable->getPrenom().' '.$responsable->getNom(), $this->json($lue)['responsablePrincipalNom']);
        foreach ([$collegue, $administrateur] as $autre) {
            self::assertSame(404, $this->requete('GET', $url, $autre)->getStatusCode());
            $liste = $this->json($this->requete('GET', '/api/stage_periodes?pagination=false', $autre));
            self::assertNotContains($id, array_column($liste['member'] ?? $liste, 'id'));
        }
        self::assertSame(404, $this->requete('PATCH', $url, $collegue, ['libelle' => 'Modifié'])->getStatusCode());
    }

    public function testPasDeDossierSurUnBrouillon(): void
    {
        $departement = $this->departement();
        $responsable = $this->personnel($departement, ['ROLE_STAGE_MANAGER']);
        $periode = $this->periode($departement, $responsable)->setBrouillon(true);
        $this->enregistrer();

        $violations = $this->service('validator')->validate((new StageEtudiant())->setStagePeriode($periode));
        self::assertContains('stagePeriode', array_map(static fn ($v) => $v->getPropertyPath(), iterator_to_array($violations)));
    }
}
