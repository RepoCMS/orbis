<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Inventory\Application\Command\CreateLocation\CreateLocationCommand;
use App\Inventory\Application\Command\CreateLocation\CreateLocationHandler;
use App\Inventory\Application\Command\DeleteLocation\DeleteLocationCommand;
use App\Inventory\Application\Command\DeleteLocation\DeleteLocationHandler;
use App\Inventory\Application\Command\RelocateLocationStock\RelocateLocationStockCommand;
use App\Inventory\Application\Command\RelocateLocationStock\RelocateLocationStockHandler;
use App\Inventory\Application\Command\UpdateLocation\UpdateLocationCommand;
use App\Inventory\Application\Command\UpdateLocation\UpdateLocationHandler;
use App\Inventory\Application\Exception\LocationHasStockException;
use App\Inventory\Application\Exception\LocationNotFoundException;
use App\Inventory\Application\Query\FindLocationById\FindLocationByIdHandler;
use App\Inventory\Application\Query\ListLocations\ListLocationsHandler;
use App\Inventory\Domain\Enums\LocationType;
use App\Location\Application\Query\ListCities\ListCitiesHandler;
use App\Location\Application\Query\ListCities\ListCitiesQuery;
use App\Organization\Application\Query\ListEmployees\ListEmployeesHandler;
use App\Organization\Application\Query\ListEmployees\ListEmployeesQuery;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/inventory/locations')]
final class LocationController extends AbstractController
{
    #[IsGranted('inventory.view')]
    #[Route('', name: 'inventory_location_list', methods: ['GET'])]
    public function list(ListLocationsHandler $handler, ListEmployeesHandler $listEmployees): Response
    {
        $employeeNames = [];
        foreach (($listEmployees)(new ListEmployeesQuery())->items as $employee) {
            $employeeNames[$employee->id] = $employee->fullName;
        }

        return $this->render('inventory/location/list.html.twig', [
            'locations'     => $handler(),
            'types'         => LocationType::cases(),
            'employeeNames' => $employeeNames,
        ]);
    }

    #[IsGranted('inventory.create')]
    #[Route('/new', name: 'inventory_location_new', methods: ['GET'])]
    public function newForm(ListCitiesHandler $listCities, ListEmployeesHandler $listEmployees): Response
    {
        return $this->render('inventory/location/form.html.twig', [
            'errors'    => [],
            'input'     => [],
            'types'     => LocationType::cases(),
            'cities'    => ($listCities)(new ListCitiesQuery()),
            'employees' => ($listEmployees)(new ListEmployeesQuery())->items,
        ]);
    }

    #[IsGranted('inventory.create')]
    #[Route('', name: 'inventory_location_create', methods: ['POST'])]
    public function create(
        Request $request,
        CreateLocationHandler $handler,
        ListCitiesHandler $listCities,
        ListEmployeesHandler $listEmployees,
    ): Response {
        $name       = trim((string) $request->request->get('name', ''));
        $city       = trim((string) $request->request->get('city', ''));
        $address    = trim((string) $request->request->get('address', ''));
        $type       = trim((string) $request->request->get('type', ''));
        $employeeId = $this->optionalString($request->request->get('employee_id'));

        try {
            ($handler)(new CreateLocationCommand($name, $city, $address, $type, $employeeId));
            $this->addFlash('success', sprintf('Ubicación "%s" creada.', $name));

            return $this->redirectToRoute('inventory_location_list');
        } catch (DomainException $e) {
            return $this->render('inventory/location/form.html.twig', [
                'errors'    => [$e->getMessage()],
                'input'     => [
                    'name'        => $name,
                    'city'        => $city,
                    'address'     => $address,
                    'type'        => $type,
                    'employee_id' => $employeeId,
                ],
                'types'     => LocationType::cases(),
                'cities'    => ($listCities)(new ListCitiesQuery()),
                'employees' => ($listEmployees)(new ListEmployeesQuery())->items,
            ], new Response(null, 422));
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}', name: 'inventory_location_show', methods: ['GET'])]
    public function show(string $id, FindLocationByIdHandler $findLocation): Response
    {
        try {
            $location = $findLocation($id);
        } catch (LocationNotFoundException $e) {
            throw $this->createNotFoundException($e->getMessage());
        }

        return $this->render('inventory/location/show.html.twig', [
            'location' => $location,
        ]);
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/edit', name: 'inventory_location_edit', methods: ['GET'])]
    public function editForm(string $id, FindLocationByIdHandler $findLocation, ListCitiesHandler $listCities, ListEmployeesHandler $listEmployees): Response
    {
        try {
            $location = $findLocation($id);
        } catch (LocationNotFoundException $e) {
            throw $this->createNotFoundException($e->getMessage());
        }

        return $this->render('inventory/location/form.html.twig', [
            'location'  => $location,
            'errors'    => [],
            'input'     => [
                'name'        => $location->name,
                'city'        => $location->city,
                'address'     => $location->address,
                'type'        => $location->type,
                'employee_id' => $location->employeeId,
            ],
            'types'     => LocationType::cases(),
            'cities'    => ($listCities)(new ListCitiesQuery()),
            'employees' => ($listEmployees)(new ListEmployeesQuery())->items,
        ]);
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}', name: 'inventory_location_update', methods: ['POST', 'PUT'])]
    public function update(
        string $id,
        Request $request,
        UpdateLocationHandler $handler,
        ListCitiesHandler $listCities,
        ListEmployeesHandler $listEmployees,
    ): Response {
        $name       = trim((string) $request->request->get('name', ''));
        $city       = trim((string) $request->request->get('city', ''));
        $address    = trim((string) $request->request->get('address', ''));
        $employeeId = $this->optionalString($request->request->get('employee_id'));

        try {
            ($handler)(new UpdateLocationCommand($id, $name, $city, $address, $employeeId));
            $this->addFlash('success', sprintf('Ubicación "%s" actualizada.', $name));

            return $this->redirectToRoute('inventory_location_show', ['id' => $id]);
        } catch (LocationNotFoundException $e) {
            throw $this->createNotFoundException($e->getMessage());
        } catch (DomainException $e) {
            return $this->render('inventory/location/form.html.twig', [
                'errors'    => [$e->getMessage()],
                'input'     => [
                    'name'        => $name,
                    'city'        => $city,
                    'address'     => $address,
                    'type'        => $request->request->get('type'),
                    'employee_id' => $employeeId,
                ],
                'types'     => LocationType::cases(),
                'cities'    => ($listCities)(new ListCitiesQuery()),
                'employees' => ($listEmployees)(new ListEmployeesQuery())->items,
            ], new Response(null, 422));
        }
    }

    #[IsGranted('inventory.delete')]
    #[Route('/{id}/delete', name: 'inventory_location_delete', methods: ['POST'])]
    public function delete(string $id, DeleteLocationHandler $handler): Response
    {
        try {
            ($handler)(new DeleteLocationCommand($id));
            $this->addFlash('success', 'Ubicación eliminada.');
        } catch (LocationNotFoundException | LocationHasStockException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('inventory_location_list');
    }

    #[IsGranted('inventory.delete')]
    #[Route('/{id}/relocate', name: 'inventory_location_relocate', methods: ['POST'])]
    public function relocate(string $id, Request $request, RelocateLocationStockHandler $handler): Response
    {
        $destinationLocationId = trim((string) $request->request->get('destination_location', ''));

        try {
            ($handler)(new RelocateLocationStockCommand($id, $destinationLocationId));
            $this->addFlash('success', 'Stock reubicado y ubicación eliminada correctamente.');
        } catch (LocationNotFoundException | DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('inventory_location_list');
    }

    private function optionalString(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }
}
