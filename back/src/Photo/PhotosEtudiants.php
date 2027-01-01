<?php

namespace App\Photo;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Emplacement des photos d'étudiants : hors du dossier web, sous « app.fichiers_dir ». Les anciens emplacements restent
 * lus le temps de déplacer les fichiers ; le serveur web ne doit plus les publier (docs/PHOTOS_ETUDIANTS.md).
 */
final class PhotosEtudiants
{
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public function __construct(
        #[Autowire('%app.fichiers_dir%')] private readonly string $fichiers,
        #[Autowire('%kernel.project_dir%')] private readonly string $projet,
    ) {
    }

    public function chemin(string $nom): ?string
    {
        // Un nom de fichier simple : jamais de chemin.
        if ($nom === '' || $nom !== basename(str_replace('\\', '/', $nom))
            || !\in_array(strtolower(pathinfo($nom, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            return null;
        }

        foreach ([
            $this->fichiers.'/photos_etudiants',
            $this->projet.'/../shared/images/photos_etudiants',
            $this->projet.'/public/uploads/etudiants',
            $this->projet.'/public/common-images/photos_etudiants',
        ] as $dossier) {
            if (is_file($dossier.'/'.$nom) && is_readable($dossier.'/'.$nom)) {
                return $dossier.'/'.$nom;
            }
        }

        return null;
    }
}
