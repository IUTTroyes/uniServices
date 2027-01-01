<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Structure\StructureGroupe;
use App\Enum\TypeGroupeEnum;
use StageBundle\Tests\Api\StageApiTestCase;

/** Trombinoscope : périmètre, photos masquées aux étudiants et accès aux données sensibles. */
final class TrombinoscopeApiTest extends StageApiTestCase
{
    public function testLePersonnelRecoitLesPhotosEtLesGroupes(): void
    {
        [$dept, $etudiant, $enseignant, $td, $tp] = $this->decor();

        $reponse = $this->requete('GET', '/api/intranet/trombinoscope/'.$dept->getId(), $enseignant);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        $json = $this->json($reponse);

        self::assertSame('etudiant.jpg', $json['etudiants'][0]['photo']);
        self::assertSame([$tp->getId()], $json['etudiants'][0]['inscriptions'][0]['groupes']);
        self::assertEqualsCanonicalizing([$td->getId(), $tp->getId()], array_column($json['groupes'], 'id'), 'le TD parent est transmis');
        self::assertSame([$enseignant->getId()], array_column($json['personnels'], 'id'));
        self::assertArrayNotHasKey('tel1', $json['etudiants'][0]);
    }

    public function testUnEtudiantNeRecoitAucunePhotoDEtudiant(): void
    {
        [$dept, $etudiant, $enseignant] = $this->decor();

        $reponse = $this->requete('GET', '/api/intranet/trombinoscope/'.$dept->getId(), $etudiant);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        $json = $this->json($reponse);

        self::assertNull($json['etudiants'][0]['photo']);
        self::assertStringNotContainsString('etudiant.jpg', (string) $reponse->getContent());
        self::assertArrayNotHasKey('numEtudiant', $json['etudiants'][0]);
        self::assertSame('personnel.jpg', $json['personnels'][0]['photo']);
    }

    public function testUnEtudiantEstLimiteASonDepartement(): void
    {
        [, $etudiant] = $this->decor();
        $autre = $this->departement('Autre');
        $this->enregistrer();

        self::assertSame(403, $this->requete('GET', '/api/intranet/trombinoscope/'.$autre->getId(), $etudiant)->getStatusCode());
    }

    public function testLesDonneesSensiblesSontReserveesAuxResponsables(): void
    {
        [$dept, $etudiant, $enseignant] = $this->decor();
        $directeur = $this->personnel($dept, ['ROLE_DIRECTEUR_ETUDES']);
        $this->enregistrer();

        foreach ([[$enseignant, false], [$directeur, true]] as [$qui, $attendu]) {
            $reponse = $this->requete('GET', '/api/etudiants/'.$etudiant->getId(), $qui);
            self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
            self::assertSame($attendu, array_key_exists('tel1', $this->json($reponse)));
        }
    }

    public function testLeResponsableDeParcoursEstLimiteASesDiplomes(): void
    {
        [$dept, $etudiant] = $this->decor();
        $diplome = $etudiant->getScolarites()->first()->getScolariteSemestre()->first()->getSemestre()->getDiplome();
        $responsable = $this->personnel($dept, ['ROLE_RESP_PARCOURS']);
        $responsable->getDepartementsPersonnel()->first()->addResponsableParcoursDiplome($diplome);
        $autre = $this->personnel($dept, ['ROLE_RESP_PARCOURS']);
        $autreDiplome = $this->periode($dept)->getSemestreProgramme()->getDiplome();
        $this->enregistrer();
        $autre->getDepartementsPersonnel()->first()->addResponsableParcoursDiplome($autreDiplome);
        $this->enregistrer();

        foreach ([[$responsable, true], [$autre, false]] as [$qui, $attendu]) {
            $reponse = $this->requete('GET', '/api/etudiants/'.$etudiant->getId(), $qui);
            self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
            self::assertSame($attendu, array_key_exists('tel1', $this->json($reponse)));
        }
    }

    public function testLaPhotoDUnEtudiantEstReserveeAuPersonnelEtALInteresse(): void
    {
        [$dept, $etudiant, $enseignant] = $this->decor();
        $camarade = $this->etudiant();
        $etranger = $this->personnel();
        $nom = $this->unique('photo').'.png';
        $etudiant->setPhotoName($nom);
        $this->enregistrer();

        $dossier = $this->service('parameter_bag')->get('app.fichiers_dir').'/photos_etudiants';
        $fichiers = new \Symfony\Component\Filesystem\Filesystem();
        $fichiers->dumpFile($dossier.'/'.$nom, 'image');
        try {
            foreach ([[$enseignant, 200], [$etudiant, 200], [$camarade, 404], [$etranger, 404], [null, 401]] as [$qui, $statut]) {
                self::assertSame($statut, $this->requete('GET', '/api/photos/etudiants/'.$nom, $qui)->getStatusCode());
            }
            self::assertSame(404, $this->requete('GET', '/api/photos/etudiants/absente.png', $enseignant)->getStatusCode());
        } finally {
            $fichiers->remove($dossier.'/'.$nom);
        }
    }

    private function decor(): array
    {
        $dept = $this->departement();
        $periode = $this->periode($dept);
        $etudiant = $this->etudiant()->setPhotoName('etudiant.jpg')->setTel1('0600000000');
        $this->inscrire($etudiant, $periode);
        $enseignant = $this->personnel($dept)->setPhotoName('personnel.jpg');

        $td = (new StructureGroupe())->setLibelle('TD1')->setType(TypeGroupeEnum::TYPE_GROUPE_TD);
        $tp = (new StructureGroupe())->setLibelle('TP A')->setType(TypeGroupeEnum::TYPE_GROUPE_TP)->setParent($td);
        $this->em->persist($td);
        $this->em->persist($tp);
        $etudiant->getScolarites()->first()->getScolariteSemestre()->first()->addGroupe($tp);
        $this->enregistrer();

        return [$dept, $etudiant, $enseignant, $td, $tp];
    }
}
