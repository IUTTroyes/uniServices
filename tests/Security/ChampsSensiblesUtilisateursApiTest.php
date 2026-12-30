<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use StageBundle\Tests\Api\StageApiTestCase;

/** L'API ne lit ni n'écrit le mot de passe, et une fiche ne permet pas de s'attribuer des droits. */
final class ChampsSensiblesUtilisateursApiTest extends StageApiTestCase
{
    private const EMPREINTE = 'empreinte-choisie-par-un-tiers';

    public function testUnAdministrateurNeFixePasLeMotDePasseDUnCollegue(): void
    {
        $dept = $this->departement();
        $admin = $this->personnel($dept, ['ROLE_ADMIN_DEPARTEMENT']);
        $collegue = $this->personnel($dept)->setPassword('ancienne-empreinte');
        $super = $this->personnel($dept, ['SUPER_ADMIN'])->setPassword('ancienne-empreinte');
        $this->rattacher($dept, $admin, $collegue, $super);

        foreach ([[$admin, $collegue], [$admin, $super], [$collegue, $collegue], [$super, $collegue]] as [$qui, $cible]) {
            $reponse = $this->requete('PATCH', '/api/personnels/'.$cible->getId(), $qui, ['password' => self::EMPREINTE, 'bureau' => 'B12']);
            self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
            self::assertArrayNotHasKey('password', $this->json($reponse));
            self::assertStringNotContainsString('empreinte', (string) $reponse->getContent());

            $relu = $this->relire(Personnel::class, $cible->getId());
            self::assertSame('ancienne-empreinte', $relu->getPassword());
            self::assertSame('B12', $relu->getBureau(), 'les champs de la fiche restent modifiables');
        }
    }

    public function testUnPersonnelNeSAttribuePasDeDroitsParSaFiche(): void
    {
        $dept = $this->departement();
        $periode = $this->periode($dept);
        $personnel = $this->personnel($dept);
        $this->rattacher($dept, $personnel);
        $diplome = $periode->getSemestreProgramme()->getAnnee()->getPn()->getDiplome();

        $reponse = $this->requete('PATCH', '/api/personnels/'.$personnel->getId(), $personnel, [
            'responsableDiplome' => ['/api/structure_diplomes/'.$diplome->getId()],
            'instancePermissions' => ['SUPER_ADMIN'],
            'telBureau' => '0325000000',
        ]);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());

        $relu = $this->relire(Personnel::class, $personnel->getId());
        self::assertCount(0, $relu->getResponsableDiplome());
        self::assertSame([], $relu->getInstancePermissions());
        self::assertSame('0325000000', $relu->getTelBureau());
    }

    public function testLaCreationNAcceptePasDeMotDePasse(): void
    {
        $dept = $this->departement();
        $super = $this->personnel($dept, ['SUPER_ADMIN']);
        $this->rattacher($dept, $super);
        $login = $this->unique('cree');

        // Champs envoyés par CreatePersonnelDialog.vue.
        $reponse = $this->requete('POST', '/api/personnels', $super, [
            'nom' => 'Martin', 'prenom' => 'Alex', 'username' => $login, 'mailUniv' => $login.'@exemple.test',
            'numeroHarpege' => 987654, 'categorie' => null, 'password' => self::EMPREINTE,
        ], [], 'application/ld+json');
        self::assertSame(201, $reponse->getStatusCode(), (string) $reponse->getContent());
        self::assertArrayNotHasKey('password', $this->json($reponse));

        $cree = $this->em->getRepository(Personnel::class)->findOneBy(['username' => $login]);
        self::assertNotNull($cree);
        self::assertNull($cree->getPassword());
        self::assertSame(987654, $cree->getNumeroHarpege());
    }

    public function testUnEtudiantNeModifieQueSesCoordonnees(): void
    {
        $dept = $this->departement();
        $etudiant = $this->etudiantInscrit($dept)->setPassword('ancienne-empreinte');
        $this->enregistrer();
        $login = $etudiant->getUsername();
        $mail = $etudiant->getMailUniv();

        $reponse = $this->requete('PATCH', '/api/etudiants/'.$etudiant->getId(), $etudiant, [
            'password' => self::EMPREINTE, 'roles' => ['ROLE_AUTRE'], 'username' => 'autre', 'mailUniv' => 'autre@exemple.test',
            'nom' => 'Autre', 'boursier' => true, 'applications' => ['finance'],
            'site_perso' => 'https://exemple.test',
        ]);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        self::assertStringNotContainsString('empreinte', (string) $reponse->getContent());

        $relu = $this->relire(Etudiant::class, $etudiant->getId());
        self::assertSame('ancienne-empreinte', $relu->getPassword());
        self::assertNotContains('ROLE_AUTRE', $relu->getRoles());
        self::assertSame([$login, $mail], [$relu->getUsername(), $relu->getMailUniv()]);
        self::assertSame(['stage'], $relu->getApplications());
        self::assertFalse($relu->isBoursier());
        self::assertNotSame('Autre', $relu->getNom());

        self::assertSame('https://exemple.test', $relu->getSitePerso());
    }

    public function testLeLoginEtLeMailUniversitaireSontReservesAuSuperAdministrateur(): void
    {
        $dept = $this->departement();
        $assistant = $this->personnel($dept, ['ROLE_ASSISTANT']);
        $cible = $this->personnel($dept);
        $super = $this->personnel($dept, ['SUPER_ADMIN']);
        $this->rattacher($dept, $assistant, $cible, $super);
        $login = $cible->getUsername();
        $mail = $cible->getMailUniv();
        $adresse = '/api/personnels/'.$cible->getId();

        foreach ([$assistant, $cible] as $qui) {
            foreach (['username' => 'tiers', 'mailUniv' => 'tiers@exemple.test'] as $champ => $valeur) {
                $reponse = $this->requete('PATCH', $adresse, $qui, [$champ => $valeur]);
                self::assertSame(403, $reponse->getStatusCode(), $champ);
                self::assertStringContainsString('super administrateur', $this->json($reponse)['detail']);
            }
            $relu = $this->relire(Personnel::class, $cible->getId());
            self::assertSame([$login, $mail], [$relu->getUsername(), $relu->getMailUniv()]);
        }

        $nouveau = $this->unique('nouveau');
        self::assertSame(200, $this->requete('PATCH', $adresse, $super, ['username' => $nouveau, 'mailUniv' => $nouveau.'@exemple.test'])->getStatusCode());
        $relu = $this->relire(Personnel::class, $cible->getId());
        self::assertSame([$nouveau, $nouveau.'@exemple.test'], [$relu->getUsername(), $relu->getMailUniv()]);
    }

    public function testLesCoordonneesDUnPersonnelSontEnregistrees(): void
    {
        $dept = $this->departement();
        $assistant = $this->personnel($dept, ['ROLE_ASSISTANT']);
        $cas = $this->personnel($dept);
        $local = $this->personnel($dept)->setPassword('ancienne-empreinte');
        $voisin = $this->personnel($dept);
        $this->rattacher($dept, $assistant, $cas, $local, $voisin);
        $adresse = ['adressePersonnelle' => ['adresse' => '1 rue du Test', 'ville' => 'Troyes', 'codePostal' => '10000']];

        foreach ([[$cas, $cas], [$assistant, $cas], [$local, $local]] as $i => [$qui, $cible]) {
            $mail = "perso$i@exemple.test";
            $reponse = $this->requete('PATCH', '/api/personnels/'.$cible->getId(), $qui, ['mailPerso' => $mail] + $adresse);
            self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
            $relu = $this->relire(Personnel::class, $cible->getId());
            self::assertSame($mail, $relu->getMailPerso());
            self::assertSame(['1 rue du Test', 'Troyes'], [$relu->getAdressePersonnelle()?->getAdresse(), $relu->getAdressePersonnelle()?->getVille()]);
        }

        // Compte à mot de passe local : détourner le mail personnel donnerait le lien de réinitialisation.
        self::assertSame(403, $this->requete('PATCH', '/api/personnels/'.$local->getId(), $assistant, ['mailPerso' => 'tiers@exemple.test'])->getStatusCode());
        self::assertSame('perso2@exemple.test', $this->relire(Personnel::class, $local->getId())->getMailPerso());

        // La lecture reste réservée à la personne et à ceux qui gèrent sa fiche.
        $vu = $this->json($this->requete('GET', '/api/personnels/'.$cas->getId(), $voisin));
        self::assertArrayNotHasKey('mailPerso', $vu);
        self::assertArrayNotHasKey('adressePersonnelle', $vu);
        self::assertArrayHasKey('mailPerso', $this->json($this->requete('GET', '/api/personnels/'.$cas->getId(), $cas)));
    }

    public function testLesCoordonneesDUnEtudiantSontEnregistrees(): void
    {
        $dept = $this->departement();
        $assistant = $this->personnel($dept, ['ROLE_ASSISTANT']);
        $enseignant = $this->personnel($dept);
        $local = $this->etudiantInscrit($dept)->setPassword('ancienne-empreinte');
        $cas = $this->etudiantInscrit($dept);
        $this->rattacher($dept, $assistant, $enseignant);
        $fiche = [
            'mailPerso' => 'alice@exemple.test', 'tel1' => '0600000000', 'tel2' => '0600000001',
            'adresseEtudiante' => ['adresse' => '1 rue du Test', 'ville' => 'Troyes', 'codePostal' => '10000'],
            'adresseParentale' => ['adresse' => '2 rue du Test', 'ville' => 'Reims', 'codePostal' => '51100'],
        ];

        foreach ([[$local, $local], [$assistant, $cas]] as [$qui, $cible]) {
            $reponse = $this->requete('PATCH', '/api/etudiants/'.$cible->getId(), $qui, $fiche);
            self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
            $relu = $this->relire(Etudiant::class, $cible->getId());
            self::assertSame(['alice@exemple.test', '0600000000', '0600000001'], [$relu->getMailPerso(), $relu->getTel1(), $relu->getTel2()]);
            self::assertSame(['1 rue du Test', 'Troyes'], [$relu->getAdresseEtudiante()?->getAdresse(), $relu->getAdresseEtudiante()?->getVille()]);
            self::assertSame('Reims', $relu->getAdresseParentale()?->getVille());
        }

        $url = '/api/etudiants/'.$local->getId();
        self::assertSame(403, $this->requete('PATCH', $url, $assistant, ['mailPerso' => 'tiers@exemple.test'])->getStatusCode());
        self::assertSame(200, $this->requete('PATCH', $url, $assistant, ['tel1' => '0611111111'])->getStatusCode());
        self::assertSame(403, $this->requete('PATCH', $url, $enseignant, ['tel1' => '0622222222'])->getStatusCode());
        self::assertSame(403, $this->requete('PATCH', $url, $cas, ['tel1' => '0622222222'])->getStatusCode());
        $relu = $this->relire(Etudiant::class, $local->getId());
        self::assertSame(['alice@exemple.test', '0611111111'], [$relu->getMailPerso(), $relu->getTel1()]);

        foreach (['mailPerso', 'tel1', 'tel2', 'adresseEtudiante', 'adresseParentale'] as $champ) {
            self::assertArrayNotHasKey($champ, $this->json($this->requete('GET', $url, $enseignant)), $champ);
        }
    }

    private function etudiantInscrit(StructureDepartement $dept): Etudiant
    {
        $etudiant = $this->etudiant();
        $scolarite = (new EtudiantScolarite())->setEtudiant($etudiant)->setDepartement($dept)
            ->setAnneeUniversitaire($this->periode($dept)->getAnneeUniversitaire());
        $scolarite->setActif(true);
        $this->em->persist($scolarite);

        return $etudiant;
    }

    private function rattacher(StructureDepartement $dept, Personnel ...$personnels): void
    {
        $this->enregistrer();
        $etablissement = $this->em->find(StructureDepartement::class, $dept->getId())->getEtablissement();
        foreach ($personnels as $personnel) {
            $rattachement = ['personnel' => $this->em->find(Personnel::class, $personnel->getId()), 'etablissement' => $etablissement];
            // La fabrique rattache déjà le personnel créé avec un département.
            if ($this->em->getRepository(PersonnelEtablissement::class)->findOneBy($rattachement) === null) {
                $this->em->persist((new PersonnelEtablissement())->setPersonnel($rattachement['personnel'])->setEtablissement($etablissement));
            }
        }
        $this->em->flush();
        $this->em->clear();
    }

    /**
     * @template T of object
     * @param class-string<T> $classe
     * @return T
     */
    private function relire(string $classe, int $id): object
    {
        $this->em->clear();

        return $this->em->find($classe, $id);
    }
}
