<?php
// Shared M-Pesa phone normalization, Daraja STK Push, and commission settlement helpers.

/**
 * Normalize Kenyan mobile numbers (07..., 01..., 2547..., 2541...) into 254XXXXXXXXX format.
 * Returns null if the input does not match a valid Kenyan mobile number.
 */
function normalize_kenyan_phone(string $rawPhone): ?string {
    // Strip spaces, dashes, and leading plus sign before matching.
    $cleaned = preg_replace('/[\s\-+]+/', '', trim($rawPhone));

    if (!preg_match('/^(?:254(7|1)\d{8}|0(7|1)\d{8})$/', $cleaned)) {
        return null;
    }

    // Convert local 07.../01... prefix into international 254... MSISDN format.
    if ($cleaned[0] === '0') {
        return '254' . substr($cleaned, 1);
    }

    return $cleaned;
}

/**
 * Return the active Safaricom Daraja API base URL for sandbox or production.
 */
function daraja_base_url(): string {
    return (defined('DARAJA_ENV') && DARAJA_ENV === 'production')
        ? 'https://api.safaricom.co.ke'
        : 'https://sandbox.safaricom.co.ke';
}

/**
 * Check whether Live Daraja API credentials are populated in config/db_connect.php.
 */
function daraja_is_configured(): bool {
    return defined('DARAJA_CONSUMER_KEY') && DARAJA_CONSUMER_KEY !== ''
        && defined('DARAJA_CONSUMER_SECRET') && DARAJA_CONSUMER_SECRET !== ''
        && defined('DARAJA_PASSKEY') && DARAJA_PASSKEY !== '';
}

/**
 * Send a Daraja Lipa na M-Pesa Online STK Push request via cURL.
 * Returns ['ok' => bool, 'checkout_request_id' => ?string, 'customer_message' => ?string, 'error' => ?string].
 */
function initiate_daraja_stk_push(string $phone, float $amount, string $reference, string $description): array {
    if (!daraja_is_configured()) {
        return [
            'ok'                  => false,
            'checkout_request_id' => null,
            'customer_message'    => null,
            'error'               => 'Live Daraja credentials are not configured in config/db_connect.php. Use Sandbox Simulation or add your Safaricom keys.',
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'ok'                  => false,
            'checkout_request_id' => null,
            'customer_message'    => null,
            'error'               => 'PHP cURL extension is not enabled on this server.',
        ];
    }

    $baseUrl = daraja_base_url();

    // Step 1: Request an OAuth2 access token from Daraja with explicit headers to satisfy Safaricom WAF.
    $basicAuth = base64_encode(DARAJA_CONSUMER_KEY . ':' . DARAJA_CONSUMER_SECRET);
    $authCh = curl_init($baseUrl . '/oauth/v1/generate?grant_type=client_credentials');
    curl_setopt_array($authCh, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Basic ' . $basicAuth,
            'Accept: application/json',
            'User-Agent: KutusConnect/1.0 (+https://kutusconnect.duckdns.org)',
            'Cache-Control: no-cache',
        ],
        CURLOPT_TIMEOUT        => 15,
    ]);
    $authResponse = curl_exec($authCh);
    $authErr = curl_error($authCh);
    $authCode = (int) curl_getinfo($authCh, CURLINFO_HTTP_CODE);
    curl_close($authCh);

    if ($authResponse === false || $authCode >= 400) {
        $authJson = is_string($authResponse) ? json_decode($authResponse, true) : null;
        $detail = '';
        if (is_array($authJson)) {
            $detail = trim((string) ($authJson['errorMessage'] ?? $authJson['error_description'] ?? $authJson['error'] ?? ''));
        } elseif (is_string($authResponse) && (stripos($authResponse, 'Incapsula') !== false || stripos($authResponse, 'Imperva') !== false || stripos($authResponse, '<html') !== false)) {
            $detail = 'Safaricom WAF blocked this cloud server IP or Daraja app keys are unauthorized.';
        }
        $msg = 'Daraja OAuth failed: ' . ($authErr ?: 'HTTP ' . $authCode) . ($detail !== '' ? ' — ' . $detail : '');
        error_log($msg);
        return [
            'ok'                  => false,
            'checkout_request_id' => null,
            'customer_message'    => null,
            'error'               => $msg,
        ];
    }

    $authData = json_decode($authResponse, true);
    $accessToken = $authData['access_token'] ?? '';
    if ($accessToken === '') {
        return [
            'ok'                  => false,
            'checkout_request_id' => null,
            'customer_message'    => null,
            'error'               => 'Daraja OAuth did not return an access token.',
        ];
    }

    // Step 2: Build and sign the STK Push request payload.
    $timestamp = date('YmdHis');
    $password = base64_encode(DARAJA_SHORTCODE . DARAJA_PASSKEY . $timestamp);
    // Cap Daraja Sandbox STK Push to KES 1 (matching Seekon) so real handset popups succeed safely.
    $stkAmount = (!defined('DARAJA_ENV') || DARAJA_ENV === 'sandbox') ? 1 : max(1, (int) ceil($amount));

    $payload = [
        'BusinessShortCode' => DARAJA_SHORTCODE,
        'Password'          => $password,
        'Timestamp'         => $timestamp,
        'TransactionType'   => 'CustomerPayBillOnline',
        'Amount'            => $stkAmount,
        'PartyA'            => $phone,
        'PartyB'            => DARAJA_SHORTCODE,
        'PhoneNumber'       => $phone,
        'CallBackURL'       => DARAJA_CALLBACK_URL,
        'AccountReference'  => substr($reference, 0, 12),
        'TransactionDesc'   => substr($description, 0, 13),
    ];

    $stkCh = curl_init($baseUrl . '/mpesa/stkpush/v1/processrequest');
    curl_setopt_array($stkCh, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: KutusConnect/1.0 (+https://kutusconnect.duckdns.org)',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_TIMEOUT        => 20,
    ]);
    $stkResponse = curl_exec($stkCh);
    $stkErr = curl_error($stkCh);
    $stkCode = (int) curl_getinfo($stkCh, CURLINFO_HTTP_CODE);
    curl_close($stkCh);

    if ($stkResponse === false || $stkCode >= 400) {
        return [
            'ok'                  => false,
            'checkout_request_id' => null,
            'customer_message'    => null,
            'error'               => 'Daraja STK request failed: ' . ($stkErr ?: 'HTTP ' . $stkCode),
        ];
    }

    $stkData = json_decode($stkResponse, true);
    if (($stkData['ResponseCode'] ?? '') !== '0') {
        return [
            'ok'                  => false,
            'checkout_request_id' => null,
            'customer_message'    => null,
            'error'               => $stkData['errorMessage'] ?? ($stkData['ResponseDescription'] ?? 'Daraja rejected the STK Push request.'),
        ];
    }

    return [
        'ok'                  => true,
        'merchant_request_id' => $stkData['MerchantRequestID'] ?? null,
        'checkout_request_id' => $stkData['CheckoutRequestID'] ?? null,
        'customer_message'    => $stkData['CustomerMessage'] ?? 'STK Push sent. Enter your M-Pesa PIN on your phone.',
        'error'               => null,
    ];
}

/**
 * Mark a payment completed, confirm its booking, and record 10% platform commissions idempotently.
 * Shared by both Sandbox PIN simulation (mpesa_stk.php) and Daraja JSON callback (mpesa_callback.php).
 */
function complete_booking_payment(PDO $pdo, int $bookingId, int $paymentId, string $transactionCode): void {
    $startedTransaction = false;
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $startedTransaction = true;
    }

    try {
        // Lock the payment row to prevent duplicate completion from concurrent requests/callbacks.
        $payCheck = $pdo->prepare(
            'SELECT payment_id, payment_status FROM payments WHERE payment_id = :payment_id FOR UPDATE'
        );
        $payCheck->execute(['payment_id' => $paymentId]);
        $paymentRow = $payCheck->fetch();

        if (!$paymentRow || $paymentRow['payment_status'] === 'completed') {
            if ($startedTransaction) {
                $pdo->commit();
            }
            return;
        }

        // Update the payment record with the M-Pesa transaction code and completed status.
        $updatePayment = $pdo->prepare(
            "UPDATE payments
             SET transaction_code = :transaction_code,
                 payment_status = 'completed',
                 payment_date = CURRENT_TIMESTAMP
             WHERE payment_id = :payment_id"
        );
        $updatePayment->execute([
            'transaction_code' => $transactionCode,
            'payment_id'       => $paymentId,
        ]);

        // Confirm the parent booking if it is still pending.
        $updateBooking = $pdo->prepare(
            "UPDATE bookings
             SET booking_status = 'confirmed'
             WHERE booking_id = :booking_id
               AND booking_status = 'pending'"
        );
        $updateBooking->execute(['booking_id' => $bookingId]);

        // Insert 10% platform commission / 90% provider payout rows once per booking.
        $commCheck = $pdo->prepare('SELECT COUNT(*) FROM commissions WHERE booking_id = :booking_id');
        $commCheck->execute(['booking_id' => $bookingId]);
        $existingCommissions = (int) $commCheck->fetchColumn();

        if ($existingCommissions === 0) {
            $providerTotalsStmt = $pdo->prepare(
                'SELECT l.provider_id, SUM(bi.subtotal) AS gross_amount
                 FROM booking_items bi
                 JOIN listings l ON bi.listing_id = l.listing_id
                 WHERE bi.booking_id = :booking_id
                 GROUP BY l.provider_id'
            );
            $providerTotalsStmt->execute(['booking_id' => $bookingId]);
            $providerTotals = $providerTotalsStmt->fetchAll();

            $insertCommission = $pdo->prepare(
                'INSERT INTO commissions
                    (booking_id, payment_id, provider_id, commission_rate, gross_amount, commission_amount, provider_payout)
                 VALUES
                    (:booking_id, :payment_id, :provider_id, :commission_rate, :gross_amount, :commission_amount, :provider_payout)'
            );

            foreach ($providerTotals as $row) {
                $gross = round((float) $row['gross_amount'], 2);
                $commissionAmount = round($gross * 0.10, 2);
                $providerPayout = round($gross - $commissionAmount, 2);

                $insertCommission->execute([
                    'booking_id'        => $bookingId,
                    'payment_id'        => $paymentId,
                    'provider_id'       => (int) $row['provider_id'],
                    'commission_rate'   => 10.00,
                    'gross_amount'      => $gross,
                    'commission_amount' => $commissionAmount,
                    'provider_payout'   => $providerPayout,
                ]);
            }
        }

        if ($startedTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $ex) {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}
