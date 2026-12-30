<?php

namespace StageBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use StageBundle\Entity\Stages\StageContact;
use StageBundle\Entity\Stages\StageEntreprise;
use StageBundle\Entity\Stages\StageEtudiant;

/**
 * Évite les doublons créés par les formulaires, qui envoient l'entreprise et le tuteur entreprise en objets imbriqués
 * (API Platform crée alors de nouvelles lignes à chaque enregistrement) :
 *  - entreprise : rapprochée par SIRET, sinon l'entreprise déjà liée au dossier (si elle ne sert qu'à lui) est mise à
 *    jour en place ;
 *  - tuteur entreprise : le contact déjà lié au dossier est mis à jour en place.
 *
 * Une entreprise utilisée par d'autres dossiers (signataire compris) n'est modifiée que par un gestionnaire : la saisie
 * d'un étudiant la rattache telle quelle (même SIRET) ou crée une entreprise distincte.
 *
 * Limite connue : le signataire est porté par l'entreprise ; un gestionnaire qui le modifie pour un dossier le modifie
 * pour tous les dossiers rattachés à cette entreprise.
 */
class StageEntrepriseResolver
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function resoudre(StageEtudiant $stage, ?StageEntreprise $entrepriseAvant, ?StageContact $tuteurAvant, bool $gestion): void
    {
        if (!$gestion) {
            $this->restaurerPartagee($stage);
        }

        $saisie = $stage->getEntreprise();
        if ($saisie !== null && $saisie->getId() === null) {
            $cible = $this->parSiret($saisie->getSiret());
            if ($cible === null && $entrepriseAvant?->getId() !== null && !$this->partagee($entrepriseAvant, $stage)) {
                $cible = $entrepriseAvant;
            }
            if ($cible !== null) {
                if ($gestion || !$this->partagee($cible, $stage)) {
                    $cible->copierDepuis($saisie);
                }
                $stage->setEntreprise($cible);
            }
        }

        $tuteur = $stage->getTuteur();
        if ($tuteur !== null && $tuteur->getId() === null && $tuteurAvant?->getId() !== null && $tuteurAvant !== $tuteur) {
            $tuteurAvant->copierDepuis($tuteur);
            $stage->setTuteur($tuteurAvant);
        }
    }

    /**
     * Sur un PATCH, les valeurs saisies sont écrites directement dans l'entreprise déjà liée au dossier. Si elle est
     * partagée, on la relit en base et la saisie modifiée repart comme une nouvelle entreprise.
     */
    private function restaurerPartagee(StageEtudiant $stage): void
    {
        $entreprise = $stage->getEntreprise();
        if ($entreprise === null || $entreprise->getId() === null || !$this->partagee($entreprise, $stage)) {
            return;
        }

        $saisie = (new StageEntreprise())->copierDepuis($entreprise);
        // Copie du signataire : la saisie ne doit pas désigner le contact partagé.
        $saisie->setResponsable($entreprise->getResponsable()?->dupliquer());
        $empreinte = $this->empreinte($entreprise);

        $this->em->refresh($entreprise);
        if ($entreprise->getResponsable() !== null) {
            $this->em->refresh($entreprise->getResponsable());
        }

        if ($this->empreinte($entreprise) !== $empreinte) {
            $stage->setEntreprise($saisie);
        }
    }

    private function empreinte(StageEntreprise $entreprise): string
    {
        $c = $entreprise->getResponsable();

        return serialize([
            $entreprise->getRaisonSociale(), StageEntreprise::normaliserSiret($entreprise->getSiret()), $entreprise->getAdresse()?->toArray(),
            $c === null ? null : [$c->getCivilite(), $c->getNom(), $c->getPrenom(), $c->getFonction(), $c->getTelephone(), $c->getPortable(), $c->getEmail(), $c->getFax(), $c->getAdresse()?->toArray()],
        ]);
    }

    private function parSiret(?string $siret): ?StageEntreprise
    {
        $siret = StageEntreprise::normaliserSiret($siret);

        return $siret === null ? null : $this->em->getRepository(StageEntreprise::class)->findOneBy(['siret' => $siret], ['id' => 'ASC']);
    }

    /** L'entreprise est-elle aussi utilisée par un autre dossier ? */
    private function partagee(StageEntreprise $entreprise, StageEtudiant $stage): bool
    {
        $qb = $this->em->createQueryBuilder()
            ->select('COUNT(s.id)')
            ->from(StageEtudiant::class, 's')
            ->where('s.entreprise = :e')
            ->setParameter('e', $entreprise);
        if ($stage->getId() !== null) {
            $qb->andWhere('s.id <> :id')->setParameter('id', $stage->getId());
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }
}
