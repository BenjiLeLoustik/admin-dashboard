<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Operation;
use App\Site\Enum\OperationType;
use App\Site\EnvironmentFile;
use App\Site\Git;
use App\Site\GitHubUrl;
use App\Site\OperationStore;
use App\Site\Site;
use App\Site\SiteChecker;
use App\Site\SiteException;
use NeoPHP\Component\Http\Request\Request;
use NeoPHP\Component\Http\Response\Response;
use NeoPHP\Component\Routing\Attribute\Route;
use NeoPHP\Component\Session\SessionManagerInterface;
use NeoPHP\Package\Security\Attribute\IsGranted;

/**
 * These pages run code on the VPS and display secrets: the "remember me" cookie is not enough,
 * the password must have been typed during this session.
 */
#[Route('/sites', name: 'site_')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class SiteController extends AbstractSiteController
{
    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('sites/index.html.twig', ['sites' => $this->sites->all()]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, Git $git): Response
    {
        $values = [
            'name' => $request->request->getString('name'),
            'repository' => $request->request->getString('repository'),
            'branch' => trim($request->request->getString('branch')),
        ];
        $error = null;

        if ($request->getMethod() === 'POST') {
            try {
                $this->checkToken($request);
                $domain = $this->sites->newDomain($values['name']);
                $repository = GitHubUrl::normalize($values['repository']);
                $branch = $git->resolveBranch($repository, $values['branch']);

                return $this->launch(new Operation(OperationType::Create, $domain, $this->author(), $repository, $branch));
            } catch (SiteException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('sites/new.html.twig', [
            'values' => $values,
            'error' => $error,
            'domain' => $this->sites->domain(),
            'wildcardPath' => $this->sites->wildcardPath(),
            'canCreate' => $this->sites->canCreate(),
        ], $error !== null ? 422 : 200);
    }

    #[Route('/operations/{id}', name: 'operation', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function operation(int $id, OperationStore $store, Git $git): Response
    {
        $operation = $this->loadOperation($id);
        $site = $this->sites->find($operation->getDomain());

        return $this->render('sites/operation.html.twig', [
            'operation' => $operation,
            'log' => $store->log($id),
            'site' => $site,
            'commits' => $site !== null && $operation->getFromCommit() !== null && $operation->getToCommit() !== null
                ? $git->commits($site->path, $operation->getFromCommit(), $operation->getToCommit())
                : [],
        ], 200, self::NO_STORE);
    }

    #[Route('/operations/{id}/stop', name: 'operation_stop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function stop(int $id, Request $request): Response
    {
        try {
            $this->checkToken($request);
            $this->manager->stop($this->loadOperation($id));
        } catch (SiteException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('site_operation', ['id' => $id]);
    }

    #[Route('/operations/{id}/log', name: 'operation_log', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function operationLog(int $id, OperationStore $store): Response
    {
        $operation = $this->loadOperation($id);

        return $this->json([
            'status' => $operation->getStatus()->value,
            'log' => $store->log($id),
        ], 200, self::NO_STORE);
    }

    #[Route('/{domain}', name: 'show', requirements: ['domain' => self::DOMAIN], methods: ['GET'])]
    public function show(string $domain, EnvironmentFile $file): Response
    {
        $site = $this->site($domain);

        return $this->render('sites/show.html.twig', [
            'site' => $site,
            'active' => $this->manager->active($domain),
            'missing' => $this->missing($site, $file),
            'operations' => $this->operations->latest($domain, 5),
        ]);
    }

    #[Route('/{domain}/check', name: 'check', requirements: ['domain' => self::DOMAIN], methods: ['GET'])]
    public function check(string $domain, SiteChecker $checker, SessionManagerInterface $session): Response
    {
        $site = $this->site($domain);
        // The session file is locked: without this, the checks would block the other pages
        $session->save();

        return $this->json(['online' => $checker->online($site), 'version' => $checker->version($site)], 200, self::NO_STORE);
    }

    #[Route('/{domain}/update', name: 'update', requirements: ['domain' => self::DOMAIN], methods: ['POST'])]
    public function update(string $domain, Request $request): Response
    {
        return $this->act($domain, $request, fn (Site $site): Operation => new Operation(
            OperationType::Update,
            $site->domain,
            $this->author(),
            migrations: $site->neophp && $request->request->getString('migrations') === '1',
        ));
    }

    #[Route('/{domain}/migrate', name: 'migrate', requirements: ['domain' => self::DOMAIN], methods: ['POST'])]
    public function migrate(string $domain, Request $request): Response
    {
        return $this->act($domain, $request, fn (Site $site): Operation => new Operation(OperationType::Migrate, $site->domain, $this->author()));
    }

    #[Route('/{domain}/delete', name: 'delete', requirements: ['domain' => self::DOMAIN], methods: ['POST'])]
    public function delete(string $domain, Request $request): Response
    {
        return $this->act($domain, $request, function (Site $site) use ($request): Operation {
            if ($site->protected) {
                throw new SiteException('Ce site est protégé.');
            }

            if (trim($request->request->getString('confirmation')) !== $site->domain) {
                throw new SiteException('Le domaine saisi ne correspond pas. Rien n’a été supprimé.');
            }

            return new Operation(OperationType::Delete, $site->domain, $this->author());
        });
    }

    #[Route('/{domain}/env', name: 'env', requirements: ['domain' => self::DOMAIN], methods: ['GET', 'POST'])]
    public function environment(string $domain, Request $request, EnvironmentFile $file): Response
    {
        $site = $this->site($domain);
        $content = $file->read($site->path);
        $error = null;

        if ($request->getMethod() === 'POST') {
            $content = $request->request->getString('content');

            try {
                $this->checkToken($request);

                if ($this->manager->active($domain) !== null) {
                    throw new SiteException('Une opération est en cours sur ce site. Attends la fin pour enregistrer.');
                }

                $file->write($site->path, $content);

                $missing = $site->neophp ? $file->missing($site->path) : [];

                if ($missing !== []) {
                    throw new SiteException('Fichier enregistré, mais le site ne peut pas encore démarrer.');
                }

                if ($site->neophp) {
                    return $this->launch(new Operation(OperationType::Configure, $domain, $this->author()));
                }

                $this->addFlash('success', '.env.local enregistré.');

                return $this->redirectToRoute('site_show', ['domain' => $domain]);
            } catch (SiteException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('sites/env.html.twig', [
            'site' => $site,
            'content' => $content,
            'error' => $error,
            'missing' => $this->missing($site, $file),
        ], $error !== null ? 422 : 200, self::NO_STORE);
    }

    /** @return list<string> */
    private function missing(Site $site, EnvironmentFile $file): array
    {
        try {
            return $site->neophp ? $file->missing($site->path) : [];
        } catch (SiteException) {
            // Unreadable .env.local: the page must open to correct it
            return [];
        }
    }

    /** @param callable(Site): Operation $operation */
    private function act(string $domain, Request $request, callable $operation): Response
    {
        $site = $this->site($domain);

        try {
            $this->checkToken($request);

            return $this->launch($operation($site));
        } catch (SiteException $exception) {
            $this->addFlash('danger', $exception->getMessage());

            return $this->redirectToRoute('site_show', ['domain' => $domain]);
        }
    }
}
