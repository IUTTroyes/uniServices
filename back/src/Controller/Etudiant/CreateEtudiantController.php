<?php

declare(strict_types=1);

namespace App\Controller\Etudiant;

use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Structure\StructureAnnee;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Users\Etudiant;
use App\Repository\EtudiantScolariteRepository;
use App\Repository\EtudiantScolariteSemestreRepository;
use App\Repository\EtudiantRepository;
use App\Repository\Structure\StructureAnneeRepository;
use App\Repository\Structure\StructureAnneeUniversitaireRepository;
use App\Repository\Structure\StructureSemestreRepository;
use App\Service\Etudiant\CompteEtudiant;
use App\ValueObject\Adresse;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Ldap\Exception\ExceptionInterface as LdapException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('annuel', 'Travail sur la maquette ou les données de l’année demandée.')]
class CreateEtudiantController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EtudiantRepository $etudiantRepository,
        private readonly EtudiantScolariteRepository $etudiantScolariteRepository,
        private readonly EtudiantScolariteSemestreRepository $etudiantScolariteSemestreRepository,
        private readonly StructureAnneeRepository $structureAnneeRepository,
        private readonly StructureSemestreRepository $structureSemestreRepository,
        private readonly StructureAnneeUniversitaireRepository $structureAnneeUniversitaireRepository,
        private readonly CompteEtudiant $comptes,
        private readonly LoggerInterface $logger,
    ) {}

    #[Route('/api/etudiants/{id}/integrer_scolarite', methods: ['POST'], name: 'integrer_etudiant_scolarite')]
    #[Route('/api/{id}/integrer_scolarite/etudiants', methods: ['POST'])]
    public function integrerScolarite(int $id, Request $request): Response
    {
        $data = $request->toArray();
        if (is_array($data)) $data['anneeUniversitaireId'] = $request->attributes->get('_annee_universitaire_id');
        $anneeUnivId = $data['anneeUniversitaireId'] ?? null;
        $anneeId = $data['anneeId'] ?? null;

        if (!$anneeUnivId || !$anneeId) {
            return new JsonResponse(['message' => 'anneeUniversitaireId et anneeId sont obligatoires'], Response::HTTP_BAD_REQUEST);
        }

        $etudiant = $this->etudiantRepository->find($id);
        if (!$etudiant instanceof Etudiant) {
            return new JsonResponse(['message' => 'Étudiant introuvable'], Response::HTTP_NOT_FOUND);
        }

        $anneeUniv = $this->structureAnneeUniversitaireRepository->find($anneeUnivId);
        if (!$anneeUniv instanceof StructureAnneeUniversitaire) {
            return new JsonResponse(['message' => 'Année universitaire introuvable'], Response::HTTP_NOT_FOUND);
        }

        $annee = $this->structureAnneeRepository->find($anneeId);
        if (!$annee instanceof StructureAnnee) {
            return new JsonResponse(['message' => 'Année pédagogique introuvable'], Response::HTTP_NOT_FOUND);
        }

        $newScolarite = $this->createEtudiantScolariteFromData($etudiant, $anneeUniv, $annee);
        $this->denyAccessUnlessGranted('CAN_EDIT_ETUDIANT_SCOLARITE', $newScolarite);

        $scolarite = $this->etudiantScolariteRepository->findOneBy([
            'etudiant' => $etudiant,
            'anneeUniversitaire' => $anneeUniv,
        ]);

        if ($scolarite instanceof EtudiantScolarite) {
            $this->denyAccessUnlessGranted('CAN_EDIT_ETUDIANT_SCOLARITE', $scolarite);
        } else {
            $scolarite = $newScolarite;
            $this->entityManager->persist($scolarite);
        }

        $scolariteSemestres = $this->createEtudiantScolariteSemestreFromData($scolarite, $annee, false);
        $this->entityManager->flush();

        return new JsonResponse([
            'message' => 'Scolarité intégrée avec succès',
            'scolariteId' => $scolarite->getId(),
            'scolariteSemestreIds' => array_map(static fn (EtudiantScolariteSemestre $semestre) => $semestre->getId(), $scolariteSemestres),
        ], Response::HTTP_OK);
    }

    #[Route('/api/etudiants/new', methods: ['POST'], name: 'create_etudiant')]
    #[Route('/api/new/etudiants', methods: ['POST'])]
    #[IsGranted('IS_SUPER_ADMIN')]
    public function create(Request $request): Response
    {
        // Récupérer les données JSON envoyées dans la requête
        $data = $request->toArray();
        if (is_array($data)) $data['anneeUniversitaireId'] = $request->attributes->get('_annee_universitaire_id');
        $fileContent = $data['fileContent'] ?? null;
        $anneeUniv = $this->structureAnneeUniversitaireRepository->findOneBy(['id' => $data['anneeUniversitaireId']]);

        if (!$fileContent) {
            return new JsonResponse(['message' => 'No file content provided'], Response::HTTP_BAD_REQUEST);
        }

        if (!$this->comptes->disponible()) {
            return new JsonResponse(['message' => 'L’annuaire LDAP n’est pas configuré : le login des étudiants ne peut pas être retrouvé. Aucun étudiant n’a été importé.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        // Traiter le contenu du fichier CSV
        $lines = explode("\n", $fileContent);

        // Vérifier si le fichier a au moins deux lignes (en-tête + données)
        if (count($lines) < 2) {
            return new JsonResponse(['message' => 'Le fichier CSV ne contient pas de données'], Response::HTTP_BAD_REQUEST);
        }

        // Récupérer les en-têtes
        $headers = str_getcsv($lines[0], ';');

        $createdEtudiants = [];
        $errors = [];
        $loginsCrees = [];
        $processedLines = []; // Tableau pour stocker les informations sur chaque ligne traitée

        // Traiter chaque ligne de données (à partir de la deuxième ligne)
        $linesCount = count($lines);
        for ($i = 1; $i < $linesCount; $i++) {
            $line = trim($lines[$i]);
            if (empty($line)) {
                continue; // Ignorer les lignes vides
            }

            $values = str_getcsv($line, ';');

            // Initialiser l'entrée pour cette ligne
            $lineInfo = [
                'nom' => '',
                'prenom' => '',
                'status' => 'error', // Par défaut, on considère qu'il y a une erreur
                'message' => ''
            ];

            // Vérifier que le nombre de valeurs correspond au nombre d'en-têtes
            if (count($values) !== count($headers)) {
                $errorMsg = "Le nombre de valeurs ne correspond pas au nombre d'en-têtes";
                $errors[] = "Ligne " . ($i + 1) . ": " . $errorMsg;
                $lineInfo['message'] = $errorMsg;
                $processedLines[] = $lineInfo;
                continue;
            }

            // Créer un tableau associatif avec les en-têtes comme clés
            $rowData = array_combine($headers, $values);

            // Récupérer le nom et prénom pour l'information de ligne
            $lineInfo['nom'] = $rowData['nom'] ?? '';
            $lineInfo['prenom'] = $rowData['prenom'] ?? '';

            $annee = $this->structureAnneeRepository->findOneBy(['apogeeCodeEtape' => $rowData['annee_code_etape']]);
            if (!$annee) {
                throw new \InvalidArgumentException('Année non trouvée pour le code étape fourni');
            }

            try {
                // Vérifier si l'étudiant existe déjà
                $existingEtudiant = null;
                if (!empty($rowData['numero_etudiant'])) {
                    $existingEtudiant = $this->etudiantRepository->findOneBy(['num_etudiant' => $rowData['numero_etudiant']]);
                }

                if (!$existingEtudiant && !empty($rowData['numero_ine'])) {
                    $existingEtudiant = $this->etudiantRepository->findOneBy(['num_ine' => $rowData['numero_ine']]);
                }

                if ($existingEtudiant) {
                    // L'étudiant existe déjà, vérifier son intégration pour l'année ciblée
                    $etudiantSco = $this->etudiantScolariteRepository->findOneBy([
                        'etudiant' => $existingEtudiant,
                        'anneeUniversitaire' => $anneeUniv,
                    ]);

                    $hasScolarite = $etudiantSco instanceof EtudiantScolarite;
                    $hasSemestres = $hasScolarite && $this->hasScolariteSemestresForAnnee($etudiantSco, $annee);

                    if (!$hasScolarite) {
                        $etudiantSco = $this->createEtudiantScolariteFromData($existingEtudiant, $anneeUniv, $annee);
                        $this->entityManager->persist($etudiantSco);
                    }

                    $this->createEtudiantScolariteSemestreFromData($etudiantSco, $annee);

                    if ($hasScolarite && $hasSemestres) {
                        $lineInfo['status'] = 'existant';
                        $lineInfo['message'] = 'Étudiant déjà inscrit';
                    } else {
                        $lineInfo['status'] = 'intégré';
                        $lineInfo['message'] = 'Étudiant existant intégré à l\'année sélectionnée';
                    }

                    $lineInfo['etudiantId'] = $existingEtudiant->getId();
                } else {
                    // Créer un nouvel étudiant
                    $etudiant = $this->createEtudiantFromData($rowData, $anneeUniv);
                    if (isset($loginsCrees[$etudiant->getUsername()])) {
                        throw new \InvalidArgumentException('Étudiant déjà présent plus haut dans le fichier');
                    }
                    $loginsCrees[$etudiant->getUsername()] = true;
                    $this->entityManager->persist($etudiant);
                    $etudiantSco = $this->createEtudiantScolariteFromData($etudiant, $anneeUniv, $annee);
                    $this->entityManager->persist($etudiantSco);
                    $this->createEtudiantScolariteSemestreFromData($etudiantSco, $annee);
                    $createdEtudiants[] = $etudiant->getId();
                    $lineInfo['status'] = 'créé';
                    $lineInfo['message'] = 'Étudiant créé avec succès';
                    $lineInfo['etudiantId'] = $etudiant->getId();
                }
            } catch (LdapException $e) {
                // Rien n'est encore enregistré : l'import pourra être relancé tel quel.
                $this->logger->error('Import d’étudiants : annuaire LDAP injoignable.', ['erreur' => $e->getMessage()]);

                return new JsonResponse(['message' => 'L’annuaire LDAP est injoignable. Aucun étudiant n’a été importé, réessayez plus tard.'], Response::HTTP_SERVICE_UNAVAILABLE);
            } catch (\Exception $e) {
                $errors[] = "Ligne " . ($i + 1) . ": " . $e->getMessage();
                $lineInfo['status'] = 'erreur';
                $lineInfo['message'] = $e->getMessage();
            }

            $processedLines[] = $lineInfo;
        }

        $this->entityManager->flush();

        return new JsonResponse([
            'message' => 'Import terminé',
            'created' => count($createdEtudiants),
            'errors' => $errors,
            'processedLines' => $processedLines // Ajouter le tableau des lignes traitées à la réponse
        ], $errors ? Response::HTTP_PARTIAL_CONTENT : Response::HTTP_OK);
    }

    private function createEtudiantFromData(array $data, StructureAnneeUniversitaire $anneeUniv): Etudiant
    {
        $etudiant = new Etudiant();

        // Vérifier et définir les champs obligatoires
        if (empty($data['nom']) || empty($data['prenom'])) {
            throw new \InvalidArgumentException('Le nom et le prénom sont obligatoires');
        }

        // Définir les propriétés de base
        $etudiant->setNom($data['nom']);
        $etudiant->setPrenom($data['prenom']);

        $this->comptes->identifier($etudiant, (string) ($data['numero_etudiant'] ?? ''));

        // Ajouter l'image par défaut
        $etudiant->setPhotoName('noimage.png');

        // Définir les applications par défaut
        $etudiant->setApplications(['Intranet']);

        // Définir les autres propriétés si elles existent dans les données
        if (!empty($data['numero_etudiant'])) {
            $etudiant->setNumEtudiant($data['numero_etudiant']);
        }

        if (!empty($data['numero_ine'])) {
            $etudiant->setNumIne($data['numero_ine']);
        }

        if (!empty($data['date_naissance'])) {
            try {
                $dateNaissance = \DateTime::createFromFormat('d/m/Y', $data['date_naissance']);
                if ($dateNaissance) {
                    $etudiant->setDateNaissance($dateNaissance);
                }
            } catch (\Exception $e) {
                // Ignorer si la date n'est pas valide
            }
        }

        if (!empty($data['annee_promotion(aaaa)'])) {
            $etudiant->setPromotion((int) $data['annee_promotion(aaaa)']);
        }

        if (!empty($data['annee_bac(aaaa)'])) {
            $etudiant->setAnneeBac((int) $data['annee_bac(aaaa)']);
        }

        if (!empty($data['telephone'])) {
            $etudiant->setTel1($data['telephone']);
        }

        // Par défaut, on considère que l'étudiant n'est pas boursier
        $etudiant->setBoursier(false);

        // Créer l'adresse étudiante si les champs nécessaires sont présents
        $adresse = Adresse::fromArray($data);
        if ($adresse) {
            $etudiant->setAdresseEtudiante($adresse);
        }

        return $etudiant;
    }

    public function createEtudiantScolariteFromData(Etudiant $etudiant, StructureAnneeUniversitaire $anneeUniv, StructureAnnee $annee): EtudiantScolarite
    {
        // Créer l'objet EtudiantScolarite
        $etudiantSco = new EtudiantScolarite();
        $etudiantSco->setAnneeUniversitaire($anneeUniv);
        $etudiantSco->setEtudiant($etudiant);
        $etudiantSco->setDepartement($annee->getDepartement());
        $etudiantSco->setUuid();
        if ($anneeUniv->isActif()) {
            $etudiantSco->setActif(true);
        } else {
            $etudiantSco->setActif(false);
        }
        return $etudiantSco;
    }

    public function createEtudiantScolariteSemestreFromData(EtudiantScolarite $etudiantScolarite, StructureAnnee $annee, bool $assignDefaultGroupes = true): array
    {
        $semestres = $this->structureSemestreRepository->findBy(['annee' => $annee]);
        $createdSemestres = [];

        if (0 === count($semestres)) {
            return [];
        }

        foreach ($semestres as $semestre) {
            $existing = $this->etudiantScolariteSemestreRepository->findOneBy([
                'scolarite' => $etudiantScolarite,
                'semestre' => $semestre,
            ]);
            if ($existing instanceof EtudiantScolariteSemestre) {
                $createdSemestres[] = $existing;
                continue;
            }

            $etudiantScoSemestre = new EtudiantScolariteSemestre();
            $etudiantScoSemestre->setScolarite($etudiantScolarite);
            $etudiantScoSemestre->setSemestre($semestre);

            if ($assignDefaultGroupes) {
                $groupes = $semestre->getGroupes();
                foreach ($groupes as $groupe) {
                    $etudiantScoSemestre->addGroupe($groupe);
                }
            }

            $this->entityManager->persist($etudiantScoSemestre);
            $createdSemestres[] = $etudiantScoSemestre;
        }

        return $createdSemestres;
    }

    private function hasScolariteSemestresForAnnee(EtudiantScolarite $etudiantScolarite, StructureAnnee $annee): bool
    {
        $semestres = $this->structureSemestreRepository->findBy(['annee' => $annee]);

        foreach ($semestres as $semestre) {
            $existing = $this->etudiantScolariteSemestreRepository->findOneBy([
                'scolarite' => $etudiantScolarite,
                'semestre' => $semestre,
            ]);

            if (!$existing instanceof EtudiantScolariteSemestre) {
                return false;
            }
        }

        return true;
    }
}
