<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    Copyright 2013-2026 Chris Murray <chris.f.murray@hotmail.co.uk>
    
    This file is part of the Seltzer CRM Project
    register.inc.php - registration module
    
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
function register_revision () {
    return 1;
}

/**
 * Install or upgrade this module.
 * @param $old_revision The last installed revision of this module, or 0 if the
 *   module has never been installed.
 */
function register_install($old_revision = 0) {
    if ($old_revision < 1) {
        // There is nothing to install. Do nothing
    }
}

/**
 * @return The themed html string for a registration form.
 */
function theme_register_member_form () {
    return theme('form', crm_get_form('register_member'));
}

/**
 * @return The form structure for registering a member.
 */
function register_member_form () {
    // Start with member form
    $form = crm_get_form('member_add');
    // Change form command
    $form['command'] = 'register_member';
    $form['submit'] = 'Register';
    return $form;
}

/**
 * Handle member registration request.
 * @return The url to display when complete.
 */
function command_register_member () {
    global $db_connect;
    global $esc_post;
    if (!isset($_POST['firstName']) || trim((string)$_POST['firstName']) === '') {
        error_register('First name is required');
        return crm_url('register');
    }
    // Find username or create a new one
    $username = (isset($_POST['username']) ? $_POST['username'] : '');
    if (empty($username)) {
        $username = user_suggest_username($_POST['firstName'], isset($_POST['lastName']) ? $_POST['lastName'] : '');
    }
    if (empty($username)) {
        error_register('Please specify a username');
        return crm_url('register');
    }
    if (strlen($username) > 32) {
        error_register('Username must be 32 characters or fewer');
        return crm_url('register');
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
            return crm_url('register');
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
            return crm_url('register');
        }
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
                'pid' => isset($_POST['pid']) ? $_POST['pid'] : ''
                , 'start' => isset($_POST['start']) ? $_POST['start'] : ''
            )
        )
    );
    foreach (member_detail_fields() as $field) {
        $member[$field] = isset($_POST[$field]) ? $_POST[$field] : '';
    }
    $contact['member'] = $member;
    if (!member_check_details($member)) {
        return crm_url('register');
    }
    // Save to database
    $contact = contact_save($contact);
    if (empty($contact)) {
        return crm_url('register');
    }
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
    return crm_url('login');
}
