<?php

/**
 * @file plugins/paymethod/midtrans/MidtransPaymentPlugin.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class MidtransPaymentPlugin
 * @ingroup plugins_paymethod_midtrans
 *
 * @brief Midtrans payment plugin class.
 */

import('lib.pkp.classes.plugins.PaymethodPlugin');

class MidtransPaymentPlugin extends PaymethodPlugin
{
    /**
     * @copydoc Plugin::getName()
     */
    function getName()
    {
        return 'MidtransPayment';
    }

    /**
     * @copydoc Plugin::getDisplayName()
     */
    function getDisplayName()
    {
        return __('plugins.paymethod.midtrans.displayName');
    }

    /**
     * @copydoc Plugin::getDescription()
     */
    function getDescription()
    {
        return __('plugins.paymethod.midtrans.description');
    }

    /**
     * @copydoc Plugin::getInstallMigration()
     */
    function getInstallMigration()
    {
        $this->import('classes.migration.MidtransPaymentSchemaMigration');
        return new MidtransPaymentSchemaMigration();
    }

    /**
     * @copydoc Plugin::register()
     */
    function register($category, $path, $mainContextId = null)
    {
        if (parent::register($category, $path, $mainContextId)) {
            $this->addLocaleData();
            $this->import('classes.MidtransApiClient');
            \HookRegistry::register('Form::config::before', [$this, 'addSettings']);
            return true;
        }
        return false;
    }

    /**
     * Add Midtrans configuration fields to the payments settings form.
     *
     * @param $hookName string
     * @param $form FormComponent
     */
    public function addSettings($hookName, $form)
    {
        import('lib.pkp.classes.components.forms.context.PKPPaymentSettingsForm'); // Load constant
        if ($form->id !== FORM_PAYMENT_SETTINGS) {
            return;
        }

        $request = Application::get()->getRequest();
        $context = $request->getContext();
        if (!$context) {
            return;
        }

        $callbackUrl = $this->getCallbackUrl($request, $context);
        $expiryDurationMinutes = $this->getExpiryDurationMinutes($context->getId());
        $enabledPayments = $this->getEnabledPayments($context->getId());

        $paymentMethodOptions = [];
        foreach (MidtransApiClient::getAllowedPaymentMethods() as $code => $localeKey) {
            $paymentMethodOptions[] = ['value' => $code, 'label' => __($localeKey)];
        }

        $escapedCallbackUrl = htmlspecialchars($callbackUrl, ENT_QUOTES, 'UTF-8');
        $copyLabel = htmlspecialchars(__('plugins.paymethod.midtrans.settings.callbackUrl.copy'), ENT_QUOTES, 'UTF-8');
        $copiedLabel = htmlspecialchars(__('plugins.paymethod.midtrans.settings.callbackUrl.copied'), ENT_QUOTES, 'UTF-8');
        $callbackHtml = '<p style="margin:0 0 8px 0;">' . __('plugins.paymethod.midtrans.settings.callbackUrl.description') . '</p>' . '<div style="display:flex;gap:8px;align-items:center;max-width:100%;">' . '<input type="text" readonly="readonly" value="' . $escapedCallbackUrl . '" ' . 'class="pkpFormField__input pkpFormField--text__input midtrans-callback-url-input" ' . 'style="flex:1;min-width:0;width:100%;font-family:monospace;font-size:12px;background:#f8f9fa;" />' . '<button type="button" class="pkpButton midtrans-copy-callback-btn" style="white-space:nowrap;flex-shrink:0;" ' . 'data-copy-label="' . $copyLabel . '" data-copied-label="' . $copiedLabel . '">' . $copyLabel . '</button>' . '</div>';

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->addJavaScript('midtransCallbackCopy', '(function(){if(window.__midtransCopyBound)return;window.__midtransCopyBound=true;document.addEventListener("click",function(e){var inp=e.target.closest(".midtrans-callback-url-input");if(inp){inp.select();return;}var btn=e.target.closest(".midtrans-copy-callback-btn");if(!btn)return;var target=btn.previousElementSibling;if(!target)return;target.select();target.setSelectionRange(0,99999);if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(target.value);}else{document.execCommand("copy");}btn.textContent=btn.getAttribute("data-copied-label");setTimeout(function(){btn.textContent=btn.getAttribute("data-copy-label");},2000);});})();', [
            'inline' => true,
            'contexts' => 'backend',
        ]);

        $form
            ->addGroup([
                'id' => 'midtranspayment',
                'label' => __('plugins.paymethod.midtrans.displayName'),
                'showWhen' => 'paymentsEnabled',
            ])
            ->addField(
                new \PKP\components\forms\FieldOptions('midtransSandboxMode', [
                    'label' => __('plugins.paymethod.midtrans.settings.sandboxMode'),
                    'description' => __('plugins.paymethod.midtrans.settings.sandboxMode.description'),
                    'options' => [['value' => true, 'label' => __('common.enable')]],
                    'value' => (bool) $this->getSetting($context->getId(), 'midtransSandboxMode'),
                    'groupId' => 'midtranspayment',
                ]),
            )
            ->addField(
                new \PKP\components\forms\FieldText('midtransServerKey', [
                    'label' => __('plugins.paymethod.midtrans.settings.serverKey'),
                    'description' => __('plugins.paymethod.midtrans.settings.serverKey.description'),
                    'value' => (string) $this->getSetting($context->getId(), 'midtransServerKey'),
                    'groupId' => 'midtranspayment',
                ]),
            )
            ->addField(
                new \PKP\components\forms\FieldText('midtransExpiryDuration', [
                    'label' => __('plugins.paymethod.midtrans.settings.expiryDuration'),
                    'description' => __('plugins.paymethod.midtrans.settings.expiryDuration.description'),
                    'inputType' => 'number',
                    'size' => 'small',
                    'value' => (string) $expiryDurationMinutes,
                    'groupId' => 'midtranspayment',
                ]),
            )
            ->addField(
                new \PKP\components\forms\FieldOptions('midtransEnabledPayments', [
                    'label' => __('plugins.paymethod.midtrans.settings.enabledPayments'),
                    'description' => __('plugins.paymethod.midtrans.settings.enabledPayments.description'),
                    'type' => 'checkbox',
                    'options' => $paymentMethodOptions,
                    'value' => $enabledPayments,
                    'groupId' => 'midtranspayment',
                ]),
            )
            ->addField(
                new \PKP\components\forms\FieldHTML('midtransCallbackUrlInfo', [
                    'label' => __('plugins.paymethod.midtrans.settings.callbackUrl'),
                    'description' => $callbackHtml,
                    'groupId' => 'midtranspayment',
                ]),
            );
    }

    /**
     * @copydoc PaymethodPlugin::saveSettings()
     */
    public function saveSettings($params, $slimRequest, $request)
    {
        $allParams = (array) $slimRequest->getParsedBody();
        $saveParams = [];
        $errors = [];

        $paymentsEnabled = isset($params['paymentsEnabled']) ? (bool) $params['paymentsEnabled'] : isset($allParams['paymentsEnabled']) && ($allParams['paymentsEnabled'] === 'true' || $allParams['paymentsEnabled'] === true);
        $selectedPlugin = isset($allParams['paymentPluginName']) ? (string) $allParams['paymentPluginName'] : '';
        $isMidtransSelected = $paymentsEnabled && $selectedPlugin === $this->getName();

        foreach ($allParams as $param => $val) {
            switch ($param) {
                case 'midtransSandboxMode':
                    $saveParams[$param] = $val === 'true' || $val === true || $val === '1' || $val === 1;
                    break;
                case 'midtransServerKey':
                    $saveParams[$param] = trim((string) $val);
                    break;
                case 'midtransExpiryDuration':
                    $trimmed = trim((string) $val);
                    if ($trimmed === '') {
                        $saveParams[$param] = MIDTRANS_DEFAULT_EXPIRY_MINUTES;
                    } elseif (!ctype_digit($trimmed) || (int) $trimmed < MIDTRANS_MIN_EXPIRY_MINUTES || (int) $trimmed > MIDTRANS_MAX_EXPIRY_MINUTES) {
                        $errors['midtransExpiryDuration'] = [__('plugins.paymethod.midtrans.settings.expiryDuration.invalid')];
                    } else {
                        $saveParams[$param] = (int) $trimmed;
                    }
                    break;
                case 'midtransEnabledPayments':
                    $allowedKeys = array_keys(MidtransApiClient::getAllowedPaymentMethods());
                    $filtered = [];
                    if (is_array($val)) {
                        foreach ($val as $method) {
                            $normalized = strtolower(trim((string) $method));
                            if (in_array($normalized, $allowedKeys, true) && !in_array($normalized, $filtered, true)) {
                                $filtered[] = $normalized;
                            }
                        }
                    }
                    $saveParams[$param] = $filtered;
                    break;
            }
        }

        if (!array_key_exists('midtransSandboxMode', $saveParams) && array_key_exists('midtransServerKey', $allParams)) {
            $saveParams['midtransSandboxMode'] = false;
        }
        if (!array_key_exists('midtransEnabledPayments', $saveParams) && array_key_exists('midtransServerKey', $allParams)) {
            $saveParams['midtransEnabledPayments'] = [];
        }

        $contextId = $request->getContext()->getId();

        if ($isMidtransSelected) {
            $effectiveServerKey = array_key_exists('midtransServerKey', $saveParams) ? $saveParams['midtransServerKey'] : trim((string) $this->getSetting($contextId, 'midtransServerKey'));
            if ($effectiveServerKey === '') {
                $errors['midtransServerKey'] = [__('plugins.paymethod.midtrans.settings.serverKey.required')];
            }
        }

        if (!empty($errors)) {
            return $errors;
        }

        foreach ($saveParams as $param => $val) {
            $this->updateSetting($contextId, $param, $val);
        }

        return [];
    }

    /**
     * @copydoc PaymethodPlugin::getPaymentForm()
     */
    function getPaymentForm($context, $queuedPayment)
    {
        if (!$this->isConfigured($context)) {
            return null;
        }
        $this->import('MidtransPaymentForm');
        return new MidtransPaymentForm($this, $queuedPayment);
    }

    /**
     * @copydoc PaymethodPlugin::isConfigured()
     */
    function isConfigured($context)
    {
        if (!$context) {
            return false;
        }
        $serverKey = trim((string) $this->getSetting($context->getId(), 'midtransServerKey'));
        return $serverKey !== '';
    }

    /**
     * Build a configured Midtrans API client for the given journal context.
     *
     * @param $contextId int Journal context ID
     * @return MidtransApiClient
     */
    function getApiClient($contextId)
    {
        return new MidtransApiClient($this->getSetting($contextId, 'midtransServerKey'), (bool) $this->getSetting($contextId, 'midtransSandboxMode'));
    }

    /**
     * Get the configured transaction expiry duration in minutes for a journal context.
     *
     * @param $contextId int Journal context ID
     * @return int
     */
    function getExpiryDurationMinutes($contextId)
    {
        $durationMinutes = (int) $this->getSetting($contextId, 'midtransExpiryDuration');
        if ($durationMinutes < MIDTRANS_MIN_EXPIRY_MINUTES || $durationMinutes > MIDTRANS_MAX_EXPIRY_MINUTES) {
            return MIDTRANS_DEFAULT_EXPIRY_MINUTES;
        }
        return $durationMinutes;
    }

    /**
     * Get the configured Midtrans enabled_payments list for a journal context.
     *
     * @param $contextId int Journal context ID
     * @return array
     */
    function getEnabledPayments($contextId)
    {
        $saved = $this->getSetting($contextId, 'midtransEnabledPayments');
        if (!is_array($saved)) {
            return [];
        }
        $allowedKeys = array_keys(MidtransApiClient::getAllowedPaymentMethods());
        return array_values(array_intersect($saved, $allowedKeys));
    }

    /**
     * Generate the HTTP notification webhook URL for a given journal context.
     *
     * @param $request PKPRequest
     * @param $context Context
     * @return string
     */
    function getCallbackUrl($request, $context)
    {
        return $request->url($context->getPath(), 'payment', 'plugin', [$this->getName(), 'callback']);
    }

    /**
     * Construct a globally unique Midtrans order_id (<= 50 chars) encoding journal and queued payment IDs.
     *
     * Midtrans Snap requires every transaction request to have a unique order_id.
     *
     * @param $contextId int Journal context ID
     * @param $queuedPaymentId int Queued payment ID
     * @return string
     */
    function buildOrderId($contextId, $queuedPaymentId)
    {
        return sprintf('OJS-%d-%d-%d-%04d', (int) $contextId, (int) $queuedPaymentId, time(), mt_rand(1000, 9999));
    }

    /**
     * Parse a Midtrans order_id generated by buildOrderId().
     *
     * @param $orderId string Midtrans order identifier
     * @return array|null Associative array with contextId and queuedPaymentId, or null if invalid
     */
    function parseOrderId($orderId)
    {
        if (!is_string($orderId)) {
            return null;
        }
        if (!preg_match('/^OJS-(\d+)-(\d+)-(\d+)(?:-(\d+))?$/', $orderId, $matches)) {
            return null;
        }
        return [
            'contextId' => (int) $matches[1],
            'queuedPaymentId' => (int) $matches[2],
        ];
    }

    /**
     * Handle incoming Midtrans HTTP notifications and customer browser redirects.
     *
     * @param $args array URL path arguments
     * @param $request PKPRequest
     */
    function handle($args, $request)
    {
        $op = isset($args[0]) ? $args[0] : null;
        switch ($op) {
            case 'callback':
                $this->_handleCallback($request);
                return;
            case 'return':
                $this->_handleReturn($args, $request);
                return;
            default:
                $request->redirect(null, 'index');
                return;
        }
    }

    /**
     * Process a server-to-server HTTP notification webhook from Midtrans.
     *
     * @param $request PKPRequest
     */
    function _handleCallback($request)
    {
        $journal = $request->getJournal();
        $queuedPaymentDao = DAORegistry::getDAO('QueuedPaymentDAO'); /* @var $queuedPaymentDao QueuedPaymentDAO */
        import('classes.payment.ojs.OJSPaymentManager'); // Class definition required for unserializing

        try {
            if (!$journal) {
                throw new \Exception(__('plugins.paymethod.midtrans.error.missingContext'));
            }

            $payload = $this->_extractCallbackPayload();
            if (empty($payload['order_id']) || !isset($payload['status_code']) || !isset($payload['gross_amount']) || empty($payload['signature_key']) || empty($payload['transaction_status'])) {
                throw new \Exception(__('plugins.paymethod.midtrans.error.invalidCallbackRequest'));
            }

            $orderId = (string) $payload['order_id'];
            $statusCode = (string) $payload['status_code'];
            $grossAmount = (string) $payload['gross_amount'];
            $signatureKey = (string) $payload['signature_key'];

            $client = $this->getApiClient($journal->getId());
            if (!$client->isSignatureValid($orderId, $statusCode, $grossAmount, $signatureKey)) {
                error_log(__('plugins.paymethod.midtrans.error.callbackException', ['message' => __('plugins.paymethod.midtrans.error.invalidSignature')]));
                $this->_sendCallbackResponse(403, 'error', __('plugins.paymethod.midtrans.error.invalidSignature'));
                return;
            }

            $parsedOrder = $this->parseOrderId($orderId);
            if (!$parsedOrder) {
                throw new \Exception(__('plugins.paymethod.midtrans.error.missingOrderId'));
            }

            if ($parsedOrder['contextId'] !== (int) $journal->getId()) {
                throw new \Exception(__('plugins.paymethod.midtrans.error.contextMismatch'));
            }

            $queuedPayment = $queuedPaymentDao->getById($parsedOrder['queuedPaymentId']);
            if (!$queuedPayment) {
                // Payment has already been fulfilled or expired; acknowledge receipt idempotently.
                $this->_sendCallbackResponse(200, 'ok', __('plugins.paymethod.midtrans.callback.ok'));
                return;
            }

            if ((int) $queuedPayment->getContextId() !== (int) $journal->getId()) {
                throw new \Exception(__('plugins.paymethod.midtrans.error.contextMismatch'));
            }

            if (!empty($payload['currency']) && strtoupper((string) $payload['currency']) !== strtoupper((string) $queuedPayment->getCurrencyCode())) {
                throw new \Exception(
                    __('plugins.paymethod.midtrans.error.currencyMismatch', [
                        'expected' => strtoupper((string) $queuedPayment->getCurrencyCode()),
                        'received' => strtoupper((string) $payload['currency']),
                    ]),
                );
            }

            $transactionStatus = strtolower((string) $payload['transaction_status']);
            $fraudStatus = isset($payload['fraud_status']) ? strtolower((string) $payload['fraud_status']) : '';

            if (MidtransApiClient::isPaidStatus($transactionStatus, $fraudStatus)) {
                if (!MidtransApiClient::isAmountMatching($queuedPayment->getAmount(), $grossAmount)) {
                    throw new \Exception(
                        __('plugins.paymethod.midtrans.error.amountMismatch', [
                            'expected' => (string) $queuedPayment->getAmount(),
                            'received' => $grossAmount,
                        ]),
                    );
                }

                $this->_fulfillPaymentSafely($request, $journal, $queuedPayment);
            } else {
                error_log(
                    __('plugins.paymethod.midtrans.callback.nonPaidLog', [
                        'status' => $transactionStatus,
                        'fraudStatus' => $fraudStatus !== '' ? $fraudStatus : '-',
                        'orderId' => $orderId,
                    ]),
                );
            }

            $this->_sendCallbackResponse(200, 'ok', __('plugins.paymethod.midtrans.callback.ok'));
        } catch (\Exception $e) {
            error_log(__('plugins.paymethod.midtrans.error.callbackException', ['message' => $e->getMessage()]));
            $this->_sendCallbackResponse(400, 'error', $e->getMessage());
        }
    }

    /**
     * Handle the customer browser redirect back from Midtrans Snap checkout.
     *
     * Verifies authoritative transaction status directly against the Midtrans Status API
     * rather than trusting query parameters appended to the redirect URL.
     *
     * @param $args array URL path arguments
     * @param $request PKPRequest
     */
    function _handleReturn($args, $request)
    {
        $journal = $request->getJournal();
        $queuedPaymentDao = DAORegistry::getDAO('QueuedPaymentDAO'); /* @var $queuedPaymentDao QueuedPaymentDAO */
        import('classes.payment.ojs.OJSPaymentManager'); // Class definition required for unserializing

        try {
            if (!$journal) {
                throw new \Exception(__('plugins.paymethod.midtrans.error.missingContext'));
            }

            $queuedPaymentId = isset($args[1]) ? (int) $args[1] : (int) $request->getUserVar('queuedPaymentId');
            $orderId = isset($args[2]) ? (string) $args[2] : (string) $request->getUserVar('order_id');

            if ($queuedPaymentId <= 0 && $orderId !== '') {
                $parsedOrder = $this->parseOrderId($orderId);
                if ($parsedOrder) {
                    $queuedPaymentId = $parsedOrder['queuedPaymentId'];
                }
            }

            if ($queuedPaymentId <= 0) {
                throw new \Exception(
                    __('plugins.paymethod.midtrans.error.invalidQueuedPayment', [
                        'queuedPaymentId' => (string) $queuedPaymentId,
                    ]),
                );
            }

            $queuedPayment = $queuedPaymentDao->getById($queuedPaymentId);
            if (!$queuedPayment) {
                // The server-to-server webhook may have already fulfilled this queued payment.
                $this->_displayMessagePage($request, 'plugins.paymethod.midtrans.paymentComplete.title', 'plugins.paymethod.midtrans.paymentComplete.message', $request->url(null, 'index'));
                return;
            }

            if ((int) $queuedPayment->getContextId() !== (int) $journal->getId()) {
                throw new \Exception(__('plugins.paymethod.midtrans.error.contextMismatch'));
            }

            if ($orderId === '') {
                throw new \Exception(__('plugins.paymethod.midtrans.error.missingOrderId'));
            }

            $parsedOrder = $this->parseOrderId($orderId);
            if (!$parsedOrder || $parsedOrder['contextId'] !== (int) $journal->getId() || $parsedOrder['queuedPaymentId'] !== $queuedPaymentId) {
                throw new \Exception(__('plugins.paymethod.midtrans.error.missingOrderId'));
            }

            $client = $this->getApiClient($journal->getId());
            $statusResponse = $client->getTransactionStatus($orderId);
            $transactionStatus = isset($statusResponse['transaction_status']) ? strtolower((string) $statusResponse['transaction_status']) : '';
            $fraudStatus = isset($statusResponse['fraud_status']) ? strtolower((string) $statusResponse['fraud_status']) : '';

            if (MidtransApiClient::isPaidStatus($transactionStatus, $fraudStatus)) {
                if (!empty($statusResponse['currency']) && strtoupper((string) $statusResponse['currency']) !== strtoupper((string) $queuedPayment->getCurrencyCode())) {
                    throw new \Exception(
                        __('plugins.paymethod.midtrans.error.currencyMismatch', [
                            'expected' => strtoupper((string) $queuedPayment->getCurrencyCode()),
                            'received' => strtoupper((string) $statusResponse['currency']),
                        ]),
                    );
                }

                $receivedAmount = isset($statusResponse['gross_amount']) ? $statusResponse['gross_amount'] : null;
                if ($receivedAmount === null || !MidtransApiClient::isAmountMatching($queuedPayment->getAmount(), $receivedAmount)) {
                    throw new \Exception(
                        __('plugins.paymethod.midtrans.error.amountMismatch', [
                            'expected' => (string) $queuedPayment->getAmount(),
                            'received' => (string) $receivedAmount,
                        ]),
                    );
                }

                // Re-check queued payment immediately before fulfillment to avoid double completion.
                $freshQueuedPayment = $queuedPaymentDao->getById($queuedPaymentId);
                if ($freshQueuedPayment) {
                    $this->_fulfillPaymentSafely($request, $journal, $freshQueuedPayment);
                }

                $request->redirectUrl($queuedPayment->getRequestUrl());
                return;
            }

            if (MidtransApiClient::isPendingStatus($transactionStatus, $fraudStatus)) {
                $this->_displayMessagePage($request, 'plugins.paymethod.midtrans.paymentPending.title', 'plugins.paymethod.midtrans.paymentPending.message', $queuedPayment->getRequestUrl());
                return;
            }

            $this->_displayMessagePage($request, 'plugins.paymethod.midtrans.paymentFailed.title', 'plugins.paymethod.midtrans.paymentFailed.message', $queuedPayment->getRequestUrl());
        } catch (\Exception $e) {
            error_log(__('plugins.paymethod.midtrans.error.transactionException', ['message' => $e->getMessage()]));
            $this->_displayMessagePage($request, 'plugins.paymethod.midtrans.error.title', 'plugins.paymethod.midtrans.error');
        }
    }

    /**
     * Fulfill a queued payment safely, supporting unauthenticated server-to-server webhooks.
     *
     * OJSPaymentManager::fulfillQueuedPayment() reads $request->getUser()->getId(), which is
     * null during an unauthenticated webhook request. Temporarily bind the payer User in the
     * Registry when no session user is present, then restore the Registry state afterward.
     *
     * @param $request PKPRequest
     * @param $journal Journal
     * @param $queuedPayment QueuedPayment
     * @throws \Exception If the payer user cannot be resolved
     */
    function _fulfillPaymentSafely($request, $journal, $queuedPayment)
    {
        $sessionUser = $request->getUser();
        $boundTemporaryUser = false;

        if (!$sessionUser) {
            $userDao = DAORegistry::getDAO('UserDAO'); /* @var $userDao UserDAO */
            $paymentUser = $userDao->getById($queuedPayment->getUserId());
            if (!$paymentUser) {
                throw new \Exception(
                    __('plugins.paymethod.midtrans.error.userNotFound', [
                        'queuedPaymentId' => (string) $queuedPayment->getId(),
                    ]),
                );
            }
            Registry::set('user', $paymentUser);
            $boundTemporaryUser = true;
        }

        try {
            $paymentManager = Application::getPaymentManager($journal);
            $paymentManager->fulfillQueuedPayment($request, $queuedPayment, $this->getName());
        } finally {
            if ($boundTemporaryUser) {
                Registry::delete('user');
            }
        }
    }

    /**
     * Extract the JSON notification payload from the HTTP POST request body.
     *
     * @return array
     */
    function _extractCallbackPayload()
    {
        $rawInput = file_get_contents('php://input');
        if (is_string($rawInput) && trim($rawInput) !== '') {
            $decoded = json_decode($rawInput, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    /**
     * Output a JSON HTTP response for Midtrans HTTP notifications and terminate cleanly.
     *
     * @param $statusCode int HTTP status code
     * @param $status string Response status ('ok' or 'error')
     * @param $message string Human-readable status message
     */
    function _sendCallbackResponse($statusCode, $status, $message)
    {
        http_response_code((int) $statusCode);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'status' => (string) $status,
            'message' => (string) $message,
        ]);
        exit();
    }

    /**
     * Render a localized OJS frontend message page.
     *
     * @param $request PKPRequest
     * @param $pageTitleKey string Locale key for page title
     * @param $messageKey string Locale key for message body
     * @param $backLink string|null Optional continue URL
     */
    function _displayMessagePage($request, $pageTitleKey, $messageKey, $backLink = null)
    {
        $templateMgr = TemplateManager::getManager($request);
        $assign = [
            'pageTitle' => $pageTitleKey,
            'message' => $messageKey,
        ];
        if ($backLink) {
            $assign['backLink'] = $backLink;
            $assign['backLinkLabel'] = 'common.continue';
        }
        $templateMgr->assign($assign);
        $templateMgr->display('frontend/pages/message.tpl');
    }
}
