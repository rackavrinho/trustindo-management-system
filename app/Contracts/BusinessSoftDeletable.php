<?php

namespace App\Contracts;

interface BusinessSoftDeletable
{
    /** @return bool */
    public function trashed();

    /** @return bool */
    public function restore();
}
