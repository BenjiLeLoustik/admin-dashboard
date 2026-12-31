<?php

declare(strict_types=1);

namespace App\Error;

use NeoPHP\Component\Event\Attribute\AsListener;
use NeoPHP\Component\Exception\ExceptionManagerInterface;
use NeoPHP\Component\Http\Response\JsonResponse;
use NeoPHP\Component\Http\Response\Response;
use NeoPHP\Component\Kernel\Event\ExceptionEvent;
use NeoPHP\Component\View\ViewManagerInterface;
use Throwable;

class ErrorListener
{
    public function __construct(private ViewManagerInterface $views, private ExceptionManagerInterface $exceptions)
    {
    }

    /** After the firewall (priority 8), which sends the visitors to the login page. */
    #[AsListener(priority: 6)]
    public function onException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        $status = $this->exceptions->getStatusCode($exception);

        // In development, the page of the framework shows the details of the error
        if ($event->getKernel()->isDebug() && $status >= 500) {
            return;
        }

        [$title, $message] = match (true) {
            $status === 403 => ['Accès refusé', 'Ton compte n’a pas le droit d’ouvrir cette page.'],
            $status === 404 => ['Page introuvable', 'Cette page n’existe pas ou a été supprimée.'],
            $status === 429 => ['Trop de demandes', 'Attends un peu avant de réessayer.'],
            $status >= 500 => ['Une erreur est survenue', 'Le détail est dans les journaux du serveur, dossier var/log.'],
            default => ['Demande refusée', 'Cette action n’est pas possible.'],
        };
        $headers = ['Cache-Control' => 'no-store', ...$this->exceptions->getHeaders($exception)];
        $request = $event->getRequest();

        if ($request->isXmlHttpRequest() || $request->wantsJson()) {
            $event->setResponse(new JsonResponse(['error' => $title], $status, $headers));

            return;
        }

        try {
            $content = $this->views->render('error/error.html.twig', ['status' => $status, 'title' => $title, 'message' => $message]);
        } catch (Throwable) {
            // The template itself is broken: the page of the framework is used
            return;
        }

        $event->setResponse(new Response($content, $status, $headers));
    }
}
