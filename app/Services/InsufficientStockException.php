<?php

namespace App\Services;

/** A product is short. Its message is safe to show (unlike a database error, also a RuntimeException). */
class InsufficientStockException extends \RuntimeException
{
}
