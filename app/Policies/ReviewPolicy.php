<?php

namespace App\Policies;

/** Admin → Website → Reviews (10.C.2): the website's reviews, on the home page. */
class ReviewPolicy extends ManagedRecordPolicy
{
    protected function ability(): string
    {
        return 'manage-content';
    }
}
