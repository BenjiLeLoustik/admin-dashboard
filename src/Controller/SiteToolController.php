<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Operation;
use App\Site\CommandParser;
use App\Site\Enum\OperationType;
use App\Site\Git;
use App\Site\LogReader;
use App\Site\SiteException;
use NeoPHP\Component\Http\Request\Request;
use NeoPHP\Component\Http\Response\Response;
use NeoPHP\Component\Routing\Attribute\Route;
use NeoPHP\Package\Security\Attribute\IsGranted;

/** Tabs of a site: deployments, commands, logs. */
#[Route('/sites/{domain}', name: 'site_', requirements: ['domain' => self::DOMAIN])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class SiteToolController extends AbstractSiteController
{
    #[Route('/deployments', name: 'deployments', methods: ['GET'])]
    public function deployments(string $domain, Git $git): Response
    {
        $site = $this->site($domain);

        return $this->render('sites/deployments.html.twig', [
            'site' => $site,
            'active' => $this->manager->active($domain),
            'deployments' => $site->commit !== null ? $git->deployments($site->path) : [],
            'operations' => $this->operations->byCommit($domain),
        ]);
    }

    #[Route('/commands', name: 'commands', methods: ['GET', 'POST'])]
    public function commands(string $domain, Request $request, CommandParser $parser): Response
    {
        $site = $this->site($domain);
        $command = trim($request->request->getString('command'));
        $error = null;

        if ($request->getMethod() === 'POST') {
            try {
                $this->checkToken($request);
                // Checked here to answer at once; parsed again by the background process
                $parser->parse($command, $site->path);

                return $this->launch(new Operation(OperationType::Command, $domain, $this->author(), command: $command));
            } catch (SiteException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('sites/commands.html.twig', [
            'site' => $site,
            'active' => $this->manager->active($domain),
            'command' => $command,
            'error' => $error,
            'maxLength' => CommandParser::MAX_LENGTH,
            'operations' => $this->operations->commands($domain),
        ], $error !== null ? 422 : 200);
    }

    #[Route('/logs', name: 'logs', methods: ['GET'])]
    public function logs(string $domain, Request $request, LogReader $reader): Response
    {
        $site = $this->site($domain);
        $files = $reader->files($site->path);
        $file = $request->query->getString('file');
        $file = in_array($file, $files, true) ? $file : ($files[0] ?? null);

        return $this->render('sites/logs.html.twig', [
            'site' => $site,
            'files' => $files,
            'file' => $file,
            'log' => $file !== null ? $reader->read($site->path, $file) : '',
        ], 200, self::NO_STORE);
    }
}
