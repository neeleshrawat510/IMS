<?php


require_once 'vendor/autoload.php';
include 'config/connection.php';
require_once 'includes/HubSpotService.php';
require_once 'includes/AttioService.php';
require_once 'controller/send_receipt_email.php';
require_once 'controller/payment_receipt.php';


use Stripe\Webhook;
use Stripe\Stripe;
use Stripe\PaymentIntent;

//zapier payment status
function sendPaymentToZapier($data)
{
    $webhookUrl = getenv('ZAPIER_WEBHOOK_URL_PAYMENT');

    if (empty($webhookUrl)) {
        error_log("Zapier payment webhook URL not configured");
        return false;
    }

    $ch = curl_init($webhookUrl);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json'
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        error_log(
            "Zapier payment webhook error: " .
            curl_error($ch)
        );
    }

    curl_close($ch);

    error_log(
        "Zapier Payment Webhook Response: HTTP " .
        $httpCode . " | " . $response
    );

    return $httpCode >= 200 && $httpCode < 300;
}

// Read Stripe request body
$payload = @file_get_contents('php://input');


// Get Stripe signature
$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

//stripe secret key
Stripe::setApiKey(getenv('STRIPE_SECRET_KEY'));

// Webhook secret from Railway variables
$endpointSecret = getenv('STRIPE_WEBHOOK_SECRET');


try {

    $event = Webhook::constructEvent(
        $payload,
        $sigHeader,
        $endpointSecret
    );
} catch (\UnexpectedValueException $e) {

    http_response_code(400);
    exit("Invalid Payload");
} catch (\Stripe\Exception\SignatureVerificationException $e) {

    http_response_code(400);
    exit("Invalid Signature");
}



// Handle successful payment
if ($event->type === 'checkout.session.completed') {


    $session = $event->data->object;


    // Get invoice details from metadata
    $invoiceId = $session->metadata->invoice_id;
    $checkoutSessionId = $session->id;

    // Stripe can send the same event again, so skip an already paid session
    $done = mysqli_query($conn, "SELECT id FROM payments WHERE checkout_session_id = '$checkoutSessionId' AND status = 'paid'");
    if (mysqli_num_rows($done) > 0) {
        http_response_code(200);
        exit("Already processed");
    }

    $paymentIntent = PaymentIntent::retrieve([
        'id' => $session->payment_intent,
        'expand' => ['latest_charge']
    ]);

    $paymentIntentId = $paymentIntent->id;

    $transactionId = $paymentIntent->latest_charge->id ?? null;

    // Method actually used (card / upi)
    $paymentMethod = $paymentIntent->latest_charge->payment_method_details->type ?? 'card';

    // Store  Stripe response
    $gatewayResponse = mysqli_real_escape_string(
        $conn,
        json_encode([
            'session' => $session,
            'payment_intent' => $paymentIntent
        ])
    );


    //Update payments table

    $updatePaymentSql = "
UPDATE payments
SET
    gateway_payment_id = '$paymentIntentId',
    transaction_id = " . ($transactionId ? "'$transactionId'" : "NULL") . ",
    status = 'paid',
    payment_method = '$paymentMethod',
    gateway_response = '$gatewayResponse',
    failure_reason = NULL,
    paid_at = NOW(),
    updated_at = NOW()
WHERE checkout_session_id = '$checkoutSessionId'
";

    mysqli_query($conn, $updatePaymentSql);


    //Update invoice payment status

    mysqli_query($conn, "
UPDATE invoices
SET
    payment_status='Paid'
WHERE id='$invoiceId'
");

// Get invoice + payment details for Zapier
$zapierQuery = mysqli_query($conn, "
    SELECT
        invoices.id,
        invoices.invoice_no,
        invoices.due_date,
        invoices.grand_total,
        invoices.payment_status,
        invoices.status,
        invoices.created_at,
        invoices.created_by,
        invoices.hubspot_deal_id
    FROM invoices
    WHERE invoices.id='$invoiceId'
");

$zapierInvoice = mysqli_fetch_assoc($zapierQuery);

$zapierData = [
    'event' => 'payment.updated',

    'invoice_id' => $invoiceId,
    'invoice_no' => $zapierInvoice['invoice_no'] ?? null,

    'hubspot_deal_id' =>
        $zapierInvoice['hubspot_deal_id'] ?? null,

    'payment_status' => 'Paid',
    'payment_attempt_status' => 'Paid',

    'amount' =>
        $zapierInvoice['grand_total'] ?? null,

    'currency' => 'INR',

    'gateway' => 'stripe',

    'payment_intent_id' => $paymentIntentId,
    'transaction_id' => $transactionId,
    'payment_method' => $paymentMethod,

    'paid_at' => date('Y-m-d H:i:s')
];

sendPaymentToZapier($zapierData);

(new AttioService())->syncInvoice($conn, $invoiceId, 'Paid');

    // Get HubSpot Deal ID
    $dealQuery = mysqli_query($conn, "
    SELECT hubspot_deal_id
    FROM invoices
    WHERE id='$invoiceId'
");

    $dealData = mysqli_fetch_assoc($dealQuery);

    $hubspotDealId = $dealData['hubspot_deal_id'] ?? null;

    error_log(
        "HubSpot Deal ID fetched: " . ($hubspotDealId ?? 'NULL')
    );

if (!empty($hubspotDealId)) {

    try {

        $hubspot = new HubSpotService();

        // 1. Update payment status
        $result = $hubspot->updateDealPaymentStatus(
            $hubspotDealId,
            'Paid'
        );

        error_log(
            "HubSpot Payment Status Response: " .
            json_encode($result)
        );


        // 2. Update payment attempt status
        $attemptResult = $hubspot->updateDealPaymentAttemptStatus(
            $hubspotDealId,
            'Paid'
        );

        error_log(
            "HubSpot Payment Attempt Response: " .
            json_encode($attemptResult)
        );


        // 3. Update Deal stage
        error_log(
            "BEFORE STAGE UPDATE - Deal ID: " .
            $hubspotDealId
        );

        $stageResult = $hubspot->updateDealStage(
            $hubspotDealId,
            'Paid'
        );

        error_log(
            "HubSpot Stage Update Response: " .
            json_encode($stageResult)
        );

    } catch (Exception $e) {

        error_log(
            "HubSpot payment sync error: " .
            $e->getMessage()
        );
    }
}

    $sql = "
SELECT
    invoices.invoice_no,
    contacts.name,
    contacts.email
FROM invoices
JOIN contacts
ON contacts.id = invoices.contact_id
WHERE invoices.id = '$invoiceId'
";

    $result = mysqli_query($conn, $sql);

    $customer = mysqli_fetch_assoc($result);

    $receiptPdf = generateReceiptPDF($conn, $invoiceId);

    if ($receiptPdf === false) {
        error_log("Receipt generation failed");
    }
    $emailSent = sendPaymentEmail(
        $customer['email'],
        $customer['name'],
        $customer['invoice_no'],
        'paid',
        $transactionId,
        null,
        null,
        $receiptPdf
    );
}

//failed payment

if ($event->type == 'payment_intent.payment_failed') {

    $paymentIntent = $event->data->object;

    $invoiceId = $paymentIntent->metadata->invoice_id;

    // Get HubSpot Deal ID
    $dealQuery = mysqli_query($conn, "
    SELECT hubspot_deal_id
    FROM invoices
    WHERE id='$invoiceId'
");

    $dealData = mysqli_fetch_assoc($dealQuery);

    $hubspotDealId = $dealData['hubspot_deal_id'] ?? null;

    $paymentIntentId = $paymentIntent->id;

    $transactionId = $paymentIntent->latest_charge ?? null;

    $paymentMethod = $paymentIntent->last_payment_error->payment_method->type ?? 'card';

    $failureReason = '';

    if (!empty($paymentIntent->last_payment_error)) {

        $failureReason = mysqli_real_escape_string(
            $conn,
            $paymentIntent->last_payment_error->message
        );
    }

    $gatewayResponse = mysqli_real_escape_string(
        $conn,
        json_encode($paymentIntent)
    );

    $sql = "
    UPDATE payments
SET
    gateway_payment_id='$paymentIntentId',
    transaction_id=" . ($transactionId ? "'$transactionId'" : "NULL") . ",
    status='failed',
    payment_method = '$paymentMethod',
    gateway_response='$gatewayResponse',
    failure_reason='$failureReason',
    paid_at = NULL,
    updated_at=NOW()
WHERE invoice_id='$invoiceId'
AND status='pending'
ORDER BY id DESC
LIMIT 1
    ";

    mysqli_query($conn, $sql);

    // Update HubSpot Deal payment status
    if (!empty($hubspotDealId)) {

        try {

            $hubspot = new HubSpotService();

            $hubspotResponse = $hubspot->updateDealPaymentStatus(
                $hubspotDealId,
                'Failed'
            );

            if (
                $hubspotResponse['status'] >= 200 &&
                $hubspotResponse['status'] < 300
            ) {
                error_log(
                    "HubSpot Deal payment status updated to Failed: $hubspotDealId"
                );
            } else {
                error_log(
                    "HubSpot Deal failed-payment update failed: " .
                    json_encode($hubspotResponse)
                );
            }

        } catch (Exception $e) {

            error_log(
                "HubSpot failed-payment sync error: " .
                $e->getMessage()
            );
        }
    }

    if (!empty($hubspotDealId)) {

        // Update HubSpot Deal payment attempt status
        $hubspot = $hubspot ?? new HubSpotService();

        $attemptResponse = $hubspot->updateDealPaymentAttemptStatus(
            $hubspotDealId,
            'Failed'
        );

        if (
            $attemptResponse['status'] >= 200 &&
            $attemptResponse['status'] < 300
        ) {
            error_log(
                "HubSpot payment_attempt_status updated to Failed: $hubspotDealId"
            );
        } else {
            error_log(
                "HubSpot payment_attempt_status update failed: " .
                json_encode($attemptResponse)
            );
        }
    }

    (new AttioService())->syncInvoice($conn, $invoiceId, 'Failed');

    // Send failed payment to Zapier
    sendPaymentToZapier([
        'event' => 'payment.failed',
        'invoice_id' => $invoiceId,
        'hubspot_deal_id' => $hubspotDealId,
        'payment_status' => 'Failed',
        'payment_intent_id' => $paymentIntentId
    ]);

    $sql = "
SELECT
        invoices.invoice_no,
    invoices.invoice_public_token,
    contacts.name,
    contacts.email
FROM invoices
JOIN contacts
ON contacts.id = invoices.contact_id
WHERE invoices.id = '$invoiceId'
";

    $result = mysqli_query($conn, $sql);

    $customer = mysqli_fetch_assoc($result);
    $payUrl = getenv('APP_URL') . "/pay.php?token=" . $customer['invoice_public_token'];

    $emailSent = sendPaymentEmail(
        $customer['email'],
        $customer['name'],
        $customer['invoice_no'],
        'failed',
        $transactionId,
        $failureReason,
        $payUrl
    );

    error_log(
        "Payment Email: " .
        ($emailSent ? "SUCCESS" : "FAILED")
    );
}


// Expired session
if ($event->type === 'checkout.session.expired') {

    $session = $event->data->object;

    $checkoutSessionId = $session->id;

    $invoiceId = $session->metadata->invoice_id ?? null;

    $hubspotDealId = null;

    if ($invoiceId) {

        $dealQuery = mysqli_query($conn, "
        SELECT hubspot_deal_id
        FROM invoices
        WHERE id='$invoiceId'
    ");

        $dealData = mysqli_fetch_assoc($dealQuery);

        $hubspotDealId = $dealData['hubspot_deal_id'] ?? null;
    }

    mysqli_query($conn, "
        UPDATE payments
        SET
            status='failed',
            updated_at=NOW()
        WHERE checkout_session_id='$checkoutSessionId' AND status='pending'
    ");

    if ($invoiceId) {
        (new AttioService())->syncInvoice($conn, $invoiceId);

        // Send expired session to Zapier
        sendPaymentToZapier([
            'event' => 'payment.expired',
            'invoice_id' => $invoiceId,
            'hubspot_deal_id' => $hubspotDealId,
            'payment_attempt_status' => 'Expired'
        ]);
    }

    if (!empty($hubspotDealId)) {

        try {

            $hubspot = new HubSpotService();

            // Payment attempt status
            $attemptResponse = $hubspot->updateDealPaymentAttemptStatus(
                $hubspotDealId,
                'Expired'
            );

            if (
                $attemptResponse['status'] >= 200 &&
                $attemptResponse['status'] < 300
            ) {
                error_log(
                    "HubSpot payment_attempt_status updated to Expired: $hubspotDealId"
                );
            } else {
                error_log(
                    "HubSpot payment_attempt_status Expired update failed: " .
                    json_encode($attemptResponse)
                );
            }

        } catch (Exception $e) {

            error_log(
                "HubSpot expired-payment sync error: " .
                $e->getMessage()
            );
        }
    }
}


// Always return success to Stripe
http_response_code(200);

echo "Webhook received";