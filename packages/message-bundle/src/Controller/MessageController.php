<?php

namespace MessageBundle\Controller;

use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureGroupe;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Repository\EtudiantRepository;
use App\Repository\PersonnelRepository;
use App\Repository\Structure\StructureGroupeRepository;
use App\Repository\Structure\StructureSemestreRepository;
use App\Security\UserEffectivePermissionService;
use App\Service\Fichier\FichierRefuseException;
use App\Service\Fichier\StockageFichiers;
use Doctrine\ORM\EntityManagerInterface;
use MessageBundle\Entity\Message;
use MessageBundle\Entity\MessageDestinataire;
use MessageBundle\Entity\MessagePieceJointe;
use MessageBundle\Repository\MessageDestinataireRepository;
use MessageBundle\Repository\MessageRepository;
use MessageBundle\Services\CheminPieceJointe;
use MessageBundle\Services\ContenuMessage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/messages')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('transversal', 'Historique, cursus, publications ou ressources explicitement choisis par le métier.')]
class MessageController extends AbstractController
{
    private const PIECES_JOINTES_MAX = 5;
    private const PERMANENTS_STATUTS = ['MCF', 'PU', 'PRCE', 'PRAG', 'CONTRACTUEL', 'CONTRAC', 'PRCACDD', 'CDD'];
    private const VACATAIRES_STATUTS = ['VAC', 'VACATAIRE', 'ATER', 'ENSAM', 'DO', 'PRO', 'PROFESSION', 'PR'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MessageRepository $messageRepository,
        private readonly MessageDestinataireRepository $destinataireRepository,
        private readonly EtudiantRepository $etudiantRepository,
        private readonly PersonnelRepository $personnelRepository,
        private readonly StructureGroupeRepository $groupeRepository,
        private readonly StructureSemestreRepository $semestreRepository,
        private readonly UserEffectivePermissionService $permissions,
        private readonly ContexteEtablissement $contexte,
        private readonly StockageFichiers $fichiers,
        private readonly CheminPieceJointe $cheminPieceJointe,
    ) {
    }

    /**
     * Boîte de réception de l'utilisateur connecté (Étudiant ou Personnel).
     */
    #[Route('', name: 'api_messages_inbox', methods: ['GET'])]
    public function getInbox(Request $request): JsonResponse
    {
        $user = $this->getCurrentUser();
        if (null === $user) {
            return new JsonResponse(['message' => 'Utilisateur non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        $status = $request->query->get('status', 'all');
        $search = $request->query->get('search', '');
        $limit = max(1, min(100, (int) $request->query->get('limit', 50)));
        $offset = max(0, (int) $request->query->get('offset', 0));

        $filtres = ['status' => $status, 'search' => $search];
        $destinataires = $this->destinataireRepository->findForUser(
            $user,
            $filtres,
            $limit,
            $offset
        );

        $data = array_map(function (MessageDestinataire $d) {
            $msg = $d->getMessage();
            $exp = $msg?->getExpediteur();

            return [
                'destinataireId' => $d->getId(),
                'id' => $msg?->getId(),
                'sujet' => $msg?->getSujet(),
                'contenu' => mb_substr(ContenuMessage::texte((string) $msg?->getContenu()), 0, 300),
                'prioritaire' => $msg?->isPrioritaire() ?? false,
                'copieEmail' => $msg?->isCopieEmail() ?? false,
                'typeCible' => $msg?->getTypeCible(),
                'cibleLibelle' => $msg?->getCibleLibelle(),
                'createdAt' => $msg?->getCreatedAt()?->format('c'),
                'isLu' => $d->isLu(),
                'isCopie' => $d->isCopie(),
                'hasAttachments' => $msg ? !$msg->getPiecesJointes()->isEmpty() : false,
                'dateLecture' => $d->getDateLecture()?->format('c'),
                'isArchive' => $d->isArchive(),
                'expediteur' => $exp ? [
                    'id' => $exp->getId(),
                    'nom' => $exp->getNom(),
                    'prenom' => $exp->getPrenom(),
                    'email' => $exp->getMailUniv(),
                    'display' => sprintf('%s %s', $exp->getPrenom(), $exp->getNom()),
                ] : null,
            ];
        }, $destinataires);

        $unreadCount = $this->destinataireRepository->countUnreadForUser($user);

        return new JsonResponse([
            'messages' => $data,
            'unreadCount' => $unreadCount,
            'total' => $this->destinataireRepository->countForUser($user, $filtres),
        ]);
    }

    /**
     * Compteur de messages non lus (utilisé par le badge de la Topbar).
     */
    #[Route('/unread-count', name: 'api_messages_unread_count', methods: ['GET'])]
    public function getUnreadCount(): JsonResponse
    {
        $user = $this->getCurrentUser();
        if (null === $user) {
            return new JsonResponse(['unreadCount' => 0]);
        }

        $unreadCount = $this->destinataireRepository->countUnreadForUser($user);

        return new JsonResponse(['unreadCount' => $unreadCount]);
    }

    /**
     * Tout marquer comme lu pour l'utilisateur connecté.
     */
    #[Route('/read-all', name: 'api_messages_read_all', methods: ['PATCH', 'POST'])]
    public function markAllAsRead(): JsonResponse
    {
        $user = $this->getCurrentUser();
        if (null === $user) {
            return new JsonResponse(['message' => 'Non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        $count = $this->destinataireRepository->markAllAsReadForUser($user);

        return new JsonResponse([
            'success' => true,
            'updated' => $count,
            'message' => sprintf('%d message(s) marqué(s) comme lu(s)', $count),
            'unreadCount' => 0,
        ]);
    }

    /**
     * Détail d'un message reçu ou envoyé.
     */
    #[Route('/{id}', name: 'api_messages_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function getMessage(int $id): JsonResponse
    {
        $user = $this->getCurrentUser();
        if (null === $user) {
            return new JsonResponse(['message' => 'Utilisateur non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        $message = $this->messageRepository->find($id);
        if (null === $message) {
            return new JsonResponse(['message' => 'Message introuvable'], Response::HTTP_NOT_FOUND);
        }

        $destinataire = $this->destinataireRepository->findOneByUser($id, $user);
        $isAuthor = ($user instanceof Personnel && $message->getExpediteur()?->getId() === $user->getId());

        if (null === $destinataire && !$isAuthor) {
            return new JsonResponse(['message' => 'Accès refusé à ce message'], Response::HTTP_FORBIDDEN);
        }

        // Marquer automatiquement comme lu si l'utilisateur est le destinataire
        if ($destinataire !== null && !$destinataire->isLu()) {
            $destinataire->setIsLu(true);
            $this->em->flush();
        }

        $exp = $message->getExpediteur();

        $piecesJointes = [];
        foreach ($message->getPiecesJointes() as $pj) {
            $piecesJointes[] = [
                'id' => $pj->getId(),
                'nomOriginal' => $pj->getNomOriginal(),
                'taille' => $pj->getTaille(),
                'mimeType' => $pj->getMimeType(),
                'url' => sprintf('/api/messages/%d/pieces-jointes/%d', $message->getId(), $pj->getId()),
            ];
        }

        return new JsonResponse([
            'id' => $message->getId(),
            'sujet' => $message->getSujet(),
            'contenu' => $message->getContenu(),
            'contenuHtml' => ContenuMessage::html((string) $message->getContenu()),
            'prioritaire' => $message->isPrioritaire(),
            'copieEmail' => $message->isCopieEmail(),
            'typeCible' => $message->getTypeCible(),
            'cibleLibelle' => $message->getCibleLibelle(),
            'createdAt' => $message->getCreatedAt()?->format('c'),
            'isAuthor' => $isAuthor,
            'isDestinataire' => $destinataire !== null,
            'unreadCount' => $this->destinataireRepository->countUnreadForUser($user),
            'ciblage' => $isAuthor ? $this->ciblage($message) : null,
            'isLu' => $destinataire?->isLu() ?? true,
            'isCopie' => $destinataire?->isCopie() ?? false,
            'dateLecture' => $destinataire?->getDateLecture()?->format('c'),
            'isArchive' => $destinataire?->isArchive() ?? false,
            'piecesJointes' => $piecesJointes,
            'expediteur' => $exp ? [
                'id' => $exp->getId(),
                'nom' => $exp->getNom(),
                'prenom' => $exp->getPrenom(),
                'email' => $exp->getMailUniv(),
                'display' => sprintf('%s %s', $exp->getPrenom(), $exp->getNom()),
            ] : null,
        ]);
    }

    /**
     * Téléchargement d'une pièce jointe d'un message.
     */
    #[Route('/{id}/pieces-jointes/{pjId}', name: 'api_messages_download_pj', requirements: ['id' => '\d+', 'pjId' => '\d+'], methods: ['GET'])]
    public function downloadPieceJointe(int $id, int $pjId): Response
    {
        $user = $this->getCurrentUser();
        if (null === $user) {
            return new JsonResponse(['message' => 'Non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        $message = $this->messageRepository->find($id);
        if (null === $message) {
            return new JsonResponse(['message' => 'Message introuvable'], Response::HTTP_NOT_FOUND);
        }

        $destinataire = $this->destinataireRepository->findOneByUser($id, $user);
        $isAuthor = ($user instanceof Personnel && $message->getExpediteur()?->getId() === $user->getId());

        if (null === $destinataire && !$isAuthor) {
            return new JsonResponse(['message' => 'Accès refusé'], Response::HTTP_FORBIDDEN);
        }

        $pieceJointe = null;
        foreach ($message->getPiecesJointes() as $pj) {
            if ($pj->getId() === $pjId) {
                $pieceJointe = $pj;
                break;
            }
        }

        if (null === $pieceJointe) {
            return new JsonResponse(['message' => 'Pièce jointe introuvable'], Response::HTTP_NOT_FOUND);
        }

        $filePath = ($this->cheminPieceJointe)($pieceJointe);
        if (!is_file($filePath)) {
            return new JsonResponse(['message' => 'Fichier introuvable sur le serveur'], Response::HTTP_NOT_FOUND);
        }

        return StockageFichiers::reponse($filePath, (string) $pieceJointe->getNomOriginal());
    }

    /**
     * Marquer comme lu / non lu.
     */
    #[Route('/{id}/read', name: 'api_messages_toggle_read', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function toggleRead(int $id, Request $request): JsonResponse
    {
        $user = $this->getCurrentUser();
        if (null === $user) {
            return new JsonResponse(['message' => 'Non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        $destinataire = $this->destinataireRepository->findOneByUser($id, $user);
        if (null === $destinataire) {
            return new JsonResponse(['message' => 'Message introuvable pour cet utilisateur'], Response::HTTP_NOT_FOUND);
        }

        $body = json_decode($request->getContent(), true) ?: [];
        $isLu = isset($body['isLu']) ? (bool) $body['isLu'] : !$destinataire->isLu();

        $destinataire->setIsLu($isLu);
        $this->em->flush();

        return new JsonResponse([
            'success' => true,
            'isLu' => $destinataire->isLu(),
            'dateLecture' => $destinataire->getDateLecture()?->format('c'),
            'unreadCount' => $this->destinataireRepository->countUnreadForUser($user),
        ]);
    }

    /**
     * Archiver / Désarchiver un message reçu.
     */
    #[Route('/{id}/archive', name: 'api_messages_toggle_archive', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function toggleArchive(int $id, Request $request): JsonResponse
    {
        $user = $this->getCurrentUser();
        if (null === $user) {
            return new JsonResponse(['message' => 'Non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        $destinataire = $this->destinataireRepository->findOneByUser($id, $user);
        if (null === $destinataire) {
            return new JsonResponse(['message' => 'Message introuvable pour cet utilisateur'], Response::HTTP_NOT_FOUND);
        }

        $body = json_decode($request->getContent(), true) ?: [];
        $isArchive = isset($body['isArchive']) ? (bool) $body['isArchive'] : !$destinataire->isArchive();

        $destinataire->setIsArchive($isArchive);
        $this->em->flush();

        return new JsonResponse([
            'success' => true,
            'isArchive' => $destinataire->isArchive(),
        ]);
    }

    /**
     * Liste des messages envoyés par le personnel connecté (Réservé Personnel).
     */
    #[Route('/sent', name: 'api_messages_sent', methods: ['GET'])]
    public function getSentMessages(Request $request): JsonResponse
    {
        $user = $this->getCurrentUser();
        if (!$user instanceof Personnel) {
            return new JsonResponse(['message' => 'Accès réservé au personnel'], Response::HTTP_FORBIDDEN);
        }

        $limit = max(1, min(100, (int) $request->query->get('limit', 50)));
        $offset = max(0, (int) $request->query->get('offset', 0));
        $messages = $this->messageRepository->findSentByPersonnel($user, $limit, $offset);

        $data = array_map(function (Message $m) {
            $stats = $this->destinataireRepository->getReadStatisticsForMessage($m);
            $texte = ContenuMessage::texte((string) $m->getContenu());

            return [
                'id' => $m->getId(),
                'sujet' => $m->getSujet(),
                'contenu' => mb_strlen($texte) > 150 ? mb_substr($texte, 0, 150).'…' : $texte,
                'prioritaire' => $m->isPrioritaire(),
                'copieEmail' => $m->isCopieEmail(),
                'typeCible' => $m->getTypeCible(),
                'cibleLibelle' => $m->getCibleLibelle(),
                'hasAttachments' => !$m->getPiecesJointes()->isEmpty(),
                'createdAt' => $m->getCreatedAt()?->format('c'),
                'totalDestinataires' => $stats['total'],
                'readCount' => $stats['readCount'],
                'percent' => $stats['percent'],
            ];
        }, $messages);

        return new JsonResponse(['messages' => $data, 'total' => $this->messageRepository->count(['expediteur' => $user])]);
    }

    /**
     * Statistiques de lecture détaillées d'un message envoyé.
     */
    #[Route('/sent/{id}/stats', name: 'api_messages_sent_stats', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function getSentMessageStats(int $id): JsonResponse
    {
        $user = $this->getCurrentUser();
        if (!$user instanceof Personnel) {
            return new JsonResponse(['message' => 'Accès réservé au personnel'], Response::HTTP_FORBIDDEN);
        }

        $message = $this->messageRepository->find($id);
        if (null === $message || $message->getExpediteur()?->getId() !== $user->getId()) {
            return new JsonResponse(['message' => 'Message introuvable ou non autorisé'], Response::HTTP_NOT_FOUND);
        }

        $stats = $this->destinataireRepository->getReadStatisticsForMessage($message);

        return new JsonResponse([
            'id' => $message->getId(),
            'sujet' => $message->getSujet(),
            'typeCible' => $message->getTypeCible(),
            'cibleLibelle' => $message->getCibleLibelle(),
            'createdAt' => $message->getCreatedAt()?->format('c'),
            'total' => $stats['total'],
            'readCount' => $stats['readCount'],
            'percent' => $stats['percent'],
            'readers' => $stats['readers'],
        ]);
    }

    /**
     * Options de cibles pour la rédaction (semestres, groupes, étudiants, enseignants, personnels CC).
     */
    #[Route('/targets', name: 'api_messages_targets', methods: ['GET'])]
    #[\App\AnneeUniversitaire\ContexteAnnuel('annuel', 'Destinataires de l’année de travail.')]
    public function getTargetOptions(Request $request): JsonResponse
    {
        $user = $this->getCurrentUser();
        if (!$user instanceof Personnel) {
            return new JsonResponse(['message' => 'Accès réservé au personnel'], Response::HTTP_FORBIDDEN);
        }

        $departement = $this->permissions->getActiveDepartment($user);
        $etablissement = $departement?->getEtablissement() ?? $this->contexte->courant();
        if ($etablissement === null) {
            return new JsonResponse([
                'departement' => null,
                'semestres' => [],
                'groupes' => [],
                'etudiants' => [],
                'enseignants' => [],
                'personnels' => [],
            ]);
        }

        // 1. Semestres du département actif (à défaut, de l’établissement sélectionné) dans l’année demandée.
        $anneeUniversitaire = $request->query->get('anneeUniversitaire');
        if ($anneeUniversitaire !== 'courante' && (!ctype_digit((string) $anneeUniversitaire) || (int) $anneeUniversitaire < 1)) {
            return new JsonResponse(['message' => 'Année universitaire invalide.'], Response::HTTP_BAD_REQUEST);
        }
        $query = $this->semestreRepository->createQueryBuilder('s')
            ->innerJoin('s.annee', 'sa')
            ->innerJoin('sa.pn', 'pn')
            ->innerJoin('pn.diplome', 'd')
            ->innerJoin('d.departement', 'dep')
            ->innerJoin('pn.anneeUniversitaire', 'au')
            ->orderBy('s.ordreLmd', 'ASC')
            ->addOrderBy('s.libelle', 'ASC');
        $this->restreindreAuPerimetre($query, 'dep', $departement, $etablissement);
        if ($anneeUniversitaire === 'courante') $query->andWhere('au.actif = true');
        else $query->andWhere('au.id = :anneeUniversitaire')->setParameter('anneeUniversitaire', (int) $anneeUniversitaire);
        $semestresAnnee = $query->getQuery()->getResult();

        $semestres = [];
        $groupes = [];
        $groupeIdsMap = [];
        $etudiants = [];
        $etudiantIdsMap = [];

        foreach ($semestresAnnee as $s) {
            $semestres[] = [
                'id' => $s->getId(),
                'libelle' => $s->getLibelle(),
                'code' => $s->getCodeElement() ?: ('S' . $s->getOrdreLmd()),
                'ordreLmd' => $s->getOrdreLmd(),
            ];

            // Groupes rattachés aux semestres de l’année
            foreach ($s->getGroupes() as $g) {
                $gId = $g->getId();
                $typeStr = $g->getType()->value ?? (string) $g->getType();
                if (!isset($groupeIdsMap[$gId])) {
                    $groupeIdsMap[$gId] = [
                        'id' => $gId,
                        'libelle' => $g->getLibelle(),
                        'type' => $typeStr,
                        'semestres' => [$s->getLibelle()],
                        'semestreIds' => [$s->getId()],
                    ];
                } else {
                    if (!in_array($s->getLibelle(), $groupeIdsMap[$gId]['semestres'], true)) {
                        $groupeIdsMap[$gId]['semestres'][] = $s->getLibelle();
                        $groupeIdsMap[$gId]['semestreIds'][] = $s->getId();
                    }
                }
            }

            // Étudiants inscrits dans ces semestres
            foreach ($s->getScolariteSemestre() as $scolSem) {
                $etudiant = $scolSem->getScolarite()?->getEtudiant();
                if ($etudiant && !isset($etudiantIdsMap[$etudiant->getId()])) {
                    $etudiantIdsMap[$etudiant->getId()] = true;
                    $etudiants[] = [
                        'id' => $etudiant->getId(),
                        'nom' => $etudiant->getNom(),
                        'prenom' => $etudiant->getPrenom(),
                        'display' => sprintf('%s %s', $etudiant->getPrenom(), $etudiant->getNom()),
                        'email' => $etudiant->getMailUniv(),
                        'numeroEtudiant' => $etudiant->getNumEtudiant(),
                        'semestre' => $s->getLibelle(),
                    ];
                }
            }
        }

        $groupes = array_values($groupeIdsMap);
        usort($groupes, function ($a, $b) {
            $priority = ['CM' => 1, 'TD' => 2, 'TP' => 3];
            $pA = $priority[$a['type']] ?? 4;
            $pB = $priority[$b['type']] ?? 4;
            if ($pA !== $pB) {
                return $pA <=> $pB;
            }
            return strnatcasecmp((string) $a['libelle'], (string) $b['libelle']);
        });

        // Compléter avec les étudiants ayant une scolarité active dans le même périmètre
        $scolarites = $this->em->getRepository(\App\Entity\Etudiant\EtudiantScolarite::class)->createQueryBuilder('sc')
            ->innerJoin('sc.departement', 'dep')
            ->andWhere('sc.actif = true');
        $this->restreindreAuPerimetre($scolarites, 'dep', $departement, $etablissement);
        $scols = $scolarites->getQuery()->getResult();
        foreach ($scols as $sc) {
            $etudiant = $sc->getEtudiant();
            if ($etudiant && !isset($etudiantIdsMap[$etudiant->getId()])) {
                $etudiantIdsMap[$etudiant->getId()] = true;
                $etudiants[] = [
                    'id' => $etudiant->getId(),
                    'nom' => $etudiant->getNom(),
                    'prenom' => $etudiant->getPrenom(),
                    'display' => sprintf('%s %s', $etudiant->getPrenom(), $etudiant->getNom()),
                    'email' => $etudiant->getMailUniv(),
                    'numeroEtudiant' => $etudiant->getNumEtudiant(),
                    'semestre' => null,
                ];
            }
        }

        usort($etudiants, function ($a, $b) {
            $c = strcasecmp((string) $a['nom'], (string) $b['nom']);
            return 0 !== $c ? $c : strcasecmp((string) $a['prenom'], (string) $b['prenom']);
        });

        // 2. Enseignants et personnels du même périmètre
        $enseignants = [];
        $personnels = [];
        foreach ($this->personnelsDuPerimetre($departement, $etablissement) as ['personnel' => $p, 'permissions' => $permissions]) {
            $statutVal = $p->getStatut()?->value;
            // Enseignant = rôle calculé ROLE_TEACHER (catégorie ou activité d'enseignement), jamais déduit d'un rôle attribué.
            $isTeacher = $this->estEnseignant($p);
            $isVacataire = $this->isVacataireStatut($statutVal);
            $statutLibelle = $p->getStatut()?->getLibelle() ?? $statutVal ?? 'Personnel';

            $personnelData = [
                'id' => $p->getId(),
                'nom' => $p->getNom(),
                'prenom' => $p->getPrenom(),
                'display' => sprintf('%s %s', $p->getPrenom(), $p->getNom()),
                'email' => $p->getMailUniv(),
                'statut' => $statutVal,
                'statutLibelle' => $statutLibelle,
                'isEnseignant' => $isTeacher,
                'isVacataire' => $isVacataire,
                'categorie' => $isVacataire ? 'VACATAIRE' : 'PERMANENT',
            ];

            $personnels[] = $personnelData;

            if ($isTeacher) {
                $enseignants[] = $personnelData;
            }
        }

        $sortPersonnels = function ($a, $b) {
            $c = strcasecmp((string) $a['nom'], (string) $b['nom']);
            return 0 !== $c ? $c : strcasecmp((string) $a['prenom'], (string) $b['prenom']);
        };
        usort($enseignants, $sortPersonnels);
        usort($personnels, $sortPersonnels);

        return new JsonResponse([
            'departement' => [
                'id' => $departement?->getId(),
                'libelle' => $departement?->getLibelle(),
            ],
            'semestres' => $semestres,
            'groupes' => $groupes,
            'etudiants' => $etudiants,
            'enseignants' => $enseignants,
            'personnels' => $personnels,
        ]);
    }

    /**
     * Envoi d'un nouveau message (Réservé Personnel : les étudiants ne peuvent que recevoir).
     */
    #[Route('', name: 'api_messages_create', methods: ['POST'])]
    public function sendMessage(Request $request): JsonResponse
    {
        $user = $this->getCurrentUser();
        if (!$user instanceof Personnel) {
            return new JsonResponse([
                'message' => 'Seuls les personnels et enseignants sont autorisés à rédiger des messages.'
            ], Response::HTTP_FORBIDDEN);
        }

        $payload = [];
        if (str_starts_with((string) $request->headers->get('content-type', ''), 'multipart/form-data')) {
            $payload = $request->request->all();
            if (isset($payload['payload']) && is_string($payload['payload'])) {
                $decoded = json_decode($payload['payload'], true);
                if (is_array($decoded)) {
                    $payload = array_merge($payload, $decoded);
                }
            } else {
                foreach (['semestreIds', 'groupeIds', 'etudiantIds', 'enseignantIds', 'copiePersonnelIds'] as $arrKey) {
                    if (isset($payload[$arrKey]) && is_string($payload[$arrKey])) {
                        $decoded = json_decode($payload[$arrKey], true);
                        if (is_array($decoded)) {
                            $payload[$arrKey] = $decoded;
                        }
                    }
                }
            }
        } else {
            $payload = json_decode($request->getContent(), true) ?: [];
        }

        $sujet = trim((string) ($payload['sujet'] ?? ''));
        $contenu = trim((string) ($payload['contenu'] ?? ''));
        $destinataireType = (string) ($payload['destinataireType'] ?? $payload['typeCible'] ?? 'SEMESTRES');
        $prioritaire = (bool) ($payload['prioritaire'] ?? false);
        $copieEmail = (bool) ($payload['copieEmail'] ?? false);

        if (empty($sujet) || empty($contenu)) {
            return new JsonResponse(['message' => 'Le sujet et le contenu sont requis.'], Response::HTTP_BAD_REQUEST);
        }

        $departement = $this->permissions->getActiveDepartment($user);

        /** @var Etudiant[] $primaryEtudiants */
        $primaryEtudiants = [];
        $primaryEtudiantIds = [];

        /** @var Personnel[] $primaryPersonnels */
        $primaryPersonnels = [];
        $primaryPersonnelIds = [];

        $cibleLibelle = '';
        // Sélection retenue (après contrôle du périmètre), reprise à la duplication.
        $ciblage = ['semestreIds' => [], 'groupeIds' => [], 'etudiantIds' => [], 'enseignantIds' => [], 'enseignantsType' => null, 'copiePersonnelIds' => []];

        // 1. Résolution des destinataires principaux
        if (in_array($destinataireType, ['SEMESTRES', 'PROMO'], true)) {
            $semestreIds = (array) ($payload['semestreIds'] ?? (!empty($payload['semestreId']) ? [$payload['semestreId']] : []));
            $semestreIds = array_map('intval', array_filter($semestreIds));
            $nomsSemestres = [];

            if (!empty($semestreIds)) {
                $semestres = array_filter($this->semestreRepository->findBy(['id' => $semestreIds]), fn (StructureSemestre $s): bool => $this->dansPerimetre($s->getDepartement(), $departement));
                foreach ($semestres as $semestre) {
                    $ciblage['semestreIds'][] = $semestre->getId();
                    $nomsSemestres[] = $semestre->getLibelle();
                    foreach ($semestre->getScolariteSemestre() as $scol) {
                        $etudiant = $scol->getScolarite()?->getEtudiant();
                        if ($etudiant && !isset($primaryEtudiantIds[$etudiant->getId()])) {
                            $primaryEtudiantIds[$etudiant->getId()] = true;
                            $primaryEtudiants[] = $etudiant;
                        }
                    }
                    foreach ($semestre->getGroupes() as $g) {
                        foreach ($g->getScolariteSemestres() as $scolSem) {
                            $etudiant = $scolSem->getScolarite()?->getEtudiant();
                            if ($etudiant && !isset($primaryEtudiantIds[$etudiant->getId()])) {
                                $primaryEtudiantIds[$etudiant->getId()] = true;
                                $primaryEtudiants[] = $etudiant;
                            }
                        }
                        foreach ($g->getEtudiants() as $etudiant) {
                            if ($etudiant && !isset($primaryEtudiantIds[$etudiant->getId()])) {
                                $primaryEtudiantIds[$etudiant->getId()] = true;
                                $primaryEtudiants[] = $etudiant;
                            }
                        }
                    }
                }
            }
            $cibleLibelle = 'Semestre(s) ' . implode(', ', $nomsSemestres);
        } elseif (in_array($destinataireType, ['GROUPES', 'GROUPE'], true)) {
            $groupeIds = (array) ($payload['groupeIds'] ?? (!empty($payload['groupeId']) ? [$payload['groupeId']] : []));
            $groupeIds = array_map('intval', array_filter($groupeIds));
            $nomsGroupes = [];

            if (!empty($groupeIds)) {
                $groupes = array_filter($this->groupeRepository->findBy(['id' => $groupeIds]), fn (StructureGroupe $g): bool => $g->getSemestres()->exists(fn ($k, StructureSemestre $s): bool => $this->dansPerimetre($s->getDepartement(), $departement)));
                foreach ($groupes as $groupe) {
                    $ciblage['groupeIds'][] = $groupe->getId();
                    // Un même nom de groupe existe dans plusieurs semestres : le libellé les précise.
                    $semestresDuGroupe = $groupe->getSemestres()
                        ->filter(fn (StructureSemestre $s): bool => $this->dansPerimetre($s->getDepartement(), $departement))
                        ->map(fn (StructureSemestre $s): ?string => $s->getLibelle());
                    $nomsGroupes[] = sprintf('%s (%s)', $groupe->getLibelle(), implode(', ', $semestresDuGroupe->toArray()));
                    foreach ($groupe->getScolariteSemestres() as $scolSem) {
                        $etudiant = $scolSem->getScolarite()?->getEtudiant();
                        if ($etudiant && !isset($primaryEtudiantIds[$etudiant->getId()])) {
                            $primaryEtudiantIds[$etudiant->getId()] = true;
                            $primaryEtudiants[] = $etudiant;
                        }
                    }
                    foreach ($groupe->getEtudiants() as $etudiant) {
                        if ($etudiant && !isset($primaryEtudiantIds[$etudiant->getId()])) {
                            $primaryEtudiantIds[$etudiant->getId()] = true;
                            $primaryEtudiants[] = $etudiant;
                        }
                    }
                }
            }
            $cibleLibelle = 'Groupe(s) ' . implode(', ', $nomsGroupes);
        } elseif (in_array($destinataireType, ['ETUDIANTS', 'INDIVIDUEL'], true)) {
            $etudiantIds = array_map('intval', (array) ($payload['etudiantIds'] ?? []));
            if (!empty($etudiantIds)) {
                $primaryEtudiants = array_values(array_filter($this->etudiantRepository->findBy(['id' => $etudiantIds]), fn (Etudiant $e): bool => $e->getScolarites()->exists(fn ($k, $sc): bool => $this->dansPerimetre($sc->getDepartement(), $departement))));
                foreach ($primaryEtudiants as $et) {
                    $primaryEtudiantIds[$et->getId()] = true;
                }
                $ciblage['etudiantIds'] = array_keys($primaryEtudiantIds);
            }
            $count = count($primaryEtudiants);
            if ($count === 1) {
                $cibleLibelle = sprintf('%s %s', $primaryEtudiants[0]->getPrenom(), $primaryEtudiants[0]->getNom());
            } elseif ($count <= 3) {
                $names = array_map(fn (Etudiant $e) => sprintf('%s %s', $e->getPrenom(), $e->getNom()), $primaryEtudiants);
                $cibleLibelle = implode(', ', $names);
            } else {
                $cibleLibelle = sprintf('%d étudiants', $count);
            }
        } elseif ($destinataireType === 'ENSEIGNANTS') {
            $enseignantsType = (string) ($payload['enseignantsType'] ?? 'ALL'); // ALL, PERMANENT, VACATAIRE, NOMINATIF
            $deptTeachers = [];
            foreach ($this->personnelsDuPerimetre($departement, $departement?->getEtablissement() ?? $this->contexte->courant()) as ['personnel' => $p, 'permissions' => $permissions]) {
                if ($this->estEnseignant($p)) {
                    $deptTeachers[$p->getId()] = $p;
                }
            }

            if ($enseignantsType === 'ALL') {
                $primaryPersonnels = array_values($deptTeachers);
                $cibleLibelle = 'Tous les enseignants';
            } elseif ($enseignantsType === 'PERMANENT') {
                foreach ($deptTeachers as $p) {
                    if (!$this->isVacataireStatut($p->getStatut()?->value)) {
                        $primaryPersonnels[] = $p;
                    }
                }
                $cibleLibelle = 'Enseignants permanents';
            } elseif ($enseignantsType === 'VACATAIRE') {
                foreach ($deptTeachers as $p) {
                    if ($this->isVacataireStatut($p->getStatut()?->value)) {
                        $primaryPersonnels[] = $p;
                    }
                }
                $cibleLibelle = 'Enseignants vacataires';
            } elseif ($enseignantsType === 'NOMINATIF') {
                $teacherIds = array_map('intval', (array) ($payload['enseignantIds'] ?? []));
                foreach ($teacherIds as $tId) {
                    if (isset($deptTeachers[$tId])) {
                        $primaryPersonnels[] = $deptTeachers[$tId];
                    }
                }
                $count = count($primaryPersonnels);
                if ($count <= 2 && $count > 0) {
                    $names = array_map(fn (Personnel $p) => sprintf('%s %s', $p->getPrenom(), $p->getNom()), $primaryPersonnels);
                    $cibleLibelle = implode(', ', $names);
                } else {
                    $cibleLibelle = sprintf('%d enseignant(s)', $count);
                }
            }
            foreach ($primaryPersonnels as $p) {
                $primaryPersonnelIds[$p->getId()] = true;
            }
            $ciblage['enseignantsType'] = $enseignantsType;
            if ($enseignantsType === 'NOMINATIF') {
                $ciblage['enseignantIds'] = array_keys($primaryPersonnelIds);
            }
        }

        if (empty($cibleLibelle)) {
            $cibleLibelle = (string) ($payload['cibleLibelle'] ?? $destinataireType);
        }

        $message = new Message();
        $message->setSujet($sujet);
        $message->setContenu($contenu);
        $message->setExpediteur($user);
        $message->setTypeCible($destinataireType);
        // Colonne limitée à 255 caractères : une longue liste de groupes est abrégée.
        $message->setCibleLibelle(mb_strlen($cibleLibelle) > 255 ? mb_substr($cibleLibelle, 0, 254).'…' : $cibleLibelle);
        $message->setPrioritaire($prioritaire);
        $message->setCopieEmail($copieEmail);
        $message->setDepartement($departement);
        $message->setAnneeUniversitaire($this->anneeDeRedaction($request, $payload));

        // Ajout des destinataires principaux ($isCopie = false)
        foreach ($primaryEtudiants as $etudiant) {
            $dest = new MessageDestinataire();
            $dest->setEtudiant($etudiant);
            $dest->setIsCopie(false);
            $message->addDestinataire($dest);
        }

        foreach ($primaryPersonnels as $personnel) {
            $dest = new MessageDestinataire();
            $dest->setPersonnel($personnel);
            $dest->setIsCopie(false);
            $message->addDestinataire($dest);
        }

        // 2. Destinataires en copie (CC) : membres du personnel toutes catégories
        $copiePersonnelIds = array_map('intval', (array) ($payload['copiePersonnelIds'] ?? []));
        $copiePersonnelIds = array_unique($copiePersonnelIds);

        // Seuls les personnels du même périmètre que les destinataires principaux peuvent être mis en copie.
        $copiables = [];
        if ($copiePersonnelIds !== []) {
            foreach ($this->personnelsDuPerimetre($departement, $departement?->getEtablissement() ?? $this->contexte->courant()) as ['personnel' => $p]) {
                $copiables[$p->getId()] = $p;
            }
        }
        foreach ($copiePersonnelIds as $pId) {
            // Éviter d'ajouter en copie un personnel déjà destinataire principal
            if (isset($primaryPersonnelIds[$pId]) || !isset($copiables[$pId])) {
                continue;
            }
            $dest = new MessageDestinataire();
            $dest->setPersonnel($copiables[$pId]);
            $dest->setIsCopie(true);
            $message->addDestinataire($dest);
            $ciblage['copiePersonnelIds'][] = $pId;
        }
        $message->setCiblage($ciblage);

        if ($message->getDestinataires()->isEmpty()) {
            return new JsonResponse(['message' => 'Aucun destinataire sélectionné ou trouvé.'], Response::HTTP_BAD_REQUEST);
        }

        // Traitement des pièces jointes envoyées en multipart
        $uploadedFiles = $request->files->get('files') ?? $request->files->get('piecesJointes') ?? [];
        if ($uploadedFiles instanceof UploadedFile) {
            $uploadedFiles = [$uploadedFiles];
        } elseif (!is_array($uploadedFiles)) {
            $uploadedFiles = [];
        }

        // Tout le lot est vérifié avant le premier enregistrement.
        if (\count($uploadedFiles) > self::PIECES_JOINTES_MAX) {
            return new JsonResponse(['message' => sprintf('%d pièces jointes au maximum. %s', self::PIECES_JOINTES_MAX, StockageFichiers::CONSEIL)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $uploadedFiles = array_values(array_filter($uploadedFiles, static fn ($f): bool => $f instanceof UploadedFile));
        try {
            array_map($this->fichiers->verifier(...), $uploadedFiles);
        } catch (FichierRefuseException $e) {
            return new JsonResponse(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        foreach ($uploadedFiles as $file) {
            $depot = $this->fichiers->enregistrer($file, 'messages');
            $message->addPieceJointe((new MessagePieceJointe())
                ->setNomOriginal($depot['nom'])
                ->setFichier($depot['chemin'])
                ->setTaille($depot['taille'])
                ->setMimeType($depot['mimeType']));
        }

        // Les e-mails partent ensuite, hors de la requête (app:message:envoyer-emails).
        if ($copieEmail) {
            foreach ($message->getDestinataires() as $dest) {
                $dest->setEmailAEnvoyer(true);
            }
        }

        $this->em->persist($message);
        $this->em->flush();

        return new JsonResponse([
            'success' => true,
            'messageId' => $message->getId(),
            'destinatairesCount' => $message->getDestinataires()->count(),
            'piecesJointesCount' => $message->getPiecesJointes()->count(),
        ], Response::HTTP_CREATED);
    }

    /** Année de travail au moment de l'envoi (sélection du client), à défaut l'année active. */
    private function anneeDeRedaction(Request $request, array $payload): ?StructureAnneeUniversitaire
    {
        $id = (string) ($payload['anneeUniversitaire'] ?? $request->headers->get('X-Annee-Universitaire', ''));
        $annees = $this->em->getRepository(StructureAnneeUniversitaire::class);

        return (ctype_digit($id) ? $annees->find((int) $id) : null) ?? $annees->findOneBy(['actif' => true]);
    }

    /**
     * Sélection d'origine du message. Les messages antérieurs à sa mémorisation sont repris nominativement.
     *
     * @return array<string, mixed>
     */
    private function ciblage(Message $message): array
    {
        if ($message->getCiblage() !== null) {
            return ['typeCible' => $message->getTypeCible(), ...$message->getCiblage()];
        }

        $etudiants = $personnels = $copies = [];
        foreach ($message->getDestinataires() as $dest) {
            if ($dest->isCopie()) {
                $copies[] = $dest->getPersonnel()?->getId();
            } elseif ($dest->getEtudiant() !== null) {
                $etudiants[] = $dest->getEtudiant()->getId();
            } else {
                $personnels[] = $dest->getPersonnel()?->getId();
            }
        }
        $enseignants = $personnels !== [] && $etudiants === [];

        return [
            'typeCible' => $enseignants ? 'ENSEIGNANTS' : 'ETUDIANTS',
            'semestreIds' => [],
            'groupeIds' => [],
            'etudiantIds' => $etudiants,
            'enseignantIds' => $personnels,
            'enseignantsType' => $enseignants ? 'NOMINATIF' : null,
            'copiePersonnelIds' => array_values(array_filter($copies)),
        ];
    }

    private function estEnseignant(Personnel $personnel): bool
    {
        return in_array('ROLE_TEACHER', $this->permissions->getRolesCalcules($personnel), true);
    }


    private function isVacataireStatut(?string $statut): bool
    {
        if (null === $statut) {
            return false;
        }

        return in_array(mb_strtoupper(trim($statut)), self::VACATAIRES_STATUTS, true);
    }

    /** Département actif ou, à défaut, établissement sélectionné : seul périmètre de destinataires autorisé. */
    private function restreindreAuPerimetre(\Doctrine\ORM\QueryBuilder $qb, string $alias, ?StructureDepartement $departement, \App\Entity\Etablissement $etablissement): void
    {
        if ($departement !== null) {
            $qb->andWhere($alias.' = :perimetreDepartement')->setParameter('perimetreDepartement', $departement);
        } else {
            $qb->andWhere($alias.'.etablissement = :perimetreEtablissement')->setParameter('perimetreEtablissement', $etablissement);
        }
    }

    private function dansPerimetre(?StructureDepartement $cible, ?StructureDepartement $departement): bool
    {
        if ($cible === null) {
            return false;
        }
        if ($departement !== null) {
            return $cible->getId() === $departement->getId();
        }
        $etablissement = $this->contexte->courant();

        return $etablissement !== null && $cible->getEtablissement()?->getId() === $etablissement->getId();
    }

    /**
     * Personnels du département actif (habilitations départementales) ou, sans département, de l’établissement
     * sélectionné (rattachement direct ou départemental dans cet établissement).
     *
     * @return list<array{personnel: Personnel, permissions: list<string>}>
     */
    private function personnelsDuPerimetre(?StructureDepartement $departement, ?\App\Entity\Etablissement $etablissement): array
    {
        $resultat = [];
        if ($departement !== null) {
            foreach ($this->em->getRepository(StructureDepartementPersonnel::class)->findBy(['departement' => $departement]) as $dp) {
                $p = $dp->getPersonnel();
                if ($p === null) {
                    continue;
                }
                $resultat[$p->getId()] ??= ['personnel' => $p, 'permissions' => []];
                $resultat[$p->getId()]['permissions'] = array_values(array_unique([...$resultat[$p->getId()]['permissions'], ...$dp->getPermissions()]));
            }

            return array_values($resultat);
        }
        if ($etablissement === null) {
            return [];
        }
        $personnels = $this->personnelRepository->createQueryBuilder('p')
            ->leftJoin('p.etablissementsPersonnel', 'pe')
            ->leftJoin('p.departementsPersonnel', 'dp')
            ->leftJoin('dp.departement', 'dep')
            ->andWhere('pe.etablissement = :etablissement OR dep.etablissement = :etablissement')
            ->setParameter('etablissement', $etablissement)
            ->distinct()
            ->orderBy('p.nom', 'ASC')
            ->getQuery()->getResult();
        foreach ($personnels as $p) {
            $permissions = [];
            foreach ($p->getDepartementsPersonnel() as $dp) {
                if ($dp->getDepartement()?->getEtablissement()?->getId() === $etablissement->getId()) {
                    $permissions = [...$permissions, ...$dp->getPermissions()];
                }
            }
            $resultat[] = ['personnel' => $p, 'permissions' => array_values(array_unique($permissions))];
        }

        return $resultat;
    }

    private function getCurrentUser(): Personnel|Etudiant|null
    {
        $user = $this->getUser();

        return ($user instanceof Personnel || $user instanceof Etudiant) ? $user : null;
    }
}

