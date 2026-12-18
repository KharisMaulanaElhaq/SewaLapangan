<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown when a remaining balance (pelunasan sisa DP) payment cannot be initiated.
 */
class SettlementNotAllowedException extends Exception {}
