<?php

namespace App\Form;

use App\Entity\User;
use App\Entity\WorkOrder;
use App\Enum\WorkOrderStatus;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulario de la OT. Describe los campos una sola vez y Symfony se encarga de:
 * renderizarlos, leer el request, convertir tipos (string -> int, string -> enum,
 * id -> entidad User), copiar los valores a la entidad y validarla.
 *
 * Laravel no tiene un equivalente directo: ahí harías el HTML a mano en Blade y
 * validarías con un FormRequest.
 */
final class WorkOrderType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('customerName', TextType::class, [
                'label' => 'Cliente',
            ])
            ->add('vehiclePlate', TextType::class, [
                'label' => 'Patente',
                'attr' => ['placeholder' => 'AB1234 o BCDF12', 'autocapitalize' => 'characters'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Trabajo a realizar',
                'attr' => ['rows' => 4],
            ])
            ->add('status', EnumType::class, [
                'class' => WorkOrderStatus::class,
                'label' => 'Estado',
                'choice_label' => static fn (WorkOrderStatus $status): string => $status->label(),
            ])
            ->add('laborCost', IntegerType::class, [
                'label' => 'Mano de obra (CLP)',
                'attr' => ['min' => 0, 'inputmode' => 'numeric'],
            ]);

        // Solo el jefe de taller asigna mecánicos: el controlador decide con esta opción.
        if ($options['allow_assignment']) {
            $builder->add('assignedTo', EntityType::class, [
                'class' => User::class,
                'label' => 'Asignada a',
                'required' => false,
                'placeholder' => 'Sin asignar',
                'query_builder' => static fn (UserRepository $repo) => $repo->mechanicsQueryBuilder(),
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => WorkOrder::class,
            'allow_assignment' => false,
        ]);
        $resolver->setAllowedTypes('allow_assignment', 'bool');
    }
}
