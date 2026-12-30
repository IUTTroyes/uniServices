<?php

namespace App\Tests\Security;

use App\Controller\SecurityController;
use App\Entity\ResetToken;
use App\Entity\Users\Etudiant;
use App\Repository\EtudiantRepository;
use App\Repository\PersonnelRepository;
use App\Repository\ResetTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ReinitialisationMotDePasseTest extends TestCase
{
    public function testUnJetonValideEnregistreLeMotDePasseEtConsommeLeJeton(): void
    {
        $etudiant = new Etudiant();
        $jeton = $this->createStub(ResetToken::class);
        $jeton->method('getUser')->willReturn($etudiant);
        $jeton->method('isExpired')->willReturn(false);

        $jetons = $this->createStub(ResetTokenRepository::class);
        $jetons->method('findOneByTokenSecure')->willReturn($jeton);

        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturn('empreinte');
        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with($etudiant);
        $em->expects($this->once())->method('remove')->with($jeton);
        $em->expects($this->once())->method('flush');

        $controleur = new SecurityController(
            $this->createStub(EtudiantRepository::class),
            $this->createStub(PersonnelRepository::class),
            $jetons,
        );
        $reponse = $controleur->resetPassword(
            new Request(content: json_encode(['token' => 'secret', 'password' => 'Nouveau-mot-de-passe-1'])),
            $hasher,
            $validator,
            new RateLimiterFactory(['id' => 'test', 'policy' => 'no_limit'], new InMemoryStorage()),
            $em,
        );

        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame('empreinte', $etudiant->getPassword());
    }
}
