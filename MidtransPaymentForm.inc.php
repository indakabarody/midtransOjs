<?php

/**
 * @file plugins/paymethod/midtrans/MidtransPaymentForm.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class MidtransPaymentForm
 * @ingroup plugins_paymethod_midtrans
 *
 * @brief Form for Midtrans Snap-based payments.
 */

import('lib.pkp.classes.form.Form');

class MidtransPaymentForm extends Form
{
    /** @var MidtransPaymentPlugin */
    var $_midtransPaymentPlugin;

    /** @var QueuedPayment */
    var $_queuedPayment;

    /**
     * Constructor.
     *
     * @param $midtransPaymentPlugin MidtransPaymentPlugin
     * @param $queuedPayment QueuedPayment
     */
    function __construct($midtransPaymentPlugin, $queuedPayment)
    {
        $this->_midtransPaymentPlugin = $midtransPaymentPlugin;
        $this->_queuedPayment = $queuedPayment;
        parent::__construct(null);
    }

    /**
     * @copydoc Form::display()
     */
    function display($request = null, $template = null)
    {
        try {
            $journal = $request->getJournal();
            if (!$journal) {
                throw new \Exception(__('plugins.paymethod.midtrans.error.missingContext'));
            }

            $currencyCode = strtoupper(trim((string) $this->_queuedPayment->getCurrencyCode()));
            if (!MidtransApiClient::isCurrencySupported($currencyCode)) {
                throw new \Exception(
                    __('plugins.paymethod.midtrans.error.unsupportedCurrency', [
                        'currency' => $currencyCode,
                        'supportedCurrencies' => implode(', ', MidtransApiClient::getSupportedCurrencies()),
                    ]),
                );
            }

            $paymentAmount = MidtransApiClient::formatAmount($this->_queuedPayment->getAmount());
            if ($paymentAmount <= 0) {
                throw new \Exception(
                    __('plugins.paymethod.midtrans.error.invalidAmount', [
                        'amount' => $this->_queuedPayment->getAmount(),
                    ]),
                );
            }

            $paymentManager = Application::getPaymentManager($journal);
            $paymentName = trim(strip_tags((string) $paymentManager->getPaymentName($this->_queuedPayment)));
            $itemName = $this->_buildItemName($paymentName);
            $queuedPaymentId = (int) $this->_queuedPayment->getId();
            $orderId = $this->_midtransPaymentPlugin->buildOrderId($journal->getId(), $queuedPaymentId);

            $user = $request->getUser();
            if (!$user && $this->_queuedPayment->getUserId()) {
                $userDao = DAORegistry::getDAO('UserDAO'); /* @var $userDao UserDAO */
                $user = $userDao->getById($this->_queuedPayment->getUserId());
            }

            $email = $user && $user->getEmail() ? trim((string) $user->getEmail()) : trim((string) $journal->getData('contactEmail'));
            $firstName = $user ? trim((string) $user->getLocalizedGivenName()) : '';
            $lastName = $user ? trim((string) $user->getLocalizedFamilyName()) : '';
            $phone = $user ? trim((string) $user->getPhone()) : '';
            $country = $user ? trim((string) $user->getCountry()) : '';
            $affiliation = $user ? trim((string) $user->getLocalizedAffiliation()) : '';

            $customerDetails = [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'phone' => $phone,
            ];
            if ($country !== '' || $affiliation !== '') {
                $customerDetails['billing_address'] = [
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'email' => $email,
                    'phone' => $phone,
                    'address' => $affiliation,
                    'country_code' => $country,
                ];
            }

            $finishCallbackUrl = $request->url($journal->getPath(), 'payment', 'plugin', [$this->_midtransPaymentPlugin->getName(), 'return', $queuedPaymentId, $orderId]);
            $notificationUrl = $this->_midtransPaymentPlugin->getCallbackUrl($request, $journal);
            $expiryDurationMinutes = $this->_midtransPaymentPlugin->getExpiryDurationMinutes($journal->getId());

            $payload = [
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => $paymentAmount,
                ],
                'item_details' => [
                    [
                        'id' => 'OJS-' . $queuedPaymentId,
                        'price' => $paymentAmount,
                        'quantity' => 1,
                        'name' => $itemName,
                        'url' => $this->_queuedPayment->getRequestUrl(),
                    ],
                ],
                'customer_details' => $customerDetails,
                'credit_card' => [
                    'secure' => true,
                ],
                'callbacks' => [
                    'finish' => $finishCallbackUrl,
                ],
                'expiry' => [
                    'unit' => 'minutes',
                    'duration' => $expiryDurationMinutes,
                ],
                'custom_field1' => 'context:' . $journal->getId(),
                'custom_field2' => 'queued_payment:' . $queuedPaymentId,
                'custom_field3' => 'type:' . (int) $this->_queuedPayment->getType() . ';assoc:' . (int) $this->_queuedPayment->getAssocId(),
            ];

            $enabledPayments = $this->_midtransPaymentPlugin->getEnabledPayments($journal->getId());
            if (!empty($enabledPayments)) {
                $payload['enabled_payments'] = $enabledPayments;
            }

            $client = $this->_midtransPaymentPlugin->getApiClient($journal->getId());
            $response = $client->createSnapTransaction($payload, $notificationUrl);

            if (!empty($response['redirect_url'])) {
                $request->redirectUrl($response['redirect_url']);
                return;
            }

            throw new \Exception(
                __('plugins.paymethod.midtrans.error.missingRedirectUrl', [
                    'status' => isset($response['status_code']) ? (string) $response['status_code'] : '',
                ]),
            );
        } catch (\Exception $e) {
            error_log(__('plugins.paymethod.midtrans.error.transactionException', ['message' => $e->getMessage()]));
            $templateMgr = TemplateManager::getManager($request);
            $templateMgr->assign([
                'pageTitle' => 'plugins.paymethod.midtrans.error.title',
                'message' => 'plugins.paymethod.midtrans.error',
            ]);
            $templateMgr->display('frontend/pages/message.tpl');
        }
    }

    /**
     * Build an informative item name including submission or issue title when applicable.
     *
     * @param $baseName string Base payment name from OJSPaymentManager
     * @return string
     */
    function _buildItemName($baseName)
    {
        $itemName = $baseName;
        $paymentType = (int) $this->_queuedPayment->getType();
        $assocId = (int) $this->_queuedPayment->getAssocId();

        if ($assocId <= 0) {
            return $itemName;
        }

        if ((defined('PAYMENT_TYPE_PUBLICATION') && $paymentType === PAYMENT_TYPE_PUBLICATION) || (defined('PAYMENT_TYPE_PURCHASE_ARTICLE') && $paymentType === PAYMENT_TYPE_PURCHASE_ARTICLE)) {
            $submission = Services::get('submission')->get($assocId);
            if ($submission) {
                $title = trim(strip_tags((string) $submission->getLocalizedTitle()));
                if ($title !== '') {
                    $itemName .= ': ' . $title;
                }
            }
        } elseif (defined('PAYMENT_TYPE_PURCHASE_ISSUE') && $paymentType === PAYMENT_TYPE_PURCHASE_ISSUE) {
            $issueDao = DAORegistry::getDAO('IssueDAO'); /* @var $issueDao IssueDAO */
            $issue = $issueDao->getById($assocId);
            if ($issue) {
                $title = trim(strip_tags((string) $issue->getIssueIdentification()));
                if ($title !== '') {
                    $itemName .= ': ' . $title;
                }
            }
        }

        return $itemName;
    }
}
