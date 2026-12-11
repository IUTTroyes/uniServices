<?php

namespace MessageBundle;

use App\Bundle\ModuleBundle;

/** Services, entités, templates et routes : voir App\Bundle\ModuleBundle. */
class MessageBundle extends ModuleBundle
{
    /** Templates appelés sans espace de noms (ex. emails/…). */
    protected bool $templatesGlobaux = true;
}
