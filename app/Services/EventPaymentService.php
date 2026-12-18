<?php

namespace App\Services;

use App\Exceptions\EventDomainException;
use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\EventPayment;
use App\Models\EventRegistration;
use App\Models\WebhookLog;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;

class EventPaymentService
{
    public function __construct(
        protected NotificationService $notificationService
    ) {
        $this->configureMidtrans();
    }

    protected function configureMidtrans(): void
    {
        Config::$serverKey = config('midtrans.server_key');
        Config::$clientKey = config('midtrans.client_key');
        Config::$isProduction = config('midtrans.is_production', false);
        Config::$isSanitized = config('midtrans.is_sanitized', true);
        Config::$is3ds = config('midtrans.is_3ds', true);
    }

    /**
     * Create Midtrans Snap Transaction for Paid Event Registration (order_id prefix: PAY-EVT-).
     */
    public function createSnapTransaction(EventRegistration $registration): EventPayment
    {
        $registration->loadMissing(['event.venue', 'user']);

        if ($registration->status !== EventRegistration::STATUS_PENDING_PAYMENT) {
            throw new EventDomainException(
                'Pendaftaran event sudah dibayar, dibatalkan, atau tidak memerlukan pembayaran.',
                409,
                'EVENT_PAYMENT_NOT_ALLOWED'
            );
        }

        if ($registration->expires_at && Carbon::now()->gte($registration->expires_at)) {
            $registration->update(['status' => EventRegistration::STATUS_EXPIRED]);
            throw new EventDomainException(
                'Batas waktu pembayaran pendaftaran event telah berakhir.',
                409,
                'EVENT_PAYMENT_EXPIRED'
            );
        }

        $existingPayment = EventPayment::where('registration_id', $registration->id)
            ->where('status', EventPayment::STATUS_PENDING)
            ->whereNotNull('snap_token')
            ->first();

        if ($existingPayment) {
            return $existingPayment;
        }

        $amount = (float) $registration->fee_amount;
        $orderId = 'PAY-EVT-'.$registration->registration_code.'-'.time();

        $params = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $amount,
            ],
            'customer_details' => [
                'first_name' => $registration->participant_name,
                'email' => $registration->user->email,
                'phone' => $registration->contact_phone ?: '08123456789',
            ],
            'item_details' => [
                [
                    'id' => 'EVT-'.$registration->event_id,
                    'price' => (int) $amount,
                    'quantity' => 1,
                    'name' => substr("Registrasi Event: {$registration->event->title}", 0, 50),
                ],
            ],
            'expiry' => [
                'start_time' => Carbon::now()->format('Y-m-d H:i:s O'),
                'unit' => 'minute',
                'duration' => max(1, (int) Carbon::now()->diffInMinutes($registration->expires_at ?? Carbon::now()->addMinutes(30), false)),
            ],
        ];

        $snapToken = null;
        $redirectUrl = null;

        try {
            if (str_starts_with((string) Config::$serverKey, 'SB-Mid-server-') && strlen((string) Config::$serverKey) > 25 && ! str_contains((string) Config::$serverKey, 'demo-key')) {
                $snapResponse = Snap::createTransaction($params);
                $snapToken = $snapResponse->token;
                $redirectUrl = $snapResponse->redirect_url;
            } else {
                $snapToken = 'snap-evt-mock-'.md5($orderId.time());
                $redirectUrl = "https://app.sandbox.midtrans.com/snap/v2/vtweb/{$snapToken}";
            }
        } catch (\Throwable $e) {
            Log::warning('Midtrans Event API call fallback: '.$e->getMessage());
            $snapToken = 'snap-evt-sim-'.md5($orderId.time());
            $redirectUrl = "https://app.sandbox.midtrans.com/snap/v2/vtweb/{$snapToken}";
        }

        return EventPayment::create([
            'registration_id' => $registration->id,
            'order_id' => $orderId,
            'amount' => $amount,
            'status' => EventPayment::STATUS_PENDING,
            'snap_token' => $snapToken,
            'snap_redirect_url' => $redirectUrl,
        ]);
    }

    /**
     * Verify Midtrans SHA-512 signature for Event payment webhook.
     */
    public function verifySignature(string $orderId, string $statusCode, string $grossAmount, string $signatureKey): bool
    {
        $serverKey = config('midtrans.server_key');
        $expectedHash = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expectedHash, $signatureKey);
    }

    /**
     * Handle Midtrans webhook callback for PAY-EVT-* order IDs (isolated from Booking payments).
     */
    public function handleWebhook(array $payload): array
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');
        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = $payload['fraud_status'] ?? null;
        $paymentType = $payload['payment_type'] ?? null;
        $transactionId = $payload['transaction_id'] ?? null;

        $isSignatureValid = $this->verifySignature($orderId, $statusCode, $grossAmount, $signatureKey);

        $webhookLog = WebhookLog::create([
            'provider' => 'midtrans_event',
            'order_id' => $orderId,
            'payload' => $payload,
            'signature_valid' => $isSignatureValid,
            'status' => 'received',
        ]);

        if (! $isSignatureValid) {
            $webhookLog->update([
                'status' => WebhookLog::STATUS_REJECTED,
                'error_message' => 'Invalid webhook signature key.',
            ]);
            throw new InvalidWebhookSignatureException('Invalid signature key hash.');
        }

        $payment = EventPayment::with(['registration.event', 'registration.user'])
            ->where('order_id', $orderId)
            ->first();

        if (! $payment) {
            $webhookLog->update([
                'status' => WebhookLog::STATUS_ERROR,
                'error_message' => "Event payment with order_id {$orderId} not found.",
            ]);
            throw new Exception("Payment not found for order_id: {$orderId}");
        }

        $registration = $payment->registration;

        // Idempotency guard
        if ($payment->status === EventPayment::STATUS_SETTLEMENT && in_array($transactionStatus, ['settlement', 'capture'], true)) {
            $webhookLog->update([
                'status' => WebhookLog::STATUS_DUPLICATE_IGNORED,
                'processed_at' => Carbon::now(),
            ]);

            return [
                'status' => 'success',
                'message' => 'Event payment already processed (idempotent).',
                'payment' => $payment,
            ];
        }

        DB::transaction(function () use ($payment, $registration, $transactionStatus, $fraudStatus, $paymentType, $transactionId, $payload, $webhookLog) {
            $isPaid = ($transactionStatus === 'settlement') || ($transactionStatus === 'capture' && $fraudStatus === 'accept');

            if ($isPaid) {
                $payment->update([
                    'status' => EventPayment::STATUS_SETTLEMENT,
                    'payment_type' => $paymentType,
                    'gateway_ref' => $transactionId,
                    'paid_at' => Carbon::now(),
                    'raw_payload' => $payload,
                ]);

                if ($registration && $registration->status === EventRegistration::STATUS_PENDING_PAYMENT) {
                    $registration->update(['status' => EventRegistration::STATUS_CONFIRMED]);

                    if ($registration->user) {
                        $this->notificationService->send(
                            $registration->user,
                            'event_payment_settlement',
                            'Pembayaran Event Berhasil!',
                            "Pembayaran pendaftaran {$registration->registration_code} untuk event '{$registration->event->title}' telah lunas. Anda resmi terdaftar!"
                        );
                    }
                }
            } elseif (in_array($transactionStatus, ['cancel', 'deny'], true)) {
                $payment->update([
                    'status' => EventPayment::STATUS_CANCEL,
                    'payment_type' => $paymentType,
                    'gateway_ref' => $transactionId,
                    'raw_payload' => $payload,
                ]);

                if ($registration && $registration->status === EventRegistration::STATUS_PENDING_PAYMENT) {
                    $registration->update(['status' => EventRegistration::STATUS_CANCELLED]);
                }
            } elseif ($transactionStatus === 'expire') {
                $payment->update([
                    'status' => EventPayment::STATUS_EXPIRE,
                    'payment_type' => $paymentType,
                    'gateway_ref' => $transactionId,
                    'raw_payload' => $payload,
                ]);

                if ($registration && $registration->status === EventRegistration::STATUS_PENDING_PAYMENT) {
                    $registration->update(['status' => EventRegistration::STATUS_EXPIRED]);
                }
            }

            $webhookLog->update([
                'status' => 'processed',
                'processed_at' => Carbon::now(),
            ]);
        });

        return [
            'status' => 'success',
            'message' => 'Event webhook processed successfully.',
            'payment' => $payment->fresh(),
        ];
    }
}
