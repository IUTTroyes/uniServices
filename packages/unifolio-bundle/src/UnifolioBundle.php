<?php

namespace UnifolioBundle;

use App\Bundle\ModuleBundle;

/** Services, entités, templates et routes : voir App\Bundle\ModuleBundle. */
class UnifolioBundle extends ModuleBundle
{
    /** Templates appelés sans espace de noms (ex. emails/…). */
    protected bool $templatesGlobaux = true;
}
