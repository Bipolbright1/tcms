<?php
require_once __DIR__ . '/../../paystack_config.php';

/**
 * Very small wrapper around Paystack's REST API using plain cURL,
 * so no Composer/SDK install is required.
 */
function paystackRequest($method, $endpoint, $params = []) {
    $ch = curl_init("https://api.paystack.co/$endpoint");
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . PAYSTACK_SECRET_KEY,
        'Content-Type: application/json',
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
    }

    $response = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        return ['status' => false, 'message' => $err];
    }
    return json_decode($response, true);
}

/**
 * Start a Paystack transaction. Amount is in GHS (major unit) — this
 * function converts to pesewas (Paystack always wants the lowest unit).
 * Returns Paystack's response (contains data.authorization_url on success).
 */
function paystackInitializeTransaction($email, $amountGHS, $metadata = []) {
    $params = [
        'email' => $email,
        'amount' => (int)round($amountGHS * 100), // GHS -> pesewas
        'currency' => 'GHS',
        'callback_url' => PAYSTACK_CALLBACK_URL,
        'metadata' => $metadata,
    ];
    return paystackRequest('POST', 'transaction/initialize', $params);
}

/** Verify a transaction by its reference. Returns Paystack's response. */
function paystackVerifyTransaction($reference) {
    return paystackRequest('GET', 'transaction/verify/' . urlencode($reference));
}
