<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** An ordinary exception: no status, no renderer, so Laravel answers it with a 500. */
final class LedgerOfflineException extends RuntimeException {}
