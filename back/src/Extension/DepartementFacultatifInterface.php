<?php

declare(strict_types=1);

namespace App\Extension;

/**
 * Ressource dont le rattachement à l'organisation passe par un parent qui peut ne pas avoir de département (un
 * questionnaire d'établissement, par exemple) : elle relève alors de l'instance, pas d'un département, et le périmètre
 * d'organisation la laisse visible. Se distingue de DisponibleSansDepartementInterface, où c'est la ressource elle-même
 * qui porte la relation « departement ».
 */
interface DepartementFacultatifInterface
{
}
