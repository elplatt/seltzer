<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    command.inc.php - Member module - request handlers
    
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
 * Handle member add request.
 * @return The url to display when complete.
 */
function command_member_add () {
    global $db_connect;
    // Verify permissions
    if (!user_access('member_add')) {
        error_register('Permission denied: member_add');
        return crm_url('members');
    }
    if (!user_access('contact_add')) {
        error_register('Permission denied: contact_add');
        return crm_url('members');
    }
    if (!user_access('user_add')) {
        error_register('Permission denied: user_add');
        return crm_url('members');
    }
    if (!isset($_POST['firstName']) || trim((string)$_POST['firstName']) === '') {
        error_register('First name is required');
        return crm_url('members&tab=add');
    }
    // Find username or create a new one
    $username = (isset($_POST['username']) ? $_POST['username'] : '');
    if (empty($username)) {
        $username = user_suggest_username($_POST['firstName'], isset($_POST['lastName']) ? $_POST['lastName'] : '');
    }
    if (empty($username)) {
        error_register('Please specify a username');
        return crm_url('members&tab=add');
    }
    if (strlen($username) > 32) {
        error_register('Username must be 32 characters or fewer');
        return crm_url('members&tab=add');
    }
    // Check for duplicate usernames
    if (!empty($username)) {
        // Check whether username is in use
        $test_username = $username;
        $esc_test_username = mysqli_real_escape_string($db_connect, $test_username);
        $sql = "
            SELECT *
            FROM `user`
            WHERE `username`='$esc_test_username'
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        $username_row = mysqli_fetch_assoc($res);
        if (!$username_row) {
            $username = $test_username;
        } else {
            error_register('Username already in use, please specify a different username');
            return crm_url('members&tab=add');
        }
    }
    // Check for duplicate email addresses
    $email = (isset($_POST['email']) ? $_POST['email'] : '');
    if (!empty($email)) {
        // Check whether email address is in use
        $test_email = $email;
        $esc_test_email = mysqli_real_escape_string($db_connect, $test_email);
        $sql = "
            SELECT *
            FROM `contact`
            WHERE `email`='$esc_test_email'
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        $email_row = mysqli_fetch_assoc($res);
        if (!$email_row) {
            $email = $test_email;
        } else {
            error_register('Email address already in use');
            error_register('Please specify a different email address');
            return crm_url('members&tab=add');
        }
    }
    // Check the membership before anything is saved
    $pid = isset($_POST['pid']) ? (string)$_POST['pid'] : '';
    $start = isset($_POST['start']) ? trim((string)$_POST['start']) : '';
    if ($pid !== '' && !member_plan_data(array('pid' => $pid))) {
        error_register('Plan not found');
        return crm_url('members&tab=add');
    }
    if ($start !== '' && !member_date_valid($start)) {
        error_register('Start date must be in the format YYYY-MM-DD');
        return crm_url('members&tab=add');
    }
    // Build contact object
    $contact = array(
        'firstName' => $_POST['firstName']
        , 'middleName' => (isset($_POST['middleName']) ? $_POST['middleName'] : '')
        , 'lastName' => (isset($_POST['lastName']) ? $_POST['lastName'] : '')
        , 'email' => $email
        , 'phone' => (isset($_POST['phone']) ? $_POST['phone'] : '')
    );
    // Add user fields
    $user = array('username' => $username);
    $contact['user'] = $user;
    // Add member fields
    $member = array(
        'membership' => array(
            array(
                'pid' => $pid
                , 'start' => $start
            )
        )
    );
    foreach (member_detail_fields() as $field) {
        $member[$field] = isset($_POST[$field]) ? $_POST[$field] : '';
    }
    $contact['member'] = $member;
    if (!member_check_details($member)) {
        return crm_url('members&tab=add');
    }
    // Save to database
    $contact = contact_save($contact);
    if (empty($contact)) {
        return crm_url('members&tab=add');
    }
    $esc_cid = mysqli_real_escape_string($db_connect, $contact['cid']);
    // Notify admins
    $headers = email_headers();
    if (!empty(get_email_to())) {
        $name = theme_contact_name($contact['cid']);
        $content = theme('member_created_email', $contact['cid']);
        mail(get_email_to(), email_header_encode("New Member: $name"), $content, $headers);
    }
    // Notify user
    $confirm_url = user_reset_password_url($contact['user']['username']);
    $content = theme('member_welcome_email', $contact['user']['cid'], $confirm_url);
    if (!empty($email)) {
        mail($email, email_header_encode("Welcome to " . get_org_name()), $content, $headers);
    }
    return crm_url("contact&cid=$esc_cid");
}

/**
 * Handle member edit request.
 * @return The url to display when complete.
 */
function command_member_edit () {
    $cid = isset($_POST['cid']) ? (int)$_POST['cid'] : 0;
    // Same rule as the Edit Member Details tab: the member, or staff who
    // can edit contacts and members
    if ($cid != user_id() && !(user_access('contact_edit') && user_access('member_edit'))) {
        error_register('Permission denied: member_edit');
        return crm_url("contact&cid=$cid");
    }
    $member = array('cid' => $cid);
    foreach (member_detail_fields() as $field) {
        $member[$field] = isset($_POST[$field]) ? $_POST[$field] : '';
    }
    if (member_save($member) !== null) {
        message_register('Member details updated');
    }
    return crm_url("contact&cid=$cid");
}

/**
 * @return A plan data structure built from the posted plan form.
 */
function member_plan_from_post () {
    // An unticked checkbox is not posted
    return array(
        'name' => isset($_POST['name']) ? $_POST['name'] : ''
        , 'price' => isset($_POST['price']) ? $_POST['price'] : ''
        , 'voting' => empty($_POST['voting']) ? '0' : '1'
        , 'active' => empty($_POST['active']) ? '0' : '1'
    );
}

/**
 * Handle membership plan add request.
 * @return The url to display on completion.
 */
function command_member_plan_add () {
    // Verify permissions
    if (!user_access('member_plan_edit')) {
        error_register('Permission denied: member_plan_edit');
        return crm_url('plans');
    }
    // Add plan
    if (!member_plan_save(member_plan_from_post())) {
        return crm_url('plans&tab=add');
    }
    return crm_url('plans');
}

/**
 * Handle membership plan update request.
 * @return The url to display on completion.
 */
function command_member_plan_update () {
    // Verify permissions
    if (!user_access('member_plan_edit')) {
        error_register('Permission denied: member_plan_edit');
        return crm_url('plans');
    }
    $pid = isset($_POST['pid']) ? (int)$_POST['pid'] : 0;
    if (!member_plan_data(array('pid' => $pid))) {
        error_register('Plan not found');
        return crm_url('plans');
    }
    $plan = member_plan_from_post();
    $plan['pid'] = $pid;
    // Update plan
    if (!member_plan_save($plan)) {
        return crm_url("plan&pid=$pid&tab=edit");
    }
    return crm_url('plans');
}

/**
 * Handle delete membership plan request.
 * @return The url to display on completion.
 */
function command_member_plan_delete () {
    // Verify permissions
    if (!user_access('member_plan_edit')) {
        error_register('Permission denied: member_plan_edit');
        return crm_url('plans');
    }
    // Delete plan
    member_plan_delete(isset($_POST['pid']) ? (int)$_POST['pid'] : 0);
    return crm_url('plans');
}

/**
 * @return A membership data structure built from the posted membership form.
 */
function member_membership_from_post () {
    return array(
        'cid' => isset($_POST['cid']) ? (int)$_POST['cid'] : 0
        , 'pid' => isset($_POST['pid']) ? $_POST['pid'] : ''
        , 'start' => isset($_POST['start']) ? $_POST['start'] : ''
        , 'end' => isset($_POST['end']) ? $_POST['end'] : ''
    );
}

/**
 * Handle membership add request.
 * @return The url to display on completion.
 */
function command_member_membership_add () {
    // Verify permissions
    if (!user_access('member_membership_edit')) {
        error_register('Permission denied: member_membership_edit');
        return crm_url('members');
    }
    // Construct membership object and save
    $membership = member_membership_from_post();
    member_membership_save($membership);
    return crm_url("contact&cid={$membership['cid']}&tab=plan");
}

/**
 * Handle membership update request.
 * @return The url to display on completion.
 */
function command_member_membership_update () {
    // Verify permissions
    if (!user_access('member_membership_edit')) {
        error_register('Permission denied: member_membership_edit');
        return crm_url('members');
    }
    // Construct membership object and save
    $membership = member_membership_from_post();
    $membership['sid'] = isset($_POST['sid']) ? (int)$_POST['sid'] : 0;
    if (empty($membership['sid'])) {
        error_register('Membership not found');
        return crm_url('members');
    }
    if (!member_membership_save($membership)) {
        return crm_url("membership&sid={$membership['sid']}&tab=edit");
    }
    return crm_url("contact&cid={$membership['cid']}&tab=plan");
}

/**
 * Handle membership delete request.
 * @return The url to display on completion.
 */
function command_member_membership_delete () {
    // Verify permissions
    if (!user_access('member_membership_edit')) {
        error_register('Permission denied: member_membership_edit');
        return crm_url('members');
    }
    // Delete membership, returning to its member
    $sid = isset($_POST['sid']) ? (int)$_POST['sid'] : 0;
    $data = member_membership_data(array('sid' => $sid));
    if (empty($data)) {
        error_register('Membership not found');
        return crm_url('members');
    }
    member_membership_delete($sid);
    return crm_url("contact&cid={$data[0]['cid']}&tab=plan");
}

/**
 * Handle member filter request.
 * @return The url to display on completion.
 */
function command_member_filter () {
    $filters = array(
        'all' => array()
        , 'active' => array('active'=>true)
        , 'voting' => array('voting'=>true)
    );
    $option = (isset($_GET['filter']) && array_key_exists($_GET['filter'], $filters)) ? $_GET['filter'] : 'all';
    // Set filter in session
    $_SESSION['member_filter_option'] = $option;
    $_SESSION['member_filter'] = $filters[$option];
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
        $query = '&' . join('&', $params);
    }
    return crm_url('members') . $query;
}

/**
 * Handle member import request.
 * @return The url to display on completion.
 */
function command_member_import () {
    global $db_connect;
    // Verify permissions
    if (!user_access('member_add')) {
        error_register('Permission denied: member_add');
        return crm_url('members');
    }
    if (!user_access('contact_add')) {
        error_register('Permission denied: contact_add');
        return crm_url('members');
    }
    if (!user_access('user_add')) {
        error_register('Permission denied: user_add');
        return crm_url('members');
    }
    if (!array_key_exists('member-file', $_FILES) || empty($_FILES['member-file']['tmp_name'])) {
        error_register('No member file uploaded');
        return crm_url('members&tab=import');
    }
    $create_plan = !empty($_POST['create-plan']);
    if ($create_plan && !user_access('member_plan_edit')) {
        error_register('Permission denied: member_plan_edit');
        return crm_url('members&tab=import');
    }
    $csv = file_get_contents($_FILES['member-file']['tmp_name']);
    $data = csv_parse($csv);
    $row_cntr = 0;
    $mandatory_fields = array('firstname','plan','startdate','email');
    if ($create_plan) {
        message_register("Creating plan from file");
    }
    foreach ($data as $row) {
        // Convert row keys to lowercase and remove spaces
        foreach ($row as $key => $value) {
            $new_key = str_replace(' ', '', strtolower($key));
            unset($row[$key]);
            $row[$new_key] = $value;
        }
        // Accept the column names the import form lists
        $aliases = array(
            'town/city' => 'town_city'
            , 'zip/postalcode' => 'zipcode'
        );
        foreach ($aliases as $alias => $key) {
            if (isset($row[$alias]) && !isset($row[$key])) {
                $row[$key] = $row[$alias];
            }
        }
        // Columns missing from the file are blank
        $row += array_fill_keys(array_merge(array('firstname', 'middlename', 'lastname', 'email', 'phone', 'username', 'plan', 'startdate'), array_map('strtolower', member_detail_fields())), '');
        // Check for empty mandatory fields
        $row_cntr++;
        $missing_fields = array();
        foreach ($mandatory_fields as $m_field) {
            if (empty($row[$m_field])) {
                array_push($missing_fields, $m_field);
            }
        }
        if ($missing_fields) {
            error_register("Skipping row <b>$row_cntr</b>. Missing field(s) <b>" . crm_escape(implode(',', $missing_fields)) . "</b>");
            continue;
        }
        // Find the plan, adding it if requested
        $pid = '';
        $plan_name = trim((string)$row['plan']);
        if ($plan_name !== '') {
            $plan_rows = crm_db_select("
                SELECT `pid`
                FROM `plan`
                WHERE `name`=?
            ", array($plan_name));
            if (!empty($plan_rows)) {
                $pid = $plan_rows[0]['pid'];
            } else if ($create_plan) {
                $plan = member_plan_save(array(
                    'name' => $plan_name
                    , 'price' => '0'
                    , 'voting' => '0'
                    , 'active' => '1'
                ));
                if (empty($plan)) {
                    error_register("Skipping row <b>$row_cntr</b>. Plan <b>" . crm_escape($plan_name) . "</b> could not be created.");
                    continue;
                }
                $pid = $plan['pid'];
            } else {
                error_register("Skipping row <b>$row_cntr</b>. Plan <b>" . crm_escape($plan_name) . "</b> not found in database.");
                continue;
            }
        }
        $start = trim((string)$row['startdate']);
        if ($start !== '' && !member_date_valid($start)) {
            error_register("Skipping row <b>$row_cntr</b>. Start Date must be in the format YYYY-MM-DD");
            continue;
        }
        // Find username or create a new one
        $username = $row['username'];
        if (empty($username)) {
            $username = user_suggest_username($row['firstname'], $row['lastname']);
        }
        if (empty($username)) {
            error_register('Please specify a username');
            return crm_url('members&tab=import');
        }
        if (strlen($username) > 32) {
            error_register('Skipping row <b>' . $row_cntr . '</b>. Username must be 32 characters or fewer');
            continue;
        }
        // Check for duplicate usernames
        if (!empty($username)) {
            // Check whether username is in use
            $test_username = $username;
            $esc_test_username = mysqli_real_escape_string($db_connect, $test_username);
            $sql = "
                SELECT *
                FROM `user`
                WHERE `username`='$esc_test_username'
            ";
            $res = mysqli_query($db_connect, $sql);
            if (!$res) crm_error(mysqli_error($db_connect));
            $username_row = mysqli_fetch_assoc($res);
            if (!$username_row) {
                $username = $test_username;
            } else {
                error_register('Username <b>' . crm_escape($username_row['username']) . '</b> already in use, skipping entry');
                continue;
            }
        }
        // Check for duplicate email addresses
        $email = $row['email'];
        if (!empty($email)) {
            // Check whether email address is in use
            $test_email = $email;
            $esc_test_email = mysqli_real_escape_string($db_connect, $test_email);
            $sql = "
                SELECT *
                FROM `contact`
                WHERE `email`='$esc_test_email'
            ";
            $res = mysqli_query($db_connect, $sql);
            if (!$res) crm_error(mysqli_error($db_connect));
            $email_row = mysqli_fetch_assoc($res);
            if (!$email_row) {
                $email = $test_email;
            } else {
                error_register('Email address <b>' . crm_escape($email_row['email']) . '</b> already in use');
                error_register('Skipping this entry');
                continue;
            }
        }
        // Build contact object
        $contact = array(
            'firstName' => $row['firstname']
            , 'middleName' => $row['middlename']
            , 'lastName' => $row['lastname']
            , 'email' => $email
            , 'phone' => $row['phone']
        );
        // Add user fields
        $user = array('username' => $username);
        $contact['user'] = $user;
        // Add membership and member fields
        $member = array(
            'membership' => array(
                array(
                    'pid' => $pid
                    , 'start' => $start
                )
            )
        );
        foreach (member_detail_fields() as $field) {
            $member[$field] = $row[strtolower($field)];
        }
        $contact['member'] = $member;
        if (!member_check_details($member)) {
            continue;
        }
        // Save to database
        $contact = contact_save($contact);
        if (empty($contact)) {
            continue;
        }
        message_register('Created user ' . crm_escape($contact['user']['username'] . ": {$contact['firstName']} {$contact['lastName']}"));
        // Notify admins
        $headers = email_headers();
        if (!empty(get_email_to())) {
            $name = theme_contact_name($contact['cid']);
            $content = theme('member_created_email', $contact['cid']);
            mail(get_email_to(), email_header_encode("New Member: $name"), $content, $headers);
        }
        // Notify user
        $confirm_url = user_reset_password_url($user['username']);
        $content = theme('member_welcome_email', $contact['user']['cid'], $confirm_url);
        if (!empty($email)) {
            mail($email, email_header_encode("Welcome to " . get_org_name()), $content, $headers);
        }
    }
    return crm_url('members');
}

/**
 * Handle plan import request.
 * @return The url to display on completion.
 */
function command_member_plan_import () {
    if (!user_access('member_plan_edit')) {
        error_register('User does not have permission: member_plan_edit');
        return crm_url('plans');
    }
    if (!array_key_exists('plan-file', $_FILES) || empty($_FILES['plan-file']['tmp_name'])) {
        error_register('No plan file uploaded');
        return crm_url('plans&tab=import');
    }
    $csv = file_get_contents($_FILES['plan-file']['tmp_name']);
    $data = csv_parse($csv);
    $row_cntr = 0;
    $added = 0;
    foreach ($data as $row) {
        $row_cntr++;
        // Convert row keys to lowercase and remove spaces
        foreach ($row as $key => $value) {
            $new_key = str_replace(' ', '', strtolower($key));
            unset($row[$key]);
            $row[$new_key] = $value;
        }
        $row += array_fill_keys(array('planname', 'price', 'voting', 'active', 'pid'), '');
        if (trim((string)$row['planname']) === '') {
            error_register("Skipping row <b>$row_cntr</b>. Missing field(s) <b>planname</b>");
            continue;
        }
        // Build plan object
        $plan = array(
            'name' => $row['planname']
            , 'price' => $row['price']
            , 'voting' => $row['voting'] ? '1' : '0'
            , 'active' => $row['active'] ? '1' : '0'
            , 'pid' => $row['pid']
        );
        // Add plan
        if (member_plan_save($plan)) {
            $added++;
        }
    }
    message_register("Imported $added plan(s)");
    return crm_url('plans');
}

/**
 * Handle member renotify request. Only members are sent the member
 * welcome email.
 * @return The url to display on completion.
 */
function command_member_renotify() {
    // Same permissions as the Renotify tab
    if (!user_access('member_add') || !user_access('contact_add') || !user_access('user_add')) {
        error_register('Permission denied: member_add');
        return crm_url('members');
    }
    $cids = (isset($_POST['cid']) && is_array($_POST['cid'])) ? array_map('intval', $_POST['cid']) : array();
    $sent = 0;
    foreach (member_data(array('cid' => $cids)) as $member) {
        if (user_send_welcome((int)$member['cid'], 'member_welcome_email')) {
            $sent++;
        }
    }
    message_register("Welcome email sent to $sent user(s)");
    return crm_url('members&tab=renotify');
}
