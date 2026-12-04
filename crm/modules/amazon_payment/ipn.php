<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    ipn.php - Amazon Payment module IPN interface
    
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

// The caller never gets a session cookie, and no session id it sends is
// used, so the payment below is saved in a session that exists only for
// this request
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');

// Save path of directory containing index.php
$crm_root = realpath(dirname(__FILE__) . '/../..');

// Bootstrap the crm
require_once($crm_root . '/include/crm.inc.php');
$_SESSION = array();

// Nothing to do unless the Amazon payment module is enabled
if (!function_exists('amazon_payment_revision') || !function_exists('payment_save')) {
    die();
}

// Only handle successful transactions
$status = isset($_POST['status']) ? (string)$_POST['status'] : '';
if (strtolower($status) != 'ps') {
    die();
}

// Verify the signature
// First construct http parameter string
$clauses = array();
$post = $_POST;
uksort($post, 'strcmp');
foreach ($post as $key => $value) {
    if (!is_scalar($value)) {
        die();
    }
    $clauses[] = urlencode($key) . '=' . urlencode($value);
}
$http_params = implode('&', $clauses);

// Generate the request parameters
$q = 'Action=VerifySignature'
    . '&UrlEndPoint=' . rawurlencode('https://' . get_host() . base_path() . 'modules/amazon_payment/ipn.php')
    . '&HttpParameters=' . rawurlencode($http_params)
    . '&Version=2008-09-17';

// Send the request
$method = 'GET';
$url = 'https://fps.amazonaws.com/?' . $q;
$options = array(
    'https' => array(
        'method' => $method
    )
);
$context = stream_context_create($options);
$result = @file_get_contents($url, false, $context);

// Check for success
if ($result === false || strpos($result, '<VerifySignatureResult><VerificationStatus>Success</VerificationStatus></VerifySignatureResult>') === false) {
    die();
}

// Check if the payment already exists
// Skip transactions that have already been imported
$transaction_id = isset($_POST['transactionId']) ? (string)$_POST['transactionId'] : '';
if ($transaction_id === '') {
    die();
}
$payment_opts = array(
    'filter' => array('confirmation' => $transaction_id)
);
$data = crm_get_data('payment', $payment_opts);
if (count($data) > 0) {
    die();
}

// Parse the data and insert into the database
// 'USD 12.34' goes to ['USD', '1234']
$parts = explode(' ', isset($_POST['transactionAmount']) ? (string)$_POST['transactionAmount'] : '');
if (count($parts) < 2) {
    die();
}
$payment_amount = payment_parse_currency($parts[1], $parts[0]);

// Determine cid
$cid = isset($_POST['referenceId']) ? (int)$_POST['referenceId'] : 0;
$buyer_name = isset($_POST['buyerName']) ? (string)$_POST['buyerName'] : '';
if (empty($cid)) {
    // Check if the amazon name is linked to a contact
    $opts = array('filter'=>array('amazon_name'=>$buyer_name));
    $contact_data = amazon_payment_contact_data($opts);
    if (count($contact_data) > 0) {
        $cid = $contact_data[0]['cid'];
    }
}
$payment = array(
    'date' => date('Y-m-d', isset($_POST['transactionDate']) ? (int)$_POST['transactionDate'] : time())
    , 'credit_cid' => $cid
    , 'code' => $payment_amount['code']
    , 'value' => (string)$payment_amount['value']
    , 'description' => isset($_POST['paymentReason']) ? (string)$_POST['paymentReason'] : ''
    , 'method' => 'amazon'
    , 'confirmation' => $transaction_id
    , 'amazon_name' => $buyer_name
);

// Save the payment as the first user, who installed the site
$_SESSION['userId'] = 1;
$payment = payment_save($payment);

// Log out
$_SESSION = array();
session_destroy();
