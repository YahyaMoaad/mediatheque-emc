<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\MediaType;
use App\Repository\SiteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Home page: presentation of the network and a search box for the catalogue.
 */
final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(SiteRepository $sites): Response
    {
        return $this->render('home/index.html.twig', [
            'query' => null,
            'mediaTypes' => MediaType::cases(),
            'sites' => $sites->findBy([], ['name' => 'ASC']),
        ]);
    }
}
