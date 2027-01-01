<?php

declare(strict_types=1);

namespace App\Tests\AnneeUniversitaire;

use StageBundle\Tests\Api\StageApiTestCase;

/** Le serveur refuse une année universitaire mal saisie ou en double. */
final class AnneeUniversitaireValidationApiTest extends StageApiTestCase
{
    private const ADRESSE = '/api/structure_annee_universitaires';

    public function testSaisiesRefusees(): void
    {
        $admin = $this->personnel(permissions: ['SUPER_ADMIN']);
        $this->enregistrer();

        $cas = [
            'libellé vide' => ['', 2030, 'libelle'],
            'format' => ['2030/2031', 2030, 'libelle'],
            'trop long' => [str_repeat('2', 40), 2030, 'libelle'],
            'années non consécutives' => ['2030-2032', 2030, 'libelle'],
            'année hors bornes' => ['2030-2031', 3, 'annee'],
            // L'année 2026 est créée par le cas de test de base.
            'année en double' => ['2030-2031', 2026, 'annee'],
        ];

        foreach ($cas as $nom => [$libelle, $annee, $champ]) {
            $reponse = $this->requete('POST', self::ADRESSE, $admin, ['libelle' => $libelle, 'annee' => $annee]);
            self::assertSame(422, $reponse->getStatusCode(), $nom.' : '.$reponse->getContent());
            self::assertContains($champ, array_column($this->json($reponse)['violations'], 'propertyPath'), $nom);
        }
    }

    public function testCreationPuisModificationValidesEtDoublonRefuse(): void
    {
        $admin = $this->personnel(permissions: ['SUPER_ADMIN']);
        $this->enregistrer();

        $creation = $this->requete('POST', self::ADRESSE, $admin, ['libelle' => '2030-2031', 'annee' => 2030]);
        self::assertSame(201, $creation->getStatusCode(), (string) $creation->getContent());
        $adresse = self::ADRESSE.'/'.$this->json($creation)['id'];

        // Réenregistrer une année sans rien changer n'est pas un doublon d'elle-même.
        $modification = $this->requete('PATCH', $adresse, $admin, ['libelle' => '2030-2031', 'annee' => 2030]);
        self::assertSame(200, $modification->getStatusCode(), (string) $modification->getContent());

        $doublon = $this->requete('POST', self::ADRESSE, $admin, ['libelle' => '2030-2031', 'annee' => 2031]);
        self::assertSame(422, $doublon->getStatusCode(), (string) $doublon->getContent());
    }
}
