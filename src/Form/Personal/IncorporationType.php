<?php
declare(strict_types=1);
namespace App\Form\Personal;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Constraints\IsTrue;

final class IncorporationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('requiresAccount', CheckboxType::class, ['required' => false, 'label' => 'Solicitar también acceso institucional', 'help' => 'Identidad resolverá la cuenta. Los permisos de SGU se asignan por separado.'])
            ->add('givenName', TextType::class, ['required' => false, 'label' => 'Nombre', 'constraints' => [new Assert\Length(max: 128)], 'attr' => ['maxlength' => 128]])
            ->add('familyName', TextType::class, ['required' => false, 'label' => 'Apellidos', 'constraints' => [new Assert\Length(max: 255)], 'attr' => ['maxlength' => 255]])
            ->add('activationEmail', EmailType::class, ['required' => false, 'label' => 'Correo de activación', 'constraints' => [new Assert\Email(), new Assert\Length(max: 254)], 'attr' => ['maxlength' => 254]])
            ->add('organizationRef', TextType::class, ['required' => false, 'label' => 'Referencia de organización (opcional)', 'constraints' => [new Assert\Length(max: 255)], 'attr' => ['maxlength' => 255]])
            ->add('verifiedAttributes', ChoiceType::class, ['required' => false, 'multiple' => true, 'expanded' => true, 'label' => 'Datos verificados', 'help' => 'Marque únicamente los datos cuya verificación puede acreditar.', 'choices' => ['Nombre' => 'givenName', 'Apellidos' => 'familyName', 'Correo' => 'email']])
            ->add('confirmEvidence', CheckboxType::class, ['required' => true, 'label' => 'Confirmo que los datos de esta persona están respaldados por el registro institucional de SGU.', 'constraints' => [new IsTrue(message: 'Debe confirmar la procedencia de la información.')]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['constraints' => [new Assert\Callback(static function (mixed $data, ExecutionContextInterface $context): void {
            if (!is_array($data)) return;
            if (!empty($data['requiresAccount'])) {
                foreach (['givenName' => 'Indique el nombre.', 'familyName' => 'Indique los apellidos.', 'activationEmail' => 'Indique el correo de activación.'] as $field => $message) {
                    if (trim((string) ($data[$field] ?? '')) === '') $context->buildViolation($message)->atPath('['.$field.']')->addViolation();
                }
            } elseif (trim((string) ($data['givenName'] ?? '')) !== '' || trim((string) ($data['familyName'] ?? '')) !== '' || trim((string) ($data['activationEmail'] ?? '')) !== '' || trim((string) ($data['organizationRef'] ?? '')) !== '' || !empty($data['verifiedAttributes'])) {
                $context->buildViolation('Los datos de cuenta solo se envían cuando se solicita acceso institucional.')->addViolation();
            }
        })]]);
    }
}
