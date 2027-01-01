#!/usr/bin/env python3
"""Produit la grille Markdown et le taux à partir des résultats d'un audit.

Usage : grille.py resultats.tsv [sortie.md]
resultats.tsv : critere <TAB> statut (C, NC, NA, AV = à vérifier) <TAB> constat.
"""
import csv, sys
from pathlib import Path

ref = list(csv.DictReader((Path(__file__).parent.parent / 'references/criteres.tsv').open(), delimiter='\t'))
res = {}
for ligne in Path(sys.argv[1]).read_text().splitlines():
    if ligne.strip() and not ligne.startswith('#'):
        num, statut, *constat = ligne.split('\t')
        assert statut in ('C', 'NC', 'NA', 'AV'), ligne
        assert num not in res, f'critère en double : {num}'
        res[num] = (statut, constat[0] if constat else '')
numeros = [c['critere'] for c in ref]
manquants, inconnus = [n for n in numeros if n not in res], [n for n in res if n not in numeros]
assert not manquants and not inconnus, f'manquants {manquants}, inconnus {inconnus}'

compte = {s: sum(1 for r in res.values() if r[0] == s) for s in ('C', 'NC', 'NA', 'AV')}
tranches = compte['C'] + compte['NC']
taux = round(100 * compte['C'] / tranches) if tranches else 0
sortie = ['# Grille RGAA 4.1.2', '',
          f"Conformes : {compte['C']} · Non conformes : {compte['NC']} · Non applicables : {compte['NA']} · À vérifier : {compte['AV']}", '',
          f"Taux sur les critères tranchés : {taux} % ({compte['C']}/{tranches})."
          + (' **Provisoire, non publiable : des critères restent à vérifier.**' if compte['AV'] else ''), '']
theme = None
for c in ref:
    if c['thematique'] != theme:
        theme = c['thematique']
        sortie += ['', f'## {theme}', '', '| Critère | Objet | Statut | Constat |', '|---|---|---|---|']
    statut, constat = res[c['critere']]
    sortie.append(f"| {c['critere']} | {c['libelle']} | {statut} | {constat} |")
texte = '\n'.join(sortie) + '\n'
Path(sys.argv[2]).write_text(texte) if len(sys.argv) > 2 else print(texte)
print(compte, f'taux {taux} %', file=sys.stderr)
