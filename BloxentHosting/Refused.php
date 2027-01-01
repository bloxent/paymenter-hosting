<?php

namespace Paymenter\Extensions\Servers\BloxentHosting;

use Exception;

/** A clear no: it did not happen. The text is for the owner of the shop. The reason is a word that customers may read, if there is one. */
class Refused extends Exception
{
    public function __construct(string $said, public readonly string $reason = '', int $code = 0)
    {
        parent::__construct($said, $code);
    }
}
