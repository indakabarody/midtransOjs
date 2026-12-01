<?php

/**
 * @file plugins/paymethod/midtrans/classes/migration/MidtransPaymentSchemaMigration.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class MidtransPaymentSchemaMigration
 * @ingroup plugins_paymethod_midtrans
 *
 * @brief Widen completed_payments.amount to support high-value IDR amounts (>= 1,000,000).
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MidtransPaymentSchemaMigration extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        if (!Capsule::schema()->hasTable('completed_payments')) {
            return;
        }

        $driver = Capsule::connection()->getDriverName();
        if ($driver === 'mysql') {
            Capsule::statement('ALTER TABLE completed_payments MODIFY COLUMN amount DECIMAL(15, 2) NOT NULL');
        } elseif ($driver === 'pgsql') {
            Capsule::statement('ALTER TABLE completed_payments ALTER COLUMN amount TYPE NUMERIC(15, 2)');
        }
    }
}
