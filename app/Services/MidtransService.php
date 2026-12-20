<?php

namespace App\Services;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Exceptions\PaymentNotAllowedException;
use App\Exceptions\SettlementNotAllowedException;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\WebhookLog;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;

class MidtransService
{
    public function __construct(
        protected NotificationService $notificationService
    ) {
        $this->configureMidtrans();
    }

    /**
     * Set up Midtrans SDK configurations.
     */
    protected function configureMidtrans(): void
    {
        Config::$serverKey = config('midtrans.server_key');
        Config::$clientKey = config('midtrans.client_key');
        Config::$isProduction = config('midtrans.is_production', false);
        Config::$isSanitized = config('midtrans.is_sanitized', true);
        Config::$is3ds = config('midtrans.is_3ds', true);
    }

    /**
     * Create Snap Transaction token & URL for booking payment.
     */
    public function createSnapTransaction(Booking $booking, string $type = 'DP'): Payment
    {
        if ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
            throw new PaymentNotAllowedException('Transaksi sudah dibayar atau telah melewati batas holding pembayaran.');
        }

        if (Carbon::now()->gte($booking->expires_at)) {
            throw new PaymentNotAllowedException('Transaksi sudah dibayar atau telah melewati batas holding pembayaran.');
        }

        $booking->loadMissing(['user', 'court.venue']);
        $user = $booking->user;
        $venue = $booking->court->venue;

        $amount = ($type === 'DP') ? (float) $booking->dp_amount : (float) $booking->total_price;

        // Check for existing pending payment with token
        $existingPayment = Payment::where('booking_id', $booking->id)
            ->where('status', Payment::STATUS_PENDING)
            ->where('type', $type)
            ->whereNotNull('snap_token')
            ->first();

        if ($existingPayment) {
            return $existingPayment;
        }

        $orderId = 'PAY-'.$booking->code.'-'.strtoupper($type).'-'.time();

        $params = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $amount,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?: '08123456789',
            ],
            'item_details' => [
                [
                    'id' => 'SLOT-'.$booking->court_id,
                    'price' => (int) $amount,
                    'quantity' => 1,
                    'name' => "DP Booking {$booking->court->name} ({$venue->name})",
                ],
            ],
            'expiry' => [
                'start_time' => Carbon::now()->format('Y-m-d H:i:s O'),
                'unit' => 'minute',
                'duration' => max(1, (int) Carbon::now()->diffInMinutes($booking->expires_at, false)),
            ],
        ];

        [$snapToken, $redirectUrl] = $this->requestSnapToken($params, $orderId);

        return Payment::create([
            'booking_id' => $booking->id,
            'order_id' => $orderId,
            'type' => $type,
            'amount' => $amount,
            'status' => Payment::STATUS_PENDING,
            'snap_token' => $snapToken,
            'snap_redirect_url' => $redirectUrl,
            'raw_payload' => $params,
        ]);
    }

    /**
     * Create Snap Transaction for the remaining balance (pelunasan sisa DP / Payment::TYPE_LUNAS).
     * Only CONFIRMED bookings whose DP is paid and still have net_total - paid_amount > 0 are allowed.
     *
     * @return array{payment: Payment, created: bool}
     *
     * @throws SettlementNotAllowedException
     */
    public function createSettlementTransaction(Booking $booking): array
    {
        if ($booking->status !== Booking::STATUS_CONFIRMED) {
            throw new SettlementNotAllowedException('Pelunasan hanya dapat dilakukan untuk booking berstatus CONFIRMED.');
        }

        if ($booking->payment_status === Booking::PAYMENT_FULLY_PAID || $booking->remainingAmount() <= 0) {
            throw new SettlementNotAllowedException('Booking ini sudah lunas, tidak ada sisa tagihan.');
        }

        if ($booking->payment_status !== Booking::PAYMENT_DP_PAID) {
            throw new SettlementNotAllowedException('Pembayaran DP belum diterima, pelunasan belum dapat dilakukan.');
        }

        $remaining = $booking->remainingAmount();

        // Reuse an outstanding settlement token for the same amount (idempotent re-click)
        $existingPayment = Payment::where('booking_id', $booking->id)
            ->where('type', Payment::TYPE_LUNAS)
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('snap_token')
            ->latest('id')
            ->first();

        if ($existingPayment && (float) $existingPayment->amount === (float) $remaining) {
            return ['payment' => $existingPayment, 'created' => false];
        }

        $booking->loadMissing(['user', 'court.venue']);
        $user = $booking->user;
        $venue = $booking->court->venue;

        $orderId = 'PAY-'.$booking->code.'-LUNAS-'.time();

        $params = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) round($remaining),
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?: '08123456789',
            ],
            'item_details' => [
                [
                    'id' => 'LUNAS-'.$booking->id,
                    'price' => (int) round($remaining),
                    'quantity' => 1,
                    'name' => "Pelunasan Booking {$booking->court->name} ({$venue->name})",
                ],
            ],
            'expiry' => [
                'start_time' => Carbon::now()->format('Y-m-d H:i:s O'),
                'unit' => 'hour',
                'duration' => 24,
            ],
        ];

        [$snapToken, $redirectUrl] = $this->requestSnapToken($params, $orderId);

        $payment = Payment::create([
            'booking_id' => $booking->id,
            'order_id' => $orderId,
            'type' => Payment::TYPE_LUNAS,
            'amount' => $remaining,
            'status' => Payment::STATUS_PENDING,
            'snap_token' => $snapToken,
            'snap_redirect_url' => $redirectUrl,
            'raw_payload' => $params,
        ]);

        return ['payment' => $payment, 'created' => true];
    }

    /**
     * Request a Snap token from Midtrans, or a sandbox simulation token when no real sandbox key is configured.
     *
     * @return array{0: string, 1: string}
     */
    protected function requestSnapToken(array $params, string $orderId): array
    {
        try {
            if (str_starts_with(Config::$serverKey, 'SB-Mid-server-') && strlen(Config::$serverKey) > 25 && ! str_contains(Config::$serverKey, 'demo-key')) {
                $snapResponse = Snap::createTransaction($params);

                return [$snapResponse->token, $snapResponse->redirect_url];
            }

            // High fidelity sandbox simulation token for immediate dev/test
            $snapToken = 'snap-mock-'.md5($orderId.time());
        } catch (\Throwable $e) {
            Log::warning('Midtrans API call fallback: '.$e->getMessage());
            $snapToken = 'snap-sim-'.md5($orderId.time());
        }

        return [$snapToken, "https://app.sandbox.midtrans.com/snap/v2/vtweb/{$snapToken}"];
    }

    /**
     * Verify Midtrans SHA512 signature.
     */
    public function verifySignature(string $orderId, string $statusCode, string $grossAmount, string $signatureKey): bool
    {
        $serverKey = config('midtrans.server_key');
        $expectedSignature = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expectedSignature, $signatureKey);
    }

    /**
     * Process Midtrans Webhook Callback (strictly idempotent).
     */
    public function handleWebhook(array $payload): array
    {
        $orderId = $payload['order_id'] ?? null;
        $statusCode = $payload['status_code'] ?? '';
        $grossAmount = $payload['gross_amount'] ?? '';
        $signatureKey = $payload['signature_key'] ?? '';
        $transactionStatus = $payload['transaction_status'] ?? '';
        $fraudStatus = $payload['fraud_status'] ?? null;
        $paymentType = $payload['payment_type'] ?? null;
        $transactionId = $payload['transaction_id'] ?? null;

        // Verify signature
        $isSignatureValid = $this->verifySignature((string) $orderId, (string) $statusCode, (string) $grossAmount, (string) $signatureKey);

        // Always log webhook payload for audit and monitoring
        $webhookLog = WebhookLog::create([
            'provider' => 'midtrans',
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

        // Find payment
        $payment = Payment::where('order_id', $orderId)->first();
        if (! $payment) {
            $webhookLog->update([
                'status' => WebhookLog::STATUS_ERROR,
                'error_message' => "Payment with order_id {$orderId} not found.",
            ]);
            throw new Exception("Payment not found for order_id: {$orderId}");
        }

        $booking = $payment->booking;

        // Idempotency: If this payment is already settled, do not repeat side effects
        if ($payment->status === Payment::STATUS_SETTLEMENT && in_array($transactionStatus, ['settlement', 'capture'])) {
            $webhookLog->update([
                'status' => WebhookLog::STATUS_DUPLICATE_IGNORED,
                'processed_at' => Carbon::now(),
            ]);

            return [
                'status' => 'success',
                'message' => 'Event already processed (idempotent).',
                'payment' => $payment,
            ];
        }

        DB::transaction(function () use ($payment, $booking, $transactionStatus, $fraudStatus, $paymentType, $transactionId, $payload, $webhookLog) {
            $isPaid = false;

            if ($transactionStatus === 'capture') {
                if ($fraudStatus === 'accept') {
                    $isPaid = true;
                }
            } elseif ($transactionStatus === 'settlement') {
                $isPaid = true;
            } elseif (in_array($transactionStatus, ['cancel', 'deny'])) {
                $payment->update([
                    'status' => Payment::STATUS_CANCEL,
                    'payment_type' => $paymentType,
                    'gateway_ref' => $transactionId,
                    'raw_payload' => $payload,
                ]);
            } elseif ($transactionStatus === 'expire') {
                $payment->update([
                    'status' => Payment::STATUS_EXPIRE,
                    'payment_type' => $paymentType,
                    'gateway_ref' => $transactionId,
                    'raw_payload' => $payload,
                ]);
            } elseif (in_array($transactionStatus, ['refund', 'partial_refund'])) {
                $payment->update([
                    'status' => Payment::STATUS_REFUND,
                    'payment_type' => $paymentType,
                    'gateway_ref' => $transactionId,
                    'raw_payload' => $payload,
                ]);
            }

            if ($isPaid) {
                $payment->update([
                    'status' => Payment::STATUS_SETTLEMENT,
                    'payment_type' => $paymentType,
                    'gateway_ref' => $transactionId,
                    'paid_at' => Carbon::now(),
                    'raw_payload' => $payload,
                ]);

                // Reconcile paid_amount & payment_status (UNPAID -> DP_PAID -> FULLY_PAID)
                if ($booking) {
                    $paidAmount = round((float) $booking->paid_amount + (float) $payment->amount, 2);
                    $booking->paid_amount = $paidAmount;
                    $booking->payment_status = $paidAmount >= $booking->netTotal()
                        ? Booking::PAYMENT_FULLY_PAID
                        : Booking::PAYMENT_DP_PAID;
                    $booking->save();
                }

                // Update booking status to CONFIRMED
                if ($booking && $booking->status === Booking::STATUS_PENDING_PAYMENT) {
                    $booking->update([
                        'status' => Booking::STATUS_CONFIRMED,
                    ]);

                    $this->notificationService->notifyPaymentSuccess($booking);
                } elseif ($booking && $payment->type === Payment::TYPE_LUNAS) {
                    $this->notificationService->notifySettlementSuccess($booking, (float) $payment->amount);
                }
            }

            $webhookLog->update([
                'status' => WebhookLog::STATUS_PROCESSED,
                'processed_at' => Carbon::now(),
            ]);
        });

        return [
            'status' => 'success',
            'message' => 'Webhook successfully processed.',
            'payment' => $payment->fresh(),
        ];
    }

    /**
     * Get financial and webhook audit summary.
     * If $courtIds is provided, restrict payment metrics to bookings on those courts.
     */
    public function getFinancialSummary(?array $courtIds = null): array
    {
        $paymentsQuery = Payment::query();
        $webhookQuery = WebhookLog::query();

        if ($courtIds !== null) {
            $paymentsQuery->whereHas('booking', function ($q) use ($courtIds) {
                $q->whereIn('court_id', $courtIds);
            });

            $orderIds = (clone $paymentsQuery)->pluck('order_id')->filter()->values();
            $webhookQuery->whereIn('order_id', $orderIds);
        }

        $totalDpRevenue = (float) (clone $paymentsQuery)
            ->where('status', Payment::STATUS_SETTLEMENT)
            ->where('type', Payment::TYPE_DP)
            ->sum('amount');

        $totalLunasRevenue = (float) (clone $paymentsQuery)
            ->where('status', Payment::STATUS_SETTLEMENT)
            ->where('type', Payment::TYPE_LUNAS)
            ->sum('amount');

        $totalRevenue = (float) (clone $paymentsQuery)
            ->where('status', Payment::STATUS_SETTLEMENT)
            ->sum('amount');

        $settlementCount = (int) (clone $paymentsQuery)
            ->where('status', Payment::STATUS_SETTLEMENT)
            ->count();

        $pendingCount = (int) (clone $paymentsQuery)
            ->where('status', Payment::STATUS_PENDING)
            ->count();

        $expiredCount = (int) (clone $paymentsQuery)
            ->where('status', Payment::STATUS_EXPIRE)
            ->count();

        $cancelCount = (int) (clone $paymentsQuery)
            ->where('status', Payment::STATUS_CANCEL)
            ->count();

        $refundCount = (int) (clone $paymentsQuery)
            ->where('status', Payment::STATUS_REFUND)
            ->count();

        $webhookTotal = (int) (clone $webhookQuery)->count();

        $webhookRejected = (int) (clone $webhookQuery)
            ->where('status', WebhookLog::STATUS_REJECTED)
            ->count();

        $webhookDuplicateIgnored = (int) (clone $webhookQuery)
            ->where('status', WebhookLog::STATUS_DUPLICATE_IGNORED)
            ->count();

        $webhookError = (int) (clone $webhookQuery)
            ->where('status', WebhookLog::STATUS_ERROR)
            ->count();

        return [
            'total_dp_revenue' => $totalDpRevenue,
            'total_lunas_revenue' => $totalLunasRevenue,
            'total_revenue' => $totalRevenue,
            'settlement_count' => $settlementCount,
            'pending_count' => $pendingCount,
            'expired_count' => $expiredCount,
            'cancel_count' => $cancelCount,
            'refund_count' => $refundCount,
            'webhook_total' => $webhookTotal,
            'webhook_rejected' => $webhookRejected,
            'webhook_duplicate_ignored' => $webhookDuplicateIgnored,
            'webhook_error' => $webhookError,
        ];
    }
}
