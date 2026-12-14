<?php

declare(strict_types=1);

namespace App\Client\Presentation\Http;

use App\Client\Application\Command\AddContact\AddContactCommand;
use App\Client\Application\Command\AddContact\AddContactHandler;
use App\Client\Application\Command\DeactivateContact\DeactivateContactCommand;
use App\Client\Application\Command\DeactivateContact\DeactivateContactHandler;
use App\Client\Application\Command\ReactivateContact\ReactivateContactCommand;
use App\Client\Application\Command\ReactivateContact\ReactivateContactHandler;
use App\Client\Application\Command\SoftDeleteContact\SoftDeleteContactCommand;
use App\Client\Application\Command\SoftDeleteContact\SoftDeleteContactHandler;
use App\Client\Application\Exception\ClientNotFoundException;
use App\Client\Application\Exception\ContactNotFoundException;
use App\Identity\Application\Exception\RoleNotFoundException;
use App\Identity\Application\Exception\UsernameAlreadyExistsException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/clients/{clientId}')]
final class ContactController extends AbstractController
{
    #[IsGranted('contact.create')]
    #[Route('/create', name: 'contact_create', methods: ['POST'])]
    public function createContact(
        string $clientId,
        Request $request,
        AddContactHandler $addContact,
    ): Response {
        $firstName       = trim((string) $request->request->get('first_name', ''));
        $lastName        = trim((string) $request->request->get('last_name', ''));
        $email           = trim((string) $request->request->get('email', ''));
        $phoneNumber     = trim((string) $request->request->get('phone_number', ''));
        $role            = trim((string) $request->request->get('role', ''));
        $username        = trim((string) $request->request->get('username', ''));
        $password        = (string) $request->request->get('password', '');
        $passwordConfirm = (string) $request->request->get('password_confirm', '');

        if ($password !== $passwordConfirm) {
            $this->addFlash('error', 'Las contraseñas no coinciden.');

            return $this->redirectToRoute('client_show', ['id' => $clientId]);
        }

        try {
            ($addContact)(new AddContactCommand(
                clientId:    $clientId,
                firstName:   $firstName,
                lastName:    $lastName,
                email:       $email,
                phoneNumber: $phoneNumber,
                role:        $role,
                username:    $username,
                rawPassword: $password,
            ));

            $this->addFlash('success', 'Contacto agregado con acceso al portal.');
        } catch (ClientNotFoundException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (UsernameAlreadyExistsException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (RoleNotFoundException) {
            $this->addFlash('error', 'El rol de contacto no está configurado.');
        } catch (DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('client_show', ['id' => $clientId]);
    }

    #[IsGranted('contact.update')]
    #[Route('/{contactId}/deactivate', name: 'contact_deactivate', methods: ['POST'])]
    public function deactivateContact(
        string $clientId,
        string $contactId,
        DeactivateContactHandler $deactivateContact,
    ): Response {
        try {
            ($deactivateContact)(new DeactivateContactCommand($contactId));
            $this->addFlash('success', 'Contacto desactivado.');
        } catch (ContactNotFoundException) {
            throw $this->createNotFoundException('Contacto no encontrado.');
        } catch (DomainException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('client_show', ['id' => $clientId]);
    }

    #[IsGranted('contact.update')]
    #[Route('/{contactId}/reactivate', name: 'contact_reactivate', methods: ['POST'])]
    public function reactivateContact(
        string $clientId,
        string $contactId,
        ReactivateContactHandler $reactivateContact,
    ): Response {
        try {
            ($reactivateContact)(new ReactivateContactCommand($contactId));
            $this->addFlash('success', 'Contacto reactivado.');
        } catch (ContactNotFoundException) {
            throw $this->createNotFoundException('Contacto no encontrado.');
        } catch (DomainException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('client_show', ['id' => $clientId]);
    }

    #[IsGranted('contact.delete')]
    #[Route('/{contactId}/delete', name: 'contact_delete', methods: ['POST'])]
    public function deleteContact(
        string $clientId,
        string $contactId,
        SoftDeleteContactHandler $deleteContact,
    ): Response {
        try {
            ($deleteContact)(new SoftDeleteContactCommand($contactId));
            $this->addFlash('success', 'Contacto eliminado lógicamente.');
        } catch (ContactNotFoundException) {
            throw $this->createNotFoundException('Contacto no encontrado.');
        } catch (DomainException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('client_show', ['id' => $clientId]);
    }
}
