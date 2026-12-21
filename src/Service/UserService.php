<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\UserRepository;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use App\Service\UploadFileService;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use App\DTO\UpdateUserDTO;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Doctrine\ORM\Exception\ORMException;

class UserService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $userRepository,
        private readonly ValidatorInterface $validator,
        private readonly UploadFileService $upload,
        private readonly UserPasswordHasherInterface $hash
    ) {}

    public function editProfile(UpdateUserDTO $userDTO): array
    {
        $errors = $this->validator->validate($userDTO);

        //Test si on a des erreurs de validation
        if (count($errors) > 0) {
            //récupération du premier message d'erreur
            return ["type" => "warning", "message" => $errors[0]->getMessage()];
        }

        //Récupération d'un compte
        $existUser = $this->userRepository->findOneBy(["email" => $userDTO->updateEmail]);

        //Test si l'email est différent du précédent et n'existe pas déja
        if ($userDTO->updateEmail != $userDTO->email && $existUser) {
            return ["type" => "danger", "message" => "Le compte existe déja"];
        }


        //Récupération du compte et mise à jour
        $user = $this->userRepository->findOneBy(["email" => $userDTO->email]);
        $user
            ->setFirstname($userDTO->firstname)
            ->setlastname($userDTO->lastname)
            ->setEmail($userDTO->updateEmail == "" ? $userDTO->email : $userDTO->updateEmail);

        //Récupération du fichier
        if ($userDTO->file) {
            try {
                //Appel du service
                $newFilename = $this->upload->upload($userDTO->file);
                //Set du nom du fichier renommé
                $user->setIcon($newFilename);
            } catch (FileException $e) {
                return ["type" => "warning", "message" => $e->getMessage()];
            }
        }
        //Persist et flush du compte User
        $this->em->persist($user);
        $this->em->flush();

        return ["type" => "success", "message" => "Le compte a été mise à jour"];
    }

    public function create(User $user, ?UploadedFile $file = null): array
    {
        //Setter le nom de l'image
        $user->setIcon('profil.png');

        //Vérifier si le compte n'existe pas déja
        if ($this->userRepository->findOneBy(["email" => $user->getEmail()])) {

            return ["type" => "danger", "message" => "Le compte " . $user->getEmail() . " existe déja"];
        }
   
        //Erreur de validations
        $errors = $this->validator->validate($user);

        //Test si on a des erreurs de validation
        if (count($errors) > 0) {
            //récupération du premier message d'erreur
            return ["type" => "warning", "message" => $errors[0]->getMessage()];
        }

        //Récupération du fichier
        if ($file) {
            try {
                //Appel du service
                $newFilename = $this->upload->upload($file);
                //Set du nom du fichier renommé
                $user->setIcon($newFilename);
            } catch (FileException $e) {
                return ["type" => "warning", "message" => $e->getMessage()];
            }
        }

        try {
            $user->setPassword($this->hash->hashPassword($user, $user->getPassword()));
            //persister
            $this->em->persist($user);
            //flush
            $this->em->flush();
        } catch (ORMException $or) {

            return ["type" => "danger", "message" => "Enregistrement impossible"];
        }

        return ["type" => "success", "message" => "Le compte " . $user->getEmail() . " a été ajouté"];
    }


    public function changePassword(
        User $user,
        string $plainPassword
    ): void {

        // TODO : hacher le mot de passe avec le hasher injecté.
        $user->setPassword($this->hash->hashPassword($user, $plainPassword));
        // TODO : affecter le hash à l'entité User.
        try {
            // TODO : enregistrer la modification avec Doctrine.
            $this->em->flush();

        } catch(ORMException $e) {

        }
    }
}
