<?php

/**
 * @defgroup plugins_paymethod_midtrans Midtrans Payment Plugin
 */

/**
 * @file plugins/paymethod/midtrans/index.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @ingroup plugins_paymethod_midtrans
 * @brief Wrapper for Midtrans payment plugin.
 */

require_once('MidtransPaymentPlugin.inc.php');

return new MidtransPaymentPlugin();
