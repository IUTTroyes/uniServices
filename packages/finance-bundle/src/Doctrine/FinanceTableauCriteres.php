<?php

namespace FinanceBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use App\Entity\Users\Personnel;
use Doctrine\ORM\QueryBuilder;
use FinanceBundle\Security\FinanceAccess;
use FinanceBundle\Enum\StatutCommandeEnum as Statut;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Critères du tableau des demandes d'achat, appliqués côté serveur pour que la liste paginée, les indicateurs et
 * l'export portent exactement sur les mêmes demandes. La visibilité (FinanceVisibiliteExtension) s'applique en plus.
 *
 * Paramètres reconnus (chaînes de requête ou tableau) :
 *  - recherche : texte libre (référence, n°, centre financier, objet, prestation, fournisseur, demandeur, structure) ;
 *  - perimetre : « miennes » (demandeur = utilisateur courant), « en_cours » (ni terminée ni rejetée) ou « a_traiter »\n *    (une action est attendue de l'utilisateur courant) ;
 *  - departement : identifiant du département ;
 *  - statut : valeur de StatutCommandeEnum ;
 *  - reference, objet, fournisseur, structure, demandeur : filtres de colonne (contient, sans casse).
 */
final class FinanceTableauCriteres
{
    public const PARAMETRES = ['recherche', 'perimetre', 'departement', 'statut', 'reference', 'objet', 'fournisseur', 'structure', 'demandeur'];

    /** Mêmes regroupements que assets/utils/workflowConstants.js. */
    public const STATUTS_TERMINES = [Statut::PAYE, Statut::CLOTURE];
    public const STATUTS_INSTRUCTION = [Statut::SOUMIS, Statut::AVIS_DIRECTION, Statut::VERIFICATION_FINANCIERE, Statut::VISA_ENGAGEMENT];
    public const STATUTS_ATTENTE_SERVICE_FAIT = [Statut::COMMANDE_VALIDEE, Statut::COMMANDE_TRANSMISE, Statut::SERVICE_FAIT_CONSTATE];
    public const STATUTS_ENGAGES = [Statut::COMMANDE_VALIDEE, Statut::COMMANDE_TRANSMISE, Statut::SERVICE_FAIT_CONSTATE, Statut::SERVICE_FAIT_CERTIFIE, Statut::FACTURE_RECUE, Statut::PAYE, Statut::CLOTURE];

    /** Tris autorisés : nom public => chemin (racine ou association à un niveau). */
    private const TRIS = [
        'id' => 'id',
        'reference' => 'numeroBonCommande',
        'numeroBonCommande' => 'numeroBonCommande',
        'objetDemande' => 'objetDemande',
        'montantTtc' => 'montantTtc',
        'statut' => 'statut',
        'dateDemande' => 'dateDemande',
        'fournisseur' => 'fournisseur.nomFournisseur',
        'demandeur' => 'demandeur.nom',
        'structure' => 'departement.libelle',
    ];

    public function __construct(private readonly Security $security, private readonly FinanceAccess $access)
    {
    }

    /**
     * @param array<string, mixed> $criteres
     */
    public function appliquer(QueryBuilder $qb, QueryNameGeneratorInterface $noms, array $criteres): void
    {
        $racine = $qb->getRootAliases()[0];
        $jointures = [];
        $joindre = function (string $association) use ($qb, $noms, $racine, &$jointures): string {
            if (!isset($jointures[$association])) {
                $jointures[$association] = $noms->generateJoinAlias('tableau_'.$association);
                $qb->leftJoin($racine.'.'.$association, $jointures[$association]);
            }

            return $jointures[$association];
        };
        $parametre = function (mixed $valeur) use ($qb, $noms): string {
            $nom = $noms->generateParameterName('tableau');
            $qb->setParameter($nom, $valeur);

            return ':'.$nom;
        };
        $contient = static fn (string $texte): string => '%'.addcslashes(mb_strtolower($texte), '%_\\').'%';
        $texte = static fn (mixed $v): ?string => \is_string($v) && trim($v) !== '' ? trim($v) : null;

        $perimetre = $criteres['perimetre'] ?? null;
        if ($perimetre === 'miennes') {
            $user = $this->security->getUser();
            $qb->andWhere(sprintf('%s.demandeur = %s', $racine, $parametre($user instanceof Personnel ? $user : 0)));
        } elseif ($perimetre === 'en_cours') {
            $qb->andWhere(sprintf('%s.statut NOT IN (%s)', $racine, $parametre(self::valeurs([...self::STATUTS_TERMINES, Statut::REJETE]))));
        }

        if ($perimetre === 'a_traiter') {
            $this->aTraiter($qb, $racine, $joindre, $parametre);
        }

        $departement = $criteres['departement'] ?? null;
        if (\is_int($departement) || (\is_string($departement) && ctype_digit($departement))) {
            $qb->andWhere(sprintf('IDENTITY(%s.departement) = %s', $racine, $parametre((int) $departement)));
        }

        $statut = \is_string($criteres['statut'] ?? null) ? Statut::tryFrom($criteres['statut']) : null;
        if ($statut !== null) {
            $qb->andWhere(sprintf('%s.statut = %s', $racine, $parametre($statut->value)));
        }

        $colonnes = [
            'reference' => fn (): array => [$racine.'.numeroBonCommande', $racine.'.centreFinancier'],
            'objet' => fn (): array => [$racine.'.objetDemande'],
            'fournisseur' => fn (): array => [$joindre('fournisseur').'.nomFournisseur', $racine.'.fournisseurPropose'],
            'structure' => fn (): array => [$joindre('departement').'.libelle', $joindre('service').'.libelle'],
            'demandeur' => fn (): array => [$joindre('demandeur').'.nom', $joindre('demandeur').'.prenom'],
        ];
        foreach ($colonnes as $cle => $champs) {
            $valeur = $texte($criteres[$cle] ?? null);
            if ($valeur === null) {
                continue;
            }
            $motif = $parametre($contient($valeur));
            $conditions = array_map(static fn (string $champ): string => sprintf('LOWER(%s) LIKE %s', $champ, $motif), $champs());
            // « 42 » ou « n° 42 » : numéro de la demande.
            if ($cle === 'reference' && preg_match('/^(?:n°\s*)?(\d+)$/iu', $valeur, $numero) === 1) {
                $conditions[] = sprintf('%s.id = %s', $racine, $parametre((int) $numero[1]));
            }
            $qb->andWhere('('.implode(' OR ', $conditions).')');
        }

        $recherche = $texte($criteres['recherche'] ?? null);
        if ($recherche !== null) {
            $conditions = [];
            // Chaque mot doit apparaître dans l'un des champs (« dupont écrans » trouve les écrans de Dupont).
            foreach (preg_split('/\s+/u', $recherche) ?: [] as $mot) {
                $motif = $parametre($contient($mot));
                $champs = [
                    $racine.'.numeroBonCommande', $racine.'.centreFinancier', $racine.'.objetDemande', $racine.'.prestation',
                    $racine.'.fournisseurPropose', $joindre('fournisseur').'.nomFournisseur',
                    $joindre('demandeur').'.nom', $joindre('demandeur').'.prenom',
                    $joindre('departement').'.libelle', $joindre('service').'.libelle',
                ];
                $ou = array_map(static fn (string $champ): string => sprintf('LOWER(%s) LIKE %s', $champ, $motif), $champs);
                if (ctype_digit($mot)) {
                    $ou[] = sprintf('%s.id = %s', $racine, $parametre((int) $mot));
                }
                $conditions[] = '('.implode(' OR ', $ou).')';
            }
            if ($conditions !== []) {
                $qb->andWhere(implode(' AND ', $conditions));
            }
        }

        $this->ordonner($qb, $noms, $criteres['order'] ?? null, $joindre);
    }

    /**
     * Demandes qui attendent une action de la personne : à soumettre ou à réceptionner (demandeur, responsable),
     * à viser (valideur du département), à instruire (service financier, dans son périmètre).
     */
    private function aTraiter(QueryBuilder $qb, string $racine, callable $joindre, callable $parametre): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof Personnel) {
            $qb->andWhere('1 = 0');

            return;
        }
        $statuts = fn (array $liste): string => sprintf('%s.statut IN (%s)', $racine, $parametre(self::valeurs($liste)));
        $moi = $parametre($user);
        $avis = [Statut::SOUMIS, Statut::AVIS_DIRECTION];
        $finance = [Statut::VERIFICATION_FINANCIERE, Statut::VISA_ENGAGEMENT, Statut::COMMANDE_VALIDEE, Statut::SERVICE_FAIT_CONSTATE, Statut::SERVICE_FAIT_CERTIFIE, Statut::FACTURE_RECUE];

        $conditions = [
            sprintf('(%s.demandeur = %s AND %s)', $racine, $moi, $statuts([Statut::BROUILLON, Statut::COMMANDE_TRANSMISE])),
            sprintf('(%s.responsable = %s AND %s)', $racine, $moi, $statuts([Statut::COMMANDE_TRANSMISE])),
        ];
        $aViser = $this->access->departementsAvecRole($user, FinanceAccess::ROLE_VALIDEUR);
        if ($aViser !== []) {
            $conditions[] = sprintf('(IDENTITY(%1$s.departement) IN (%2$s) AND (%1$s.demandeur IS NULL OR %1$s.demandeur <> %3$s) AND %4$s)', $racine, $parametre($aViser), $moi, $statuts($avis));
        }

        // Périmètre du service financier : tout, ses établissements, ou les départements dont on est gestionnaire.
        $gestion = [];
        if ($this->access->estGestionnaireInstance($user)) {
            $gestion[] = '1 = 1';
        } else {
            if (($etablissements = $this->access->etablissementsGeres($user)) !== []) {
                $liste = $parametre($etablissements);
                $gestion[] = sprintf('IDENTITY(%s.etablissement) IN (%s) OR IDENTITY(%s.etablissement) IN (%s)', $joindre('departement'), $liste, $joindre('service'), $liste);
            }
            if (($departements = $this->access->departementsAvecRole($user, FinanceAccess::ROLE_GESTIONNAIRE)) !== []) {
                $gestion[] = sprintf('IDENTITY(%s.departement) IN (%s)', $racine, $parametre($departements));
            }
        }
        if ($gestion !== []) {
            $conditions[] = sprintf('((%s) AND (%s OR (%s.departement IS NULL AND %s)))', implode(' OR ', $gestion), $statuts($finance), $racine, $statuts($avis));
        }

        $qb->andWhere('('.implode(' OR ', $conditions).')');
    }

    /**
     * Tri « order[champ]=asc|desc » limité aux champs de TRIS ; l'identifiant départage les égalités.
     *
     * @param callable(string): string $joindre
     */
    private function ordonner(QueryBuilder $qb, QueryNameGeneratorInterface $noms, mixed $ordre, callable $joindre): void
    {
        if (!\is_array($ordre) || $ordre === []) {
            return;
        }
        $racine = $qb->getRootAliases()[0];
        $applique = false;
        foreach ($ordre as $champ => $sens) {
            $chemin = self::TRIS[$champ] ?? null;
            if ($chemin === null || !\in_array(strtolower((string) $sens), ['asc', 'desc'], true)) {
                continue;
            }
            if ($champ === 'montantTtc') {
                // Montant affiché : TTC, à défaut HT.
                $tri = $noms->generateParameterName('tri_montant');
                $qb->addSelect(sprintf('COALESCE(%1$s.montantTtc, %1$s.montantHt) AS HIDDEN %2$s', $racine, $tri))->addOrderBy($tri, strtoupper((string) $sens));
                $applique = true;
                continue;
            }
            [$association, $propriete] = str_contains($chemin, '.') ? explode('.', $chemin, 2) : [null, $chemin];
            $qb->addOrderBy(($association === null ? $racine : $joindre($association)).'.'.$propriete, strtoupper((string) $sens));
            $applique = true;
        }
        if ($applique) {
            $qb->addOrderBy($racine.'.id', 'DESC');
        }
    }

    /**
     * @param list<Statut> $statuts
     *
     * @return list<string>
     */
    public static function valeurs(array $statuts): array
    {
        return array_map(static fn (Statut $s): string => $s->value, $statuts);
    }
}
