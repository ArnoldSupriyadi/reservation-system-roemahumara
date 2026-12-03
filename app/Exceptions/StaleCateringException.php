<?php

namespace App\Exceptions;

use Exception;

class StaleCateringException extends Exception
{
    public function __construct()
    {
        parent::__construct('Catering ini baru saja diubah orang lain.');
    }
}
