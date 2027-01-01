<?php

namespace App\Tests\Security;

use App\Entity\Structure\StructureGroupe;
use App\Enum\TypeGroupeEnum;
use DocumentBundle\Entity\Document;
use StageBundle\Tests\Api\StageApiTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Dépôts de fichiers, portée des documents et affectation aux groupes (noyau Symfony de test, transaction annulée). */
class FichiersEtGroupesApiTest extends StageApiTestCase
{
    private function fichier(string $contenu, string $nom): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'f');
        file_put_contents($tmp, $contenu);

        return new UploadedFile($tmp, $nom, null, null, true);
    }

    public function testDocumentDeDepartementEtSonFichier(): void
    {
        $dA = $this->departement('A');
        $dB = $this->departement('B');
        $membre = $this->personnel($dB);
        $autre = $this->personnel($dA);
        $admin = $this->personnel(null, ['SUPER_ADMIN']);
        $alice = $this->etudiant();
        $this->inscrire($alice, $this->periode($dA));
        $document = (new Document())->setTitre('Compte rendu')->setVisibility('DEPARTEMENT')->setDepartement($dB)->setEtablissement($dA->getEtablissement());
        $this->em->persist($document);
        $this->enregistrer();
        $url = '/api/documents/'.$document->getId();
        $recharger = fn ($u) => $this->em->find($u::class, $u->getId());

        self::assertSame(422, $this->requete('POST', $url.'/fichier', $recharger($admin), null, ['file' => $this->fichier('<html><script>1</script></html>', 'x.html')])->getStatusCode());
        self::assertSame(422, $this->requete('POST', $url.'/fichier', $recharger($admin), null, ['file' => $this->fichier('<?php echo 1;', 'x.pdf')])->getStatusCode(), 'le contenu prime sur le nom');
        self::assertSame(403, $this->requete('POST', $url.'/fichier', $recharger($membre), null, ['file' => $this->pdf()])->getStatusCode());
        $depot = $this->requete('POST', $url.'/fichier', $recharger($admin), null, ['file' => $this->pdf()]);
        self::assertSame(201, $depot->getStatusCode(), (string) $depot->getContent());

        $reponse = $this->requete('GET', $url.'/fichier', $recharger($membre));
        self::assertSame(200, $reponse->getStatusCode());
        self::assertStringContainsString('attachment', (string) $reponse->headers->get('Content-Disposition'));
        foreach ([$autre, $alice] as $etranger) {
            self::assertSame(403, $this->requete('GET', $url.'/fichier', $recharger($etranger))->getStatusCode());
            self::assertContains($this->requete('GET', $url, $recharger($etranger))->getStatusCode(), [403, 404]);
            self::assertStringNotContainsString('Compte rendu', (string) $this->requete('GET', '/api/documents', $recharger($etranger))->getContent());
        }
        self::assertSame(204, $this->requete('DELETE', $url, $recharger($admin))->getStatusCode());
    }

    public function testMessagePiecesJointes(): void
    {
        $dept = $this->departement();
        $auteur = $this->personnel($dept);
        $lecteur = $this->personnel($dept);
        $this->enregistrer();
        $envoyer = function (UploadedFile $f) use ($auteur, $lecteur) {
            $champs = ['sujet' => 's', 'contenu' => '<b>texte</b>', 'destinataireType' => 'ENSEIGNANTS', 'copiePersonnelIds' => json_encode([$lecteur->getId()])];

            return $this->requete('POST', '/api/messages?'.http_build_query($champs), $this->em->find($auteur::class, $auteur->getId()), null, ['files' => [$f]]);
        };

        self::assertContains($envoyer($this->fichier('#!/bin/sh', 'a.sh'))->getStatusCode(), [400, 422]);
    }

    public function testUnGroupeDUnAutreDepartementEstRefuse(): void
    {
        $dA = $this->departement('A');
        $periode = $this->periode($dA);
        $alice = $this->etudiant();
        $this->inscrire($alice, $periode);
        $directeur = $this->personnel($dA, ['ROLE_DIRECTEUR_ETUDES']);
        $groupe = function ($semestre, string $libelle) {
            $g = (new StructureGroupe())->setLibelle($libelle)->setType(TypeGroupeEnum::TYPE_GROUPE_TD);
            $g->addSemestre($semestre);
            $this->em->persist($g);

            return $g;
        };
        $sien = $groupe($periode->getSemestreProgramme(), 'TD-A');
        $etranger = $groupe($this->periode($this->departement('B'))->getSemestreProgramme(), 'TD-B');
        $this->enregistrer();
        $url = '/api/etudiant_scolarite_semestres/'.$alice->getScolarites()->first()->getScolariteSemestre()->first()->getId();
        $affecter = fn ($g) => $this->requete('PATCH', $url, $this->em->find($directeur::class, $directeur->getId()), ['groupes' => ['/api/structure_groupes/'.$g->getId()]])->getStatusCode();

        self::assertSame(422, $affecter($etranger));
        self::assertSame(200, $affecter($sien));
    }

    public function testLesHeuresDUnCollegueNApparaissentPasEnListe(): void
    {
        $dept = $this->departement();
        $collegue = $this->personnel($dept);
        $curieux = $this->personnel($dept);
        $heures = (new \App\Entity\Personnel\PersonnelEnseignantHrs())->setPersonnel($collegue)->setLibelle('DECHARGE-CIBLE')->setNbHeuresTd(12);
        $type = (new \App\Entity\Personnel\PersonnelEnseignantTypeHrs())->setLibelle('Décharge')->setIncluService(true)->setMaximum(100);
        $heures->setEnseignantTypeHrs($type);
        $this->em->persist($type);
        $this->em->persist($heures);
        $this->enregistrer();

        $reponse = $this->requete('GET', '/api/personnel_enseignant_hrs', $curieux);
        self::assertSame(200, $reponse->getStatusCode());
        self::assertStringNotContainsString('DECHARGE-CIBLE', (string) $reponse->getContent());
    }
}
