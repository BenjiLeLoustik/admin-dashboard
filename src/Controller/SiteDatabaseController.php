<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Operation;
use App\Site\Database\SiteDatabase;
use App\Site\Database\SiteDatabaseFactory;
use App\Site\Enum\OperationType;
use App\Site\SiteException;
use NeoPHP\Component\Http\Request\Request;
use NeoPHP\Component\Http\Response\Response;
use NeoPHP\Component\Routing\Attribute\Route;
use NeoPHP\Package\Security\Attribute\IsGranted;

#[Route('/sites/{domain}/database', name: 'site_database_', requirements: ['domain' => self::DOMAIN])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class SiteDatabaseController extends AbstractSiteController
{
    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(string $domain, Request $request, SiteDatabaseFactory $factory): Response
    {
        $table = $request->query->getString('table');
        $page = max(1, $request->query->getInt('page', 1));
        $parameters = ['table' => null, 'pageNumber' => $page, 'columns' => []];

        return $this->page($domain, $factory, function (SiteDatabase $database, array $tables) use ($table, $parameters, $page): array {
            if (!in_array($table, $tables, true)) {
                return $parameters;
            }

            $columns = $database->columns($table);

            return ['table' => $table, 'columns' => $columns, 'result' => $database->rows($table, $page)] + $parameters;
        }, $parameters);
    }

    #[Route('/query', name: 'query', methods: ['GET', 'POST'])]
    public function query(string $domain, Request $request, SiteDatabaseFactory $factory): Response
    {
        $sql = trim($request->request->getString('sql'));
        $write = $request->request->getString('write') === '1';
        $parameters = ['sql' => $sql, 'write' => $write, 'query' => true];

        return $this->page($domain, $factory, function (SiteDatabase $database) use ($domain, $request, $sql, $write, $parameters): array {
            if ($request->getMethod() !== 'POST') {
                return $parameters;
            }

            $this->checkToken($request);

            if ($sql === '') {
                throw new SiteException('Écris une requête.');
            }

            if (!$write) {
                return ['result' => $database->query($sql, false)] + $parameters;
            }

            // A query allowed to change the data leaves a trace, even when it fails
            $operation = new Operation(OperationType::Sql, $domain, $this->author(), command: $sql);

            try {
                $result = $database->query($sql, true);
            } catch (SiteException $exception) {
                $this->manager->record($operation, false, $exception->getMessage());

                throw $exception;
            }

            $this->manager->record($operation, true, sprintf('Lignes modifiées : %d', $result->affected));

            return ['result' => $result] + $parameters;
        }, $parameters);
    }

    /**
     * @param callable(SiteDatabase, list<string>): array<string, mixed> $load
     * @param array<string, mixed>                                       $parameters used when $load fails
     */
    private function page(string $domain, SiteDatabaseFactory $factory, callable $load, array $parameters): Response
    {
        $site = $this->site($domain);
        $database = null;
        $tables = [];
        $error = null;

        try {
            $database = $factory->open($site);
            $tables = $database->tables();
            $parameters = $load($database, $tables);
        } catch (SiteException $exception) {
            $error = $exception->getMessage();
        }

        return $this->render('sites/database.html.twig', $parameters + [
            'site' => $site,
            'database' => $database,
            'tables' => $tables,
            'error' => $error,
            'result' => null,
            'table' => null,
            'columns' => [],
            'pageNumber' => 1,
            'query' => false,
            'sql' => '',
            'write' => false,
        ], 200, self::NO_STORE);
    }
}
