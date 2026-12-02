<?php

declare(strict_types=1);

namespace AppBundle\Event\Form;

use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Model\Ticket;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TicketInvoiceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $paymentTypes = [
            'Carte bancaire' => Ticket::PAYMENT_CREDIT_CARD,
            'Chèque' => Ticket::PAYMENT_CHEQUE,
            'Virement' => Ticket::PAYMENT_BANKWIRE,
            'Aucun' => Ticket::PAYMENT_NONE,
        ];

        $builder
            ->add('reference', TextType::class, [
                'label' => 'Référence',
                'disabled' => true,
                'required' => false,
            ])
            ->add('authorization', TextType::class, [
                'property_path' => 'autorisation',
                'label' => 'Autorisation',
                'disabled' => (bool) $options['data'],
                'required' => false,
            ])
            ->add('transaction', TextType::class, [
                'label' => 'Transaction',
                'disabled' => (bool) $options['data'],
                'required' => false,
            ])

            ->add('paymentType', ChoiceType::class, [
                'property_path' => 'typeReglement',
                'label' => 'Règlement',
                'expanded' => true,
                'row_attr' => ['class' => 'fields inline'],
                'choices' => $paymentTypes,
            ])
            ->add('paymentInfos', TextareaType::class, [
                'property_path' => 'informationsReglement',
                'label' => 'Informations règlement',
                'required' => false,
            ])
            ->add('paymentDate', DateType::class, [
                'property_path' => 'dateReglement',
                'label' => 'Date',
                'required' => false,
            ])

            ->add('company', TextType::class, [
                'property_path' => 'societe',
                'label' => 'Société',
                'required' => false,
            ])
            ->add('firstname', TextType::class, [
                'property_path' => 'prenom',
                'label' => 'Prénom',
            ])
            ->add('lastname', TextType::class, [
                'property_path' => 'nom',
                'label' => 'Nom',
            ])
            ->add('address', TextareaType::class, [
                'property_path' => 'adresse',
                'empty_data' => '',
                'label' => 'Adresse',
            ])
            ->add('zipcode', TextType::class, [
                'property_path' => 'codePostal',
                'empty_data' => '',
                'label' => 'Code postal',
            ])
            ->add('city', TextType::class, [
                'property_path' => 'ville',
                'empty_data' => '',
                'label' => 'Ville',
            ])
            ->add('email', EmailType::class, [
                'empty_data' => '',
                'label' => 'Email',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Facture::class,
        ]);
    }
}
