<?php

namespace App\Exceptions;

use DomainException;

/** Aturan bisnis antrean dilanggar. Pesannya ditulis untuk dibaca pengguna. */
class QueueRuleException extends DomainException {}
