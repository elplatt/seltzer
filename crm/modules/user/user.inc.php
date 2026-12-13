<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    user.inc.php - User module
    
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
function user_revision () {
    return 5;
}

/**
 * @return An array of the permissions provided by this module.
 */
function user_permissions () {
    return array(
        'user_add'
        , 'user_edit'
        , 'user_role_edit'
        , 'user_permissions_edit'
    );
}

// Install /////////////////////////////////////////////////////////////////////

/**
 * Install or upgrade this module.
 * @param $old_revision The last installed revision of this module, or 0 if the
 *   module has never been installed.
 */
function user_install ($old_revision = 0) {
    global $db_connect;
    if ($old_revision < 1) {
        // If user table exists, this code was already run when it was
        // part of the core module
        if (mysqli_num_rows(mysqli_query($db_connect, "SHOW TABLES LIKE 'user'")) == 0) {
            $sql = "
                CREATE TABLE IF NOT EXISTS `resetPassword` (
                    `cid` mediumint(8) unsigned NOT NULL
                    , `code` varchar(40) NOT NULL
                    , PRIMARY KEY (`cid`)
                ) ENGINE=MyISAM DEFAULT CHARSET=utf8;
            ";
            $res = mysqli_query($db_connect, $sql);
            if (!$res) crm_error(mysqli_error($db_connect));
            $sql = "
                CREATE TABLE IF NOT EXISTS `role` (
                    `rid` mediumint(9) NOT NULL AUTO_INCREMENT
                    , `name` varchar(255) NOT NULL
                    , PRIMARY KEY (`rid`)
                ) ENGINE=MyISAM DEFAULT CHARSET=utf8 AUTO_INCREMENT=1 ;
            ";
            $res = mysqli_query($db_connect, $sql);
            if (!$res) crm_error(mysqli_error($db_connect));
            $sql = "
                CREATE TABLE IF NOT EXISTS `role_permission` (
                    `rid` mediumint(8) unsigned NOT NULL
                    , `permission` varchar(255) NOT NULL
                    , PRIMARY KEY (`rid`,`permission`)
                ) ENGINE=MyISAM DEFAULT CHARSET=utf8;
            ";
            $res = mysqli_query($db_connect, $sql);
            if (!$res) crm_error(mysqli_error($db_connect));
            $sql = "
                CREATE TABLE IF NOT EXISTS `user` (
                    `cid` mediumint(11) unsigned NOT NULL
                    , `username` varchar(32) NOT NULL
                    , `hash` varchar(40) NOT NULL DEFAULT ''
                    , `salt` varchar(16) NOT NULL DEFAULT ''
                    , PRIMARY KEY (`cid`)
                ) ENGINE=MyISAM DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
            ";
            $res = mysqli_query($db_connect, $sql);
            if (!$res) crm_error(mysqli_error($db_connect));
            $sql = "
                CREATE TABLE IF NOT EXISTS `user_role` (
                    `cid` mediumint(8) unsigned NOT NULL
                    , `rid` mediumint(8) unsigned NOT NULL
                    , PRIMARY KEY (`cid`,`rid`)
                ) ENGINE=MyISAM DEFAULT CHARSET=utf8;
            ";
            $res = mysqli_query($db_connect, $sql);
            if (!$res) crm_error(mysqli_error($db_connect));
            // Create default roles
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
            foreach ($roles as $rid => $role) {
                $sql = "
                    INSERT INTO `role`
                    (`rid`, `name`)
                    VALUES
                    ('$rid', '$role')
                ";
                $res = mysqli_query($db_connect, $sql);
                if (!$res) crm_error(mysqli_error($db_connect));
            }
            $default_perms = array(
                'member' => array('contact_view')
                , 'director' => array('module_upgrade', 'report_view', 'contact_view', 'contact_add', 'contact_edit', 'contact_delete', 'user_add', 'user_edit', 'user_role_edit', 'user_permissions_edit')
                , 'webAdmin' => array('module_upgrade', 'report_view', 'contact_view', 'contact_add', 'contact_edit', 'contact_delete', 'user_add', 'user_edit', 'user_role_edit', 'user_permissions_edit')
            );
            foreach ($roles as $rid => $role) {
                if (array_key_exists($role, $default_perms)) {
                    foreach ($default_perms[$role] as $perm) {
                        $sql = "
                            INSERT INTO `role_permission`
                            (`rid`, `permission`)
                            VALUES
                            ('$rid', '$perm')
                        ";
                        $res = mysqli_query($db_connect, $sql);
                        if (!$res) crm_error(mysqli_error($db_connect));
                    }
                }
            }
        }
    }
    if ($old_revision < 2) {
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
            'director' => array('contact_list')
            , 'webAdmin' => array('contact_list')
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
    if ($old_revision < 3) {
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
            'director' => array('global_options_view')
            , 'webAdmin' => array('global_options_view')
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
    if ($old_revision < 4) {
        $sql = "
            ALTER TABLE `resetPassword` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        $sql = "
            ALTER TABLE `role` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        $sql = "
            ALTER TABLE `role_permission` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        $sql = "
            ALTER TABLE `user` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        $sql = "
            ALTER TABLE `user_role` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
    if ($old_revision < 5) {
        // Room for password_hash() output; existing sha1 hashes keep working
        // and are upgraded at next login
        $sql = "
            ALTER TABLE `user`
                MODIFY `hash` varchar(255) NOT NULL DEFAULT ''
            ;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        // Failed logins, for login throttling
        $sql = "
            CREATE TABLE IF NOT EXISTS `login_attempt` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT
                , `username` varchar(255) NOT NULL
                , `address` varchar(45) NOT NULL
                , `attempted` datetime NOT NULL
                , PRIMARY KEY (`id`)
                , KEY `username` (`username`, `attempted`)
                , KEY `address` (`address`, `attempted`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
}

// Data Model //////////////////////////////////////////////////////////////////

/**
 * Return data for one or more users.
 * @param $opts An associative array of options, possible keys are:
 *   'cid' If specified, returns a single user with the matching cid,
 *   'filter' An array mapping filter names to filter values
 *   'join' Array of entities to be included in the results, options are:
 *     - role: adds 'roles' key with array of roles as a value.
 * @return An array with each element representing a user.
 */
function user_data ($opts) {
    global $db_connect;
    // Create a map of user permissions if join was specified
    $join_perm = !array_key_exists('join', $opts) || in_array('permission', $opts['join']);
    if ($join_perm) {
        $sql = "
            SELECT `user`.`cid`, `role_permission`.`permission`
            FROM `user`
            INNER JOIN `user_role` ON `user`.`cid`=`user_role`.`cid`
            INNER JOIN `role_permission` ON `user_role`.`rid`=`role_permission`.`rid`
            WHERE 1
        ";
        if (array_key_exists('cid', $opts)) {
            if (is_array($opts['cid'])) {
                $terms = array();
                foreach ($opts['cid'] as $cid) {
                    $terms[] = "'" . mysqli_real_escape_string($db_connect, $cid) . "'";
                }
                $sql .= "
                    AND `user`.`cid` IN (" . implode(',', $terms) . ")
                ";
            } else {
                $esc_cid = mysqli_real_escape_string($db_connect, $opts['cid']);
                $sql .= "
                    AND `user`.`cid`='$esc_cid'
                ";
            }
        }
        $res = mysqli_query($db_connect, $sql);
        if (!$res) { crm_error(mysqli_error($db_connect)); }
        $permMap = array();
        $row = mysqli_fetch_assoc($res);
        while ($row) {
            $cid = $row['cid'];
            if (!array_key_exists($cid, $permMap)) {
                $permMap[$cid] = array();
            }
            $permMap[$cid][] = $row['permission'];
            $row = mysqli_fetch_assoc($res);
        }
    }
    // Create a map of user roles if role join was specified
    $join_role = !array_key_exists('join', $opts) || in_array('role', $opts['join']);
    if ($join_role) {
        $sql = "
            SELECT `user_role`.`cid`, `role`.`rid`, `role`.`name`
            FROM `user_role`
            INNER JOIN `role` ON `user_role`.`rid`=`role`.`rid`
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) { crm_error(mysqli_error($db_connect)); }
        $roles = array();
        $row = mysqli_fetch_assoc($res);
        while ($row) {
            $cid = $row['cid'];
            if (!array_key_exists($cid, $roles)) {
                $roles[$cid] = array();
            }
            $roles[$cid][] = $row['name'];
            $row = mysqli_fetch_assoc($res);
        }
    }
    // Construct query for users
    $sql = "
        SELECT `user`.`cid`, `user`.`username`, `user`.`hash`, `user`.`salt`
        FROM `user`
        INNER JOIN `contact` ON `contact`.`cid` = `user`.`cid`
        WHERE 1
    ";
    if (array_key_exists('cid', $opts) && $opts['cid']) {
        $clauses = array();
        if (is_array($opts['cid'])) {
            $cids = $opts['cid'];
        } else {
            $cids = array($opts['cid']);
        }
        foreach ($cids as $cid) {
            $esc_cid = mysqli_real_escape_string($db_connect, $cid);
            $clauses[] = " `user`.`cid`='$esc_cid' ";
        }
        $sql .= "
            AND (" . implode(' OR ', $clauses) . ")
        ";
    }
    if (array_key_exists('filter', $opts)) {
        foreach ($opts['filter'] as $key => $value) {
            if ($key === 'username') {
                $sql .= "
                    AND `username`='" . mysqli_real_escape_string($db_connect, $value) . "'
                ";
            } else if ($key === 'email') {
                $sql .= "
                    AND `contact`.`email`='" . mysqli_real_escape_string($db_connect, $value) . "'
                ";
            }
        }
    }
    $res = mysqli_query($db_connect, $sql);
    if (!$res) { crm_error(mysqli_error($db_connect)); }
    // Create result array
    $users = array();
    $row = mysqli_fetch_assoc($res);
    while ($row) {
        $user = $row;
        if ($join_role) {
            if (array_key_exists($row['cid'], $roles)) {
                $user['roles'] = $roles[$row['cid']];
            } else {
                $user['roles'] = array();
            }
        }
        if ($join_perm) {
            if (array_key_exists($row['cid'], $permMap)) {
                $user['permissions'] = $permMap[$row['cid']];
            } else {
                $user['permissions'] = array();
            }
        }
        $users[] = $user;
        $row = mysqli_fetch_assoc($res);
    }
    return $users;
}

/**
 * Implementation of hook_data_alter().
 * @param $type The type of the data being altered.
 * @param $data An array of structures of the given $type.
 * @param $opts An associative array of options.
 * @return An array of modified structures.
 */
function user_data_alter ($type, $data = array(), $opts = array()) {
    switch ($type) {
        case 'contact':
            // Get cids of all contacts passed into $data
            $cids = array();
            foreach ($data as $contact) {
                $cids[] = $contact['cid'];
            }
            // Add the cids to the options
            $user_opts = $opts;
            $user_opts['cid'] = $cids;
            // Get an array of user structures for each cid
            $user_data = crm_get_data('user', $user_opts);
            // Create a map from cid to user structure
            $cid_to_user = array();
            foreach ($user_data as $user) {
                $cid_to_user[$user['cid']] = $user;
            }
            // Add user structures to the contact structures
            foreach ($data as $i => $contact) {
                if (isset($cid_to_user[$contact['cid']])) {
                    $data[$i]['user'] = $cid_to_user[$contact['cid']];
                }
            }
            break;
    }
    return $data;
}

/**
 * Return data for one or more roles.
 * @param $opts An associative array of options.
 * @return An array with each element representing a role.
 */
function user_role_data ($opts = null) {
    global $db_connect;
    // Construct map from role ids to arrays of permissions granted
    $permissionMap = array();
    $sql = "
        SELECT `rid`, `permission`
        FROM `role_permission`
        WHERE 1
    ";
    if (!empty($opts['rid'])) {
        $sql .= "
            AND `rid`='" . mysqli_real_escape_string($db_connect, $opts['rid']) . "'
        ";
    }
    $res = mysqli_query($db_connect, $sql);
    if (!$res) { crm_error(mysqli_error($db_connect)); }
    $row = mysqli_fetch_assoc($res);
    while ($row) {
        if (!array_key_exists($row['rid'], $permissionMap)) {
            $permissionMap[$row['rid']] = array();
        }
        $permissionMap[$row['rid']][] = $row['permission'];
        $row = mysqli_fetch_assoc($res);
    }
    // Construct query for roles
    $sql = "
        SELECT `rid`, `name`
        FROM `role`
        WHERE 1
    ";
    $res = mysqli_query($db_connect, $sql);
    if (!$res) { crm_error(mysqli_error($db_connect)); }
    $roles = array();
    $row = mysqli_fetch_assoc($res);
    while ($row) {
        $role = $row;
        if (array_key_exists($row['rid'], $permissionMap)) {
            $role['permissions'] = $permissionMap[$row['rid']];
        } else {
            $role['permissions'] = array();
        }
        $roles[] = $role;
        $row = mysqli_fetch_assoc($res);
    }
    return $roles;
}

// User adding and deleting ////////////////////////////////////////////////////

/**
 * Update user data when a contact is updated.
 * @param $contact The contact data array.
 * @param $op The operation being performed.
 */
function user_contact_api ($contact, $op) {
    if (!isset($contact['user'])) {
        return $contact;
    }
    switch ($op) {
        case 'create':
            $contact['user']['cid'] = $contact['cid'];
            user_save($contact['user']);
            break;
        case 'update':
            user_save($contact['user']);
            break;
        case 'delete':
            user_delete($contact['cid']);
            unset($contact['user']);
            break;
        default:
            crm_error('Unkown operation: ' . $op);
            break;
    }
    return $contact;
}

/**
 * Saves a user into the database
 * @param $user the user to save.
 * @return an array representing the user that was saved in the database.
 */
function user_save ($user) {
    global $db_connect;
    // First figure out whether the user is in the database or not
    $opts = array();
    $opts['cid'] = $user['cid'];
    $user_array = user_data($opts);
    if(empty($user_array)){
        // The user is not in the db, insert it
        $esc_name = mysqli_real_escape_string($db_connect, $user['username']);
        $esc_cid = mysqli_real_escape_string($db_connect, $user['cid']);
        // Add user
        $sql = "
            INSERT INTO `user`
            (`username`, `cid`)
            VALUES
            ('$esc_name', '$esc_cid')
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
    return $user;
}

/**
 * Delete user.
 * @param $cid The user's cid.
 */
function user_delete ($cid) {
    global $db_connect;
    $esc_cid = mysqli_real_escape_string($db_connect, $cid);
    $sql = "
        DELETE FROM `user`
        WHERE `cid`='$esc_cid'
    ";
    $res = mysqli_query($db_connect, $sql);
    if (!$res) crm_error(mysqli_error($db_connect));
    $sql = "
        DELETE FROM `user_role`
        WHERE `cid`='$esc_cid'
    ";
    $res = mysqli_query($db_connect, $sql);
    if (!$res) crm_error(mysqli_error($db_connect));
    message_register("Deleted user info for: " . theme('contact_name', $cid));
}

// Initalisation code //////////////////////////////////////////////////////////

/**
 * Array of all permissions.
 */
$user_permissions = array();

/**
 * Permission cache for current user.
 */
$user_permission_cache = array();

/**
 * Initialization code run after all modules are loaded.
 */
function user_init () {
    global $user_permissions;
    foreach (module_list() as $module) {
        $func = $module . '_permissions';
        if (function_exists($func)) {
            $permissions = call_user_func($func);
            $user_permissions = array_merge($user_permissions, $permissions);
        }
    }
}

/**
 * @return a list of all permissions.
 */
function user_permissions_list () {
    global $user_permissions;
    return $user_permissions;
}

/**
 * @return the cid of the logged in user.
 */
function user_id () {
    if (isset($_SESSION['userId'])) {
        return $_SESSION['userId'];
    }
    return 0;
}

/**
 * Update the session variables to set a specified user as logged in.
 * @param $cid The cid to set as the logged in user.
 */
function user_login ($cid) {
    // New session id on login so a session id planted before login is useless
    session_regenerate_id(true);
    $_SESSION['userId'] = $cid;
}

/**
 * Reduce text to the characters allowed in a generated username: lowercase
 * ASCII letters and digits. Accented letters lose their accents where PHP's
 * intl extension is available, and are dropped otherwise.
 * @param $text The text.
 * @return The reduced text.
 */
function user_username_ascii ($text) {
    $text = (string)$text;
    if (function_exists('transliterator_transliterate')) {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII', $text);
        if ($ascii !== false) {
            $text = $ascii;
        }
    } else if (class_exists('Normalizer')) {
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
        if ($decomposed !== false) {
            $text = (string)preg_replace('/\p{Mn}+/u', '', $decomposed);
        }
    }
    return (string)preg_replace('/[^a-z0-9]/', '', strtolower($text));
}

/**
 * Suggest an unused username made from a first initial and a last name.
 * @param $first_name The first name.
 * @param $last_name The last name.
 * @return The username, or '' if no unused one was found.
 */
function user_suggest_username ($first_name, $last_name) {
    $base = substr(user_username_ascii($first_name), 0, 1) . user_username_ascii($last_name);
    $base = substr($base === '' ? 'user' : $base, 0, 28);
    for ($n = 0; $n < 100; $n++) {
        $test_username = ($n > 0) ? $base . $n : $base;
        if (!crm_db_select("SELECT `cid` FROM `user` WHERE `username`=?", array($test_username))) {
            return $test_username;
        }
    }
    return '';
}

/**
 * Check user password.
 * @param $password The password to check.
 * @param $user The user data structure.
 */
function user_check_password($password, $user) {
    if (empty($user['hash'])) {
        return false;
    }
    if (user_hash_is_legacy($user['hash'])) {
        return hash_equals($user['hash'], user_hash($password, $user['salt']));
    }
    return password_verify($password, $user['hash']);
}

/**
 * @param $hash A stored password hash.
 * @return true if the hash is an old salted sha1 hash.
 */
function user_hash_is_legacy ($hash) {
    return strlen($hash) == 40 && ctype_xdigit($hash);
}

/**
 * Hash a password for storage. Uses password_hash() once the user table has
 * been upgraded to schema revision 5 (wider hash column); before that it
 * falls back to the old salted sha1 so nothing is truncated.
 * @param $password The plain-text password.
 * @return array($hash, $salt).
 */
function user_password_hash ($password) {
    if (module_get_schema_revision('user') >= 5) {
        return array(password_hash($password, PASSWORD_DEFAULT), '');
    }
    $salt = user_salt();
    return array(user_hash($password, $salt), $salt);
}

/**
 * @param $password A proposed password.
 * @return An error message if the password is too weak, otherwise ''.
 */
function user_password_problem ($password) {
    if (strlen((string)$password) < user_password_min_length()) {
        return 'Passwords must be at least ' . user_password_min_length() . ' characters long';
    }
    return '';
}

/**
 * @return The shortest password allowed.
 */
function user_password_min_length () {
    return 8;
}

/**
 * @return Login throttling settings: the window in seconds, and the failed
 *   logins allowed in it for one username and for one address.
 */
function user_login_limits () {
    return array('window' => 15 * 60, 'username' => 5, 'address' => 20);
}

/**
 * @return true once the login_attempt table exists (after install/upgrade).
 */
function user_login_throttle_ready () {
    static $ready = null;
    if ($ready === null) {
        $ready = count(crm_db_select("SHOW TABLES LIKE 'login_attempt'")) > 0;
    }
    return $ready;
}

/**
 * @return The address the request came from.
 */
function user_client_address () {
    return isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
}

/**
 * @param $username The username or email typed at login.
 * @return true if there have been too many recent failed logins for this
 *   username or from this address.
 */
function user_login_blocked ($username) {
    if (!user_login_throttle_ready()) {
        return false;
    }
    $limits = user_login_limits();
    $since = date('Y-m-d H:i:s', time() - $limits['window']);
    $name = strtolower(trim((string)$username));
    $by_name = crm_db_select("SELECT COUNT(*) AS n FROM `login_attempt` WHERE `username`=? AND `attempted` > ?", array($name, $since));
    $by_address = crm_db_select("SELECT COUNT(*) AS n FROM `login_attempt` WHERE `address`=? AND `attempted` > ?", array(user_client_address(), $since));
    return $by_name[0]['n'] >= $limits['username'] || $by_address[0]['n'] >= $limits['address'];
}

/**
 * Record a failed login, and log it for tools such as fail2ban.
 * @param $username The username or email typed at login.
 */
function user_login_failed ($username) {
    $name = strtolower(trim((string)$username));
    $address = user_client_address();
    // Logged with control characters removed, so a username can't forge log lines
    error_log(title() . ': failed login for "' . preg_replace('/[^\x20-\x7E]/', '?', substr($name, 0, 100)) . '" from ' . $address);
    if (!user_login_throttle_ready()) {
        return;
    }
    crm_db_execute("INSERT INTO `login_attempt` (`username`, `address`, `attempted`) VALUES (?, ?, ?)", array(substr($name, 0, 255), substr($address, 0, 45), date('Y-m-d H:i:s')));
    // Keep a day of history
    crm_db_execute("DELETE FROM `login_attempt` WHERE `attempted` < ?", array(date('Y-m-d H:i:s', time() - 24 * 60 * 60)));
}

/**
 * Clear a username's failed logins after it logs in.
 * @param $username The username or email typed at login.
 */
function user_login_succeeded ($username) {
    if (!user_login_throttle_ready()) {
        return;
    }
    crm_db_execute("DELETE FROM `login_attempt` WHERE `username`=?", array(strtolower(trim((string)$username))));
}

/**
 * Set a user's password.
 * @param $cid The user's cid.
 * @param $password The plain-text password.
 */
function user_set_password ($cid, $password) {
    list($hash, $salt) = user_password_hash($password);
    crm_db_execute("
        UPDATE `user`
        SET `hash`=?, `salt`=?
        WHERE `cid`=?
    ", array($hash, $salt, $cid));
    // Let modules (e.g. ldap) pass the new password on; it is not stored in plain text
    module_invoke_all('user_password', $cid, $password, 'set');
}

/**
 * @param $cid The cid of the user being queried, defaults to current user.
 * @return The username for the specified user.
 */
function user_username($cid = null) {
    $opts = array();
    if ($cid) {
        $opts['cid'] = $cid;
    } else {
        $opts['cid'] = user_id();
    }
    if ($opts['cid'] == 1) {
        return 'admin';
    }
    $opts['join'] = array();
    $data = user_data($opts);
    return $data[0]['username'];
}

/**
 * @return An array of role names.
 */
function user_role_list () {
    global $db_connect;
    $sql = "
        SELECT *
        FROM `role`
        WHERE 1
    ";
    $res = mysqli_query($db_connect, $sql);
    if (!$res) { crm_error(mysqli_error($db_connect)); }
    $roles = array();
    $row = mysqli_fetch_assoc($res);
    while ($row) {
        $roles[] = $row['name'];
        $row = mysqli_fetch_assoc($res);
    }
    return $roles;
}

/**
 * Check if the logged in user has permissions for a specified action.
 * @param $permission The permission to check for.
 * @return true if the user is granted $permission.
 */
function user_access ($permission) {
    global $user_permission_cache;
    // If a user is not logged in, they don't have access to anything
    if (!user_id()) {
        return false;
    }
    // The admin user has access to everything
    if (user_id() == 1) {
        return true;
    }
    // Check cache
    if (array_key_exists($permission, $user_permission_cache)) {
        return $user_permission_cache[$permission];
    }
    // Get list of the users roles and check each for the permission
    $data = user_data(array('cid'=>user_id()));
    $access = !empty($data) && in_array($permission, $data[0]['permissions']);
    $user_permission_cache[$permission] = $access;
    return $access;
}

/**
 * Check if the user has a specific role
 * @param $cid The cid of the user being queried
 * @param $permission The permission to check for.
 * @return true if the user is granted $permission.
 */
function user_subject_access ($cid, $permission) {
    // Cache per subject: this must not share user_access()'s cache, which
    // holds the logged-in user's permissions
    static $subject_cache = array();
    // The admin user has access to everything
    if ($cid == 1) {
        return true;
    }
    // Check cache
    $key = $cid . ':' . $permission;
    if (array_key_exists($key, $subject_cache)) {
        return $subject_cache[$key];
    }
    // Get list of the users roles and check each for the permission
    $data = user_data(array('cid'=>$cid));
    $access = !empty($data) && in_array($permission, $data[0]['permissions']);
    $subject_cache[$key] = $access;
    return $access;
}

/**
 * Generate a password reset url.
 * @param $username
 * @param $lifetime How long the link works, in seconds; defaults to the
 *   welcome-email lifetime.
 * @return A string containing a password reset url.
 */
function user_reset_password_url ($username, $lifetime = null) {
    // Get user info
    $rows = crm_db_select("
        SELECT `user`.`cid` FROM `user`
        INNER JOIN `contact` ON `user`.`cid`=`contact`.`cid`
        WHERE `user`.`username`=?
    ", array($username));
    // Make sure user exists
    if (empty($rows)) {
        error_register('No such username');
        return '';
    }
    // Random code with its expiry time (fits varchar(40))
    if ($lifetime === null) {
        $lifetime = user_reset_code_lifetime();
    }
    $code = bin2hex(random_bytes(14)) . '.' . (time() + (int)$lifetime);
    crm_db_execute("
        REPLACE INTO `resetPassword`
        (`cid`, `code`)
        VALUES
        (?, ?)
    ", array($rows[0]['cid'], $code));
    // Generate reset url
    $url = protocol_security() . '://' . get_host() . crm_url("reset-confirm&v=" . urlencode($code));
    return $url;
}

/**
 * @return How long a welcome-email link stays valid, in seconds.
 */
function user_reset_code_lifetime () {
    // Long enough for a new user to act on their welcome email
    return 7 * 24 * 60 * 60;
}

/**
 * @return How long a link from "Reset password" stays valid, in seconds.
 */
function user_reset_request_lifetime () {
    return 60 * 60;
}

/**
 * Check whether a specified password reset code exists.
 * @param $code A string containing the code.
 * @return true if the specified reset code exists.
 */
function user_check_reset_code ($code) {
    return user_reset_code_cid($code) !== null;
}

/**
 * @param $code A password reset code.
 * @return The cid the code belongs to, or null if it is unknown or expired.
 */
function user_reset_code_cid ($code) {
    $code = (string)$code;
    $parts = explode('.', $code);
    // The part after the dot is the expiry time; codes without one are expired
    if (count($parts) != 2 || !ctype_digit($parts[1])) {
        return null;
    }
    if (time() > (int)$parts[1]) {
        return null;
    }
    $rows = crm_db_select("
        SELECT `cid`
        FROM `resetPassword`
        WHERE `code`=?
    ", array($code));
    return empty($rows) ? null : $rows[0]['cid'];
}

/**
 * @return a random password salt.
 */
function user_salt () {
    return bin2hex(random_bytes(8));
}

/**
 * Generate a salted password hash.
 * @param $password
 * @param $salt
 * @return The hash string.
 */
function user_hash ($password, $salt) {
    $input = empty($salt) ? $password : $salt . $password;
    return sha1($input);
}

/**
 * Email a user a welcome message with a link to set their password.
 * @param $cid The user's cid.
 * @param $theme The theme hook that builds the email body, called with
 *   ($cid, $confirm_url).
 * @return true if an email was sent.
 */
function user_send_welcome ($cid, $theme) {
    $rows = crm_db_select("
        SELECT `user`.`cid`, `user`.`username`, `contact`.`email`
        FROM `user`
        INNER JOIN `contact` ON `contact`.`cid`=`user`.`cid`
        WHERE `user`.`cid`=?
    ", array($cid));
    if (empty($rows)) {
        return false;
    }
    $user = $rows[0];
    $headers = email_headers();
    $confirm_url = user_reset_password_url($user['username']);
    $content = theme($theme, $user['cid'], $confirm_url);
    mail($user['email'], email_header_encode("Welcome to " . get_org_name()), $content, $headers);
    return true;
}

// Command Handlers ////////////////////////////////////////////////////////////

/**
 * Handle login request.
 * @return the url to display when complete.
 */
function command_login () {
    $username = isset($_POST['username']) ? (string)$_POST['username'] : '';
    $password = isset($_POST['password']) ? (string)$_POST['password'] : '';
    // An "@" means the user probably entered their email, not their username
    $field = (strpos($username, "@") === false) ? 'username' : 'email';
    // Too many recent failures: refuse before checking the password
    if (user_login_blocked($username)) {
        error_register('Too many failed log in attempts. Please wait 15 minutes and try again.');
        return crm_url('login');
    }
    $users = user_data(array('filter' => array($field => $username)));
    // Same message whether the user exists or not
    if (sizeof($users) < 1 || !user_check_password($password, $users[0])) {
        user_login_failed($username);
        error_register('Invalid username/password');
        return crm_url('login');
    }
    user_login_succeeded($username);
    $user = $users[0];
    // Upgrade old sha1 hashes now that we know the password
    if (user_hash_is_legacy($user['hash']) && module_get_schema_revision('user') >= 5) {
        user_set_password($user['cid'], $password);
    }
    // Let modules (e.g. ldap) catch up with the password now that it is known
    module_invoke_all('user_password', $user['cid'], $password, 'login');
    user_login($user['cid']);
    // Redirect to index
    return crm_url();
}

/**
 * Handle logout request.
 * @return The url to display when complete.
 */
function command_logout () {
    // Unset all of the session variables.
    $_SESSION = array();
    // If it's desired to kill the session, also delete the session cookie.
    // Note: This will destroy the session, and not just the session data!
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    // Finally, destroy the session.
    session_destroy();
    // Redirect to index
    return crm_url();
}

/**
 * Respond to reset password request.
 */
function command_reset_password () {
    $name = isset($_POST['username']) ? (string)$_POST['username'] : '';
    // Send code to user by username
    $user = crm_get_one('user', array('filter'=>array('username'=>$name)));
    if (empty($user)) {
        // Try email instead
        $user = crm_get_one('user', array('filter'=>array('email'=>$name)));
    }
    if (!empty($user)) {
        $contact = crm_get_one('contact', array('cid'=>$user['cid']));
        $url = user_reset_password_url($user['username'], user_reset_request_lifetime());
        if (!empty($url)) {
            $to = $contact['email'];
            $subject = "[" . title() . "] Reset Password";
            $headers = email_headers();
            $message = "<p>To reset your password, visit the following link within the next hour:</p><p><a href=\"" . crm_escape($url) . "\">" . crm_escape($url) . "</a></p><p>If you didn't ask to reset your password, you can ignore this email.</p>";
            mail($to, email_header_encode($subject), $message, $headers);
        }
    }
    // Same message whether the account exists or not
    message_register('If that username or email is registered, instructions for resetting the password have been sent to its e-mail address.');
    return crm_url();
}

/**
 * Respond to password reset confirmation.
 * @return The url to display after the command is processed.
 */
function command_reset_password_confirm () {
    $code = isset($_POST['code']) ? (string)$_POST['code'] : '';
    // Check code
    $cid = user_reset_code_cid($code);
    if ($cid === null) {
        error_register('Invalid or expired reset code');
        return crm_url('reset');
    }
    // Check that passwords match
    if (!isset($_POST['password']) || $_POST['password'] === '') {
        error_register('Please enter a password');
        return crm_url('reset-confirm&v=' . urlencode($code));
    }
    if ($_POST['password'] != $_POST['confirm']) {
        error_register('Passwords do not match');
        return crm_url('reset-confirm&v=' . urlencode($code));
    }
    $problem = user_password_problem($_POST['password']);
    if ($problem !== '') {
        error_register($problem);
        return crm_url('reset-confirm&v=' . urlencode($code));
    }
    // Update password, then make the code unusable
    user_set_password($cid, $_POST['password']);
    crm_db_execute("DELETE FROM `resetPassword` WHERE `cid`=?", array($cid));
    message_register('Your password has been reset, you may now log in');
    return crm_url('login');
}

/**
 * Set password from user page.
 * @return The url to display after the command is processed.
 */
function command_set_password () {
    $cid = isset($_POST['cid']) ? (int)$_POST['cid'] : 0;
    $back = crm_url("contact&cid=$cid");
    // Users may change their own password. Users with user_edit may change
    // other users' passwords, except the admin account's.
    $own = ($cid == user_id());
    if (!$own && (!user_access('user_edit') || ($cid == 1 && user_id() != 1))) {
        error_register('Current user does not have permission: user_edit');
        return $back;
    }
    // Check that passwords match
    if (!isset($_POST['password']) || $_POST['password'] === '') {
        error_register('Please enter a password');
        return $back;
    }
    if ($_POST['password'] != $_POST['confirm']) {
        error_register('Passwords do not match');
        return $back;
    }
    $problem = user_password_problem($_POST['password']);
    if ($problem !== '') {
        error_register($problem);
        return $back;
    }
    $rows = crm_db_select("SELECT `cid` FROM `user` WHERE `cid`=?", array($cid));
    if (empty($rows)) {
        error_register('No such user');
        return $back;
    }
    user_set_password($cid, $_POST['password']);
    message_register("The user's password has been reset");
    return $back;
}

/**
 * Handle user permissions update request.
 * @return The url to display on completion.
 */
function command_user_permissions_update () {
    global $db_connect;
    // Check permissions
    if (!user_access('user_permissions_edit')) {
        error_register('Current user does not have permission: user_permissions_edit');
        return crm_url('permissions');
    }
    // Check status of each permission for each role
    $perms = user_permissions_list();
    $roles = user_role_data();
    foreach ($perms as $perm) {
        $esc_perm = mysqli_real_escape_string($db_connect, $perm);
        foreach ($roles as $role) {
            $key = "$perm-$role[name]";
            $esc_rid = mysqli_real_escape_string($db_connect, $role['rid']);
            if (isset($_POST[$key])) {
                // Ensure the role has this permission
                $sql = "
                    SELECT *
                    FROM `role_permission`
                    WHERE `rid`='$esc_rid' AND `permission`='$esc_perm'
                ";
                $res = mysqli_query($db_connect, $sql);
                if (!$res) { crm_error(mysqli_error($db_connect)); }
                if (mysqli_num_rows($res) === 0) {
                    $sql = "
                        INSERT INTO `role_permission`
                        (`rid`, `permission`)
                        VALUES
                        ('$esc_rid', '$esc_perm')
                    ";
                }
                $res = mysqli_query($db_connect, $sql);
                if (!$res) { crm_error(mysqli_error($db_connect)); }
            } else {
                // Delete the permission for this role
                $sql = "
                    DELETE FROM `role_permission`
                    WHERE `rid`='$esc_rid' AND `permission`='$esc_perm'
                ";
                $res = mysqli_query($db_connect, $sql);
                if (!$res) { crm_error(mysqli_error($db_connect)); }
            }
        }
    }
    return crm_url('permissions');
}

/**
 * Handle user role update request. Only roles that change are touched: adding
 * a role creates the user's row in that role's module (customer, driver...),
 * removing one deletes it through the module, so other roles' details are kept.
 * @return The url to display on completion.
 */
function command_user_role_update () {
    // Check permissions
    if (!user_access('user_edit')) {
        error_register('Current user does not have permission: user_edit');
        return crm_url('contacts');
    }
    if (!user_access('user_role_edit')) {
        error_register('Current user does not have permission: user_role_edit');
        return crm_url('contacts');
    }
    $cid = isset($_POST['cid']) ? (int)$_POST['cid'] : 0;
    if (empty($cid) || !user_data(array('cid' => $cid))) {
        error_register('User not found');
        return crm_url('contacts');
    }
    $current = array();
    foreach (crm_db_select("SELECT `rid` FROM `user_role` WHERE `cid`=?", array($cid)) as $row) {
        $current[] = $row['rid'];
    }
    $changed = 0;
    foreach (user_role_data() as $role) {
        $want = !empty($_POST[$role['name']]);
        $has = in_array($role['rid'], $current);
        if ($want == $has) {
            continue;
        }
        // Roles provided by a module keep a row in that module's table
        $module_role = function_exists($role['name'] . '_data') && function_exists($role['name'] . '_delete');
        if ($want) {
            crm_db_execute("INSERT INTO `user_role` (`cid`, `rid`) VALUES (?, ?)", array($cid, $role['rid']));
            if ($module_role) {
                crm_db_execute("INSERT IGNORE INTO `" . $role['name'] . "` (`cid`) VALUES (?)", array($cid));
            }
        } else {
            crm_db_execute("DELETE FROM `user_role` WHERE `cid`=? AND `rid`=?", array($cid, $role['rid']));
            if ($module_role) {
                call_user_func($role['name'] . '_delete', $cid);
            }
        }
        $changed++;
    }
    message_register($changed ? 'Roles updated' : 'No role changes');
    return crm_url('contact&cid=' . $cid . '&tab=roles');
}

// Forms ///////////////////////////////////////////////////////////////////////

/**
 * @return login form structure.
 */
function login_form () {
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'login'
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Log in'
                , 'fields' => array(
                    array(
                        'type' => 'text'
                        , 'label' => 'Username or Email'
                        , 'name' => 'username'
                        , 'class' => 'focus'
                    )
                    , array(
                        'type' => 'password'
                        , 'label' => 'Password'
                        , 'name' => 'password'
                    )
                    , array(
                        'type' => 'submit'
                        , 'name' => 'submitted'
                        , 'value' => 'Log in'
                    )
                )
            )
        )
    );
    return $form;
}

/**
 * @return password reset form structure
 */
function user_reset_password_form () {
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'reset_password'
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Reset password'
                , 'fields' => array(
                    array(
                        'type' => 'text'
                        , 'label' => 'Username or Email'
                        , 'name' => 'username'
                    )
                    , array(
                        'type' => 'submit'
                        , 'name' => 'submitted'
                        , 'value' => 'Send Email'
                    )
                )
            )
        )
    );
    return $form;
}

/**
 * @param $code The password reset code.
 * @return The password reset confirmation form structure.
 */
function user_reset_password_confirm_form ($code) {
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'reset_password_confirm'
        , 'hidden' => array(
            'code' => $code
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Change password'
                , 'fields' => array(
                    array(
                        'type' => 'password'
                        , 'label' => 'Password'
                        , 'name' => 'password'
                    )
                    , array(
                        'type' => 'password'
                        , 'label' => 'Confirm'
                        , 'name' => 'confirm'
                    )
                    , array(
                        'type' => 'submit'
                        , 'name' => 'submitted'
                        , 'value' => 'Change password'
                    )
                )
            )
        )
    );
    return $form;
}

/**
 * @return The set password form structure.
 */
function user_set_password_form ($cid) {
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'set_password'
        , 'hidden' => array(
            'cid' => $cid
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Change password'
                , 'fields' => array(
                    array(
                        'type' => 'password'
                        , 'label' => 'Password'
                        , 'name' => 'password'
                    )
                    , array(
                        'type' => 'password'
                        , 'label' => 'Confirm'
                        , 'name' => 'confirm'
                    )
                    , array(
                        'type' => 'submit'
                        , 'name' => 'submitted'
                        , 'value' => 'Change password'
                    )
                )
            )
        )
    );
    return $form;
}

/**
 * @return Form structure for updating user permissions.
 */
function user_permissions_form () {
    // Form table rows and columns
    $columns = array();
    $rows = array();
    // Get role data
    $roles = user_role_data();
    // Add a column for permissions names, and each role
    $columns[] = array('title' => '');
    foreach ($roles as $role) {
        $columns[] = array('title'=>$role['name']);
    }
    // Add a row for each permission
    foreach (user_permissions_list() as $permission) {
        $row = array();
        $row[] = array(
            'type' => 'message'
            , 'value' => $permission
        );
        foreach ($roles as $role) {
            $checked = in_array($permission, $role['permissions']);
            $row[] = array(
                'type' => 'checkbox'
                , 'name' => "$permission-$role[name]"
                , 'checked' => $checked
            );
        }
        $rows[] = $row;
    }
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'user_permissions_update'
        , 'fields' => array(
            array(
                'type' => 'table'
                , 'columns' => $columns
                , 'rows' => $rows
            )
            , array(
                'type' => 'submit'
                , 'name' => 'submitted'
                , 'value' => 'Update'
            )
        )
    );
    return $form;
}

/**
 * Return the form structure for editing user roles.
 * @param $cid The cid of the user.
 * @return The form structure.
 */
function user_role_edit_form ($cid) {
    // Get user data
    $data = user_data(array('cid'=>$cid));
    if (empty($data)) {
        return null;
    }
    $user = $data[0];
    // Get role data
    $roles = user_role_list();
    // Construct fields
    $fields = array();
    foreach ($roles as $role) {
        if ($role === 'authenticated') {
            continue;
        }
        $fields[] = array(
            'type' => 'checkbox'
            , 'label' => $role
            , 'name' => $role
            , 'checked' => in_array($role, $user['roles'])
        );
    }
    $fields[] = array(
        'type' => 'submit'
        , 'name' => 'submitted'
        , 'value' => 'Update'
    );
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'user_role_update'
        , 'hidden' => array(
            'cid' => $cid
        )
        , 'fields' => $fields
    );
    return $form;
}

// Table, Theme & Page /////////////////////////////////////////////////////////

/**
 * Generate a table structure for a given user's info.
 * @param $opts An associative array of options to be passed to user_data().
 * @return The table structure.
 */
function user_table ($opts) {
    $table = array(
        'id' => ''
        , 'class' => ''
        , 'columns' => array(
            array(
                'title' => 'Username'
                , 'id' => ''
                , 'class' => ''
            )
        )
        , 'rows' => array()
    );
    // Only for users who manage accounts, or a user viewing their own
    $own = !empty($opts['cid']) && !is_array($opts['cid']) && $opts['cid'] == user_id();
    if (!$own && !user_access('user_edit')) {
        return $table;
    }
    $users = user_data($opts);
    foreach ($users as $user) {
        $table['rows'][] = array(crm_escape($user['username']));
    }
    return $table;
}

/**
 * @param $code The pasword reset code.
 * @return The themed html for a password reset form.
 */
function theme_user_reset_password_confirm_form ($code) {
    if (!user_check_reset_code($code)) {
        return '<p>Invalid code</p>';
    }
    return theme('form', crm_get_form('user_reset_password_confirm', $code));
}

/**
 * Page hook. Adds user module content to a page before it is rendered.
 * @param &$page_data Reference to data about the page being rendered.
 * @param $page_name The name of the page being rendered.
 * @param $options The array of options passed to theme('page').
 */
function user_page (&$page_data, $page_name, $options) {
    switch ($page_name) {
        case 'contact':
            // Capture user id
            $cid = isset($options['cid']) ? $options['cid'] : '';
            if (empty($cid)) {
                return;
            }
            // Contacts added without a user account have no user tabs
            if (!user_data(array('cid' => $cid))) {
                return;
            }
            // Add view tab
            $view_content = '';
            if (user_id() == $cid || user_access('user_edit')) {
                $view_content .= '<h3>User Info</h3>';
                $view_content .= theme('table_vertical', crm_get_table('user', array('cid' => $cid)));
                $view_content .= '<h3>Change Password</h3>';
                $view_content .= theme('form', crm_get_form('user_set_password', $cid));
            }
            if (!empty($view_content)) {
                page_add_content_bottom($page_data, $view_content, 'View');
            }
            // Add role tab
            if (user_access('user_role_edit')) {
                $roles = theme('form', crm_get_form('user_role_edit', $cid));
                page_add_content_top($page_data, $roles, 'Roles');
            }
            break;
    }
}
