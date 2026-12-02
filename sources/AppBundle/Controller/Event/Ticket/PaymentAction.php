<?php

declare(strict_types=1);

namespace AppBundle\Controller\Event\Ticket;

use Afup\Site\Utils\Utils;
use AppBundle\Event\Invoice\EventInvoiceMailer;
use Afup\Site\Utils\Vat;
use AppBundle\Compta\BankAccount\BankAccountFactory;
use AppBundle\Controller\Event\EventActionHelper;
use AppBundle\Email\Emails;
use AppBundle\Email\Mailer\MailUser;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Model\Repository\TicketRepository;
use AppBundle\Event\Model\Ticket;
use AppBundle\Payment\PayboxFactory;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelEvents;

final class PaymentAction extends AbstractController
{
    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly LoggerInterface $logger,
        private readonly Emails $emails,
        private readonly FactureRepository $invoiceRepository,
        private readonly TicketRepository $ticketRepository,
        private readonly PayboxFactory $payboxFactory,
        private readonly EventActionHelper $eventActionHelper,
        private readonly EventInvoiceMailer $invoiceMailer,
    ) {}

    public function __invoke($eventSlug, Request $request): Response
    {
        $event = $this->eventActionHelper->getEvent($eventSlug);

        $invoiceRef = (string) $request->request->get('invoiceRef', $request->query->get('invoiceRef'));

        $facture = $this->invoiceRepository->getByReference($invoiceRef);

        if ($facture === null) {
            throw $this->createNotFoundException(sprintf('Could not find invoice with reference "%s"', $invoiceRef));
        }

        if ($facture->etat === Ticket::STATUS_PAID) {
            $this->logger->warning(
                sprintf('Invoice %s already paid, cannot show the paymentAction', $invoiceRef),
            );
            return $this->render('event/ticket/payment_already_done.html.twig', ['event' => $event]);
        }

        $amount = $facture->montant;
        if (false === $event->hasPricesDefinedWithVat()) {
            $amount = Vat::getRoundedWithVatPriceFromPriceWithoutVat($amount, Utils::TICKETING_VAT_RATE);
        }


        $params = [
            'event' => $event,
            'facture' => $facture,
            'amount' => $amount,
            'tickets' => $this->ticketRepository->getByInvoiceWithDetail(
                $facture,
            ),
        ];

        if ($facture->estGratuite()) {
            $facture->etat = Ticket::STATUS_PAID;
            $facture->dateFacture = new \DateTime('now');
            $facture->dateReglement = new \DateTime('now');
            $facture->facturation = true;
            $facture->typeReglement = Ticket::PAYMENT_NONE;

            $this->invoiceRepository->save($facture);

            $this->invoiceMailer->send($facture->reference);

            $ticketRepository = $this->ticketRepository;
            $tickets = $ticketRepository->getByInvoiceWithDetail($facture);

            /** @var Ticket $ticket */
            foreach ($tickets as $ticket) {
                $ticket->setStatus(Ticket::STATUS_PAID);
                $ticket->setInvoiceStatus(Ticket::INVOICE_SENT);
                $ticketRepository->save($ticket);

                $this->eventDispatcher->addListener(KernelEvents::TERMINATE, function () use ($event, $ticket): int {
                    $this->emails->sendInscription($event, new MailUser($ticket->getEmail(), $ticket->getLabel()));
                    return 1;
                });
            }
        } elseif ($facture->typeReglement === Ticket::PAYMENT_CREDIT_CARD) {
            $params['paybox'] = $this->payboxFactory->createPayboxForTicket($facture, $event, $amount);
        } elseif ($facture->typeReglement === Ticket::PAYMENT_BANKWIRE) {
            $bankAccountFactory = new BankAccountFactory();
            $params['bankAccount'] = $bankAccountFactory->createApplyableAt($facture->dateFacture);

            // For bankwire, companies need to retrieve the invoice
            $this->invoiceMailer->send($invoiceRef);
        }

        return $this->render('event/ticket/payment.html.twig', $params);
    }
}
