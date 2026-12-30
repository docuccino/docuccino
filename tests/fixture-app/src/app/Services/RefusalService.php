<?php

declare(strict_types=1);

namespace App\Services;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Refusals typed as the base class, whichever class they really are. */
final class RefusalService
{
    public function make(int $status): HttpException
    {
        return $status === 404 ? new NotFoundHttpException('Gone.') : new HttpException($status, 'Refused.');
    }

    /** @throws HttpException */
    public function refuse(int $status): void
    {
        throw $this->make($status);
    }
}
