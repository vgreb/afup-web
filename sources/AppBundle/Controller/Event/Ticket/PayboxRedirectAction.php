<?php

declare(strict_types=1);

namespace AppBundle\Controller\Event\Ticket;

use AppBundle\Controller\Event\EventActionHelper;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Payment\PayboxResponseFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Action vers laquelle l'utilisateur est redirigé après paiement (ou tentative)
 */
final class PayboxRedirectAction extends AbstractController
{
    public function __construct(
        private readonly FactureRepository $invoiceRepository,
        private readonly EventActionHelper $eventActionHelper,
    ) {}

    public function __invoke(string $eventSlug, Request $request): Response
    {
        $event = $this->eventActionHelper->getEvent($eventSlug);
        $facture = $this->invoiceRepository->getByReference($request->query->getString('cmd'));

        if ($facture === null) {
            throw $this->createNotFoundException(sprintf('No invoice with this reference: "%s"', $request->query->get('cmd')));
        }

        $payboxResponse = PayboxResponseFactory::createFromRequest($request);

        return $this->render('event/ticket/paybox_redirect.html.twig', [
            'event' => $event,
            'facture' => $facture,
            'payboxResponse' => $payboxResponse,
            'status' => $request->query->get('status'),
        ]);
    }
}
