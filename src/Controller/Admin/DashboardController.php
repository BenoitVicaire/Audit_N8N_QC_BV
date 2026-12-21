<?php

namespace App\Controller\Admin;

use App\Service\BookService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use App\DTO\DashboardStatsDTO;
use App\Service\StatisticsService;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{

    public function __construct(
        private readonly StatisticsService $statistics
    ) {}

    public function index(): Response
    {
        $dashboardStats = $this->statistics->getDashboardStats();
        
        return $this->render('admin/dashboard.html.twig', [
            'stats' => $dashboardStats,
        ]);
    }


    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Book Library');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Dashboard', 'fa fa-home');
        yield MenuItem::linkToRoute('Home', 'fa fa-home', 'app_home' );
        yield MenuItem::linkTo(BookCrudController::class, 'Book', 'fa-solid fa-book');
        yield MenuItem::linkTo(CategoryCrudController::class, 'Category', 'fa-solid fa-tag');
        yield MenuItem::linkTo(UserCrudController::class, 'User', 'fa-regular fa-user');
        yield MenuItem::linkTo(ProfilIconCrudController::class, 'ProfilIcon', 'fa-regular fa-image');
    }

}
