<?php

namespace App\ErosAllure;

use Webkul\Theme\SectionSchema;

class ImageCarousel extends \Webkul\Theme\Sections\ImageCarousel
{
    /**
     * Keep the standard slide fields and add editable, accessible text overlays.
     */
    public function getFields(): array
    {
        $fields = parent::getFields();
        $fields[0]['fields'][] = ['key' => 'eyebrow', 'type' => SectionSchema::TEXT, 'label' => 'erosallure.eyebrow'];
        $fields[0]['fields'][] = ['key' => 'description', 'type' => SectionSchema::TEXTAREA, 'label' => 'erosallure.description'];
        $fields[0]['fields'][] = ['key' => 'button', 'type' => SectionSchema::TEXT, 'label' => 'erosallure.button'];
        $fields[0]['fields'][] = ['key' => 'alt', 'type' => SectionSchema::TEXT, 'label' => 'erosallure.image-alt'];

        return $fields;
    }
}
