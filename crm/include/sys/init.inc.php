<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    init.inc.php - Initialization code called before modules are loaded
    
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

// Connect to database server and select database
$db_connect = mysqli_connect($config_db_host, $config_db_user, $config_db_password, $config_db_db);
$res = $db_connect;
if (!$res) die(mysqli_error($db_connect));
// Read and write text as UTF-8, matching the utf8mb4 tables, the pages and the emails
mysqli_set_charset($db_connect, 'utf8mb4');

// Connect to session, with a cookie that scripts can't read and that is only
// sent over HTTPS when the site is served over HTTPS
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(array(
    'httponly' => true
    , 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
    , 'samesite' => 'Lax'
));
session_start();

// Escape all http parameters
$esc_get = array();
foreach ($_GET as $k => $v) {
    if (is_scalar($v)) {
        $esc_get[$k] = mysqli_real_escape_string($db_connect, $v);
    }
}
$esc_post = array();
foreach ($_POST as $k => $v) {
    if (is_scalar($v)) {
        $esc_post[$k] = mysqli_real_escape_string($db_connect, $v);
    }
}

// Initialize error array
if (empty($_SESSION['errorList'])) {
    $_SESSION['errorList'] = array();
}

// Initialize message array
if (empty($_SESSION['messageList'])) {
    $_SESSION['messageList'] = array();
}

// Initialize member filter array
if (empty($_SESSION['member_filter'])) {
    $_SESSION['member_filter'] = array();
}

// Initialize the sytlesheet and script list
$core_stylesheets = array();
$core_scripts = array();

// Initialize module system
module_init();
