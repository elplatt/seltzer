<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    Copyright 2013-2026 Chris Murray <chris.f.murray@hotmail.co.uk>
    
    This file is part of the Seltzer CRM Project
    paypal_payment.inc.php - Paypal payments extensions for the payment module.
    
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
function paypal_payment_revision () {
    return 3;
}

/**
 * Install or upgrade this module.
 * @param $old_revision The last installed revision of this module, or 0 if the
 *   module has never been installed.
 */
function paypal_payment_install($old_revision = 0) {
    global $db_connect;
    // Create initial database table
    if ($old_revision < 1) {
        // Additional payment info for paypal payments
        $sql = "
            CREATE TABLE IF NOT EXISTS `payment_paypal` (
                `pmtid` mediumint(8) unsigned NOT NULL AUTO_INCREMENT
                , `paypal_email` varchar(255) NOT NULL
                , PRIMARY KEY (`pmtid`)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        // Additional contact info for paypal payments
        $sql = "
            CREATE TABLE IF NOT EXISTS `contact_paypal` (
                `cid` mediumint(8) unsigned NOT NULL
                , `paypal_email` varchar(255) NOT NULL
                , PRIMARY KEY (`paypal_email`)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
    if ($old_revision < 2) {
        $sql = "
            ALTER TABLE `payment_paypal`
            CHANGE COLUMN paypal_email email varchar(255);
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        $sql = "
            ALTER TABLE `contact_paypal`
            CHANGE COLUMN paypal_email email varchar(255);
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        $sql = "
            ALTER TABLE `contact_paypal` DROP PRIMARY KEY
            , ADD PRIMARY KEY(`email`);
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
    if ($old_revision < 3) {
        $sql = "
            ALTER TABLE `payment_paypal` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        $sql = "
            ALTER TABLE `contact_paypal` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
}

// DB to Object mapping ////////////////////////////////////////////////////////

/**
 * Implementation of hook_data_alter().
 * @param $type The type of the data being altered.
 * @param $data An array of structures of the given $type.
 * @param $opts An associative array of options.
 * @return An array of modified structures.
 */
function paypal_payment_data_alter ($type, $data = array(), $opts = array()) {
    switch ($type) {
        case 'payment':
            // Get PayPal payments
            $pmtids = array();
            foreach ($data as $payment) { $pmtids[] = $payment['pmtid']; }
            if (empty($pmtids)) {
                break;
            }
            $paypal_payment_map = crm_map(crm_get_data('paypal_payment', array('pmtid' => $pmtids)), 'pmtid');
            // Add PayPal data to each payment data
            foreach ($data as $i => $payment) {
                if (array_key_exists($payment['pmtid'], $paypal_payment_map)) {
                    $data[$i]['paypal'] = $paypal_payment_map[$payment['pmtid']];
                }
            }
    }
    return $data;
}

/**
 * Return data for one or more PayPal payments.
 * @param $opts An associative array of options, possible keys are:
 *   'pmtid' A payment id, or an array of payment ids.
 * @return An array with each element representing a single PayPal payment.
 */
function paypal_payment_data ($opts = array()) {
    $params = array();
    $sql = "
        SELECT `pmtid`, `email`
        FROM `payment_paypal`
        WHERE 1
    ";
    if (isset($opts['pmtid'])) {
        if (is_array($opts['pmtid'])) {
            if (empty($opts['pmtid'])) {
                return array();
            }
            $sql .= "
                AND `pmtid` IN (" . implode(',', array_fill(0, count($opts['pmtid']), '?')) . ")
            ";
            foreach ($opts['pmtid'] as $id) {
                $params[] = (string)$id;
            }
        } else {
            $sql .= "
                AND `pmtid`=?
            ";
            $params[] = (string)$opts['pmtid'];
        }
    }
    return crm_db_select($sql, $params);
}

/**
 * Return data for one or more PayPal contacts.
 * @param $opts An associative array of options, possible keys are:
 *   'cid' If specified, returns the PayPal contacts linked to the contact with specified id;
 *   'filter' An array mapping filter names ('cid' or 'email') to filter values;
 * @return An array with each element representing a single PayPal contact.
 */
function paypal_payment_contact_data ($opts = array()) {
    $params = array();
    $sql = "
        SELECT `cid`, `email`
        FROM `contact_paypal`
        WHERE 1
    ";
    $filter = (isset($opts['filter']) && is_array($opts['filter'])) ? $opts['filter'] : array();
    if (isset($opts['cid'])) {
        $filter['cid'] = $opts['cid'];
    }
    foreach ($filter as $name => $value) {
        if ($name === 'cid' || $name === 'email') {
            $sql .= "
                AND `$name`=?
            ";
            $params[] = (string)$value;
        }
    }
    $sql .= "
        ORDER BY `email` ASC
    ";
    return crm_db_select($sql, $params);
}

// Contact & Payment addition, deletion, update ////////////////////////////////

/**
 * Update paypal payment contact data when a contact is updated.
 * @param $contact The contact data array.
 * @param $op The operation being performed.
 */
function paypal_payment_contact_api ($contact, $op) {
    switch ($op) {
        case 'create':
            // Link the new contact's email, unless another contact has it
            if (!empty($contact['email']) && !paypal_payment_contact_data(array('filter' => array('email' => $contact['email'])))) {
                paypal_payment_contact_save(array('email' => $contact['email'], 'cid' => $contact['cid']));
            }
            break;
        case 'update':
            // TODO
            break;
        case 'delete':
            paypal_payment_contact_delete($contact);
            break;
    }
    return $contact;
}

/**
 * Save an PayPal contact. If the email is already in the database,
 * the mapping is updated. When updating the mapping, any fields that are not
 * set are not modified.
 * @param $contact An array with 'email' and 'cid' elements.
 * @return true if the link was saved.
 */
function paypal_payment_contact_save ($contact) {
    $value = isset($contact['email']) ? trim((string)$contact['email']) : '';
    if ($value === '') {
        return false;
    }
    if (strlen($value) > 255) {
        error_register('PayPal email must be 255 characters or fewer');
        return false;
    }
    $has_cid = isset($contact['cid']) && $contact['cid'] !== '';
    if ($has_cid && !crm_get_one('contact', array('cid' => $contact['cid']))) {
        error_register('PayPal contact not saved: contact not found');
        return false;
    }
    // Check whether the PayPal contact already exists in the database
    $rows = crm_db_select("
        SELECT `cid`
        FROM `contact_paypal`
        WHERE `email`=?
    ", array($value));
    if (!empty($rows)) {
        // Already in database, update if the cid is set
        if ($has_cid) {
            crm_db_execute("
                UPDATE `contact_paypal`
                SET `cid`=?
                WHERE `email`=?
            ", array((string)$contact['cid'], $value));
        }
    } else {
        // Not in database, insert new
        crm_db_execute("
            INSERT INTO `contact_paypal`
            (`email`, `cid`)
            VALUES
            (?, ?)
        ", array($value, $has_cid ? (string)$contact['cid'] : '0'));
    }
    return true;
}

/**
 * Delete an PayPal contact.
 * @param $paypal_payment_contact The paypal_payment_contact data structure to delete, must have a 'cid' element.
 */
function paypal_payment_contact_delete ($paypal_payment_contact) {
    if (empty($paypal_payment_contact['cid'])) {
        return;
    }
    $name = theme('contact_name', $paypal_payment_contact['cid']);
    $deleted = crm_db_execute("
        DELETE FROM `contact_paypal`
        WHERE `cid`=?
    ", array((string)$paypal_payment_contact['cid']));
    if ($deleted > 0) {
        message_register("Deleted PayPal contact info for: " . $name);
    }
}

/**
 * Update paypal_payment data when a payment is updated.
 * @param $payment The payment data array.
 * @param $op The operation being performed.
 */
function paypal_payment_payment_api ($payment, $op) {
    if (!isset($payment['method']) || $payment['method'] !== 'paypal') {
        return $payment;
    }
    $pmtid = (string)$payment['pmtid'];
    // The email is only changed when it is given
    $has_value = isset($payment['email']) && trim((string)$payment['email']) !== '';
    $value = $has_value ? trim((string)$payment['email']) : '';
    // Create link between the PayPal email and contact id
    $link = array('email' => $value);
    if (!empty($payment['credit_cid'])) {
        $link['cid'] = $payment['credit_cid'];
    }
    switch ($op) {
        case 'insert':
            crm_db_execute("
                INSERT INTO `payment_paypal`
                (`pmtid`, `email`)
                VALUES
                (?, ?)
            ", array($pmtid, $value));
            paypal_payment_contact_save($link);
            break;
        case 'update':
            if ($has_value) {
                crm_db_execute("
                    UPDATE `payment_paypal`
                    SET `email`=?
                    WHERE `pmtid`=?
                ", array($value, $pmtid));
                paypal_payment_contact_save($link);
            }
            break;
        case 'delete':
            crm_db_execute("
                DELETE FROM `payment_paypal`
                WHERE `pmtid`=?
            ", array($pmtid));
            break;
    }
    return $payment;
}

// Table & Page rendering //////////////////////////////////////////////////////

/**
 * Generate payments contacts table.
 * @param $opts an array of options passed to the paypal_payment_contact_data function
 * @return a table (array) listing the contacts represented by all payments
 *   and their associated PayPal email
 */
function paypal_payment_contact_table ($opts = array()) {
    // Check for permissions
    if (!user_access('payment_view')) {
        return array();
    }
    if (!is_array($opts)) {
        $opts = array();
    }
    $export = !empty($opts['export']);
    $data = crm_get_data('paypal_payment_contact', $opts);
    // Initialize table
    $table = array(
        "id" => ''
        , "class" => ''
        , "rows" => array()
        , "columns" => array()
    );
    // Add columns
    $table['columns'][] = array("title"=>'Full Name');
    $table['columns'][] = array("title"=>'PayPal Email');
    // Add ops column
    $show_ops = !$export && user_access('payment_edit');
    if ($show_ops) {
        $table['columns'][] = array('title'=>'Ops','class'=>'');
    }
    // Add rows
    foreach ($data as $union) {
        $row = array();
        // First column is the full name associated with the union['cid']
        $contact = empty($union['cid']) ? array() : crm_get_one('contact', array('cid'=>$union['cid']));
        if (empty($contact)) {
            $row[] = '';
        } else {
            $row[] = $export ? crm_escape(contact_plain_name($contact)) : theme('contact_name', $contact, true);
        }
        // Second column is union['email']
        $row[] = crm_escape($union['email']);
        if ($show_ops) {
            $row[] = empty($union['cid']) ? '' : '<a href="' . crm_escape(crm_url('delete&type=paypal_payment_contact&id=' . (int)$union['cid'])) . '">delete</a>';
        }
        // Save row array into the $table structure
        $table['rows'][] = $row;
    }
    return $table;
}

/**
 * Page hook. Adds module content to a page before it is rendered.
 * @param &$page_data Reference to data about the page being rendered.
 * @param $page_name The name of the page being rendered.
 * @param $options The array of options passed to theme('page').
 */
function paypal_payment_page (&$page_data, $page_name, $options) {
    switch ($page_name) {
        case 'payments':
            if (user_access('payment_edit')) {
                $content = theme('paypal_payment_admin');
                $content .= theme('form', crm_get_form('paypal_payment_import'));
                page_add_content_top($page_data, $content, 'PayPal');
            }
            break;
        case 'paypal-admin':
            if (!user_access('payment_view')) {
                return;
            }
            page_set_title($page_data, 'Administer PayPal Contacts');
            page_add_content_top($page_data, theme('table', crm_get_table('paypal_payment_contact', array('show_export'=>true))), 'View');
            if (user_access('payment_edit')) {
                page_add_content_top($page_data, theme('form', crm_get_form('paypal_payment_contact_add')), 'Add');
            }
            break;
    }
}

// Forms ///////////////////////////////////////////////////////////////////////

/**
 * @return a paypal payments import form structure.
 */
function paypal_payment_import_form () {
    if (!user_access('payment_edit')) {
        return null;
    }
    return array(
        'type' => 'form'
        , 'method' => 'post'
        , 'enctype' => 'multipart/form-data'
        , 'command' => 'paypal_payment_import'
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Import CSV'
                , 'fields' => array(
                    array(
                        'type' => 'message'
                        , 'value' => 'Use this form to upload paypal payments data in comma-separated (CSV) format.'
                    )
                    , array(
                        'type' => 'file'
                        , 'label' => 'CSV File'
                        , 'name' => 'payment-file'
                    )
                    , array(
                        'type' => 'submit'
                        , 'value' => 'Import'
                    )
                )
            )
        )
    );
}

/**
 * Return the form structure for the add paypal contact form.
 * @param The cid of the contact to add a paypal contact for.
 * @return The form structure.
 */
function paypal_payment_contact_add_form () {
    // Ensure user is allowed to edit paypal contacts
    if (!user_access('payment_edit')) {
        return null;
    }
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'paypal_payment_contact_add'
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Add Paypal Contact'
                , 'fields' => array(
                    array(
                        'type' => 'text'
                        , 'label' => 'Paypal Email Address'
                        , 'name' => 'email'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => "Member's Name"
                        , 'name' => 'cid'
                        , 'autocomplete' => 'payment_contact'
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
 * Return the delete PayPal contact form structure.
 * @param $cid The cid of the PayPal contact to delete.
 * @return The form structure.
 */
function paypal_payment_contact_delete_form ($cid) {
    // Ensure user is allowed to delete PayPal contacts
    if (!user_access('payment_edit')) {
        return null;
    }
    // Get PayPal contact data
    $data = empty($cid) ? array() : crm_get_data('paypal_payment_contact', array('cid'=>$cid));
    if (empty($data)) {
        return null;
    }
    $values = array();
    foreach ($data as $row) {
        $values[] = $row['email'];
    }
    // Construct PayPal contact name
    $name = crm_escape("PayPal contact:{$data[0]['cid']} email:" . implode(', ', $values));
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'paypal_payment_contact_delete'
        , 'hidden' => array(
            'cid' => $data[0]['cid']
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Delete PayPal Contact'
                , 'fields' => array(
                    array(
                        'type' => 'message'
                        , 'value' => '<p>Are you sure you want to delete the PayPal contact "' . $name . '"? This cannot be undone.</p>'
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
 * Implementation of hook_form_alter().
 * @param &$form The form being altered.
 * @param &$form_data Metadata about the form.
 * @param $form_id The name of the form.
 */
function paypal_payment_form_alter ($form, $form_id) {
    if ($form_id === 'payment_edit') {
        // Modify paypal payments only
        if (empty($form['data']['payment'])) {
            return $form;
        }
        $payment = $form['data']['payment'];
        if ($payment['method'] !== 'paypal') {
            return $form;
        }
        $paypal_payment = isset($payment['paypal']) ? $payment['paypal'] : array();
        if (empty($paypal_payment)) {
            error_register("Payment type 'paypal' but no associated data for payment:" . (int)$payment['pmtid'] . ".");
            return $form;
        }
        // Loop through all fields in the form
        for ($i = 0; $i < count($form['fields']); $i++) {
            if ($form['fields'][$i]['label'] === 'Edit Payment') {
                // Add paypal email
                $email_field = array(
                    'type' => 'readonly'
                    , 'label' => 'Paypal Email'
                    , 'value' => crm_escape($paypal_payment['email'])
                );
                $form['hidden']['email'] = $paypal_payment['email'];
                array_unshift($form['fields'][$i]['fields'], $email_field);
                // Loop through fields in Edit Payment fieldset
                $fieldset = $form['fields'][$i];
                for ($j = 0; $j < count($fieldset['fields']); $j++) {
                    // Since the payment is generated by a module,
                    // users shouldn't be able to change the method
                    if (isset($fieldset['fields'][$j]['name']) && $fieldset['fields'][$j]['name'] === 'method') {
                        $form['fields'][$i]['fields'][$j]['options'] = array('paypal' => 'Paypal');
                        $form['fields'][$i]['fields'][$j]['value'] = 'paypal';
                    }
                }
            }
        }
    }
    return $form;
}

// Commands ////////////////////////////////////////////////////////////////////

/**
 * Handle paypal payment import request.
 * @return The url to display on completion.
 */
function command_paypal_payment_import () {
    if (!user_access('payment_edit')) {
        error_register('User does not have permission: payment_edit');
        return crm_url('payments');
    }
    if (!array_key_exists('payment-file', $_FILES) || empty($_FILES['payment-file']['tmp_name'])) {
        error_register('No payment file uploaded');
        return crm_url('payments&tab=import');
    }
    $csv = file_get_contents($_FILES['payment-file']['tmp_name']);
    $data = csv_parse($csv);
    $count = 0;
    message_register("Processing " . count($data) . " row(s)");
    $columns = array('Transaction ID', 'Gross', 'Date', 'Name', 'Item Title', 'From Email Address');
    foreach ($data as $row) {
        // Columns missing from the file are blank
        $row += array_fill_keys($columns, '');
        // Skip transactions that have already been imported
        $payment_opts = array(
            'filter' => array('confirmation' => $row['Transaction ID'])
        );
        if (count(payment_data($payment_opts)) > 0) {
            message_register("Skipping previously imported payment: " . crm_escape($row['Transaction ID']));
            continue;
        }
        $time = strtotime($row['Date']);
        if ($time === false) {
            error_register("Skipping payment " . crm_escape($row['Transaction ID']) . ": unknown date " . crm_escape($row['Date']));
            continue;
        }
        // Parse value
        $value = payment_parse_currency($row['Gross']);
        // Create payment object
        $payment = array(
            'date' => date('Y-m-d', $time)
            , 'code' => $value['code']
            , 'value' => $value['value']
            , 'description' => $row['Name'] . ' Paypal Payment'
            , 'method' => 'paypal'
            , 'confirmation' => $row['Transaction ID']
            , 'notes' => $row['Item Title']
            , 'email' => $row['From Email Address']
        );
        // Check if the paypal email is linked to a contact
        $opts = array('filter'=>array('email'=>$row['From Email Address']));
        $contact_data = paypal_payment_contact_data($opts);
        if (count($contact_data) > 0) {
            $payment['credit_cid'] = $contact_data[0]['cid'];
        }
        // Save the payment
        if (payment_save($payment)) {
            $count++;
        }
    }
    message_register("Successfully imported $count payment(s)");
    return crm_url('payments');
}

/**
 * Add an PayPal contact.
 * @return The url to display on completion.
 */
function command_paypal_payment_contact_add () {
    if (!user_access('payment_edit')) {
        error_register('Permission denied: payment_edit');
        return crm_url('paypal-admin');
    }
    $link = array(
        'email' => isset($_POST['email']) ? $_POST['email'] : ''
        , 'cid' => isset($_POST['cid']) ? (int)$_POST['cid'] : 0
    );
    if (trim((string)$link['email']) === '' || empty($link['cid'])) {
        error_register('PayPal email and member are required');
        return crm_url('paypal-admin&tab=add');
    }
    if (paypal_payment_contact_save($link)) {
        message_register('PayPal contact saved');
    }
    return crm_url('paypal-admin');
}

/**
 * Delete an PayPal contact.
 * @return The url to display on completion.
 */
function command_paypal_payment_contact_delete () {
    if (!user_access('payment_edit')) {
        error_register('Permission denied: payment_edit');
        return crm_url('paypal-admin');
    }
    paypal_payment_contact_delete(array('cid' => isset($_POST['cid']) ? (int)$_POST['cid'] : 0));
    return crm_url('paypal-admin');
}

// Themes //////////////////////////////////////////////////////////////////////

/**
 * Return themed html for PayPal admin links.
 */
function theme_paypal_payment_admin () {
    return '<p><a href="' . crm_escape(crm_url('paypal-admin')) . '">Administer</a></p>';
}
