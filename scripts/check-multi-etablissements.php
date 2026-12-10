<?php

/** Contrôle HTTP transactionnel, exclusivement sur une base locale de développement. */
require dirname(__DIR__).'/back/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__).'/back/.env');
if (!in_array('--local-transaction', $argv, true) || ($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? '') !== 'dev') {
    throw new RuntimeException('Exécuter avec --local-transaction en environnement dev uniquement.');
}
$kernel = new App\Kernel('dev', true);
$kernel->boot();
$container = $kernel->getContainer();
$em = $container->get('doctrine')->getManager();
$db = $em->getConnection();
if (!in_array($db->getParams()['host'] ?? '', ['localhost', '127.0.0.1', '::1'], true)) {
    throw new RuntimeException('Ce contrôle refuse toute base distante.');
}
$verify = static function (bool $valid, string $label): void {
    if (!$valid) throw new RuntimeException($label);
    echo "OK — $label\n";
};
$db->beginTransaction();
try {
    $prefix = 'test-organisation-'.bin2hex(random_bytes(6));
    $a = (new App\Entity\Etablissement())->setLibelle($prefix.' A');
    $b = (new App\Entity\Etablissement())->setLibelle($prefix.' B')->setPedagogique(false);
    foreach ([$a, $b] as $entity) $em->persist($entity);
    $user = (new App\Entity\Users\Personnel())->setUsername($prefix)->setNom('Test')->setPrenom('Organisation')->setMailUniv($prefix.'@example.invalid');
    $em->persist($user);
    foreach ([$a, $b] as $e) {
        $membership = (new App\Entity\Personnel\PersonnelEtablissement())->setEtablissement($e)->setPackages(['finance', 'parcauto', 'intranet'])
            ->setPermissions($e === $a ? ['ROLE_FINANCE_MANAGER', 'ROLE_PARCAUTO_MANAGER', 'ROLE_SCOLARITE'] : []);
        $user->addEtablissementPersonnel($membership);
        $em->persist($membership);
    }
    $department = (new App\Entity\Structure\StructureDepartement())->setLibelle($prefix)->setActif(true)->setEtablissement($a);
    $service = (new App\Entity\Structure\StructureService())->setLibelle($prefix)->setEtablissement($b);
    $em->persist($department); $em->persist($service);
    foreach (['local' => $a, 'partage' => $b, 'prive' => $b] as $name => $owner) {
        $v = new ParcautoBundle\Entity\Vehicule(substr($prefix, -8).$name, $prefix.' '.$name, 'Test', 'essence', 0);
        $v->etablissement = $owner;
        if ($name === 'partage') $v->etablissementsAutorises->add($a);
        $em->persist($v);
    }
    $serviceA = (new App\Entity\Structure\StructureService())->setLibelle($prefix.' A')->setEtablissement($a);
    $em->persist($serviceA);
    $categories = []; $tickets = []; $documents = [];
    foreach (['a' => $serviceA, 'b' => $service] as $key => $structure) {
        $category = (new HelpdeskBundle\Entity\HelpdeskCategorie())->setLibelle($prefix)->setService($structure);
        $ticket = (new HelpdeskBundle\Entity\HelpdeskTicket())->setSubject($prefix)->setAuteur($user)->setHelpdeskCategorie($category);
        $document = (new DocumentBundle\Entity\DocumentCategory())->setLibelle($prefix)->setEtablissement($structure->getEtablissement());
        foreach ([$category, $ticket, $document] as $entity) $em->persist($entity);
        $categories[$key] = $category; $tickets[$key] = $ticket; $documents[$key] = $document;
    }
    $sharedDocument = (new DocumentBundle\Entity\DocumentCategory())->setLibelle($prefix.' partagé')->setEtablissement($b)->setPartageInstance(true);
    $em->persist($sharedDocument);
    $event = (new App\Entity\Edt\EdtEvent())->setPersonnel($user)->setTypeEvenement(App\Enum\TypeEvenementEdt::Personnel);
    $em->persist($event);
    $em->flush();
    $request = static function (string $uri, ?int $institution, int $expected, ?int $departmentId = null) use ($kernel, $container, $user, $verify): array {
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer '.$container->get('lexik_jwt_authentication.jwt_manager')->create($user), 'HTTP_ACCEPT' => 'application/ld+json'];
        if ($institution !== null) $headers['HTTP_X_ETABLISSEMENT'] = (string) $institution;
        if ($departmentId !== null) $headers['HTTP_X_DEPARTEMENT'] = (string) $departmentId;
        $req = Symfony\Component\HttpFoundation\Request::create($uri, 'GET', server: $headers);
        $response = $kernel->handle($req);
        $verify($response->getStatusCode() === $expected, $uri.' → '.$expected.' (reçu '.$response->getStatusCode().')');
        return json_decode($response->getContent(), true) ?? [];
    };
    $context = $request('/api/organisation/contexte', null, 200);
    $verify(count($context['etablissements']) === 2, 'Deux rattachements directs, sans département personnel');
    $request('/api/organisation/contexte', 2147483647, 403);
    $request('/api/organisation/administration', $a->getId(), 403);
    $securityA = $request('/api/me/security-context', $a->getId(), 200, $department->getId());
    $verify(in_array('ROLE_FINANCE_MANAGER', $securityA['permissions'], true), 'Habilitation financière dans A');
    $securityB = $request('/api/me/security-context', $b->getId(), 200);
    $verify(!in_array('ROLE_FINANCE_MANAGER', $securityB['permissions'], true), 'Absence de promotion de droits vers B');
    $verify(!in_array('intranet', $securityB['packages'], true), 'Module pédagogique désactivé pour B administratif');
    $request('/api/me/security-context', $b->getId(), 403, $department->getId());
    $departments = $request('/api/structure_departements', $a->getId(), 200);
    $members = $departments['member'] ?? $departments['hydra:member'] ?? [];
    $verify(count($members) === 1 && $members[0]['id'] === $department->getId(), 'Collection limitée aux départements de A');
    $request('/api/structure_departements/'.$department->getId(), $b->getId(), 404);
    $request('/api/helpdesk_tickets/'.$tickets['a']->getId(), $a->getId(), 200);
    $request('/api/helpdesk_tickets/'.$tickets['b']->getId(), $a->getId(), 404);
    $request('/api/helpdesk_tickets/'.$tickets['b']->getId(), $b->getId(), 200);
    $request('/api/document_categories/'.$documents['a']->getId(), $a->getId(), 200);
    $request('/api/document_categories/'.$documents['b']->getId(), $a->getId(), 404);
    $request('/api/document_categories/'.$sharedDocument->getId(), $a->getId(), 200);
    $request('/api/edt_events/'.$event->getId(), $a->getId(), 200);
    $parc = $request('/api/parcauto', $a->getId(), 200);
    $verify(count($parc['vehicules']) === 2, 'Véhicule local et véhicule explicitement mutualisé seulement');
    $request('/api/parcauto?perimetre=instance', $a->getId(), 403);
    $db->update('personnel', ['instance_packages' => json_encode(['parcauto']), 'instance_permissions' => json_encode(['ROLE_PARCAUTO_MANAGER'])], ['id' => $user->getId()]);
    $kernel->getContainer()->get('doctrine')->getManager()->clear();
    $global = $request('/api/parcauto?perimetre=instance', $a->getId(), 200);
    $verify(count($global['vehicules']) >= 3, 'Vue globale avec habilitation d’instance');
} finally {
    if ($db->isTransactionActive()) $db->rollBack();
    $em->clear();
    echo "Transaction annulée : aucune donnée de test conservée.\n";
    $kernel->shutdown();
}
