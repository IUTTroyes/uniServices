<?php

namespace FinanceBundle\Workflow;

use App\Entity\Users\Personnel;
use FinanceBundle\Entity\FinanceBonCommande;
use FinanceBundle\Entity\FinanceReception;
use FinanceBundle\Entity\FinanceReceptionDocument;
use FinanceBundle\Enum\ActionWorkflowEnum as Action;
use FinanceBundle\Enum\AvisDirecteurEnum;
use FinanceBundle\Enum\StatutCommandeEnum as Statut;
use FinanceBundle\Enum\TypeReceptionEnum;
use FinanceBundle\Security\FinanceAccess;

/**
 * Circuit d'une demande d'achat, entièrement côté serveur : qui peut faire quelle action depuis quel statut, et quels
 * champs chacun peut modifier à chaque étape. Le serveur fixe statuts, dates et signataires.
 *
 *  BROUILLON ─soumettre→ SOUMIS ─avis favorable→ VERIFICATION_FINANCIERE ─vérifier→ VISA_ENGAGEMENT ─viser→
 *  COMMANDE_VALIDEE ─transmettre→ COMMANDE_TRANSMISE ─constater→ SERVICE_FAIT_CONSTATE ─certifier→
 *  SERVICE_FAIT_CERTIFIE ─facture→ FACTURE_RECUE ─payer→ PAYE ─clôturer→ CLOTURE
 *  Demande de précisions → BROUILLON ; avis défavorable ou rejet → REJETE ─rouvrir→ BROUILLON ;
 *  facture rejetée → SERVICE_FAIT_CERTIFIE.
 */
class FinanceWorkflow
{
    /** Champs de la demande proprement dite (étape 1). */
    public const CHAMPS_DEMANDE = ['prestation', 'objetDemande', 'montantHt', 'montantTtc', 'tauxTva', 'noteExplicative', 'centreFinancier', 'fournisseur', 'fournisseurPropose', 'responsable'];
    /** Champs de la vérification et du suivi SIFAC (service financier). */
    public const CHAMPS_SIFAC = ['centreFinancier', 'fournisseur', 'commandeSurMarche', 'numeroBonCommande', 'dateBonCommande', 'dateLivraisonRenseignee', 'pjSurSifac', 'colisAttendu'];
    /** Figés une fois l'avis rendu : seul le service financier les corrige, jusqu'au service fait. */
    public const CHAMPS_MONTANTS = ['montantHt', 'montantTtc', 'tauxTva'];
    /** Corrections de la facturation après coup (service financier). */
    public const CHAMPS_FACTURE = ['dateArriveeFacture', 'datePaiement', 'factureFinale'];

    /** @var array<string, array{depuis: list<Statut>, vers: Statut|null}> vers null : statut calculé par l'action */
    private const TRANSITIONS = [
        'soumettre' => ['depuis' => [Statut::BROUILLON], 'vers' => Statut::SOUMIS],
        'avis_favorable' => ['depuis' => [Statut::SOUMIS, Statut::AVIS_DIRECTION], 'vers' => Statut::VERIFICATION_FINANCIERE],
        'avis_defavorable' => ['depuis' => [Statut::SOUMIS, Statut::AVIS_DIRECTION], 'vers' => Statut::REJETE],
        'demander_information' => ['depuis' => [Statut::SOUMIS, Statut::AVIS_DIRECTION], 'vers' => Statut::BROUILLON],
        'verifier' => ['depuis' => [Statut::VERIFICATION_FINANCIERE], 'vers' => Statut::VISA_ENGAGEMENT],
        'viser' => ['depuis' => [Statut::VISA_ENGAGEMENT], 'vers' => Statut::COMMANDE_VALIDEE],
        'transmettre' => ['depuis' => [Statut::COMMANDE_VALIDEE], 'vers' => Statut::COMMANDE_TRANSMISE],
        'constater_service_fait' => ['depuis' => [Statut::COMMANDE_VALIDEE, Statut::COMMANDE_TRANSMISE, Statut::SERVICE_FAIT_CONSTATE], 'vers' => Statut::SERVICE_FAIT_CONSTATE],
        'certifier_service_fait' => ['depuis' => [Statut::SERVICE_FAIT_CONSTATE], 'vers' => Statut::SERVICE_FAIT_CERTIFIE],
        // Depuis PAYE : facture suivante, après un paiement partiel uniquement (cf. peut()).
        'recevoir_facture' => ['depuis' => [Statut::SERVICE_FAIT_CERTIFIE, Statut::PAYE], 'vers' => Statut::FACTURE_RECUE],
        'rejeter_facture' => ['depuis' => [Statut::FACTURE_RECUE], 'vers' => Statut::SERVICE_FAIT_CERTIFIE],
        'payer' => ['depuis' => [Statut::FACTURE_RECUE], 'vers' => Statut::PAYE],
        'cloturer' => ['depuis' => [Statut::PAYE], 'vers' => Statut::CLOTURE],
        'rejeter' => ['depuis' => [Statut::SOUMIS, Statut::AVIS_DIRECTION, Statut::VERIFICATION_FINANCIERE, Statut::VISA_ENGAGEMENT, Statut::COMMANDE_VALIDEE], 'vers' => Statut::REJETE],
        'reouvrir' => ['depuis' => [Statut::REJETE], 'vers' => Statut::BROUILLON],
    ];

    public function __construct(private readonly FinanceAccess $access)
    {
    }

    /** @return list<Action> actions que cette personne peut faire maintenant sur cette demande */
    public function actionsPossibles(mixed $user, FinanceBonCommande $commande): array
    {
        return array_values(array_filter(Action::cases(), fn (Action $a): bool => $this->peut($user, $commande, $a)));
    }

    public function peut(mixed $user, FinanceBonCommande $commande, Action $action): bool
    {
        if (!\in_array($commande->getStatut(), self::TRANSITIONS[$action->value]['depuis'], true)) {
            return false;
        }
        if ($action === Action::CONSTATER_SERVICE_FAIT && $commande->getStatut() === Statut::SERVICE_FAIT_CONSTATE
            && $commande->getDerniereReception()?->getTypeReception() !== TypeReceptionEnum::PARTIELLE) {
            return false; // nouvelle réception seulement après une réception partielle
        }
        if ($action === Action::CERTIFIER_SERVICE_FAIT && !$this->receptionsToutesVisees($commande)) {
            return false; // le service financier vise d'abord chaque réception
        }

        if ($action === Action::RECEVOIR_FACTURE && $commande->getStatut() === Statut::PAYE && $commande->isFactureFinale()) {
            return false; // commande soldée : plus de facture attendue
        }

        $gestionnaire = $this->access->estGestionnaire($user, $commande);

        return match ($action) {
            Action::SOUMETTRE, Action::REOUVRIR => $gestionnaire || $this->access->estDemandeur($user, $commande),
            Action::AVIS_FAVORABLE, Action::AVIS_DEFAVORABLE, Action::DEMANDER_INFORMATION => $this->access->estValideur($user, $commande),
            Action::CONSTATER_SERVICE_FAIT => $gestionnaire || $this->access->estDemandeur($user, $commande)
                || FinanceAccess::memePersonne($commande->getResponsable(), $user),
            default => $gestionnaire,
        };
    }

    /** Décisions possibles au dépôt du document signé. */
    public const DECISION_FAVORABLE = 'favorable';
    public const DECISION_DEFAVORABLE = 'defavorable';

    /**
     * Le document signé peut-il porter la décision (avis du directeur) ? Tant que l'avis n'est pas rendu, le service
     * financier seul peut l'enregistrer d'un seul geste (le demandeur dépose le document, sans décision).
     */
    public function peutDecider(mixed $user, FinanceBonCommande $commande): bool
    {
        return \in_array($commande->getStatut(), [Statut::BROUILLON, Statut::SOUMIS], true)
            && $this->access->estGestionnaire($user, $commande);
    }

    /**
     * Enregistre la décision portée par le document signé déposé (sans flush) : avis favorable → vérification financière ;
     * refus → demande rejetée (motif obligatoire). Le signataire n'est pas connu du serveur : l'avis porte la mention du
     * document et du dépôt.
     *
     * @throws ActionRefuseeException
     * @throws \DomainException
     */
    public function appliquerDecisionDocument(Personnel $user, FinanceBonCommande $commande, string $decision, string $commentaire = ''): Action
    {
        if (!\in_array($commande->getStatut(), [Statut::BROUILLON, Statut::SOUMIS], true)) {
            throw new ActionRefuseeException('L\'avis a déjà été rendu sur cette demande.', false);
        }
        if (!$this->peutDecider($user, $commande)) {
            throw new ActionRefuseeException('Vous ne pouvez pas enregistrer la décision de cette demande.');
        }
        $commentaire = trim($commentaire);
        $maintenant = new \DateTime();
        $mention = sprintf('Décision portée par le document signé, déposé par %s.', $user->getDisplay());

        if ($decision === self::DECISION_FAVORABLE) {
            if (trim((string) $commande->getObjetDemande()) === '' || $commande->getMontantHt() === null) {
                throw new \DomainException('L\'objet et le montant de la demande sont obligatoires.');
            }
            $commande->setDateSignatureDemandeur($commande->getDateSignatureDemandeur() ?? $maintenant)
                ->setAvisDirecteur(AvisDirecteurEnum::FAVORABLE)
                ->setAvisDirecteurCommentaire($commentaire !== '' ? $commentaire."\n".$mention : $mention)
                ->setDateAvisDirecteur($maintenant)
                ->setSignataireDirecteur(null)
                ->setDateSignatureResponsable($maintenant)
                ->setStatut(Statut::VERIFICATION_FINANCIERE)
                ->tracer($user, Action::AVIS_FAVORABLE->value, 'Avis favorable (document signé)', $commentaire);

            return Action::AVIS_FAVORABLE;
        }
        if ($decision === self::DECISION_DEFAVORABLE) {
            if ($commentaire === '') {
                throw new \DomainException('Indiquez le motif du refus.');
            }
            $commande->setAvisDirecteur(AvisDirecteurEnum::DEFAVORABLE)
                ->setAvisDirecteurCommentaire($commentaire."\n".$mention)
                ->setDateAvisDirecteur($maintenant)
                ->setSignataireDirecteur(null)
                ->setDateSignatureResponsable(null)
                ->setMotifRejet($commentaire)
                ->setStatut(Statut::REJETE)
                ->tracer($user, Action::AVIS_DEFAVORABLE->value, 'Avis défavorable (document signé)', $commentaire);

            return Action::AVIS_DEFAVORABLE;
        }
        throw new \DomainException('Décision inconnue.');
    }

    /**
     * Applique l'action (sans flush).
     *
     * @param array<string, mixed>                       $donnees    commentaire, dates, constatation…
     * @param list<array{chemin: string, nom: string}>   $documents  bons de livraison déjà stockés (constatation), jamais
     *                                                               fournis par le client
     *
     * @throws ActionRefuseeException action impossible depuis ce statut, ou interdite à cette personne
     * @throws \DomainException       données manquantes ou invalides (message affichable)
     */
    public function appliquer(Personnel $user, FinanceBonCommande $commande, Action $action, array $donnees = [], array $documents = []): void
    {
        if (!\in_array($commande->getStatut(), self::TRANSITIONS[$action->value]['depuis'], true)) {
            throw new ActionRefuseeException(sprintf('« %s » est impossible au statut « %s ».', $action->getLibelle(), $commande->getStatut()->getLabel()), false);
        }
        if (!$this->peut($user, $commande, $action)) {
            throw new ActionRefuseeException(sprintf('Vous ne pouvez pas faire « %s » sur cette demande.', $action->getLibelle()));
        }
        $commentaire = trim((string) ($donnees['commentaire'] ?? ''));
        if ($action->exigeCommentaire() && $commentaire === '') {
            throw new \DomainException('Un commentaire est obligatoire pour cette action.');
        }
        $maintenant = new \DateTime();
        $trace = $commentaire;

        switch ($action) {
            case Action::SOUMETTRE:
                if (trim((string) $commande->getObjetDemande()) === '' || $commande->getMontantHt() === null) {
                    throw new \DomainException('L\'objet et le montant de la demande sont obligatoires.');
                }
                $commande->oublierValidations()->setDateDemande($maintenant)->setDateSignatureDemandeur($maintenant);
                break;
            case Action::AVIS_FAVORABLE:
            case Action::AVIS_DEFAVORABLE:
            case Action::DEMANDER_INFORMATION:
                $commande->setAvisDirecteur(match ($action) {
                    Action::AVIS_FAVORABLE => AvisDirecteurEnum::FAVORABLE,
                    Action::AVIS_DEFAVORABLE => AvisDirecteurEnum::DEFAVORABLE,
                    default => AvisDirecteurEnum::DEMANDE_INFO,
                })
                    ->setAvisDirecteurCommentaire($commentaire !== '' ? $commentaire : null)
                    ->setDateAvisDirecteur($maintenant)
                    ->setSignataireDirecteur($user)
                    ->setDateSignatureResponsable($action === Action::AVIS_FAVORABLE ? $maintenant : null);
                if ($action === Action::AVIS_DEFAVORABLE) {
                    $commande->setMotifRejet($commentaire);
                }
                break;
            case Action::VERIFIER:
                if (trim((string) $commande->getNumeroBonCommande()) === '') {
                    throw new \DomainException('Le numéro de bon de commande SIFAC est obligatoire.');
                }
                if ($commande->getFournisseur() === null) {
                    throw new \DomainException('Rattachez la demande à un fournisseur du référentiel.');
                }
                $commande->setDateVerificationFinanciere($maintenant)->setVerificateurFinancier($user)->setGestionnaire($user);
                break;
            case Action::VISER:
                $commande->setDateVisaEngagement($maintenant)->setSignataireVisaEngagement($user);
                break;
            case Action::TRANSMETTRE:
                $commande->setBcTransmis(true);
                if ($commande->getDateBonCommande() === null) {
                    $commande->setDateBonCommande($maintenant);
                }
                break;
            case Action::CONSTATER_SERVICE_FAIT:
                if ($documents === []) {
                    throw new \DomainException('Déposez le bon de livraison (un ou plusieurs PDF).');
                }
                $reception = $this->reception($user, $commande, $donnees, $maintenant);
                foreach ($documents as $document) {
                    $reception->addDocument((new FinanceReceptionDocument())
                        ->setChemin($document['chemin'])->setNomFichier($document['nom'])->setDeposePar($user));
                }
                $commande->addReception($reception);
                $trace = sprintf('Réception %s du %s%s', $reception->getTypeReception() === TypeReceptionEnum::PARTIELLE ? 'partielle' : 'totale',
                    $reception->getDateEffectiveReception()?->format('d/m/Y'), $reception->getDetailsReceptionPartielle() ? ' : '.$reception->getDetailsReceptionPartielle() : '');
                break;
            case Action::CERTIFIER_SERVICE_FAIT:
                $commande->setDateCertificationServiceFait($maintenant)->setCertificateurServiceFait($user);
                break;
            case Action::RECEVOIR_FACTURE:
                $date = $this->datePassee($donnees['date'] ?? null, $maintenant, 'La date d\'arrivée de la facture');
                // Facture suivante d'une commande non soldée : le paiement précédent reste dans l'historique.
                $commande->setDateArriveeFacture($date)->setDatePaiement(null)->setRejetFactureMotif(null);
                $trace = 'Facture arrivée le '.$date->format('d/m/Y');
                break;
            case Action::REJETER_FACTURE:
                $commande->setRejetFactureMotif($commentaire)->setDateArriveeFacture(null);
                break;
            case Action::PAYER:
                $date = $this->datePassee($donnees['date'] ?? null, $maintenant, 'La date du paiement');
                if ($commande->getDateArriveeFacture() !== null && $date->format('Y-m-d') < $commande->getDateArriveeFacture()->format('Y-m-d')) {
                    throw new \DomainException('Le paiement ne peut pas précéder l\'arrivée de la facture.');
                }
                $commande->setDatePaiement($date)->setFactureFinale((bool) ($donnees['factureFinale'] ?? true));
                $trace = sprintf('Paiement du %s%s', $date->format('d/m/Y'), $commande->isFactureFinale() ? '' : ' (facture partielle)');
                break;
            case Action::CLOTURER:
                break;
            case Action::REJETER:
                $commande->setMotifRejet($commentaire);
                break;
            case Action::REOUVRIR:
                $commande->oublierValidations()->setMotifRejet(null);
                break;
        }

        $commande->setStatut(self::TRANSITIONS[$action->value]['vers']);
        $commande->tracer($user, $action->value, $action->getLibelle(), $trace);
    }

    /**
     * Champs que cette personne peut modifier (PATCH) au statut actuel de la demande.
     *
     * @return list<string>
     */
    public function champsModifiables(mixed $user, FinanceBonCommande $commande): array
    {
        $statut = $commande->getStatut();
        $champs = [];
        if ($this->access->estGestionnaire($user, $commande)) {
            $champs = match ($statut) {
                Statut::BROUILLON => self::CHAMPS_DEMANDE,
                Statut::SOUMIS, Statut::AVIS_DIRECTION, Statut::VERIFICATION_FINANCIERE, Statut::VISA_ENGAGEMENT => [...self::CHAMPS_DEMANDE, ...self::CHAMPS_SIFAC],
                Statut::COMMANDE_VALIDEE, Statut::COMMANDE_TRANSMISE, Statut::SERVICE_FAIT_CONSTATE, Statut::SERVICE_FAIT_CERTIFIE => self::CHAMPS_SIFAC,
                // La date de paiement ne se corrige qu'une fois la demande payée : le paiement passe par l'action « payer ».
                Statut::FACTURE_RECUE => [...self::CHAMPS_SIFAC, 'dateArriveeFacture'],
                Statut::PAYE => [...self::CHAMPS_SIFAC, ...self::CHAMPS_FACTURE],
                Statut::CLOTURE, Statut::REJETE => [],
            };
            $financier = $this->access->estServiceFinancier($user, $commande);
            if (!$financier && \in_array($statut, [Statut::VERIFICATION_FINANCIERE, Statut::VISA_ENGAGEMENT], true)) {
                $champs = array_diff($champs, self::CHAMPS_MONTANTS);
            }
            if ($financier && \in_array($statut, [Statut::COMMANDE_VALIDEE, Statut::COMMANDE_TRANSMISE, Statut::SERVICE_FAIT_CONSTATE, Statut::SERVICE_FAIT_CERTIFIE], true)) {
                $champs = [...$champs, ...self::CHAMPS_MONTANTS];
            }
        } elseif ($statut === Statut::BROUILLON && $this->access->estDemandeur($user, $commande)) {
            $champs = self::CHAMPS_DEMANDE;
        }

        return array_values(array_unique($champs));
    }

    /** Au moins une réception, et toutes visées par le service financier. */
    public function receptionsToutesVisees(FinanceBonCommande $commande): bool
    {
        $receptions = $commande->getReceptions();

        return !$receptions->isEmpty() && $receptions->forAll(static fn (int $i, FinanceReception $r): bool => $r->isVisee());
    }

    /** Ajout / retrait de bons de livraison : tant que la réception n'est pas visée ; demandeur, responsable ou service financier. */
    public function peutGererBonsLivraison(mixed $user, FinanceReception $reception): bool
    {
        $commande = $reception->getBonCommande();

        return $commande !== null && !$reception->isVisee()
            && $commande->getStatut() === Statut::SERVICE_FAIT_CONSTATE
            && ($this->access->estGestionnaire($user, $commande) || $this->access->estDemandeur($user, $commande)
                || FinanceAccess::memePersonne($commande->getResponsable(), $user));
    }

    /**
     * Visa du service financier sur une réception (sans flush), avec les numéros MIGO éventuels. Quand toutes les
     * réceptions sont visées et que la dernière n'est pas partielle, le service fait est certifié dans la foulée.
     *
     * @param list<string>|null $numerosMigo null : inchangés
     *
     * @return bool le service fait vient d'être certifié
     *
     * @throws ActionRefuseeException
     * @throws \DomainException
     */
    public function viserReception(Personnel $user, FinanceReception $reception, ?array $numerosMigo = null): bool
    {
        $commande = $reception->getBonCommande();
        if ($commande === null || !$this->access->estGestionnaire($user, $commande)) {
            throw new ActionRefuseeException('Seul le service financier vise les réceptions.');
        }
        if ($commande->getStatut() !== Statut::SERVICE_FAIT_CONSTATE) {
            throw new ActionRefuseeException(sprintf('Visa impossible au statut « %s ».', $commande->getStatut()->getLabel()), false);
        }
        if ($reception->isVisee()) {
            throw new ActionRefuseeException('Cette réception est déjà visée.', false);
        }
        if ($reception->getDocuments()->isEmpty()) {
            throw new \DomainException('Le bon de livraison doit être déposé avant le visa.');
        }
        if ($numerosMigo !== null) {
            $reception->setNumerosMigo(self::numerosMigo($numerosMigo));
        }
        $reception->viser($user, new \DateTime());
        $commande->tracer($user, 'viser_reception', 'Visa d\'une réception', $reception->getNumerosMigo() ? 'MIGO : '.implode(', ', $reception->getNumerosMigo()) : null);

        if ($this->receptionsToutesVisees($commande) && $commande->getDerniereReception()?->getTypeReception() !== TypeReceptionEnum::PARTIELLE) {
            $this->appliquer($user, $commande, Action::CERTIFIER_SERVICE_FAIT);

            return true;
        }

        return false;
    }

    /**
     * @param list<mixed> $valeurs
     *
     * @return list<string>
     */
    public static function numerosMigo(array $valeurs): array
    {
        $numeros = [];
        foreach ($valeurs as $valeur) {
            $numero = trim((string) (\is_scalar($valeur) ? $valeur : ''));
            if ($numero === '') {
                continue;
            }
            if (!preg_match('/^[A-Za-z0-9-]{1,30}$/', $numero)) {
                throw new \DomainException(sprintf('Numéro MIGO invalide : « %s » (lettres, chiffres et tirets, 30 caractères au plus).', mb_strimwidth($numero, 0, 40, '…')));
            }
            $numeros[$numero] = $numero;
        }

        return array_values($numeros);
    }

    /** Champs autorisés à la création (la demande naît en brouillon). */
    public static function champsCreation(): array
    {
        return [...self::CHAMPS_DEMANDE, 'departement', 'service'];
    }

    /** @param array<string, mixed> $donnees */
    private function reception(Personnel $user, FinanceBonCommande $commande, array $donnees, \DateTime $maintenant): FinanceReception
    {
        $type = TypeReceptionEnum::tryFrom((string) ($donnees['typeReception'] ?? TypeReceptionEnum::TOTALE->value));
        if ($type === null) {
            throw new \DomainException('Type de réception inconnu.');
        }
        $details = trim((string) ($donnees['detailsReceptionPartielle'] ?? ''));
        if ($type === TypeReceptionEnum::PARTIELLE && $details === '') {
            throw new \DomainException('Précisez ce qui a été reçu pour une réception partielle.');
        }
        $montant = $donnees['montantTtcConstate'] ?? null;
        if ($montant !== null && $montant !== '' && (!is_numeric($montant) || (float) $montant < 0)) {
            throw new \DomainException('Le montant constaté doit être un nombre positif.');
        }
        $date = $this->date($donnees['dateEffectiveReception'] ?? null, $maintenant);
        if ($date > $maintenant) {
            throw new \DomainException('La date de réception ne peut pas être dans le futur.');
        }

        // Cumul des réceptions plafonné au montant commandé. Sans montant saisi : le reste (totale), obligatoire (partielle).
        $commandeTtc = $commande->getMontantTtc() !== null ? (float) $commande->getMontantTtc() : null;
        $dejaRecu = 0.0;
        foreach ($commande->getReceptions() as $precedente) {
            $dejaRecu += (float) $precedente->getMontantTtcConstate();
        }
        if ($montant === null || $montant === '') {
            if ($type === TypeReceptionEnum::PARTIELLE) {
                throw new \DomainException('Indiquez le montant TTC reçu pour une réception partielle.');
            }
            $montant = $commandeTtc === null ? null : max(0, $commandeTtc - $dejaRecu);
        }
        if ($montant !== null && $commandeTtc !== null && $dejaRecu + (float) $montant > $commandeTtc + 0.005) {
            throw new \DomainException(sprintf('Les réceptions dépasseraient le montant commandé : il reste %s € TTC à constater.', number_format(max(0, $commandeTtc - $dejaRecu), 2, ',', ' ')));
        }

        return (new FinanceReception())
            ->setTypeReception($type)
            ->setDateEffectiveReception($date)
            ->setDateSignatureServiceFait($maintenant)
            ->setMontantTtcConstate($montant === null ? null : number_format((float) $montant, 2, '.', ''))
            ->setPrestationsConformes((bool) ($donnees['prestationsConformes'] ?? true))
            ->setDetailsReceptionPartielle($details !== '' ? $details : null)
            ->setQualiteReceptionnaire(($q = trim((string) ($donnees['qualiteReceptionnaire'] ?? ''))) !== '' ? mb_substr($q, 0, 100) : null)
            ->setReceptionnaire($user);
    }

    private function datePassee(mixed $valeur, \DateTime $maintenant, string $quoi): \DateTime
    {
        $date = $this->date($valeur, $maintenant);
        if ($date > $maintenant) {
            throw new \DomainException($quoi.' ne peut pas être dans le futur.');
        }

        return $date;
    }

    private function date(mixed $valeur, \DateTime $defaut): \DateTime
    {
        if ($valeur === null || $valeur === '') {
            return clone $defaut;
        }
        $date = \is_string($valeur) ? \DateTime::createFromFormat('!Y-m-d', substr($valeur, 0, 10)) : false;
        if ($date === false) {
            throw new \DomainException('Date invalide (format attendu : AAAA-MM-JJ).');
        }

        return $date;
    }
}
