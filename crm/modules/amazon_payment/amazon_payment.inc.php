<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    amazon_payment.inc.php - Amazon payments extensions for the payment module.
    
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
function amazon_payment_revision () {
    return 2;
}

/**
 * Install or upgrade this module.
 * @param $old_revision The last installed revision of this module, or 0 if the
 *   module has never been installed.
 */
function amazon_payment_install($old_revision = 0) {
    global $db_connect;
    // Create initial database table
    if ($old_revision < 1) {
        // Additional payment info for amazon payments
        $sql = "
            CREATE TABLE IF NOT EXISTS `payment_amazon` (
                `pmtid` mediumint(8) unsigned NOT NULL AUTO_INCREMENT
                , `amazon_name` varchar(255) NOT NULL
                , PRIMARY KEY (`pmtid`)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        // Additional contact info for amazon payments
        $sql = "
            CREATE TABLE IF NOT EXISTS `contact_amazon` (
                `cid` mediumint(8) unsigned NOT NULL
                , `amazon_name` varchar(255) NOT NULL
                , PRIMARY KEY (`amazon_name`)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
    if ($old_revision < 2) {
        $sql = "
            ALTER TABLE `payment_amazon` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        $sql = "
            ALTER TABLE `contact_amazon` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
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
function amazon_payment_data_alter ($type, $data = array(), $opts = array()) {
    switch ($type) {
        case 'payment':
            // Get Amazon payments
            $pmtids = array();
            foreach ($data as $payment) { $pmtids[] = $payment['pmtid']; }
            if (empty($pmtids)) {
                break;
            }
            $amazon_payment_map = crm_map(crm_get_data('amazon_payment', array('pmtid' => $pmtids)), 'pmtid');
            // Add Amazon data to each payment data
            foreach ($data as $i => $payment) {
                if (array_key_exists($payment['pmtid'], $amazon_payment_map)) {
                    $data[$i]['amazon'] = $amazon_payment_map[$payment['pmtid']];
                }
            }
    }
    return $data;
}

/**
 * Return data for one or more Amazon payments.
 * @param $opts An associative array of options, possible keys are:
 *   'pmtid' A payment id, or an array of payment ids.
 * @return An array with each element representing a single Amazon payment.
 */
function amazon_payment_data ($opts = array()) {
    $params = array();
    $sql = "
        SELECT `pmtid`, `amazon_name`
        FROM `payment_amazon`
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
 * Return data for one or more Amazon contacts.
 * @param $opts An associative array of options, possible keys are:
 *   'cid' If specified, returns the Amazon contacts linked to the contact with specified id;
 *   'filter' An array mapping filter names ('cid' or 'amazon_name') to filter values;
 * @return An array with each element representing a single Amazon contact.
 */
function amazon_payment_contact_data ($opts = array()) {
    $params = array();
    $sql = "
        SELECT `cid`, `amazon_name`
        FROM `contact_amazon`
        WHERE 1
    ";
    $filter = (isset($opts['filter']) && is_array($opts['filter'])) ? $opts['filter'] : array();
    if (isset($opts['cid'])) {
        $filter['cid'] = $opts['cid'];
    }
    foreach ($filter as $name => $value) {
        if ($name === 'cid' || $name === 'amazon_name') {
            $sql .= "
                AND `$name`=?
            ";
            $params[] = (string)$value;
        }
    }
    $sql .= "
        ORDER BY `amazon_name` ASC
    ";
    return crm_db_select($sql, $params);
}

// Contact & Payment addition, deletion, update ////////////////////////////////

/**
 * Save an Amazon contact. If the name is already in the database,
 * the mapping is updated. When updating the mapping, any fields that are not
 * set are not modified.
 * @param $contact An array with 'amazon_name' and 'cid' elements.
 * @return true if the link was saved.
 */
function amazon_payment_contact_save ($contact) {
    $value = isset($contact['amazon_name']) ? trim((string)$contact['amazon_name']) : '';
    if ($value === '') {
        return false;
    }
    if (strlen($value) > 255) {
        error_register('Amazon name must be 255 characters or fewer');
        return false;
    }
    $has_cid = isset($contact['cid']) && $contact['cid'] !== '';
    if ($has_cid && !crm_get_one('contact', array('cid' => $contact['cid']))) {
        error_register('Amazon contact not saved: contact not found');
        return false;
    }
    // Check whether the Amazon contact already exists in the database
    $rows = crm_db_select("
        SELECT `cid`
        FROM `contact_amazon`
        WHERE `amazon_name`=?
    ", array($value));
    if (!empty($rows)) {
        // Already in database, update if the cid is set
        if ($has_cid) {
            crm_db_execute("
                UPDATE `contact_amazon`
                SET `cid`=?
                WHERE `amazon_name`=?
            ", array((string)$contact['cid'], $value));
        }
    } else {
        // Not in database, insert new
        crm_db_execute("
            INSERT INTO `contact_amazon`
            (`amazon_name`, `cid`)
            VALUES
            (?, ?)
        ", array($value, $has_cid ? (string)$contact['cid'] : '0'));
    }
    return true;
}

/**
 * Delete an Amazon contact.
 * @param $amazon_payment_contact The amazon_payment_contact data structure to delete, must have a 'cid' element.
 */
function amazon_payment_contact_delete ($amazon_payment_contact) {
    if (empty($amazon_payment_contact['cid'])) {
        return;
    }
    $name = theme('contact_name', $amazon_payment_contact['cid']);
    $deleted = crm_db_execute("
        DELETE FROM `contact_amazon`
        WHERE `cid`=?
    ", array((string)$amazon_payment_contact['cid']));
    if ($deleted > 0) {
        message_register("Deleted Amazon contact info for: " . $name);
    }
}

/**
 * Update amazon_payment data when a payment is updated.
 * @param $payment The payment data array.
 * @param $op The operation being performed.
 */
function amazon_payment_payment_api ($payment, $op) {
    if (!isset($payment['method']) || $payment['method'] !== 'amazon') {
        return $payment;
    }
    $pmtid = (string)$payment['pmtid'];
    // The name is only changed when it is given
    $has_value = isset($payment['amazon_name']) && trim((string)$payment['amazon_name']) !== '';
    $value = $has_value ? trim((string)$payment['amazon_name']) : '';
    // Create link between the Amazon name and contact id
    $link = array('amazon_name' => $value);
    if (!empty($payment['credit_cid'])) {
        $link['cid'] = $payment['credit_cid'];
    }
    switch ($op) {
        case 'insert':
            crm_db_execute("
                INSERT INTO `payment_amazon`
                (`pmtid`, `amazon_name`)
                VALUES
                (?, ?)
            ", array($pmtid, $value));
            amazon_payment_contact_save($link);
            break;
        case 'update':
            if ($has_value) {
                crm_db_execute("
                    UPDATE `payment_amazon`
                    SET `amazon_name`=?
                    WHERE `pmtid`=?
                ", array($value, $pmtid));
                amazon_payment_contact_save($link);
            }
            break;
        case 'delete':
            crm_db_execute("
                DELETE FROM `payment_amazon`
                WHERE `pmtid`=?
            ", array($pmtid));
            break;
    }
    return $payment;
}

// Table & Page rendering //////////////////////////////////////////////////////

/**
 * Generate payments contacts table.
 * @param $opts an array of options passed to the amazon_payment_contact_data function
 * @return a table (array) listing the contacts represented by all payments
 *   and their associated Amazon name
 */
function amazon_payment_contact_table ($opts = array()) {
    // Check for permissions
    if (!user_access('payment_view')) {
        return array();
    }
    if (!is_array($opts)) {
        $opts = array();
    }
    $export = !empty($opts['export']);
    $data = crm_get_data('amazon_payment_contact', $opts);
    // Initialize table
    $table = array(
        "id" => ''
        , "class" => ''
        , "rows" => array()
        , "columns" => array()
    );
    // Add columns
    $table['columns'][] = array("title"=>'Full Name');
    $table['columns'][] = array("title"=>'Amazon Name');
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
        // Second column is union['amazon_name']
        $row[] = crm_escape($union['amazon_name']);
        if ($show_ops) {
            $row[] = empty($union['cid']) ? '' : '<a href="' . crm_escape(crm_url('delete&type=amazon_payment_contact&id=' . (int)$union['cid'])) . '">delete</a>';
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
function amazon_payment_page (&$page_data, $page_name, $options) {
    switch ($page_name) {
        case 'payments':
            if (user_access('payment_edit')) {
                $content = theme('amazon_payment_admin');
                $content .= theme('form', crm_get_form('amazon_payment_import'));
                page_add_content_top($page_data, $content, 'Amazon');
            }
            break;
        case 'amazon-admin':
            if (!user_access('payment_view')) {
                return;
            }
            page_set_title($page_data, 'Administer Amazon Contacts');
            page_add_content_top($page_data, theme('table', crm_get_table('amazon_payment_contact', array('show_export'=>true))), 'View');
            if (user_access('payment_edit')) {
                page_add_content_top($page_data, theme('form', crm_get_form('amazon_payment_contact_add')), 'Add');
            }
            break;
    }
}

// Forms ///////////////////////////////////////////////////////////////////////

/**
 * @return an amazon payments import form structure.
 */
function amazon_payment_import_form () {
    if (!user_access('payment_edit')) {
        return null;
    }
    return array(
        'type' => 'form'
        , 'method' => 'post'
        , 'enctype' => 'multipart/form-data'
        , 'command' => 'amazon_payment_import'
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Import CSV'
                , 'fields' => array(
                    array(
                        'type' => 'message'
                        , 'value' => 'Use this form to upload amazon payments data in comma-separated (CSV) format.'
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
 * Return the form structure for the add amazon contact form.
 * @param The cid of the contact to add an amazon contact for.
 * @return The form structure.
 */
function amazon_payment_contact_add_form () {
    // Ensure user is allowed to edit amazon contacts
    if (!user_access('payment_edit')) {
        return null;
    }
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'amazon_payment_contact_add'
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Add Amazon Contact'
                , 'fields' => array(
                    array(
                        'type' => 'text'
                        , 'label' => 'Amazon Name'
                        , 'name' => 'amazon_name'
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
 * Return the delete Amazon contact form structure.
 * @param $cid The cid of the Amazon contact to delete.
 * @return The form structure.
 */
function amazon_payment_contact_delete_form ($cid) {
    // Ensure user is allowed to delete Amazon contacts
    if (!user_access('payment_edit')) {
        return null;
    }
    // Get Amazon contact data
    $data = empty($cid) ? array() : crm_get_data('amazon_payment_contact', array('cid'=>$cid));
    if (empty($data)) {
        return null;
    }
    $values = array();
    foreach ($data as $row) {
        $values[] = $row['amazon_name'];
    }
    // Construct Amazon contact name
    $name = crm_escape("Amazon contact:{$data[0]['cid']} name:" . implode(', ', $values));
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'amazon_payment_contact_delete'
        , 'hidden' => array(
            'cid' => $data[0]['cid']
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Delete Amazon Contact'
                , 'fields' => array(
                    array(
                        'type' => 'message'
                        , 'value' => '<p>Are you sure you want to delete the Amazon contact "' . $name . '"? This cannot be undone.</p>'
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
function amazon_payment_form_alter ($form, $form_id) {
    if ($form_id === 'payment_edit') {
        // Modify amazon payments only
        if (empty($form['data']['payment'])) {
            return $form;
        }
        $payment = $form['data']['payment'];
        if ($payment['method'] !== 'amazon') {
            return $form;
        }
        $amazon_payment = isset($payment['amazon']) ? $payment['amazon'] : array();
        if (empty($amazon_payment)) {
            error_register("Payment type 'amazon' but no associated data for payment:" . (int)$payment['pmtid'] . ".");
            return $form;
        }
        // Loop through all fields in the form
        for ($i = 0; $i < count($form['fields']); $i++) {
            if ($form['fields'][$i]['label'] === 'Edit Payment') {
                // Add amazon name
                $name_field = array(
                    'type' => 'readonly'
                    , 'label' => 'Amazon Name'
                    , 'value' => crm_escape($amazon_payment['amazon_name'])
                );
                $form['hidden']['amazon_name'] = $amazon_payment['amazon_name'];
                array_unshift($form['fields'][$i]['fields'], $name_field);
                // Loop through fields in Edit Payment fieldset
                $fieldset = $form['fields'][$i];
                for ($j = 0; $j < count($fieldset['fields']); $j++) {
                    // Since the payment is generated by a module,
                    // users shouldn't be able to change the method
                    if (isset($fieldset['fields'][$j]['name']) && $fieldset['fields'][$j]['name'] === 'method') {
                        $form['fields'][$i]['fields'][$j]['options'] = array('amazon' => 'Amazon');
                        $form['fields'][$i]['fields'][$j]['value'] = 'amazon';
                    }
                }
            }
        }
    }
    return $form;
}

// Commands ////////////////////////////////////////////////////////////////////

/**
 * Handle amazon payment import request.
 * @return The url to display on completion.
 */
function command_amazon_payment_import () {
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
    $columns = array('Type', 'To/From', 'Status', 'Transaction ID', 'Amount', 'Date', 'Name', 'notes');
    foreach ($data as $row) {
        // Columns missing from the file are blank
        $row += array_fill_keys($columns, '');
        // Ignore withdrawals, holds, and failures
        if (strtolower($row['Type']) !== 'payment') {
            message_register("Ignoring row of type: " . crm_escape($row['Type']));
            continue;
        }
        if (strtolower($row['To/From']) !== 'from') {
            message_register("Ignoring outgoing payment");
            continue;
        }
        if (strtolower($row['Status']) !== 'completed') {
            message_register("Ignoring payment with status: " . crm_escape($row['Status']));
            continue;
        }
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
        $value = payment_parse_currency($row['Amount']);
        // Create payment object
        $payment = array(
            'date' => date('Y-m-d', $time)
            , 'code' => $value['code']
            , 'value' => $value['value']
            , 'description' => $row['Name'] . ' Amazon Payment'
            , 'method' => 'amazon'
            , 'confirmation' => $row['Transaction ID']
            , 'notes' => $row['notes']
            , 'amazon_name' => $row['Name']
        );
        // Check if the amazon name is linked to a contact
        $opts = array('filter'=>array('amazon_name'=>$row['Name']));
        $contact_data = amazon_payment_contact_data($opts);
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
 * Add an Amazon contact.
 * @return The url to display on completion.
 */
function command_amazon_payment_contact_add () {
    if (!user_access('payment_edit')) {
        error_register('Permission denied: payment_edit');
        return crm_url('amazon-admin');
    }
    $link = array(
        'amazon_name' => isset($_POST['amazon_name']) ? $_POST['amazon_name'] : ''
        , 'cid' => isset($_POST['cid']) ? (int)$_POST['cid'] : 0
    );
    if (trim((string)$link['amazon_name']) === '' || empty($link['cid'])) {
        error_register('Amazon name and member are required');
        return crm_url('amazon-admin&tab=add');
    }
    if (amazon_payment_contact_save($link)) {
        message_register('Amazon contact saved');
    }
    return crm_url('amazon-admin');
}

/**
 * Delete an Amazon contact.
 * @return The url to display on completion.
 */
function command_amazon_payment_contact_delete () {
    if (!user_access('payment_edit')) {
        error_register('Permission denied: payment_edit');
        return crm_url('amazon-admin');
    }
    amazon_payment_contact_delete(array('cid' => isset($_POST['cid']) ? (int)$_POST['cid'] : 0));
    return crm_url('amazon-admin');
}

// Themes //////////////////////////////////////////////////////////////////////

/**
 * Return themed html for Amazon admin links.
 */
function theme_amazon_payment_admin () {
    return '<p><a href="' . crm_escape(crm_url('amazon-admin')) . '">Administer</a></p>';
}

/**
 * Return themed html for an amazon payment button.
 * @param $cid The cid to create a button for.
 * @param $params Options for the button.
 * @return A string containing the themed html.
 */
function theme_amazon_payment_button ($cid, $params = array()) {
    global $config_amazon_payment_access_key_id;
    global $config_amazon_payment_secret;
    if (empty($config_amazon_payment_access_key_id)) {
        error_register('Missing Amazon Access Key ID');
        return '';
    }
    if (empty($config_amazon_payment_secret)) {
        error_register('Missing Amazon Secret Key');
        return '';
    }
    $defaults = array(
        'immediateReturn' => '0'
        , 'collectShippingAddress' => '0'
        , 'referenceId' => 'YourReferenceId'
        , 'amount' => 'USD 1.1'
        , 'cobrandingStyle' => 'logo'
        , 'description' => 'Test Widget'
        , 'ipnUrl' => protocol_security() . '://' . get_host() . base_path() . 'modules/amazon_payment/ipn.php'
        , 'returnUrl' => protocol_security() . '://' . get_host() . crm_url('contact', array('query'=>array('cid'=>$cid, 'tab'=>'account')))
        , 'processImmediate' => '1'
        , 'cobrandingStyle' => 'logo'
        , 'abandonUrl' => protocol_security() . '://' . get_host() . crm_url('contact', array('query'=>array('cid'=>$cid, 'tab'=>'account')))
    );
    // Use defaults for parameters not specified
    foreach ($defaults as $key => $value) {
        if (!isset($params[$key])) {
            $params[$key] = $value;
        }
    }
    // Always use AWS Signatures v2 with SHA256 HMAC
    // http://docs.aws.amazon.com/general/latest/gr/signature-version-2.html
    $params['accessKey'] = $config_amazon_payment_access_key_id;
    $params['signatureVersion'] = '2';
    $params['signatureMethod'] = 'HmacSHA256';
    $host = 'authorize.payments.amazon.com';
    $path = '/pba/paypipeline';
    $params['signature'] = amazon_payment_signature($params, $host, $path, 'POST');
    $html = '<form action="https://authorize.payments.amazon.com/pba/paypipeline" method="POST">';
    $html .= '<input type="image" src="https://authorize.payments.amazon.com/pba/images/SLPayNowWithLogo.png" border="0"/>';
    $fields = array('accessKey', 'amount', 'collectShippingAddress', 'description', 'signatureMethod', 'referenceId', 'immediateReturn', 'returnUrl', 'abandonUrl', 'processImmediate', 'ipnUrl', 'cobrandingStyle', 'signatureVersion', 'signature');
    foreach ($fields as $field) {
        $html .= '<input type="hidden" name="' . $field . '" value="' . crm_escape($params[$field]) . '"/>';
    }
    $html .= '</form>';
    return $html;
}

/**
 * Generates an amazon payment signature.
 * See: http://docs.aws.amazon.com/general/latest/gr/signature-version-2.html
 * @param $params
 * @return The signature.
 */
function amazon_payment_signature ($params, $host, $path, $method) {
    global $config_amazon_payment_secret;
    $query = "$method\n";
    $query .= "$host\n";
    $query .= "$path\n";
    $query .= amazon_payment_query_string($params);
    $signature = base64_encode(hash_hmac('sha256', $query, $config_amazon_payment_secret, true));
    return $signature;
}

/**
 * Convert parameters into a query string for signing.
 * @param $params Associative array of params to include.
 * @return The plain text string.
 */
function amazon_payment_query_string ($params) {
    uksort($params, 'strcmp');
    $clauses = array();
    foreach ($params as $key => $value) {
        $clauses[] = rawurlencode($key) . '=' . rawurlencode($params[$key]);
    }
    $query = join('&', $clauses);
    return $query;
}
