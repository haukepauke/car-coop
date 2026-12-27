<?php

namespace App\Form;

use App\Entity\Car;
use App\Entity\User;
use App\Service\FileUploaderService;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\Constraints\Image;

final class ProfilePictureFields
{
    public function __construct(private readonly FileUploaderService $uploader)
    {
    }

    /** @param FormBuilderInterface<Car|User> $builder */
    public static function addTo(FormBuilderInterface $builder): void
    {
        $owner = $builder->getData();
        $builder->add('avatar', ChoiceType::class, [
            'mapped' => false,
            'data' => $owner->getAvatar(),
            'choices' => $owner::AVATARS,
            'expanded' => true,
            'required' => false,
            'placeholder' => false,
        ])->add('picture', FileType::class, [
            'label' => 'profile_picture.upload',
            'mapped' => false,
            'required' => false,
            'constraints' => [new Image(
                maxSize: '4096k',
                mimeTypes: array_keys(FileUploaderService::ALLOWED_RASTER_MIME_TYPES),
            )],
            'attr' => [
                'class' => 'form-control',
                'accept' => '.jpg,.jpeg,.png,.gif,image/jpeg,image/png,image/gif',
            ],
        ]);
    }

    /** @param FormInterface<Car|User> $form Validated profile or car form. */
    public function apply(FormInterface $form): void
    {
        $owner = $form->getData();
        $picture = $form->get('picture')->getData();
        $avatar = $form->get('avatar')->getData();

        if ($picture !== null) {
            $owner->setProfilePicturePath($this->uploader->upload($picture, $owner::PICTURE_DIRECTORY));
        } elseif ($avatar !== null) {
            $owner->selectAvatar($avatar);
        }
    }
}
