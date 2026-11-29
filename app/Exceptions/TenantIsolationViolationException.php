<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class TenantIsolationViolationException extends AccessDeniedHttpException
{
    public function __construct(string $message = 'Akses ditolak: pelanggaran isolasi data antar-tenant terdeteksi.')
    {
        parent::__construct($message);
    }
}
