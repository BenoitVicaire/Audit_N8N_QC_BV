<?php

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Form\ChangePasswordType;
use App\Service\UserService;

class UserCrudController extends AbstractCrudController
{

    public function __construct(
        private readonly UserService $userService
    ) {}

    public static function getEntityFqcn(): string
    {
        return User::class;
    }


    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id')->hideOnForm(),
            TextField::new('firstname', 'Prénom'),
            TextField::new('lastname', 'Nom'),
            EmailField::new('email', 'Addresse Email'),
            TextField::new('plainPassword', 'Mot de passe')
                ->setFormType(RepeatedType::class)
                ->setFormTypeOptions(
                    [
                        'type' => PasswordType::class,
                        'first_options' => [
                            'label' => 'Password',
                            'hash_property_path' => 'password',
                        ],
                        'second_options' => ['label' => 'Confirm'],
                        'mapped' => false,
                    ]
                )
                ->onlyWhenCreating(),
            ImageField::new('icon', 'Image de profil')
                ->setBasePath('uploads/images/')
                ->setUploadDir('public/uploads/images/')
                ->hideOnIndex()
                ->setUploadedFileNamePattern('[uuid].[extension]'),
            AssociationField::new('profilIcon', 'Icone de profil')
                ->renderAsEmbeddedForm(
                    ProfilIconCrudController::class,
                    'create_profilIcon_inside_an_user',
                    'edit_profilIcon_inside_an_user'
                )
                ->hideOnIndex(),
            //Affichage de l'image de profil sur la page d'accueil
            ImageField::new('profilIcon?.url', 'Icône de profil')
                ->setBasePath('uploads/images/')
                ->setSortable(false)
                ->onlyOnIndex(),
        ];
    }


    public function configureActions(Actions $actions): Actions
    {
        $changePassword = Action::new(
            'changePassword',
            'Modifier le mot de passe',
            'fa fa-key'
        )->linkToCrudAction('changePassword');

        return $actions
            ->add(Crud::PAGE_INDEX, $changePassword)
            //Nom des boutons page liste
            ->update(Crud::PAGE_INDEX, Action::NEW, function (Action $action) {
                return $action->setIcon('fa-solid fa-plus')->setLabel('Ajouter');
            })
            ->update(Crud::PAGE_INDEX, Action::EDIT, function (Action $action) {
                return $action->setLabel('Modifier');
            })
            ->update(Crud::PAGE_INDEX, Action::DELETE, function (Action $action) {
                return $action->setLabel('Supprimer');
            })
            //nom des boutons page modifier
            ->update(Crud::PAGE_EDIT, Action::SAVE_AND_RETURN, function (Action $action) {
                return $action->setLabel('Sauvegarder');
            })
            ->remove(Crud::PAGE_EDIT, Action::SAVE_AND_CONTINUE)
            //nom des boutons page ajout
            ->update(Crud::PAGE_NEW, Action::SAVE_AND_RETURN, function (Action $action) {
                return $action->setLabel('Ajouter');
            })
            ->remove(Crud::PAGE_NEW, Action::SAVE_AND_ADD_ANOTHER)
        ;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setPageTitle('index', 'Liste Utilisateur')
            ->setPageTitle('edit', 'Modifier un Utilisateur')
            ->setPageTitle('new', 'Ajouter un Utilisateur')
        ;
    }

    #[AdminRoute(
        path: '/{id}/change-password',
        name: 'change_password',
        options: ['methods' => ['GET', 'POST']]
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function changePassword(
        #[MapEntity(id: 'id')] User $user,
        Request $request
    ): Response {

        $form = $this->createForm(ChangePasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // TODO : récupérer la valeur de plainPassword.
            $plainPassword = $form->get('plainPassword')->getData();
            // Pour le moment, afficher seulement un flash indiquant
            $this->userService->changePassword($user, $plainPassword);
            // que le formulaire est valide (aucune écriture en base).
            $this->addFlash('success', 'Le mot de passe a été modifié');

            return $this->redirectToRoute('admin_user_index');
        }
        // Réponse temporaire pour vérifier le routage.
        return $this->render('admin/user/change_password.html.twig', [
            'user' => $user,
            'form' => $form
        ]);
    }
}
