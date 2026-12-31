<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\Utilisateur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,HttpException,UnprocessableEntityHttpException};
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Personal credentials are independent of tenant selection and grant no tenant authority. */
final class WorkspacePasswordChange
{
    public function __construct(private EntityManagerInterface $em,private UserPasswordHasherInterface $hasher,private ActivityLogService $activity){}
    public function change(Utilisateur $caller,Request $request): array
    {
        $raw=$request->getContent();if(strlen($raw)>32768)throw new HttpException(413,'Password request is too large.');
        try{$data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($data)||!str_starts_with(ltrim($raw),'{')||array_diff(array_keys($data),['currentPassword','newPassword']))throw new UnprocessableEntityHttpException('Use only currentPassword and newPassword.');
        foreach(['currentPassword','newPassword'] as $field)if(!is_string($data[$field]??null)||$data[$field]===''||str_contains($data[$field],"\0")||strlen($data[$field])>4096)throw new BadRequestHttpException('Both password fields must contain valid text.');
        if(!$caller->getId())throw new AccessDeniedHttpException('An active account is required.');
        $result=$this->em->wrapInTransaction(function()use($caller,$data):array{
            $user=$this->em->find(Utilisateur::class,$caller->getId(),LockMode::PESSIMISTIC_WRITE);if(!$user)throw new AccessDeniedHttpException('An active account is required.');$this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);if(!$user->isActif())throw new AccessDeniedHttpException('An active account is required.');
            if(!$this->hasher->isPasswordValid($user,$data['currentPassword'])){$user->setFailedPasswordAttempts(min(2147483647,max(0,$user->getFailedPasswordAttempts())+1));$this->em->flush();return ['incorrect'=>true];}
            $password=$data['newPassword'];if(strlen($password)>72)throw new BadRequestHttpException('New password is too long.');if(strlen($password)<8||!preg_match('/[A-Z]/',$password)||!preg_match('/[0-9]/',$password)||!preg_match('/[^A-Za-z0-9]/',$password))throw new BadRequestHttpException('Use at least 8 characters with an uppercase letter, a number and a special character.');
            if($this->hasher->isPasswordValid($user,$password))throw new BadRequestHttpException('Choose a different password.');
            $forced=$user->isMustChangePassword();$now=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$user->setPassword($this->hasher->hashPassword($user,$password));$user->setMustChangePassword(false);$user->setLastPasswordChangeAt($now);$user->setFailedPasswordAttempts(0);$user->setPasswordLockedUntil(null);$user->setEditAu($now);$this->em->flush();
            $this->activity->logCreate('UserPasswordChange',$user->getId(),['actorUserId'=>$user->getId(),'passwordChanged'=>true,'forcedChangeCleared'=>$forced,'changedAt'=>$now->format(DATE_ATOM)]);
            return ['message'=>'Password changed successfully'];
        });
        // Failed-attempt state commits, while the password and forced-change flag stay intact.
        if(isset($result['incorrect']))throw new BadRequestHttpException('Current password is incorrect.');return $result;
    }
}
