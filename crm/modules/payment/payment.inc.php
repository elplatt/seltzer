<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    payment.inc.php - Payment tracking module
    
    Seltzer is free software: you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation, either version 3 of the License, or
    any later version.
    
    Seltzer is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.
    
    You should have received a copy of the GNU General Public License
    along with Seltzer.  If not, see <http://www.gnu.org/licenses/>.
*/

/**
 * @return This module's revision number. Each new release should increment
 * this number.
 */
function payment_revision () {
    return 2;
}

/**
 * @return An array of the permissions provided by this module.
 */
function payment_permissions () {
    return array(
        'payment_view'
        , 'payment_edit'
        , 'payment_delete'
    );
}

/**
 * Install or upgrade this module.
 * @param $old_revision The last installed revision of this module, or 0 if the
 *   module has never been installed.
 */
function payment_install($old_revision = 0) {
    global $db_connect;
    // Create initial database table
    if ($old_revision < 1) {
        $sql = "
            CREATE TABLE IF NOT EXISTS `payment` (
                `pmtid` mediumint(8) unsigned NOT NULL AUTO_INCREMENT
                , `date` date DEFAULT NULL
                , `description` varchar(255) NOT NULL
                , `code` varchar(8) NOT NULL
                , `value` mediumint(8) NOT NULL
                , `credit` mediumint(8) unsigned NOT NULL
                , `debit` mediumint(8) unsigned NOT NULL
                , `method` varchar(255) NOT NULL
                , `confirmation` varchar(255) NOT NULL
                , `notes` text NOT NULL
                , `created` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
                , PRIMARY KEY (`pmtid`)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8 AUTO_INCREMENT=1 ;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        // Set default permissions
        $roles = array(
            '1' => 'authenticated'
            , '2' => 'member'
            , '3' => 'director'
            , '4' => 'president'
            , '5' => 'vp'
            , '6' => 'secretary'
            , '7' => 'treasurer'
            , '8' => 'webAdmin'
        );
        $default_perms = array(
            'director' => array('payment_view', 'payment_edit', 'payment_delete')
            , 'webAdmin' => array('payment_view', 'payment_edit', 'payment_delete')
        );
        foreach ($roles as $rid => $role) {
            $esc_rid = mysqli_real_escape_string($db_connect, $rid);
            if (array_key_exists($role, $default_perms)) {
                foreach ($default_perms[$role] as $perm) {
                    $esc_perm = mysqli_real_escape_string($db_connect, $perm);
                    $sql = "
                        INSERT INTO `role_permission`
                        (`rid`, `permission`)
                        VALUES
                        ('$esc_rid', '$esc_perm')
                    ";
                    $res = mysqli_query($db_connect, $sql);
                    if (!$res) crm_error(mysqli_error($db_connect));
                }
            }
        }
    }
    if ($old_revision < 2) {
        $sql = "
            ALTER TABLE `payment` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
}

// Utility functions ///////////////////////////////////////////////////////////

/**
 * Parse a string and return a currency.
 * @param $value A string representation of a currency value.
 * @param $code Optional currency code.
 */
function payment_parse_currency ($value, $code = null) {
    if (empty($code)) {
        $code = get_currency_code() ? get_currency_code() : 'USD';
    }
    $value = trim((string)$value);
    // Determine sign
    $sign = 1;
    if (preg_match('/^\(.*\)$/', $value) || preg_match('/^\-/', $value)) {
        $sign = -1;
    }
    $count = 0;
    switch ($code) {
        case 'USD':
        case 'GBP':
        case 'EUR':
            // Remove all irrelevant characters, then split the amount into
            // whole units and hundredths
            $clean_value = preg_replace('/[^0-9\.]/', '', $value);
            $parts = explode('.', $clean_value);
            $count = 100 * (int)$parts[0];
            if (count($parts) > 1 && $parts[1] !== '') {
                if (strlen($parts[1]) != 2) {
                    error_register('Warning: amount ' . crm_escape($value) . ' does not have two decimal places');
                }
                $count += (int)substr(str_pad($parts[1], 2, '0'), 0, 2);
            }
            break;
        default:
            $count = (int)preg_replace('/[^0-9]/', '', $value);
    }
    // Construct currency structure
    $currency_value = array(
        'code' => $code
        , 'value' => $count * $sign
    );
    return $currency_value;
}

/**
 * Format a currency.
 * @param $value A currency structure.
 * @param $symbol If true, include symbol (default true).
 * @return A string representation of $value.
 */
function payment_format_currency ($value, $symbol = true) {
    $result = '';
    $count = $value['value'];
    $sign = 1;
    if ($count < 0) {
        $count *= -1;
        $sign = -1;
    }
    switch ($value['code']) {
        case 'USD':
            if (strlen($count) > 2) {
                $dollars = substr($count, 0, -2);
                $cents = substr($count, -2);
            } else {
                $dollars = '0';
                $cents = sprintf('%02d', $count);
            }
            if ($symbol) {
                $result .= '$';
            }
            $result .= $dollars . '.' . $cents;
            if ($sign < 0) {
                $result = '-' . $result;
            }
            break;
        case 'GBP':
            if (strlen($count) > 2) {
                $pounds = substr($count, 0, -2);
                $pence = substr($count, -2);
            } else {
                $pounds = '0';
                $pence = sprintf('%02d', $count);
            }
            if ($symbol) {
                $result .= '£';
            }
            $result .= $pounds . '.' . $pence;
            if ($sign < 0) {
                $result = '-' . $result;
            }
            break;
        case 'EUR':
            if (strlen($count) > 2) {
                $euros = substr($count, 0, -2);
                $cents = substr($count, -2);
            } else {
                $euros = '0';
                $cents = sprintf('%02d', $count);
            }
            if ($symbol) {
                $result .= '€';
            }
            $result .= $euros . '.' . $cents;
            if ($sign < 0) {
                $result = '-' . $result;
            }
            break;
        default:
            $result = $value['value'];
    }
    return $result;
}

/**
 * Add two currency values.
 * @param $a A currency structure.
 * @param $b A currency structure.
 * @return The sum of $a and $b
 */
function payment_add_currency ($a, $b) {
    if ($a['code'] != $b['code']) {
        error_register('Attempted to add currencies of different types');
        return array();
    }
    return array(
        'code' => $a['code']
        , 'value' => $a['value'] + $b['value']
    );
}

/**
 * Inverts a currency value.
 * @param $value The currency value.
 * @return A copy of $value with the amount multiplied by -1.
 */
function payment_invert_currency ($value) {
    $value['value'] *= -1;
    return $value;
}

// DB to Object mapping ////////////////////////////////////////////////////////

/**
 * Return data for one or more payments.
 * @param $opts An associative array of options, possible keys are:
 *   'pmtid' If specified, returns a single payment with the matching id;
 *   'cid' If specified, returns all payments assigned to the contact with specified id;
 *   'filter' An array mapping filter names to filter values;
 *   'join' A list of tables to join to the payment table;
 *   'order' An array of associative arrays of the form 'field'=>'order'.
 * @return An array with each element representing a single payment.
 */
function payment_data ($opts = array()) {
    $params = array();
    $sql = "
        SELECT
        `pmtid`
        , `date`
        , `description`
        , `code`
        , `value`
        , `credit`
        , `debit`
        , `method`
        , `confirmation`
        , `notes`
        FROM `payment`
        WHERE 1
    ";
    if (array_key_exists('pmtid', $opts)) {
        $sql .= "
            AND `pmtid`=?
        ";
        $params[] = (string)$opts['pmtid'];
    }
    if (array_key_exists('cid', $opts)) {
        $sql .= "
            AND (`debit`=? OR `credit`=?)
        ";
        $params[] = (string)$opts['cid'];
        $params[] = (string)$opts['cid'];
    }
    if (array_key_exists('filter', $opts) && is_array($opts['filter'])) {
        foreach($opts['filter'] as $name => $value) {
            switch ($name) {
                case 'confirmation':
                    $sql .= "
                        AND (`confirmation`=?)
                    ";
                    $params[] = (string)$value;
                    break;
                case 'credit_cid':
                    $sql .= "
                        AND (`credit`=?)
                    ";
                    $params[] = (string)$value;
                    break;
                case 'debit_cid':
                    $sql .= "
                        AND (`debit`=?)
                    ";
                    $params[] = (string)$value;
                    break;
            }
        }
    }
    // Specify the order the results should be returned in
    if (isset($opts['order']) && is_array($opts['order'])) {
        $field_list = array();
        foreach ($opts['order'] as $field => $order) {
            $clause = '';
            switch ($field) {
                case 'date':
                    $clause .= "`date` ";
                    break;
                case 'created':
                    $clause .= "`created` ";
                    break;
                default:
                    continue 2;
            }
            if (strtolower($order) === 'asc') {
                $clause .= 'ASC';
            } else {
                $clause .= 'DESC';
            }
            $field_list[] = $clause;
        }
        if (!empty($field_list)) {
            $sql .= "
                ORDER BY " . implode(',', $field_list) . "
            ";
        }
    } else {
        // Default to date, created from newest to oldest
        $sql .= "
            ORDER BY `date` DESC, `created` DESC
        ";
    }
    $payments = array();
    foreach (crm_db_select($sql, $params) as $row) {
        $payments[] = array(
            'pmtid' => $row['pmtid']
            , 'date' => $row['date']
            , 'description' => $row['description']
            , 'code' => $row['code']
            , 'value' => $row['value']
            , 'credit_cid' => $row['credit']
            , 'debit_cid' => $row['debit']
            , 'method' => $row['method']
            , 'confirmation' => $row['confirmation']
            , 'notes' => $row['notes']
        );
    }
    return $payments;
}

/**
 * Check a payment's values against the payment table.
 * @param $payment An associative array representing a payment.
 * @return true if the payment can be saved; otherwise registers an error and
 *   returns false.
 */
function payment_check ($payment) {
    if ($payment['date'] !== null) {
        $parts = explode('-', $payment['date']);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payment['date']) || !checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
            error_register('Payment not saved: date must be in the format YYYY-MM-DD');
            return false;
        }
    }
    $lengths = array('description' => 255, 'code' => 8, 'method' => 255, 'confirmation' => 255);
    foreach ($lengths as $field => $length) {
        if (strlen($payment[$field]) > $length) {
            error_register("Payment not saved: $field must be $length characters or fewer");
            return false;
        }
    }
    if (!preg_match('/^-?\d+$/', (string)$payment['value']) || abs((int)$payment['value']) > 8388607) {
        error_register('Payment not saved: amount is out of range');
        return false;
    }
    foreach (array('credit_cid' => 'Credit', 'debit_cid' => 'Debit') as $field => $label) {
        if (!preg_match('/^\d+$/', (string)$payment[$field])) {
            error_register("Payment not saved: $label must be a contact");
            return false;
        }
        if ($payment[$field] !== '0' && !crm_get_one('contact', array('cid' => $payment[$field]))) {
            error_register("Payment not saved: $label contact not found");
            return false;
        }
    }
    return true;
}

/**
 * Save a payment to the database. If the payment has a key called "pmtid"
 * an existing payment will be updated in the database. Otherwise a new payment
 * will be added to the database. If a new payment is added to the database,
 * the returned array will have a "pmtid" field corresponding to the database id
 * of the new payment.
 * @param $payment An associative array representing a payment.
 * @return A new associative array representing the payment, or null on failure.
 */
function payment_save ($payment) {
    // Verify permissions and validate input
    if (!user_access('payment_edit')) {
        error_register('Permission denied: payment_edit');
        return null;
    }
    if (empty($payment)) {
        return null;
    }
    // Blank contacts are stored as 0, and a blank date as NULL
    foreach (array('credit_cid', 'debit_cid') as $field) {
        $payment[$field] = empty($payment[$field]) ? '0' : trim((string)$payment[$field]);
    }
    $payment['date'] = (isset($payment['date']) && trim((string)$payment['date']) !== '') ? trim((string)$payment['date']) : null;
    foreach (array('description', 'code', 'method', 'confirmation', 'notes') as $field) {
        $payment[$field] = isset($payment[$field]) ? trim((string)$payment[$field]) : '';
    }
    $payment['value'] = isset($payment['value']) ? (string)$payment['value'] : '0';
    if (!payment_check($payment)) {
        return null;
    }
    $values = array(
        $payment['date']
        , $payment['description']
        , $payment['code']
        , $payment['value']
        , $payment['credit_cid']
        , $payment['debit_cid']
        , $payment['method']
        , $payment['confirmation']
        , $payment['notes']
    );
    // Query database
    if (array_key_exists('pmtid', $payment) && !empty($payment['pmtid'])) {
        // Payment already exists, update
        if (!crm_get_one('payment', array('pmtid' => $payment['pmtid']))) {
            error_register('Payment not found');
            return null;
        }
        $values[] = (string)$payment['pmtid'];
        crm_db_execute("
            UPDATE `payment`
            SET
            `date`=?
            , `description`=?
            , `code`=?
            , `value`=?
            , `credit`=?
            , `debit`=?
            , `method`=?
            , `confirmation`=?
            , `notes`=?
            WHERE
            `pmtid`=?
        ", $values);
        $payment = module_invoke_api('payment', $payment, 'update');
    } else {
        // Payment does not yet exist, create
        unset($payment['pmtid']);
        crm_db_execute("
            INSERT INTO `payment` (
                `date`
                , `description`
                , `code`
                , `value`
                , `credit`
                , `debit`
                , `method`
                , `confirmation`
                , `notes`
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", $values);
        $payment['pmtid'] = crm_db_insert_id();
        $payment = module_invoke_api('payment', $payment, 'insert');
    }
    return $payment;
}

/**
 * Delete the payment identified by $pmtid.
 * @param $pmtid The payment id.
 */
function payment_delete ($pmtid) {
    $payment = crm_get_one('payment', array('pmtid'=>$pmtid));
    if (empty($payment)) {
        error_register('Payment not found');
        return;
    }
    $payment = module_invoke_api('payment', $payment, 'delete');
    // Query database
    $deleted = crm_db_execute("
        DELETE FROM `payment`
        WHERE `pmtid`=?
    ", array((string)$pmtid));
    if ($deleted > 0) {
        message_register('Deleted payment with id ' . (int)$pmtid);
    }
}

/**
 * Return an array mapping cids to balance owed.
 * @param $opts Options, possible keys are:
 *   'cid' - A single cid or array of cids to limit results.
 * @return The associative array mapping cids to payment objects.
 */
function payment_accounts ($opts = array()) {
    $cid_to_balance = array();
    // Credits are subtracted from the balance owed, and debits added
    foreach (array('credit' => -1, 'debit' => 1) as $column => $direction) {
        $params = array();
        $sql = "
            SELECT `$column` AS `cid`, `code`, SUM(`value`) AS `value`
            FROM `payment`
            WHERE `$column` <> 0
        ";
        if (isset($opts['cid'])) {
            if (is_array($opts['cid'])) {
                if (!empty($opts['cid'])) {
                    $sql .= "
                        AND `$column` IN (" . implode(',', array_fill(0, count($opts['cid']), '?')) . ")
                    ";
                    foreach ($opts['cid'] as $cid) {
                        $params[] = (string)$cid;
                    }
                }
            } else {
                $sql .= "
                    AND `$column`=?
                ";
                $params[] = (string)$opts['cid'];
            }
        }
        $sql .= "
            GROUP BY `$column`, `code`
        ";
        foreach (crm_db_select($sql, $params) as $db_row) {
            $cid = $db_row['cid'];
            $amount = array('code' => $db_row['code'], 'value' => (int)$db_row['value'] * $direction);
            if (isset($cid_to_balance[$cid])) {
                $cid_to_balance[$cid] = payment_add_currency($cid_to_balance[$cid], $amount);
            } else {
                $cid_to_balance[$cid] = $amount;
            }
        }
    }
    return $cid_to_balance;
}

/**
 * Return an array of cids matching the given filters.
 * @param $filter An associative array of filters, keys are:
 *   'balance_due' - If true, only include contacts with a balance due.
 * @return An array of cids for matching contacts, or null if all match.
 */
function payment_contact_filter ($filter) {
    $cids = null;
    foreach ($filter as $key => $value) {
        $new_cids = array();
        switch ($key) {
            case 'balance_due':
                if ($value) {
                    $balances = payment_accounts();
                    foreach ($balances as $cid => $bal) {
                        if ($bal['value'] > 0) {
                            $new_cids[] = $cid;
                        }
                    }
                }
                break;
            default:
                $new_cids = null;
        }
        if (is_null($cids)) {
            $cids = $new_cids;
        } else {
            // This is inefficient and can be optimized
            // -Ed 2013-06-08
            $result = array();
            foreach ($cids as $cid) {
                if (in_array($cid, $new_cids)) {
                    $result[] = $cid;
                }
            }
            $cids = $result;
        }
    }
    return $cids;
}

// Table data structures ///////////////////////////////////////////////////////

/**
 * @param $cid_to_contact A map from cid to contact.
 * @param $cid A contact id, or 0 for none.
 * @param $export true for plain text.
 * @return The contact's name for a payment table cell.
 */
function payment_table_contact ($cid_to_contact, $cid, $export) {
    if (empty($cid)) {
        return '';
    }
    $contact = isset($cid_to_contact[$cid]) ? $cid_to_contact[$cid] : array('cid' => $cid);
    if ($export) {
        return crm_escape(contact_plain_name($contact));
    }
    return theme('contact_name', $contact, true);
}

/**
 * Return a table structure for a table of payments.
 * @param $opts The options to pass to payment_data().
 * @return The table structure.
 */
function payment_table ($opts = array()) {
    if (!user_access('payment_view')) {
        return array();
    }
    if (!is_array($opts)) {
        $opts = array();
    }
    // Determine settings
    $export = !empty($opts['export']);
    // Get payment data
    $data = crm_get_data('payment', $opts);
    if (count($data) < 1) {
        return array();
    }
    $cids = array();
    // Create array of cids referenced from all payments
    foreach ($data as $payment) {
        $cids[$payment['credit_cid']] = true;
        $cids[$payment['debit_cid']] = true;
    }
    unset($cids[0]);
    $cids = array_keys($cids);
    // Get map from cid to contact
    $contacts = empty($cids) ? array() : crm_get_data('contact', array('cid'=>$cids));
    $cid_to_contact = crm_map($contacts, 'cid');
    // Initialize table
    $table = array(
        "id" => ''
        , "class" => ''
        , "rows" => array()
        , "columns" => array()
    );
    // Add columns
    $table['columns'][] = array("title"=>'date');
    $table['columns'][] = array("title"=>'description');
    $table['columns'][] = array("title"=>'credit');
    $table['columns'][] = array("title"=>'debit');
    $table['columns'][] = array("title"=>'amount charged');
    $table['columns'][] = array("title"=>'amount paid');
    $table['columns'][] = array("title"=>'method');
    $table['columns'][] = array("title"=>'confirmation');
    $table['columns'][] = array("title"=>'notes');
    // Add ops column
    $show_ops = !$export && (user_access('payment_edit') || user_access('payment_delete'));
    if ($show_ops) {
        $table['columns'][] = array('title'=>'Ops','class'=>'');
    }
    // Add rows
    foreach ($data as $payment) {
        $row = array();
        $row[] = crm_escape($payment['date']);
        $row[] = crm_escape($payment['description']);
        $row[] = payment_table_contact($cid_to_contact, $payment['credit_cid'], $export);
        $row[] = payment_table_contact($cid_to_contact, $payment['debit_cid'], $export);
        if ($payment['value']<=0) {
            $row[] = crm_escape(payment_format_currency($payment, true));
        } else {
            $row[] = '';
        }
        if ($payment['value']>=0) {
            $row[] = crm_escape(payment_format_currency($payment, true));
        } else {
            $row[] = '';
        }
        $row[] = crm_escape($payment['method']);
        $row[] = crm_escape($payment['confirmation']);
        $row[] = crm_escape($payment['notes']);
        if ($show_ops) {
            $ops = array();
            if (user_access('payment_edit')) {
               $ops[] = '<a href="' . crm_escape(crm_url('payment&pmtid=' . $payment['pmtid'])) . '">edit</a>';
            }
            if (user_access('payment_delete')) {
                $ops[] = '<a href="' . crm_escape(crm_url('delete&type=payment&id=' . $payment['pmtid'])) . '">delete</a>';
            }
            $row[] = join(' ', $ops);
        }
        $table['rows'][] = $row;
    }
    return $table;
}

/**
 * Return a table showing a contacts payment history.
 * @param $opts An associative array of options.  Possible keys are:
 *   cid - The id of the contact to display
 * @return A table object.
 */
function payment_history_table ($opts = array()) {
    $cid = isset($opts['cid']) ? (string)$opts['cid'] : '';
    if (empty($cid)) {
        error_register('Unable to create payment history: no contact specified');
        return array();
    }
    // Contacts see their own history; staff need payment_view
    if ($cid != user_id() && !user_access('payment_view')) {
        return array();
    }
    // Show oldest to newest unless otherwise specified
    if (!isset($opts['order'])) {
        $opts['order'] = array('date'=>'asc', 'created'=>'asc');
    }
    $payments = crm_get_data('payment', $opts);
    $balance = null;
    $table = array(
        'columns' => array(
            array('title' => 'Date')
            , array('title' => 'Description')
            , array('title' => 'Amount')
            , array('title' => 'Method')
            , array('title' => 'To/From')
            , array('title' => 'Balance Owed')
        )
        , 'rows' => array()
    );
    $show_ops = empty($opts['export']) && (user_access('payment_edit') || user_access('payment_delete'));
    if ($show_ops) {
        $table['columns'][] = array('title' => 'Ops');
    }
    foreach ($payments as $payment) {
        // A payment credited to this contact reduces what they owe; the
        // other party is shown in To/From
        if ((string)$payment['credit_cid'] === $cid) {
            $payment = payment_invert_currency($payment);
            $other = $payment['debit_cid'];
        } else {
            $other = $payment['credit_cid'];
        }
        $contactName = empty($other) ? '' : theme_contact_name($other);
        if (isset($balance)) {
            $balance = payment_add_currency($balance, $payment);
        } else {
            $balance = $payment;
        }
        $row = array();
        $row[] = crm_escape($payment['date']);
        $row[] = crm_escape($payment['description']);
        $row[] = crm_escape(payment_format_currency($payment));
        $row[] = crm_escape($payment['method']);
        $row[] = $contactName;
        $row[] = crm_escape(payment_format_currency($balance));
        if ($show_ops) {
            $ops = array();
            if (user_access('payment_edit')) {
                $ops[] = '<a href="' . crm_escape(crm_url('payment&pmtid=' . $payment['pmtid'])) . '">edit</a>';
            }
            if (user_access('payment_delete')) {
                $ops[] = '<a href="' . crm_escape(crm_url('delete&type=payment&id=' . $payment['pmtid'])) . '">delete</a>';
            }
            $row[] = join(' ', $ops);
        }
        $table['rows'][] = $row;
    }
    return $table;
}

/**
 * Return a table showing account balances.
 * @param $opts An associative array of options.
 * @return A table object.
 */
function payment_accounts_table ($opts = array()) {
    if (!user_access('payment_view')) {
        return array();
    }
    $export = !empty($opts['export']);
    $cids = payment_contact_filter(array('balance_due'=>true));
    $table = array(
        'columns' => array(
            array('title' => 'Name')
            , array('title' => 'Email')
            , array('title' => 'Balance Owed')
            , array('title' => 'Last payment')
        )
        , 'rows' => array()
    );
    $balances = empty($cids) ? array() : payment_accounts(array('cid'=>$cids));
    $contacts = empty($cids) ? array() : crm_get_data('contact', array('cid'=>$cids));
    $cidToContact = crm_map($contacts, 'cid');
    $total_amount_owed=0;
    foreach ($balances as $cid => $balance) {
        $last_payment = get_last_payment($cid);
        $total_amount_owed += $balance['value'];
        $row = array();
        $contact = isset($cidToContact[$cid]) ? $cidToContact[$cid] : array('cid' => $cid, 'email' => '');
        $row[] = $export ? crm_escape(contact_plain_name($contact)) : theme('contact_name', $contact, true);
        $row[] = crm_escape($contact['email']);
        $row[] = crm_escape(payment_format_currency($balance));
        $row[] = empty($last_payment) ? 'never' : crm_escape("{$last_payment['date']} ({$last_payment['months']} months ago)");
        $table['rows'][] = $row;
    }
    $table['rows'][] = array(
        'Total'
        , ''
        , crm_escape(payment_format_currency(array(
            'value' => $total_amount_owed
            , 'code' => get_currency_code() ? get_currency_code() : 'USD'
        )))
        , ''
    );
    return $table;
}

// Forms ///////////////////////////////////////////////////////////////////////

/**
 * @return Array mapping payment method values to descriptions.
 */
function payment_method_options () {
    $options = array();
    $options['cash'] = 'Cash';
    $options['cheque'] = 'Cheque';
    $options['other'] = 'Other';
    return $options;
}

/**
 * @return The form structure for adding a payment.
 */
function payment_add_form () {
    // Ensure user is allowed to edit payments
    if (!user_access('payment_edit')) {
        return null;
    }
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'payment_add'
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Add Payment'
                , 'fields' => array(
                    array(
                        'type' => 'text'
                        , 'label' => 'Date'
                        , 'name' => 'date'
                        , 'value' => date("Y-m-d")
                        , 'class' => 'date float'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Description'
                        , 'name' => 'description'
                        , 'class' => 'float'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Credit'
                        , 'name' => 'credit'
                        , 'autocomplete' => 'payment_contact'
                        , 'class' => 'focus float'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Debit'
                        , 'name' => 'debit'
                        , 'autocomplete' => 'payment_contact'
                        , 'class' => 'float'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Amount'
                        , 'name' => 'amount'
                        , 'class' => 'float'
                    )
                    , array(
                        'type' => 'select'
                        , 'label' => 'Method'
                        , 'name' => 'method'
                        , 'options' => payment_method_options()
                        , 'class' => 'float'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Confirmation Num'
                        , 'name' => 'confirmation'
                        , 'class' => 'float'
                    )
                    , array(
                        'type' => 'textarea'
                        , 'class' => ''
                        , 'label' => 'Notes'
                        , 'name' => 'notes'
                    )
                    , array(
                        'type' => 'submit'
                        , 'value' => 'Add'
                    )
                )
            )
        )
    );
    return $form;
}

/**
 * Create a form structure for editing a payment.
 * @param $pmtid The id of the payment to edit.
 * @return The form structure.
 */
function payment_edit_form ($pmtid) {
    // Ensure user is allowed to edit payments
    if (!user_access('payment_edit')) {
        return null;
    }
    // Get payment data
    $data = empty($pmtid) ? array() : crm_get_data('payment', array('pmtid'=>$pmtid));
    if (count($data) < 1) {
        return null;
    }
    $payment = $data[0];
    $credit = '';
    $debit = '';
    // Add contact info
    if ($payment['credit_cid']) {
        $credit = contact_plain_name($payment['credit_cid']);
    }
    if ($payment['debit_cid']) {
        $debit = contact_plain_name($payment['debit_cid']);
    }
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'payment_edit'
        , 'hidden' => array(
            'pmtid' => $payment['pmtid']
            , 'code' => $payment['code']
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Edit Payment'
                , 'fields' => array(
                    array(
                        'type' => 'text'
                        , 'label' => 'Date'
                        , 'name' => 'date'
                        , 'value' => $payment['date']
                        , 'class' => 'date'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Description'
                        , 'name' => 'description'
                        , 'value' => $payment['description']
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Credit'
                        , 'name' => 'credit_cid'
                        , 'description' => $credit
                        , 'value' => $payment['credit_cid']
                        , 'autocomplete' => 'payment_contact'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Debit'
                        , 'name' => 'debit_cid'
                        , 'description' => $debit
                        , 'value' => $payment['debit_cid']
                        , 'autocomplete' => 'payment_contact'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Amount'
                        , 'name' => 'value'
                        , 'value' => payment_format_currency($payment, false)
                    )
                    , array(
                        'type' => 'select'
                        , 'label' => 'Method'
                        , 'name' => 'method'
                        , 'options' => payment_method_options()
                        , 'selected' => $payment['method']
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Confirmation Num'
                        , 'name' => 'confirmation'
                        , 'value' => $payment['confirmation']
                    )
                    , array(
                        'type' => 'textarea'
                        , 'class' => ''
                        , 'label' => 'Notes'
                        , 'name' => 'notes'
                        , 'value' => $payment['notes']
                    )
                    , array(
                        'type' => 'submit'
                        , 'value' => 'Save'
                    )
                )
            )
        )
    );
    // Make data accessible for other modules modifying this form
    $form['data']['payment'] = $payment;
    return $form;
}

/**
 * Return the payment form structure.
 * @param $pmtid The id of the key assignment to delete.
 * @return The form structure.
 */
function payment_delete_form ($pmtid) {
    // Ensure user is allowed to delete payments
    if (!user_access('payment_delete')) {
        return null;
    }
    // Get data
    $data = crm_get_data('payment', array('pmtid'=>$pmtid));
    if (empty($pmtid) || empty($data)) {
        return null;
    }
    $payment = $data[0];
    // Construct payment name
    $amount = payment_format_currency($payment);
    $payment_name = crm_escape("Payment:{$payment['pmtid']} - $amount");
    if ($payment['credit_cid']) {
        $name = theme('contact_name', $payment['credit_cid']);
        $payment_name .= " - Credit: $name";
    }
    if ($payment['debit_cid']) {
        $name = theme('contact_name', $payment['debit_cid']);
        $payment_name .= " - Debit: $name";
    }
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'payment_delete'
        , 'hidden' => array(
            'pmtid' => $payment['pmtid']
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Delete Payment'
                , 'fields' => array(
                    array(
                        'type' => 'message'
                        , 'value' => '<p>Are you sure you want to delete the payment "' . $payment_name . '"? This cannot be undone.</p>'
                    )
                    , array(
                        'type' => 'submit'
                        , 'value' => 'Delete'
                    )
                )
            )
        )
    );
    return $form;
}

/**
 * Return the form structure for a payment filter.
 * @return The form structure.
 */
function payment_filter_form () {
    // Available filters
    $filters = array(
        'all' => 'All'
        , 'orphaned' => 'Orphaned'
    );
    // Default filter
    $selected = empty($_SESSION['payment_filter_option']) ? 'all' : $_SESSION['payment_filter_option'];
    // Construct hidden fields to pass GET params
    $hidden = array();
    foreach ($_GET as $key=>$val) {
        if ($key == 'command' || $key == 'filter' || !is_string($val)) {
            continue;
        }
        $hidden[$key] = $val;
    }
    $form = array(
        'type' => 'form'
        , 'method' => 'get'
        , 'command' => 'payment_filter'
        , 'hidden' => $hidden
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Filter'
                , 'fields' => array(
                    array(
                        'type' => 'select'
                        , 'name' => 'filter'
                        , 'options' => $filters
                        , 'selected' => $selected
                    )
                    , array(
                        'type' => 'submit'
                        , 'value' => 'Filter'
                    )
                )
            )
        )
    );
    return $form;
}

// Pages ///////////////////////////////////////////////////////////////////////

/**
 * @return An array of pages provided by this module.
 */
function payment_page_list () {
    $pages = array();
    if (user_access('payment_view')) {
        $pages[] = 'accounts';
    }
    if (user_access('payment_edit')) {
        $pages[] = 'payments';
        $pages[] = 'payment';
    }
    return $pages;
}

/**
 * Page hook. Adds module content to a page before it is rendered.
 * @param &$page_data Reference to data about the page being rendered.
 * @param $page_name The name of the page being rendered.
 * @param $options The array of options passed to theme('page').
 */
function payment_page (&$page_data, $page_name, $options) {
    switch ($page_name) {
        case 'payments':
            page_set_title($page_data, 'Payments');
            if (user_access('payment_edit')) {
                $filter = array_key_exists('payment_filter', $_SESSION) ? $_SESSION['payment_filter'] : array('all'=>'yes');
                $content = theme('form', crm_get_form('payment_add'));
                $content .= theme('form', crm_get_form('payment_filter'));
                $opts = array(
                    'show_export' => true
                    , 'filter' => $filter
                );
                $content .= theme('table', crm_get_table('payment', $opts));
                page_add_content_top($page_data, $content, 'View');
            }
            break;
        case 'payment':
            page_set_title($page_data, 'Payment');
            $pmtid = isset($options['pmtid']) ? $options['pmtid'] : '';
            if (!empty($pmtid) && user_access('payment_edit')) {
                $content = theme('form', crm_get_form('payment_edit', $pmtid));
                page_add_content_top($page_data, $content);
            }
            break;
        case 'accounts':
            page_set_title($page_data, 'Accounts');
            if (user_access('payment_view')) {
                $content = theme('table', crm_get_table('payment_accounts', array('show_export'=>true)));
                page_add_content_top($page_data, $content);
            }
            break;
        case 'contact':
            $cid = isset($options['cid']) ? $options['cid'] : '';
            if (!empty($cid) && (user_id() == $cid || user_access('payment_view'))) {
                $content = theme('table', crm_get_table('payment_history', array('cid' => $cid)));
                page_add_content_top($page_data, $content, 'Account');
            }
            break;
    }
}

// Command handlers ////////////////////////////////////////////////////////////

/**
 * Handle payment add request.
 * @return The url to display on completion.
 */
function command_payment_add() {
    // Verify permissions
    if (!user_access('payment_edit')) {
        error_register('Permission denied: payment_edit');
        return crm_url('payments');
    }
    $value = payment_parse_currency(isset($_POST['amount']) ? $_POST['amount'] : '', isset($_POST['code']) ? $_POST['code'] : null);
    $payment = array(
        'date' => isset($_POST['date']) ? $_POST['date'] : ''
        , 'description' => isset($_POST['description']) ? $_POST['description'] : ''
        , 'code' => $value['code']
        , 'value' => $value['value']
        , 'credit_cid' => isset($_POST['credit']) ? $_POST['credit'] : ''
        , 'debit_cid' => isset($_POST['debit']) ? $_POST['debit'] : ''
        , 'method' => isset($_POST['method']) ? $_POST['method'] : ''
        , 'confirmation' => isset($_POST['confirmation']) ? $_POST['confirmation'] : ''
        , 'notes' => isset($_POST['notes']) ? $_POST['notes'] : ''
    );
    if (payment_save($payment)) {
        message_register('1 payment added.');
    }
    return crm_url('payments');
}

/**
 * Handle payment edit request.
 * @return The url to display on completion.
 */
function command_payment_edit() {
    // Verify permissions
    if (!user_access('payment_edit')) {
        error_register('Permission denied: payment_edit');
        return crm_url('payments');
    }
    $pmtid = isset($_POST['pmtid']) ? (int)$_POST['pmtid'] : 0;
    if (empty($pmtid)) {
        error_register('Payment not found');
        return crm_url('payments');
    }
    // Parse and save payment
    $value = payment_parse_currency(isset($_POST['value']) ? $_POST['value'] : '', isset($_POST['code']) ? $_POST['code'] : null);
    $payment = array(
        'pmtid' => $pmtid
        , 'date' => isset($_POST['date']) ? $_POST['date'] : ''
        , 'description' => isset($_POST['description']) ? $_POST['description'] : ''
        , 'code' => $value['code']
        , 'value' => $value['value']
        , 'credit_cid' => isset($_POST['credit_cid']) ? $_POST['credit_cid'] : ''
        , 'debit_cid' => isset($_POST['debit_cid']) ? $_POST['debit_cid'] : ''
        , 'method' => isset($_POST['method']) ? $_POST['method'] : ''
        , 'confirmation' => isset($_POST['confirmation']) ? $_POST['confirmation'] : ''
        , 'notes' => isset($_POST['notes']) ? $_POST['notes'] : ''
    );
    // Let other modules read their own fields from the form
    foreach ($_POST as $key => $val) {
        if (!array_key_exists($key, $payment) && !in_array($key, array('command', 'csrf_token', 'amount'))) {
            $payment[$key] = $val;
        }
    }
    if (payment_save($payment)) {
        message_register('1 payment updated.');
        return crm_url('payments');
    }
    return crm_url("payment&pmtid=$pmtid");
}

/**
 * Handle payment delete request.
 * @return The url to display on completion.
 */
function command_payment_delete() {
    $pmtid = isset($_POST['pmtid']) ? (int)$_POST['pmtid'] : 0;
    // Verify permissions
    if (!user_access('payment_delete')) {
        error_register('Permission denied: payment_delete');
        return crm_url('payment&pmtid=' . $pmtid);
    }
    payment_delete($pmtid);
    return crm_url('payments');
}

/**
 * Handle payment filter request.
 * @return The url to display on completion.
 */
function command_payment_filter () {
    $filters = array(
        'all' => array('all'=>'yes')
        , 'orphaned' => array('credit_cid'=>'0', 'debit_cid'=>'0')
    );
    $option = (isset($_GET['filter']) && array_key_exists($_GET['filter'], $filters)) ? $_GET['filter'] : 'all';
    // Set filter in session
    $_SESSION['payment_filter_option'] = $option;
    $_SESSION['payment_filter'] = $filters[$option];
    // Construct query string
    $params = array();
    foreach ($_GET as $k=>$v) {
        if ($k == 'command' || $k == 'filter' || $k == 'q' || $k == 'csrf_token' || !is_string($v)) {
            continue;
        }
        $params[] = urlencode($k) . '=' . urlencode($v);
    }
    $query = '';
    if (!empty($params)) {
        $query = '&' . implode('&', $params);
    }
    return crm_url('payments') . $query;
}

/**
 * @param $cid A contact id.
 * @return The date, amount and age in months of the contact's most recent
 *   payment, or null if they have made none.
 */
function get_last_payment($cid) {
    $rows = crm_db_select("
        SELECT `date`, `value`/100 AS amount, TIMESTAMPDIFF(MONTH, `date`, now()) AS months
        FROM payment
        WHERE `credit`=? AND `value` > 0
        ORDER BY `date` DESC LIMIT 1
    ", array((string)$cid));
    return empty($rows) ? null : $rows[0];
}

// Autocomplete functions //////////////////////////////////////////////////////

/**
 * Return a list of contacts matching a text fragment, for payment forms.
 * @param $fragment
 */
function payment_contact_autocomplete ($fragment) {
    $data = array();
    if (!user_access('payment_edit') || strlen(trim((string)$fragment)) < 2) {
        return $data;
    }
    foreach (crm_get_data('contact', array('filter'=>array('nameLike'=>$fragment))) as $contact) {
        $data[] = array(
            'value' => $contact['cid']
            , 'label' => contact_plain_name($contact)
        );
    }
    return $data;
}
