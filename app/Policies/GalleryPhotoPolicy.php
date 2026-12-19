<?php

namespace App\Policies;

/** Admin → Website → Gallery (10.C.4): the home page's photos. */
class GalleryPhotoPolicy extends ManagedRecordPolicy
{
    protected function ability(): string
    {
        return 'manage-content';
    }
}
