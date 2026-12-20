<?php

namespace App\Exceptions;

use Exception;

/**
 * Thrown when a voucher code cannot be applied.
 * Carries the machine readable error code and the HTTP status for the JSON envelope.
 */
class VoucherException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $httpStatus = 422
    ) {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self('Kode voucher tidak ditemukan.', 'VOUCHER_NOT_FOUND', 404);
    }

    public static function exhausted(): self
    {
        return new self('Kuota voucher sudah habis terpakai.', 'VOUCHER_EXHAUSTED', 409);
    }

    public static function inactive(): self
    {
        return new self('Voucher sedang tidak aktif.', 'VOUCHER_INACTIVE', 409);
    }

    public static function expired(): self
    {
        return new self('Voucher sudah kedaluwarsa.', 'VOUCHER_EXPIRED', 409);
    }

    public static function notStarted(): self
    {
        return new self('Voucher belum memasuki masa berlaku.', 'VOUCHER_NOT_STARTED', 409);
    }

    public static function minOrder(float $minOrder): self
    {
        return new self(
            'Total pesanan belum memenuhi minimal transaksi voucher sebesar Rp '.number_format($minOrder, 0, ',', '.').'.',
            'VOUCHER_MIN_ORDER_NOT_MET',
            422
        );
    }

    public static function venueMismatch(): self
    {
        return new self('Voucher ini tidak berlaku untuk venue yang dipilih.', 'VOUCHER_NOT_APPLICABLE', 422);
    }
}
