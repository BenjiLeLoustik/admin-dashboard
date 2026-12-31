<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Operation;
use App\Repository\OperationRepository;
use App\Site\OperationManager;
use App\Site\Site;
use App\Site\SiteException;
use App\Site\SiteFinder;
use NeoPHP\Component\Controller\Contract\AbstractController;
use NeoPHP\Component\Http\Request\Request;
use NeoPHP\Component\Http\Response\Response;

abstract class AbstractSiteController extends AbstractController
{
    protected const DOMAIN = '[a-z0-9-]+(?:\.[a-z0-9-]+)+';

    protected const CSRF_ID = 'site';

    protected const NO_STORE = ['Cache-Control' => 'no-store'];

    protected const EXPIRED = 'La page a expiré. Recommence.';

    public function __construct(
        protected SiteFinder $sites,
        protected OperationManager $manager,
        protected OperationRepository $operations,
    ) {
    }

    protected function launch(Operation $operation): Response
    {
        $this->manager->launch($operation);

        return $this->redirectToRoute('site_operation', ['id' => $operation->getId()]);
    }

    protected function site(string $domain): Site
    {
        return $this->sites->find($domain) ?? throw $this->createNotFoundException('Site introuvable.');
    }

    protected function loadOperation(int $id): Operation
    {
        $operation = $this->operations->find($id);

        if (!$operation instanceof Operation) {
            throw $this->createNotFoundException('Opération introuvable.');
        }

        $this->manager->settle($operation);

        return $operation;
    }

    protected function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_ID, $request->request->getString('_token'))) {
            throw new SiteException(self::EXPIRED);
        }
    }

    protected function author(): string
    {
        return (string) $this->getUser()?->getUserIdentifier();
    }
}
