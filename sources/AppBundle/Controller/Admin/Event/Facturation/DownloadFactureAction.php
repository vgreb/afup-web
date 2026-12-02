<?php

declare(strict_types=1);

namespace AppBundle\Controller\Admin\Event\Facturation;

use AppBundle\Event\Invoice\EventInvoicePdfGenerator;
use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Entity\Repository\FactureRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EVENT_READER')]
class DownloadFactureAction extends AbstractController
{
    public function __construct(
        private readonly EventInvoicePdfGenerator $pdfGenerator,
        private readonly FactureRepository $invoiceRepository,
    ) {}

    public function __invoke(Request $request): Response
    {
        $reference = $request->query->getString('ref');
        $facture = $this->invoiceRepository->getByReference($reference);
        if (!$facture instanceof Facture) {
            throw new NotFoundHttpException("Cette facture n'existe pas");
        }

        $date = $facture->dateFacture ?? new \DateTime();
        $label = $facture->societe ?: ($facture->nom . ' ' . $facture->prenom);
        $filename = 'Facture - ' . $label . ' - ' . $date->format('Y-m-d_H-i') . '.pdf';

        $response = new Response($this->pdfGenerator->generateInvoice($reference));
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $response;
    }
}
