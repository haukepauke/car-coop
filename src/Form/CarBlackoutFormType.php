<?php

namespace App\Form;

use App\Entity\CarBlackout;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CarBlackoutFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // the car the form was opened for: submitting it after switching cars must not land on the other car
            ->add('carId', HiddenType::class, ['mapped' => false])
            ->add('startDate', DateType::class, [
                'widget' => 'single_text',
                'label' => 'car.blackout.form.start',
            ])
            ->add('endDate', DateType::class, [
                'widget' => 'single_text',
                'label' => 'car.blackout.form.end',
            ])
            ->add('reason', TextType::class, [
                'required' => false,
                'label' => 'car.blackout.form.reason',
                'help' => 'car.blackout.form.reason_help',
                'attr' => ['maxlength' => 255],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CarBlackout::class]);
    }
}
