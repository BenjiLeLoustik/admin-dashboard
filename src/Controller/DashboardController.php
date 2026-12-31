<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\OperationRepository;
use App\Server\ServerProbe;
use App\Site\OperationManager;
use App\Site\SiteFinder;
use NeoPHP\Component\Controller\Contract\AbstractController;
use NeoPHP\Component\Http\Response\Response;
use NeoPHP\Component\Routing\Attribute\Route;

#[Route('/', name: 'dashboard_')]
class DashboardController extends AbstractController
{
    private const OPERATIONS = 5;

    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(
        ServerProbe $probe,
        SiteFinder $sites,
        OperationRepository $repository,
        OperationManager $manager,
    ): Response {
        $operations = $repository->findBy([], ['id' => 'DESC'], self::OPERATIONS);

        foreach ($operations as $operation) {
            $manager->settle($operation);
        }

        return $this->render('dashboard/index.html.twig', [
            'server' => $probe->read(),
            'sites' => $sites->all(),
            'operations' => $operations,
        ]);
    }

    /** HTML fragment polled by assets/js/dashboard.js. */
    #[Route('/status', name: 'status', methods: ['GET'])]
    public function status(ServerProbe $probe): Response
    {
        return $this->render('dashboard/_status.html.twig', ['server' => $probe->read()], 200, ['Cache-Control' => 'no-store']);
    }
}
