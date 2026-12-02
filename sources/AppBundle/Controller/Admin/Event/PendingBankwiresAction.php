<?php

declare(strict_types=1);

namespace AppBundle\Controller\Admin\Event;

use AppBundle\Email\Emails;
use AppBundle\Event\Invoice\EventInvoiceMailer;
use AppBundle\Email\Mailer\MailUser;
use AppBundle\Event\AdminEventSelection;
use AppBundle\Event\Model\Event;
use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Invoice\VirementEnAttente;
use AppBundle\Event\Model\Repository\TicketRepository;
use AppBundle\Event\Model\Ticket;
use DateTime;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EVENT_WRITER')]
class PendingBankwiresAction extends AbstractController
{
    public function __construct(
        private readonly FactureRepository $invoiceRepository,
        private readonly TicketRepository $ticketRepository,
        private readonly Emails $emails,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly EventInvoiceMailer $invoiceMailer,
    ) {}

    public function __invoke(Request $request, AdminEventSelection $eventSelection): Response
    {
        $id = $request->query->get('id');

        $event = $eventSelection->event;

        if ($request->isMethod(Request::METHOD_POST)) {
            if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('admin_event_bankwires',
                $request->request->get('token')))) {
                $this->addFlash('error', 'Erreur de token CSRF, veuillez réessayer');
            } else {
                $reference = $request->request->getString('bankwireReceived');
                $facture = $this->invoiceRepository->getByReference($reference);
                if ($facture === null) {
                    throw $this->createNotFoundException(sprintf('No invoice with this reference: "%s"', $reference));
                }
                $this->setInvoicePaid($event, $facture);
            }
        }

        return $this->render('admin/event/bankwires.html.twig', [
            'pendingBankwires' => $this->getVirementsEnAttente($event),
            'event' => $event,
            'title' => 'Virements en attente',
            'token' => $this->csrfTokenManager->getToken('admin_event_bankwires'),
            'event_select_form' => $eventSelection->selectForm(),
        ]);
    }

    /**
     * @return list<VirementEnAttente>
     */
    private function getVirementsEnAttente(Event $event): array
    {
        $virements = [];
        foreach ($this->invoiceRepository->getPendingBankwires((int) $event->getId()) as $facture) {
            /** @var list<Ticket> $inscriptions */
            $inscriptions = iterator_to_array($this->ticketRepository->getByReference($facture->reference), false);
            $virements[] = new VirementEnAttente($facture, $inscriptions);
        }

        return $virements;
    }

    private function setInvoicePaid(Event $event, Facture $facture): void
    {
        $facture->etat = Ticket::STATUS_PAID;
        $facture->dateReglement = new DateTime();
        $this->invoiceRepository->save($facture);
        $tickets = $this->ticketRepository->getByReference($facture->reference);

        $this->invoiceMailer->send($facture->reference);
        $this->addFlash('notice', sprintf('La facture %s a été marquée comme payée', $facture->reference));

        foreach ($tickets as $ticket) {
            $ticket
                ->setStatus(Ticket::STATUS_PAID)
                ->setInvoiceStatus(Ticket::INVOICE_SENT);
            $this->ticketRepository->save($ticket);

            $this->eventDispatcher->addListener(KernelEvents::TERMINATE, function () use ($event, $ticket): int {
                $this->emails->sendInscription($event, new MailUser($ticket->getEmail(), $ticket->getLabel()));

                return 1;
            });
        }
    }
}
