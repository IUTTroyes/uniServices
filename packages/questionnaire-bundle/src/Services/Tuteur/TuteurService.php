<?php

namespace QuestionnaireBundle\Services\Tuteur;

use App\Entity\Structure\StructureSemestre;
use Doctrine\ORM\EntityManagerInterface;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireAnswer;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireInvitation;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSectionInstance;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireTuteurAcces;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireTuteurSujet;
use QuestionnaireBundle\Services\QuestionnaireMailer;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Enquêtes aux tuteurs d'entreprise (toujours nominatives) : import des couples tuteur/étudiant d'un semestre, une
 * invitation par couple, et un seul e-mail par tuteur vers la page qui liste ses étudiants.
 */
class TuteurService
{
    public const COLONNES = ['tuteur_email', 'tuteur_nom', 'tuteur_prenom', 'etudiant_nom', 'etudiant_prenom', 'entreprise'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly QuestionnaireMailer $mailer,
    ) {
    }

    /** @return list<QuestionnaireTuteurSujet> */
    public function sujets(Questionnaire $q): array
    {
        return $this->em->getRepository(QuestionnaireTuteurSujet::class)->findBy(['questionnaire' => $q], ['tuteurNom' => 'ASC', 'etudiantNom' => 'ASC']);
    }

    /**
     * Importe un CSV (séparateur « ; » ou « , », première ligne = noms des colonnes), tout ou rien.
     * Brouillon : la liste est remplacée. Questionnaire publié : seuls les nouveaux couples sont ajoutés et invités.
     *
     * @return array{ajoutes:int, ignores:int, emails:int}
     */
    public function importer(Questionnaire $q, StructureSemestre $semestre, string $csv): array
    {
        if ($q->estAnonyme()) {
            throw new ConflictHttpException('Une enquête aux tuteurs est nominative : désactivez l\'anonymat du questionnaire.');
        }
        if ($q->isEstModele() || (!$q->estBrouillon() && (!$q->isPublished() || ($q->getClosingDate() !== null && $q->getClosingDate() < new \DateTime())))) {
            throw new ConflictHttpException('L\'import n\'est possible que sur un brouillon ou un questionnaire ouvert.');
        }
        $lignes = self::lire($csv);

        $existants = $this->sujets($q);
        foreach ($existants as $sujet) {
            if (!$q->estBrouillon() && $sujet->getSemestre()->getId() !== $semestre->getId()) {
                throw new ConflictHttpException('Ce questionnaire concerne un autre semestre : un questionnaire par semestre.');
            }
        }
        $deja = [];
        if ($q->estBrouillon()) {
            array_map($this->em->remove(...), $existants);
            $this->em->flush();
        } else {
            foreach ($existants as $sujet) {
                $deja[self::cle($sujet->getTuteurEmail(), $sujet->getEtudiant())] = true;
            }
        }

        $ajoutes = [];
        foreach ($lignes as $l) {
            $cle = self::cle($l['tuteur_email'], trim($l['etudiant_prenom'].' '.$l['etudiant_nom']));
            if (isset($deja[$cle])) {
                continue;
            }
            $deja[$cle] = true;
            $sujet = new QuestionnaireTuteurSujet($q, $semestre, $l['tuteur_email'], $l['tuteur_nom'], $l['tuteur_prenom'], $l['etudiant_nom'], $l['etudiant_prenom'], $l['entreprise'] ?: null);
            $this->em->persist($sujet);
            $ajoutes[] = $sujet;
        }
        $this->em->flush();

        $emails = 0;
        if (!$q->estBrouillon()) {
            $invitations = $this->creerInvitations($q);
            $this->em->flush();
            $emails = \count(array_filter($this->envoyer($invitations)));
        }

        return ['ajoutes' => \count($ajoutes), 'ignores' => \count($lignes) - \count($ajoutes), 'emails' => $emails];
    }

    /**
     * @return list<array<string, string>>
     */
    public static function lire(string $csv): array
    {
        $lignes = preg_split('/\R/u', trim(preg_replace('/^\x{FEFF}/u', '', $csv) ?? '')) ?: [];
        $entete = (string) array_shift($lignes);
        $separateur = substr_count($entete, ';') >= substr_count($entete, ',') ? ';' : ',';
        $colonnes = array_map(static fn ($c) => mb_strtolower(trim((string) $c)), str_getcsv($entete, $separateur, '"', ''));
        $manquantes = array_diff(\array_slice(self::COLONNES, 0, 5), $colonnes);
        if ($manquantes !== []) {
            throw new UnprocessableEntityHttpException('Colonnes manquantes : '.implode(', ', $manquantes).'.');
        }

        $resultat = [];
        $erreurs = [];
        foreach ($lignes as $i => $ligne) {
            if (trim($ligne, " \t;,") === '') {
                continue;
            }
            $valeurs = str_getcsv($ligne, $separateur, '"', '');
            $l = [];
            foreach (self::COLONNES as $colonne) {
                $position = array_search($colonne, $colonnes, true);
                $l[$colonne] = $position === false ? '' : mb_substr(trim((string) ($valeurs[$position] ?? '')), 0, $colonne === 'tuteur_email' || $colonne === 'entreprise' ? 180 : 100);
            }
            $l['tuteur_email'] = mb_strtolower($l['tuteur_email']);
            if (!filter_var($l['tuteur_email'], \FILTER_VALIDATE_EMAIL)) {
                $erreurs[] = sprintf('ligne %d : adresse du tuteur invalide', $i + 2);
            } elseif ($l['tuteur_nom'] === '' || $l['etudiant_nom'] === '' || $l['etudiant_prenom'] === '') {
                $erreurs[] = sprintf('ligne %d : nom du tuteur ou de l\'étudiant manquant', $i + 2);
            }
            $resultat[] = $l;
        }
        if ($erreurs !== []) {
            throw new UnprocessableEntityHttpException('Import refusé — '.implode(' ; ', \array_slice($erreurs, 0, 10)).'.');
        }
        if ($resultat === []) {
            throw new UnprocessableEntityHttpException('Le fichier ne contient aucun couple.');
        }

        return $resultat;
    }

    /**
     * Une invitation par couple qui n'en a pas encore (l'appelant enregistre).
     *
     * @return list<QuestionnaireInvitation>
     */
    public function creerInvitations(Questionnaire $q): array
    {
        $invitations = [];
        foreach ($this->sujets($q) as $sujet) {
            if ($sujet->getInvitation() !== null) {
                continue;
            }
            $invitation = new QuestionnaireInvitation($q, bin2hex(random_bytes(32)), $sujet->getTuteurEmail());
            $q->addQuestionnaireInvitation($invitation);
            $sujet->setInvitation($invitation);
            $this->em->persist($invitation);
            $invitations[] = $invitation;
        }

        return $invitations;
    }

    public function sujetDe(QuestionnaireInvitation $invitation): ?QuestionnaireTuteurSujet
    {
        return $invitation->getId() === null ? null : $this->em->getRepository(QuestionnaireTuteurSujet::class)->findOneBy(['invitation' => $invitation]);
    }

    /**
     * Sépare les invitations aux tuteurs (e-mail groupé) des autres (envoi habituel).
     *
     * @param list<QuestionnaireInvitation> $invitations
     * @return array{0: list<QuestionnaireInvitation>, 1: list<QuestionnaireInvitation>} [tuteurs, autres]
     */
    public function separer(array $invitations): array
    {
        if ($invitations === []) {
            return [[], []];
        }
        $ids = [];
        foreach ($this->em->getRepository(QuestionnaireTuteurSujet::class)->findBy(['invitation' => $invitations]) as $sujet) {
            $ids[$sujet->getInvitation()->getId()] = true;
        }
        $tuteurs = $autres = [];
        foreach ($invitations as $invitation) {
            if (isset($ids[$invitation->getId()])) {
                $tuteurs[] = $invitation;
            } else {
                $autres[] = $invitation;
            }
        }

        return [$tuteurs, $autres];
    }

    /**
     * Un e-mail par tuteur et par questionnaire, nommant les étudiants concernés.
     *
     * @param list<QuestionnaireInvitation> $invitations
     * @return array<int, bool> identifiant d'invitation => e-mail parti
     */
    public function envoyer(array $invitations, bool $relance = false, ?string $objet = null, ?string $message = null): array
    {
        $groupes = [];
        foreach ($invitations as $invitation) {
            if (($sujet = $this->sujetDe($invitation)) !== null) {
                $groupes[$sujet->getQuestionnaire()->getId().'|'.$sujet->getTuteurEmail()][] = $sujet;
            }
        }

        $envois = [];
        foreach ($groupes as $sujets) {
            $acces = $this->acces($sujets[0]->getTuteurEmail());
            $this->em->flush();
            $parti = $this->mailer->tuteur($sujets, $acces, $relance, $objet, $message);
            foreach ($sujets as $sujet) {
                $envois[$sujet->getInvitation()->getId()] = $parti;
            }
        }

        return $envois;
    }

    private function acces(string $email): QuestionnaireTuteurAcces
    {
        $acces = $this->em->getRepository(QuestionnaireTuteurAcces::class)->findOneBy(['email' => $email]);
        if ($acces === null) {
            $acces = new QuestionnaireTuteurAcces($email);
            $this->em->persist($acces);
        } else {
            $acces->prolonger();
        }

        return $acces;
    }

    /**
     * Réponses du même tuteur, pour la même section, dans son dernier envoi sur ce questionnaire (donc le même
     * semestre) : proposées pour l'étudiant suivant, modifiables avant envoi.
     *
     * @return array<int, mixed> identifiant de question => valeur
     */
    public function reponsesPrecedentes(QuestionnaireInvitation $invitation, QuestionnaireSectionInstance $section): array
    {
        $sujet = $this->sujetDe($invitation);
        if ($sujet === null || $invitation->isSubmitted()) {
            return [];
        }

        $derniere = null;
        foreach ($this->em->getRepository(QuestionnaireTuteurSujet::class)->findBy(['questionnaire' => $sujet->getQuestionnaire(), 'tuteurEmail' => $sujet->getTuteurEmail()]) as $autre) {
            $precedente = $autre->getInvitation();
            if ($precedente !== null && $precedente !== $invitation && $precedente->isSubmitted()
                && ($derniere === null || $precedente->getSubmittedAt() > $derniere->getSubmittedAt())) {
                $derniere = $precedente;
            }
        }
        if ($derniere === null) {
            return [];
        }

        $valeurs = [];
        foreach ($this->em->getRepository(QuestionnaireAnswer::class)->findBy(['invitation' => $derniere, 'section' => $section]) as $reponse) {
            $valeurs[$reponse->getQuestion()?->getId()] = $reponse->getValue();
        }

        return $valeurs;
    }

    /** Purge RGPD : les couples d'un questionnaire, puis les liens des tuteurs qui n'en ont plus aucun. */
    public function purger(Questionnaire $q): void
    {
        $sujets = $this->sujets($q);
        array_map($this->em->remove(...), $sujets);
        $this->em->flush();
        foreach (array_unique(array_map(static fn ($s) => $s->getTuteurEmail(), $sujets)) as $email) {
            if ($this->em->getRepository(QuestionnaireTuteurSujet::class)->count(['tuteurEmail' => $email]) === 0
                && ($acces = $this->em->getRepository(QuestionnaireTuteurAcces::class)->findOneBy(['email' => $email]))) {
                $this->em->remove($acces);
            }
        }
    }

    private static function cle(string $email, string $etudiant): string
    {
        return mb_strtolower($email.'|'.$etudiant);
    }
}
