<?php

namespace App\Organisation;

use App\Entity\Users\Personnel;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;

#[AsEventListener]
final class ContexteEtablissementListener
{
    public function __construct(private ContexteEtablissement $contexte, private Security $security, private \App\Service\Etablissement\EtablissementSettingsService $settings, private \App\Security\UserEffectivePermissionService $permissions) {}

    public function __invoke(ControllerEvent $event): void
    {
        if ($event->isMainRequest() && $this->security->getUser() instanceof Personnel
            && $event->getRequest()->headers->has('X-Etablissement')) {
            $this->contexte->courant();
        }
        if (!$event->isMainRequest() || !($this->security->getUser() instanceof Personnel || $this->security->getUser() instanceof \App\Entity\Users\Etudiant)) return;
        if ($this->security->getUser() instanceof Personnel && $event->getRequest()->headers->has('X-Departement')) $this->permissions->getActiveDepartment($this->security->getUser());
        $resource = (string) $event->getRequest()->attributes->get('_api_resource_class', '');
        if ($resource === '') {
            $controller = $event->getController();
            if (is_array($controller) && is_object($controller[0])) $resource = $controller[0]::class;
        }
        $path = $event->getRequest()->getPathInfo();
        $bundle = preg_match('/^App\\\\Entity\\\\(?:Apc|Edt|Scolarite|Etudiant)\\\\/', $resource) ? 'intranet' : null;
        foreach (['finance', 'helpdesk', 'parcauto', 'questionnaire', 'unifolio', 'stage', 'intranet', 'document', 'message'] as $candidate) {
            if (str_starts_with(strtolower($resource), $candidate.'bundle\\') || preg_match('#^/api/'.$candidate.'(?:[/_]|$)#', $path)) {
                $bundle = $candidate === 'document' ? 'documents' : $candidate;
                break;
            }
        }
        if ($bundle !== null) {
            $user = $this->security->getUser();
            // Le super administrateur accède à tous les modules, même désactivés.
            if ($user instanceof Personnel && $this->permissions->isSuperAdmin($user)) return;
            $e = $this->contexte->courant();
            if ($e !== null && !$this->settings->bundleActif($e, $bundle)) {
                throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Application désactivée pour cet établissement.');
            }
        }
    }
}
