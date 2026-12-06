<?php
// Public Safaricom M-Pesa Daraja JSON STK Push Callback endpoint.
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/mpesa_helpers.php';

header('Content-Type: application/json; charset=utf-8');

// Read raw JSON payload sent by Safaricom Daraja.
$rawInput = file_get_contents('php://input');
$payload = json_decode((string) $rawInput, true);

if (!is_array($payload) || !isset($payload['Body']['stkCallback'])) {
    http_response_code(400);
    echo json_encode([
        'ResultCode' => 1,
        'ResultDesc' => 'Invalid callback payload',
    ]);
    exit();
}

$callback = $payload['Body']['stkCallback'];
$checkoutRequestId = trim((string) ($callback['CheckoutRequestID'] ?? ''));
$resultCode = (int) ($callback['ResultCode'] ?? -1);
$resultDesc = trim((string) ($callback['ResultDesc'] ?? ''));

if ($checkoutRequestId === '') {
    http_response_code(400);
    echo json_encode([
        'ResultCode' => 1,
        'ResultDesc' => 'Missing CheckoutRequestID',
    ]);
    exit();
}

try {
    // Look up the payment matching this Daraja CheckoutRequestID.
    $stmt = $pdo->prepare(
        'SELECT payment_id, booking_id, payment_status
         FROM payments
         WHERE checkout_request_id = :checkout_request_id
         LIMIT 1'
    );
    $stmt->execute(['checkout_request_id' => $checkoutRequestId]);
    $payment = $stmt->fetch();

    if (!$payment) {
        error_log('Daraja callback: unknown CheckoutRequestID ' . $checkoutRequestId);
        echo json_encode([
            'ResultCode' => 0,
            'ResultDesc' => 'Accepted',
        ]);
        exit();
    }

    // Do nothing if this payment was already marked completed.
    if ($payment['payment_status'] === 'completed') {
        echo json_encode([
            'ResultCode' => 0,
            'ResultDesc' => 'Already processed',
        ]);
        exit();
    }

    if ($resultCode === 0) {
        // Extract MpesaReceiptNumber from CallbackMetadata.Item list.
        $receiptNumber = '';
        $items = $callback['CallbackMetadata']['Item'] ?? [];
        if (is_array($items)) {
            foreach ($items as $item) {
                if (($item['Name'] ?? '') === 'MpesaReceiptNumber') {
                    $receiptNumber = trim((string) ($item['Value'] ?? ''));
                    break;
                }
            }
        }

        if ($receiptNumber === '') {
            $receiptNumber = 'MPESA-' . strtoupper(bin2hex(random_bytes(4)));
        }

        // Save Daraja result metadata alongside completing the booking payment.
        $metaStmt = $pdo->prepare(
            'UPDATE payments
             SET result_code = :rc, result_description = :rd, mpesa_receipt_number = :mrn
             WHERE payment_id = :pid'
        );
        $metaStmt->execute([
            'rc'  => (string) $resultCode,
            'rd'  => $resultDesc,
            'mrn' => $receiptNumber,
            'pid' => (int) $payment['payment_id'],
        ]);

        complete_booking_payment($pdo, (int) $payment['booking_id'], (int) $payment['payment_id'], $receiptNumber);
    } else {
        // Mark pending payment as failed when the customer cancels or STK times out.
        $failStmt = $pdo->prepare(
            "UPDATE payments
             SET payment_status = 'failed',
                 result_code = :rc,
                 result_description = :rd
             WHERE payment_id = :payment_id AND payment_status = 'pending'"
        );
        $failStmt->execute([
            'rc'         => (string) $resultCode,
            'rd'         => $resultDesc,
            'payment_id' => (int) $payment['payment_id'],
        ]);
        error_log('Daraja STK failed for ' . $checkoutRequestId . ': ' . $resultDesc);
    }

    echo json_encode([
        'ResultCode' => 0,
        'ResultDesc' => 'Accepted',
    ]);
} catch (Throwable $ex) {
    error_log('Daraja callback processing error: ' . $ex->getMessage());
    http_response_code(500);
    echo json_encode([
        'ResultCode' => 1,
        'ResultDesc' => 'Internal server error',
    ]);
}
