<?php

/**
 * @file plugins/paymethod/midtrans/classes/MidtransApiClient.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class MidtransApiClient
 * @ingroup plugins_paymethod_midtrans
 *
 * @brief HTTP client for communicating with Midtrans Snap API v1 and Core Status API v2.
 */

define('MIDTRANS_SNAP_SANDBOX_URL', 'https://app.sandbox.midtrans.com/snap/v1/transactions');
define('MIDTRANS_SNAP_PRODUCTION_URL', 'https://app.midtrans.com/snap/v1/transactions');
define('MIDTRANS_API_SANDBOX_BASE_URL', 'https://api.sandbox.midtrans.com/v2');
define('MIDTRANS_API_PRODUCTION_BASE_URL', 'https://api.midtrans.com/v2');

define('MIDTRANS_STATUS_CAPTURE', 'capture');
define('MIDTRANS_STATUS_SETTLEMENT', 'settlement');
define('MIDTRANS_STATUS_PENDING', 'pending');
define('MIDTRANS_STATUS_DENY', 'deny');
define('MIDTRANS_STATUS_CANCEL', 'cancel');
define('MIDTRANS_STATUS_EXPIRE', 'expire');
define('MIDTRANS_STATUS_FAILURE', 'failure');

define('MIDTRANS_FRAUD_ACCEPT', 'accept');
define('MIDTRANS_FRAUD_CHALLENGE', 'challenge');
define('MIDTRANS_FRAUD_DENY', 'deny');

define('MIDTRANS_DEFAULT_EXPIRY_MINUTES', 1440);
define('MIDTRANS_MIN_EXPIRY_MINUTES', 1);
define('MIDTRANS_MAX_EXPIRY_MINUTES', 43200);
define('MIDTRANS_HTTP_TIMEOUT', 30);

class MidtransApiClient
{
    /** @var string Midtrans Server Key */
    var $_serverKey;

    /** @var boolean Whether to target Midtrans Sandbox endpoints */
    var $_sandboxMode;

    /**
     * Constructor.
     *
     * @param $serverKey string Midtrans Server Key
     * @param $sandboxMode boolean True for Sandbox, false for Production
     */
    function __construct($serverKey, $sandboxMode = true)
    {
        $this->_serverKey = trim((string) $serverKey);
        $this->_sandboxMode = (bool) $sandboxMode;
    }

    /**
     * Get the list of ISO 4217 currency codes supported by Midtrans Snap API.
     *
     * @return array
     */
    static function getSupportedCurrencies()
    {
        return ['IDR'];
    }

    /**
     * Get the list of payment method codes supported by Midtrans Snap enabled_payments.
     *
     * Midtrans Snap does not provide an API endpoint to query merchant payment channels,
     * so these are the official static Snap payment codes mapped to locale keys.
     *
     * @return array Associative array of Midtrans payment code => locale key
     */
    static function getAllowedPaymentMethods()
    {
        return [
            'other_qris' => 'plugins.paymethod.midtrans.paymentMethod.other_qris',
            'gopay' => 'plugins.paymethod.midtrans.paymentMethod.gopay',
            'shopeepay' => 'plugins.paymethod.midtrans.paymentMethod.shopeepay',
            'bca_va' => 'plugins.paymethod.midtrans.paymentMethod.bca_va',
            'bni_va' => 'plugins.paymethod.midtrans.paymentMethod.bni_va',
            'bri_va' => 'plugins.paymethod.midtrans.paymentMethod.bri_va',
            'echannel' => 'plugins.paymethod.midtrans.paymentMethod.echannel',
            'permata_va' => 'plugins.paymethod.midtrans.paymentMethod.permata_va',
            'cimb_va' => 'plugins.paymethod.midtrans.paymentMethod.cimb_va',
            'credit_card' => 'plugins.paymethod.midtrans.paymentMethod.credit_card',
            'alfamart' => 'plugins.paymethod.midtrans.paymentMethod.alfamart',
            'indomaret' => 'plugins.paymethod.midtrans.paymentMethod.indomaret',
            'akulaku' => 'plugins.paymethod.midtrans.paymentMethod.akulaku',
            'kredivo' => 'plugins.paymethod.midtrans.paymentMethod.kredivo',
        ];
    }

    /**
     * Convert an ISO 3166-1 alpha-2 country code (used by OJS) to alpha-3 (required by Midtrans).
     *
     * Returns an empty string if the country code cannot be mapped safely.
     *
     * @param $countryCode string Two-letter or three-letter country code
     * @return string Three-letter ISO 3166-1 alpha-3 code, or empty string
     */
    static function normalizeCountryCode($countryCode)
    {
        $code = strtoupper(trim((string) $countryCode));
        if (strlen($code) === 3 && ctype_alpha($code)) {
            return $code;
        }
        $map = [
            'ID' => 'IDN', 'MY' => 'MYS', 'SG' => 'SGP', 'PH' => 'PHL',
            'TH' => 'THA', 'VN' => 'VNM', 'BN' => 'BRN', 'KH' => 'KHM',
            'LA' => 'LAO', 'MM' => 'MMR', 'TL' => 'TLS', 'US' => 'USA',
            'GB' => 'GBR', 'AU' => 'AUS', 'NZ' => 'NZL', 'JP' => 'JPN',
            'KR' => 'KOR', 'CN' => 'CHN', 'TW' => 'TWN', 'HK' => 'HKG',
            'IN' => 'IND', 'PK' => 'PAK', 'BD' => 'BGD', 'DE' => 'DEU',
            'FR' => 'FRA', 'NL' => 'NLD', 'CA' => 'CAN', 'SA' => 'SAU',
            'AE' => 'ARE', 'TR' => 'TUR',
        ];
        return isset($map[$code]) ? $map[$code] : '';
    }

    /**
     * Determine whether the given currency code is supported by Midtrans Snap API.
     *
     * @param $currencyCode string Three-letter ISO 4217 currency code
     * @return boolean
     */
    static function isCurrencySupported($currencyCode)
    {
        return in_array(strtoupper(trim((string) $currencyCode)), self::getSupportedCurrencies(), true);
    }

    /**
     * Format a monetary amount as an integer IDR value required by Midtrans Snap API.
     *
     * @param $amount float|int|string Raw payment amount
     * @return int
     */
    static function formatAmount($amount)
    {
        return (int) round((float) $amount);
    }

    /**
     * Determine whether two monetary amounts match within rounding precision.
     *
     * @param $expectedAmount float|int|string Expected amount from OJS
     * @param $receivedAmount float|int|string Received gross_amount from Midtrans
     * @return boolean
     */
    static function isAmountMatching($expectedAmount, $receivedAmount)
    {
        return abs(round((float) $expectedAmount, 2) - round((float) $receivedAmount, 2)) < 0.01;
    }

    /**
     * Determine whether a Midtrans transaction_status and fraud_status represent a completed payment.
     *
     * Per Midtrans rules:
     * - 'settlement' is always paid.
     * - 'capture' is paid only when fraud_status is 'accept' (or absent).
     *
     * @param $transactionStatus string Midtrans transaction_status
     * @param $fraudStatus string|null Midtrans fraud_status
     * @return boolean
     */
    static function isPaidStatus($transactionStatus, $fraudStatus = null)
    {
        $status = strtolower(trim((string) $transactionStatus));
        $fraud = strtolower(trim((string) $fraudStatus));

        if ($status === MIDTRANS_STATUS_SETTLEMENT) {
            return true;
        }
        if ($status === MIDTRANS_STATUS_CAPTURE && ($fraud === '' || $fraud === MIDTRANS_FRAUD_ACCEPT)) {
            return true;
        }
        return false;
    }

    /**
     * Determine whether a Midtrans transaction_status and fraud_status represent a pending payment.
     *
     * @param $transactionStatus string Midtrans transaction_status
     * @param $fraudStatus string|null Midtrans fraud_status
     * @return boolean
     */
    static function isPendingStatus($transactionStatus, $fraudStatus = null)
    {
        $status = strtolower(trim((string) $transactionStatus));
        $fraud = strtolower(trim((string) $fraudStatus));

        if ($status === MIDTRANS_STATUS_PENDING) {
            return true;
        }
        if ($status === MIDTRANS_STATUS_CAPTURE && $fraud === MIDTRANS_FRAUD_CHALLENGE) {
            return true;
        }
        return false;
    }

    /**
     * Get the Snap create-transaction endpoint URL for the active environment.
     *
     * @return string
     */
    function getSnapEndpointUrl()
    {
        return $this->_sandboxMode ? MIDTRANS_SNAP_SANDBOX_URL : MIDTRANS_SNAP_PRODUCTION_URL;
    }

    /**
     * Get the Core API base URL for the active environment.
     *
     * @return string
     */
    function getCoreApiBaseUrl()
    {
        return $this->_sandboxMode ? MIDTRANS_API_SANDBOX_BASE_URL : MIDTRANS_API_PRODUCTION_BASE_URL;
    }

    /**
     * Create a Midtrans Snap hosted transaction via POST /snap/v1/transactions.
     *
     * @param $payload array Snap transaction parameters
     * @param $overrideNotificationUrl string|null Optional journal-specific X-Override-Notification URL
     * @return array Decoded JSON response containing 'token' and 'redirect_url'
     * @throws \Exception If the API request fails or returns an invalid payload
     */
    function createSnapTransaction($payload, $overrideNotificationUrl = null)
    {
        $sanitizedPayload = $this->sanitizePayload($payload);
        $extraHeaders = [];
        if (is_string($overrideNotificationUrl) && trim($overrideNotificationUrl) !== '') {
            $extraHeaders['X-Override-Notification'] = trim($overrideNotificationUrl);
        }
        return $this->_sendRequest('POST', $this->getSnapEndpointUrl(), $sanitizedPayload, $extraHeaders);
    }

    /**
     * Retrieve the authoritative transaction status from Midtrans via GET /v2/{order_id}/status.
     *
     * @param $orderId string Midtrans order_id
     * @return array Decoded JSON transaction status response
     * @throws \Exception If the API request fails or returns an invalid payload
     */
    function getTransactionStatus($orderId)
    {
        $orderId = trim((string) $orderId);
        if ($orderId === '') {
            throw new \Exception(__('plugins.paymethod.midtrans.error.invalidApiResponse'));
        }
        $url = $this->getCoreApiBaseUrl() . '/' . rawurlencode($orderId) . '/status';
        return $this->_sendRequest('GET', $url);
    }

    /**
     * Compute the expected Midtrans webhook signature key.
     *
     * Formula: SHA512(order_id + status_code + gross_amount + ServerKey)
     *
     * @param $orderId string Exact order_id from notification payload
     * @param $statusCode string Exact status_code from notification payload
     * @param $grossAmount string Exact gross_amount string from notification payload
     * @return string Lowercase hex SHA-512 hash
     */
    function calculateSignature($orderId, $statusCode, $grossAmount)
    {
        return hash('sha512', (string) $orderId . (string) $statusCode . (string) $grossAmount . $this->_serverKey);
    }

    /**
     * Verify an incoming Midtrans notification signature_key using constant-time comparison.
     *
     * @param $orderId string Exact order_id from notification payload
     * @param $statusCode string Exact status_code from notification payload
     * @param $grossAmount string Exact gross_amount string from notification payload
     * @param $incomingSignature string|null signature_key received from Midtrans
     * @return boolean
     */
    function isSignatureValid($orderId, $statusCode, $grossAmount, $incomingSignature)
    {
        if ($this->_serverKey === '' || !is_string($incomingSignature) || trim($incomingSignature) === '') {
            return false;
        }
        $expected = $this->calculateSignature($orderId, $statusCode, $grossAmount);
        return hash_equals($expected, strtolower(trim($incomingSignature)));
    }

    /**
     * Sanitize a Snap transaction payload according to Midtrans Snap API constraints.
     *
     * @param $payload array Raw Snap transaction payload
     * @return array Sanitized Snap transaction payload
     */
    function sanitizePayload($payload)
    {
        $sanitized = [];

        if (isset($payload['transaction_details']) && is_array($payload['transaction_details'])) {
            $txDetails = [];
            if (isset($payload['transaction_details']['order_id'])) {
                $txDetails['order_id'] = $this->_truncateString($payload['transaction_details']['order_id'], 50);
            }
            if (isset($payload['transaction_details']['gross_amount'])) {
                $txDetails['gross_amount'] = self::formatAmount($payload['transaction_details']['gross_amount']);
            }
            if (!empty($txDetails)) {
                $sanitized['transaction_details'] = $txDetails;
            }
        }

        if (isset($payload['item_details']) && is_array($payload['item_details'])) {
            $items = [];
            $itemsTotal = 0;
            foreach ($payload['item_details'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $itemId = isset($item['id']) ? $this->_truncateString($item['id'], 50) : 'ITEM';
                $itemName = isset($item['name']) ? $this->_truncateString($item['name'], 50) : '';
                $itemPrice = isset($item['price']) ? self::formatAmount($item['price']) : 0;
                $itemQuantity = isset($item['quantity']) ? max(1, (int) $item['quantity']) : 1;
                if ($itemName !== '' && $itemPrice > 0) {
                    $sanitizedItem = [
                        'id' => $itemId !== '' ? $itemId : 'ITEM',
                        'price' => $itemPrice,
                        'quantity' => $itemQuantity,
                        'name' => $itemName,
                    ];
                    if (!empty($item['url']) && filter_var(trim((string) $item['url']), FILTER_VALIDATE_URL)) {
                        $sanitizedItem['url'] = $this->_truncateString($item['url'], 255);
                    }
                    $items[] = $sanitizedItem;
                    $itemsTotal += $itemPrice * $itemQuantity;
                }
            }
            // Midtrans strictly requires sum(item_details) === transaction_details.gross_amount.
            if (!empty($items) && isset($sanitized['transaction_details']['gross_amount']) && $itemsTotal === $sanitized['transaction_details']['gross_amount']) {
                $sanitized['item_details'] = $items;
            }
        }

        if (isset($payload['customer_details']) && is_array($payload['customer_details'])) {
            $customer = [];
            if (!empty($payload['customer_details']['first_name'])) {
                $customer['first_name'] = $this->_truncateString($payload['customer_details']['first_name'], 255);
            }
            if (!empty($payload['customer_details']['last_name'])) {
                $customer['last_name'] = $this->_truncateString($payload['customer_details']['last_name'], 255);
            }
            if (!empty($payload['customer_details']['email'])) {
                $email = trim((string) $payload['customer_details']['email']);
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $customer['email'] = $this->_truncateString($email, 255);
                }
            }
            if (!empty($payload['customer_details']['phone'])) {
                $phone = $this->_sanitizePhoneNumber($payload['customer_details']['phone']);
                if ($phone !== '') {
                    $customer['phone'] = $phone;
                }
            }
            if (!empty($payload['customer_details']['billing_address']) && is_array($payload['customer_details']['billing_address'])) {
                $rawBilling = $payload['customer_details']['billing_address'];
                $billing = [];
                if (!empty($rawBilling['first_name'])) {
                    $billing['first_name'] = $this->_truncateString($rawBilling['first_name'], 255);
                }
                if (!empty($rawBilling['last_name'])) {
                    $billing['last_name'] = $this->_truncateString($rawBilling['last_name'], 255);
                }
                if (!empty($rawBilling['email'])) {
                    $bEmail = trim((string) $rawBilling['email']);
                    if (filter_var($bEmail, FILTER_VALIDATE_EMAIL)) {
                        $billing['email'] = $this->_truncateString($bEmail, 255);
                    }
                }
                if (!empty($rawBilling['phone'])) {
                    $bPhone = $this->_sanitizePhoneNumber($rawBilling['phone']);
                    if ($bPhone !== '') {
                        $billing['phone'] = $bPhone;
                    }
                }
                if (!empty($rawBilling['address'])) {
                    $billing['address'] = $this->_truncateString($rawBilling['address'], 200);
                }
                if (!empty($rawBilling['country_code'])) {
                    $alpha3 = self::normalizeCountryCode($rawBilling['country_code']);
                    if ($alpha3 !== '') {
                        $billing['country_code'] = $alpha3;
                    }
                }
                if (!empty($billing)) {
                    $customer['billing_address'] = $billing;
                }
            }
            if (!empty($customer)) {
                $sanitized['customer_details'] = $customer;
            }
        }

        if (isset($payload['enabled_payments']) && is_array($payload['enabled_payments'])) {
            $allowedKeys = array_keys(self::getAllowedPaymentMethods());
            $enabled = [];
            foreach ($payload['enabled_payments'] as $method) {
                $normalized = strtolower(trim((string) $method));
                if (in_array($normalized, $allowedKeys, true) && !in_array($normalized, $enabled, true)) {
                    $enabled[] = $normalized;
                }
            }
            if (!empty($enabled)) {
                $sanitized['enabled_payments'] = $enabled;
            }
        }

        if (isset($payload['credit_card']) && is_array($payload['credit_card'])) {
            $sanitized['credit_card'] = [
                'secure' => isset($payload['credit_card']['secure']) ? (bool) $payload['credit_card']['secure'] : true,
            ];
        }

        if (isset($payload['callbacks']) && is_array($payload['callbacks'])) {
            $callbacks = [];
            if (!empty($payload['callbacks']['finish']) && filter_var(trim((string) $payload['callbacks']['finish']), FILTER_VALIDATE_URL)) {
                $callbacks['finish'] = trim((string) $payload['callbacks']['finish']);
            }
            if (!empty($callbacks)) {
                $sanitized['callbacks'] = $callbacks;
            }
        }

        if (isset($payload['expiry']) && is_array($payload['expiry'])) {
            $duration = isset($payload['expiry']['duration']) ? (int) $payload['expiry']['duration'] : 0;
            $unit = isset($payload['expiry']['unit']) ? strtolower(trim((string) $payload['expiry']['unit'])) : 'minutes';
            if ($duration > 0 && in_array($unit, ['minutes', 'hours', 'days'], true)) {
                $expiry = [
                    'unit' => $unit,
                    'duration' => $duration,
                ];
                if (!empty($payload['expiry']['start_time'])) {
                    $expiry['start_time'] = trim((string) $payload['expiry']['start_time']);
                }
                $sanitized['expiry'] = $expiry;
            }
        }

        foreach (['custom_field1', 'custom_field2', 'custom_field3'] as $customField) {
            if (isset($payload[$customField]) && trim((string) $payload[$customField]) !== '') {
                $sanitized[$customField] = $this->_truncateString($payload[$customField], 255);
            }
        }

        return $sanitized;
    }

    /**
     * Send an authenticated HTTP request to the Midtrans API using OJS's HTTP client.
     *
     * @param $method string HTTP method ('GET' or 'POST')
     * @param $url string Target endpoint URL
     * @param $payload array|null Optional JSON-serializable request payload
     * @param $extraHeaders array Optional additional HTTP headers
     * @return array Decoded JSON response array
     * @throws \Exception If the HTTP request fails or the response cannot be decoded
     */
    function _sendRequest($method, $url, $payload = null, $extraHeaders = [])
    {
        $headers = array_merge(
            [
                'Authorization' => 'Basic ' . base64_encode($this->_serverKey . ':'),
                'Accept' => 'application/json',
            ],
            $extraHeaders,
        );

        $options = [
            'headers' => $headers,
            'timeout' => MIDTRANS_HTTP_TIMEOUT,
        ];

        if ($payload !== null) {
            $jsonBody = json_encode($payload);
            if ($jsonBody === false) {
                throw new \Exception(__('plugins.paymethod.midtrans.error.invalidApiResponse'));
            }
            $options['headers']['Content-Type'] = 'application/json';
            $options['body'] = $jsonBody;
        }

        $httpClient = Application::get()->getHttpClient();

        try {
            $response = $httpClient->request($method, $url, $options);
        } catch (\GuzzleHttp\Exception\RequestException $e) {
            $errorDetail = $e->getMessage();
            if ($e->hasResponse()) {
                $errorResponse = $e->getResponse();
                $rawErrorBody = trim((string) $errorResponse->getBody());
                $decodedError = json_decode($rawErrorBody, true);
                if (is_array($decodedError) && !empty($decodedError['error_messages']) && is_array($decodedError['error_messages'])) {
                    $errorDetail = implode('; ', $decodedError['error_messages']) . ' (HTTP ' . $errorResponse->getStatusCode() . ')';
                } elseif (is_array($decodedError) && isset($decodedError['status_message'])) {
                    $errorDetail = $decodedError['status_message'] . ' (HTTP ' . $errorResponse->getStatusCode() . ')';
                } else {
                    $errorDetail = $rawErrorBody . ' (HTTP ' . $errorResponse->getStatusCode() . ')';
                }
            }
            throw new \Exception(__('plugins.paymethod.midtrans.error.apiRequest', ['message' => $errorDetail]));
        } catch (\Exception $e) {
            throw new \Exception(__('plugins.paymethod.midtrans.error.apiRequest', ['message' => $e->getMessage()]));
        }

        $rawBody = (string) $response->getBody();
        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            throw new \Exception(__('plugins.paymethod.midtrans.error.invalidApiResponse'));
        }

        return $decoded;
    }

    /**
     * Truncate a string safely to the specified maximum length.
     *
     * @param $value mixed Input value
     * @param $maxLength int Maximum string length
     * @return string
     */
    function _truncateString($value, $maxLength)
    {
        $string = trim((string) $value);
        if (function_exists('mb_substr')) {
            return mb_substr($string, 0, $maxLength, 'UTF-8');
        }
        return substr($string, 0, $maxLength);
    }

    /**
     * Sanitize a phone number for Midtrans customer_details.phone.
     *
     * @param $phoneNumber mixed Raw phone number
     * @return string
     */
    function _sanitizePhoneNumber($phoneNumber)
    {
        $raw = trim((string) $phoneNumber);
        if ($raw === '') {
            return '';
        }

        $hasPlusPrefix = substr($raw, 0, 1) === '+';
        $digitsOnly = preg_replace('/\D/', '', $raw);
        if (strlen($digitsOnly) < 7 || strlen($digitsOnly) > 15) {
            return '';
        }

        return ($hasPlusPrefix ? '+' : '') . $digitsOnly;
    }
}
