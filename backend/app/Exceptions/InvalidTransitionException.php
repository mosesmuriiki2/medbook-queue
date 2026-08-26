<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown whenever a status change is rejected - either because it is not
 * one of the permitted transitions (Rule 5) or because it would violate
 * the one-customer-being-served rule (Rule 6).
 */
class InvalidTransitionException extends Exception
{
    //
}
