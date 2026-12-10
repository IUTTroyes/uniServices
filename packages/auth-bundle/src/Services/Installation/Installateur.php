<?php

namespace AuthBundle\Services\Installation;

use App\Entity\Etablissement;
use App\Entity\InstanceConfiguration;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\ModuleCatalog;
use App\Service\Etablissement\EtablissementSettingsService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Première installation d'une instance vierge : établissement principal, premières structures, année universitaire,
 * modules disponibles et compte super-administrateur, créés ensemble ou pas du tout.
 *
 * Verrous : aucune installation sans jeton INSTALL_TOKEN (au moins 16 caractères) ni dès qu'un utilisateur existe.
 */
final class Installateur
{
    public const LONGUEUR_MIN_JETON = 16;
    public const MAX_STRUCTURES = 30;
    public const LONGUEUR_MIN_MOT_DE_PASSE = 12;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ValidatorInterface $validator,
        private readonly ModuleCatalog $modules,
        #[Autowire('%env(default::INSTALL_TOKEN)%')]
        private readonly ?string $jeton = null,
        #[Autowire(param: 'app.establishment')]
        private readonly array $etablissementParDefaut = [],
    ) {}

    /** Vrai tant qu'aucun compte (personnel ou étudiant) n'existe. */
    public function estDisponible(): bool
    {
        foreach ([Personnel::class, Etudiant::class] as $classe) {
            $existe = $this->em->createQueryBuilder()->select('u.id')->from($classe, 'u')->setMaxResults(1)->getQuery()->getOneOrNullResult();
            if ($existe !== null) {
                return false;
            }
        }

        return true;
    }

    public function jetonConfigure(): bool
    {
        return mb_strlen(trim((string) $this->jeton)) >= self::LONGUEUR_MIN_JETON;
    }

    public function jetonValide(mixed $saisi): bool
    {
        return $this->jetonConfigure() && \is_string($saisi) && hash_equals(trim((string) $this->jeton), trim($saisi));
    }

    /**
     * Modules installés et valeurs proposées (variables ETABLISSEMENT_* / UNIVERSITE_* du .env).
     *
     * @return array{modules: list<array{cle: string, libelle: string, pedagogique: bool}>, prerempli: array<string, mixed>}
     */
    public function contexte(): array
    {
        $c = $this->etablissementParDefaut;
        $adresse = \is_array($c['adresse'] ?? null) ? $c['adresse'] : [];
        $annee = (int) (new \DateTimeImmutable())->format('n') >= 8 ? (int) date('Y') : (int) date('Y') - 1;

        return [
            'modules' => array_map(
                static fn (array $m) => $m + ['pedagogique' => \in_array($m['cle'], EtablissementSettingsService::MODULES_PEDAGOGIQUES, true)],
                $this->modules->modules(),
            ),
            'prerempli' => [
                'etablissement' => [
                    'libelle' => $this->texte($c['libelle'] ?? null),
                    'siteWeb' => $this->texte($c['site_web'] ?? null),
                    'telephone' => $this->texte($c['telephone'] ?? null),
                    'adresse' => $this->texte($adresse['adresse'] ?? null),
                    'codePostal' => $this->texte($adresse['codePostal'] ?? null),
                    'ville' => $this->texte($adresse['ville'] ?? null),
                    'pays' => $this->texte($adresse['pays'] ?? null) ?? 'France',
                    'universite' => $this->texte($c['universite']['libelle'] ?? null),
                ],
                'anneeUniversitaire' => ['annee' => $annee, 'libelle' => sprintf('%d-%d', $annee, $annee + 1)],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $donnees saisie brute du client, entièrement contrôlée ici
     *
     * @return list<string> erreurs ; vide si l'installation a été enregistrée
     *
     * @throws InstallationVerrouilleeException si un utilisateur existe déjà
     */
    public function installer(array $donnees): array
    {
        if (!$this->estDisponible()) {
            throw new InstallationVerrouilleeException();
        }
        $erreurs = [];
        $e = $this->tableau($donnees['etablissement'] ?? null);
        $a = $this->tableau($donnees['administrateur'] ?? null);
        $u = $this->tableau($donnees['anneeUniversitaire'] ?? null);
        $structures = $donnees['structures'] ?? null;
        $pedagogique = ($e['pedagogique'] ?? true) !== false;

        $etablissement = $this->em->getRepository(Etablissement::class)->findOneBy(['isMain' => true]) ?? new Etablissement();
        $etablissement->setLibelle((string) $this->texte($e['libelle'] ?? null));
        $etablissement->setPedagogique($pedagogique);
        $etablissement->setIsMain(true);
        $etablissement->setActif(true);
        $etablissement->setSiteWeb($this->texte($e['siteWeb'] ?? null));
        $etablissement->setTelephone($this->texte($e['telephone'] ?? null));
        if (($ville = $this->texte($e['ville'] ?? null)) !== null || $this->texte($e['adresse'] ?? null) !== null) {
            $etablissement->setAdresse([
                'adresse' => $this->texte($e['adresse'] ?? null) ?? '',
                'complement1' => '',
                'complement2' => '',
                'codePostal' => $this->texte($e['codePostal'] ?? null) ?? '',
                'ville' => $ville ?? '',
                'pays' => $this->texte($e['pays'] ?? null) ?? 'France',
            ]);
        }
        if (($universite = $this->texte($e['universite'] ?? null)) !== null) {
            $etablissement->getUniversite()->setLibelle($universite);
        }
        if (mb_strlen((string) $etablissement->getTelephone()) > 20) {
            $erreurs[] = 'Le téléphone de l’établissement ne doit pas dépasser 20 caractères.';
        }

        // Structures : au moins une ; un établissement administratif n'a pas de département.
        $services = $departements = $vus = [];
        if (!\is_array($structures) || !array_is_list($structures) || $structures === []) {
            $erreurs[] = 'Ajoutez au moins un service ou un département.';
        } elseif (\count($structures) > self::MAX_STRUCTURES) {
            $erreurs[] = sprintf('Pas plus de %d structures lors de l’installation.', self::MAX_STRUCTURES);
        } else {
            foreach ($structures as $structure) {
                $type = \is_array($structure) ? ($structure['type'] ?? null) : null;
                $libelle = \is_array($structure) ? $this->texte($structure['libelle'] ?? null) : null;
                if (!\in_array($type, ['service', 'departement'], true) || $libelle === null) {
                    $erreurs[] = 'Chaque structure doit avoir un type (service ou département) et un libellé.';
                    continue;
                }
                if ($type === 'departement' && !$pedagogique) {
                    $erreurs[] = 'Un établissement administratif ne comporte pas de département.';
                    continue;
                }
                $cle = $type.'|'.mb_strtolower($libelle);
                if (isset($vus[$cle])) {
                    $erreurs[] = sprintf('La structure « %s » est saisie deux fois.', $libelle);
                    continue;
                }
                $vus[$cle] = true;
                if ($type === 'service') {
                    $services[] = (new StructureService())->setLibelle($libelle)->setActif(true)->setEtablissement($etablissement);
                } else {
                    $departements[] = (new StructureDepartement())->setLibelle($libelle)->setActif(true)->setEtablissement($etablissement);
                }
            }
        }

        // Année universitaire active.
        $numero = $u['annee'] ?? null;
        $annee = null;
        if (!\is_int($numero) || $numero < 2000 || $numero > 2100) {
            $erreurs[] = 'L’année universitaire doit être une année de début entre 2000 et 2100.';
        } else {
            $annee = $this->em->getRepository(StructureAnneeUniversitaire::class)->findOneBy(['annee' => $numero]) ?? new StructureAnneeUniversitaire();
            $annee->setAnnee($numero)->setLibelle($this->texte($u['libelle'] ?? null) ?? sprintf('%d-%d', $numero, $numero + 1))->setActif(true);
            $debut = $this->texte($u['dateDebutSemaineFormation'] ?? null);
            if ($debut !== null) {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $debut);
                if ($date === false || $date->format('Y-m-d') !== $debut) {
                    $erreurs[] = 'La date de début de la semaine de formation est invalide.';
                } else {
                    $annee->setDateDebutSemaineFormation($date);
                }
            }
        }

        // Super-administrateur.
        $motDePasse = \is_string($a['password'] ?? null) ? $a['password'] : '';
        $erreurs = [...$erreurs, ...$this->erreursMotDePasse($motDePasse)];
        $username = (string) $this->texte($a['username'] ?? null);
        if (!preg_match('/^[A-Za-z0-9._@-]{3,75}$/D', $username)) {
            $erreurs[] = 'Le login doit contenir de 3 à 75 caractères (lettres, chiffres, point, tiret, @).';
        }
        $mail = (string) $this->texte($a['mail'] ?? null);
        if (!filter_var($mail, \FILTER_VALIDATE_EMAIL) || mb_strlen($mail) > 255) {
            $erreurs[] = 'L’adresse e-mail est invalide.';
        }
        $nom = (string) $this->texte($a['nom'] ?? null);
        $prenom = (string) $this->texte($a['prenom'] ?? null);
        if ($nom === '' || $prenom === '' || mb_strlen($nom) > 75 || mb_strlen($prenom) > 75) {
            $erreurs[] = 'Le nom et le prénom sont obligatoires (75 caractères au plus).';
        }
        $admin = (new Personnel())->setUsername($username)->setMailUniv($mail)->setNom($nom)->setPrenom($prenom)
            ->setInstancePermissions(['SUPER_ADMIN']);
        $admin->setPassword($this->hasher->hashPassword($admin, $motDePasse));
        $admin->addEtablissementPersonnel((new PersonnelEtablissement())->setEtablissement($etablissement));
        if ($departements !== []) {
            // Rattachement par défaut au premier département, qui fournit le contexte des écrans départementaux.
            $admin->addDepartementPersonnel((new StructureDepartementPersonnel())->setDepartement($departements[0])->setDefaut(true)->setPermissions([]));
        }

        // Modules disponibles dans l'installation : seules les clés installées sont acceptées.
        $bundles = [];
        if (\array_key_exists('modules', $donnees)) {
            $saisis = $donnees['modules'];
            if (!\is_array($saisis)) {
                $erreurs[] = 'Activation de module invalide.';
            } else {
                foreach ($saisis as $cle => $actif) {
                    if (!\is_string($cle) || !\in_array($cle, $this->modules->cles(), true) || !\is_bool($actif)) {
                        $erreurs[] = 'Activation de module invalide.';
                        break;
                    }
                    $bundles[$cle] = $actif;
                }
            }
        }

        // Contraintes déclarées par les entités (longueurs, lundi de rentrée…).
        foreach ([$etablissement, $annee, ...$services, ...$departements] as $entite) {
            if ($entite === null) {
                continue;
            }
            foreach ($this->validator->validate($entite) as $violation) {
                $erreurs[] = (string) $violation->getMessage();
            }
        }

        if ($erreurs !== []) {
            if ($etablissement->getId() !== null) {
                $this->em->refresh($etablissement);
            }
            if ($annee?->getId() !== null) {
                $this->em->refresh($annee);
            }

            return array_values(array_unique($erreurs));
        }

        return $this->em->wrapInTransaction(function () use ($etablissement, $services, $departements, $annee, $admin, $bundles): array {
            // Second contrôle dans la transaction : deux envois simultanés ne créent pas deux super-administrateurs.
            if (!$this->estDisponible()) {
                throw new InstallationVerrouilleeException();
            }
            $this->em->persist($etablissement);
            foreach ([...$services, ...$departements] as $structure) {
                $this->em->persist($structure);
            }
            $this->em->persist($annee);
            $this->em->persist($admin);
            foreach ($admin->getEtablissementsPersonnel() as $rattachement) {
                $this->em->persist($rattachement);
            }
            foreach ($admin->getDepartementsPersonnel() as $rattachement) {
                $this->em->persist($rattachement);
            }
            $configuration = $this->em->find(InstanceConfiguration::class, 1) ?? new InstanceConfiguration();
            $configuration->setBundles($bundles);
            $this->em->persist($configuration);
            $this->em->flush();
            $this->em->getRepository(StructureAnneeUniversitaire::class)->setAllAnneeUnivInactifExcept($annee);

            return [];
        });
    }

    /** Mêmes règles que la réinitialisation de mot de passe, avec une longueur minimale renforcée. */
    private function erreursMotDePasse(string $motDePasse): array
    {
        $erreurs = [];
        if (mb_strlen($motDePasse) < self::LONGUEUR_MIN_MOT_DE_PASSE) {
            $erreurs[] = sprintf('Le mot de passe doit contenir au moins %d caractères.', self::LONGUEUR_MIN_MOT_DE_PASSE);
        }
        foreach (['/[a-z]/' => 'une lettre minuscule', '/[A-Z]/' => 'une lettre majuscule', '/[0-9]/' => 'un chiffre', '/[^A-Za-z0-9]/' => 'un caractère spécial'] as $motif => $libelle) {
            if (!preg_match($motif, $motDePasse)) {
                $erreurs[] = 'Le mot de passe doit contenir au moins '.$libelle.'.';
            }
        }

        return $erreurs;
    }

    private function texte(mixed $valeur): ?string
    {
        if (!\is_string($valeur) && !\is_int($valeur)) {
            return null;
        }
        $valeur = trim((string) $valeur);

        return $valeur === '' ? null : $valeur;
    }

    /** @return array<string, mixed> */
    private function tableau(mixed $valeur): array
    {
        return \is_array($valeur) ? $valeur : [];
    }
}
