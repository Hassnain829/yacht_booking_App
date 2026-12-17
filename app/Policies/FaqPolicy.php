<?php

namespace App\Policies;

/** Admin → Website → Faqs (10.C.2): the website's questions, on the home and Contact pages. */
class FaqPolicy extends ManagedRecordPolicy
{
    protected function ability(): string
    {
        return 'manage-content';
    }
}
