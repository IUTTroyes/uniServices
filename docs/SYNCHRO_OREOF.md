# Synchronisation des maquettes depuis ORéOF

ORéOF (<https://oreof.univ-reims.fr>) est la source des maquettes BUT. UniServices les **importe chaque année** dans le PN du diplôme ; il n'écrit jamais dans ORéOF.

## Parcours en bref

1. L'année universitaire est initialisée (création des PN, voir `docs/STRUCTURE_FORMATION.md`).
2. **Maquette du département → Synchronisation depuis ORéOF** : choisir le parcours ORéOF dans la liste (offre BUT), **Simuler**, lire le rapport, puis **Synchroniser**. L'identifiant ORéOF est mémorisé sur le **PN** (`StructurePn.cleOreof`) : ORéOF duplique les parcours chaque année, l'identifiant est donc propre au couple diplôme × année.
3. Pour relancer en lot les PN d'une année déjà associés (par exemple après une correction dans ORéOF) :

```bash
php back/bin/console app:oreof:synchro-maquettes <idAnneeUniversitaire> --simulation
php back/bin/console app:oreof:synchro-maquettes <idAnneeUniversitaire>
```

`--diplome=<id>` limite à un diplôme. Pour une nouvelle année, le parcours se choisit à la main dans la liste (`id_old` d'ORéOF désigne la référence de l'intranet V3, pas le parcours de l'année précédente).

## API utilisée (publique, lecture seule)

| Usage | Appel |
| --- | --- |
| Offre (formations → parcours) | `GET {base}` |
| Fiche d'un parcours validé CFVU | `GET {base}/parcours/{id}/cfvu-valid` (liens `maquette-json`, `maquette-pdf`, `fiche-pdf`…) |
| Maquette détaillée | lien `maquette-json` de la fiche (arbre `elements` : semestre → UE → EC) |

`{base}` = intégration « Maquette pédagogique » de l'établissement (Configuration → Établissement → Intégrations), à défaut `https://oreof.univ-reims.fr/api/site/web/v2`. L'ancien export `/parcours/{id}/maquette/validee_cfvu/export-json` n'est plus utilisé.

## Règles de synchronisation (`SynchroRefFormation`)

- **Idempotent** : un PN par (diplôme, année). Rapprochement par clés métier — n° de semestre, n° d'UE, code de l'enseignement (`R1.01`, `SAÉ 1.01`) — jamais par identifiant ORéOF, qui change d'une année à l'autre.
- **BUT, tronc commun** : pour un parcours, les S1 et S2 sont écrits sur le PN du diplôme de tronc commun et les S3 à S6 sur celui du parcours. Le tronc commun est le diplôme parent, ou à défaut (reprise V3 sans lien parent) le seul diplôme B.U.T. sans parcours du département, en préférant celui qui a un PN pour l'année. S'il y en a plusieurs, ou sans droit de modification dessus, S1 et S2 sont ignorés et le rapport le signale. Un diplôme de tronc commun ne reçoit que S1 et S2. Tous les parcours d'un BUT écrivent le même tronc commun : le dernier synchronisé l'emporte.
- **Aucune suppression** : un enseignement absent d'ORéOF est listé dans le rapport (`absentsOreof`), pas effacé (évaluations, prévisionnel, EDT).
- **Heures** : ORéOF alimente les heures « PN ». Les heures « IUT » ne sont réalignées que si elles valaient encore le PN (donc pas d'écrasement d'un ajustement local).
- **Coefficients** : le champ `ects` d'un EC ORéOF est son coefficient dans l'UE ; un même enseignement peut servir plusieurs UE avec des coefficients différents.
- **Compétences** : l'UE est rattachée à la compétence de même nom court dans le référentiel du diplôme (ou de son parent) ; les apprentissages critiques de l'EC sont liés par leur code.
- **Simulation** : la synchronisation réelle est exécutée dans une transaction annulée ensuite ; le rapport est donc exact.
- Années de formation : déduites (2 semestres par année), ORéOF ne les décrit pas.

## Limites connues / à décider

- **MCCC** : stockées dans `ScolEnseignement.mccc` (JSON libre, null si absentes) car leur détail varie selon le type de diplôme et ne dépend pas de l'UE (seuls les coefficients en dépendent, portés par le lien enseignement/UE). Le parseur lit la clé `mccc` de chaque EC de la maquette ; **le nom de la clé et le schéma restent à caler sur l'export ORéOF**, qui ne les publie pas encore. Une synchro sans MCCC ne l'écrase pas. `nbNotes` n'en est pas encore déduit.
- Les descriptions/objectifs arrivent en HTML/markdown mêlés et sont stockés tels quels.
- Les natures `Stage` et portfolio sont importées comme « Matière » (pas de type dédié).
- Le référentiel de compétences vient toujours d'OréBut (`SynchroRefCompetences`), distinct de cette synchro.
