<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    Copyright 2013-2026 Matt J. Oehrlein <matt.oehrlein@gmail.com>
    
    This file is part of the Seltzer CRM Project
    mentor.inc.php - Mentor module
    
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

// Installation functions //////////////////////////////////////////////////////

/**
 * @return This module's revision number. Each new release should increment
 * this number.
 */
function mentor_revision () {
    return 3;
}

/**
 * @return An array of the permissions provided by this module.
 */
function mentor_permissions () {
    return array(
        'mentor_view'
        , 'mentor_edit'
        , 'mentor_delete'
    );
}

/**
 * Install or upgrade this module.
 * @param $old_revision The last installed revision of this module, or 0 if the
 *   module has never been installed.
 */
function mentor_install($old_revision = 0) {
    global $db_connect;
    if ($old_revision < 1) {
        $sql = "
            CREATE TABLE IF NOT EXISTS `mentor` (
                `cid` mediumint(8) unsigned NOT NULL
                , `mentor_cid` mediumint(8) unsigned NOT NULL
                , PRIMARY KEY (`cid`,`mentor_cid`)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8 AUTO_INCREMENT=1 ;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        // Set default permissions on install/upgrade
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
            'director' => array('mentor_view', 'mentor_edit', 'mentor_delete')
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
            'webAdmin' => array('mentor_view', 'mentor_edit', 'mentor_delete')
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
        $sql = "
            ALTER TABLE `mentor` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
}

// Access checks ///////////////////////////////////////////////////////////////

/**
 * Admins (mentor_delete) may change any member's mentors; a member
 * with mentor_edit may change only their own.
 * @param $cid The member whose mentors are being changed.
 * @return true if the logged in user may add mentors for $cid.
 */
function mentor_user_can_edit ($cid) {
    if (!user_access('mentor_edit') || empty($cid)) {
        return false;
    }
    return user_access('mentor_delete') || $cid == user_id();
}

// DB to Object mapping ////////////////////////////////////////////////////////

/**
 * Return mentorship data for one or more contacts.
 * @param $opts An associative array of options, possible keys are:
 *   'cid' A cid or array of cids; returns mentorships where they are the
 *     protege or the mentor;
 *   'mentor_cid' Return only mentorships with this mentor.
 * @return An array mapping cids to arrays with 'mentor_cids' and 'protege_cids'.
 */
function mentor_data ($opts = array()) {
    $sql = "
        SELECT `cid`, `mentor_cid`
        FROM `mentor`
        WHERE 1
    ";
    $params = array();
    if (!empty($opts['cid'])) {
        $cids = is_array($opts['cid']) ? array_values($opts['cid']) : array($opts['cid']);
        $marks = implode(', ', array_fill(0, count($cids), '?'));
        $sql .= " AND (`cid` IN ($marks) OR `mentor_cid` IN ($marks)) ";
        $params = array_merge($params, $cids, $cids);
    }
    if (!empty($opts['mentor_cid'])) {
        $sql .= " AND `mentor_cid`=? ";
        $params[] = $opts['mentor_cid'];
    }
    $sql .= " ORDER BY `cid`, `mentor_cid` ASC ";
    // Group the rows by cid: each contact's mentors and proteges
    $mentor_data = array();
    foreach (crm_db_select($sql, $params) as $mentorship) {
        foreach (array($mentorship['cid'], $mentorship['mentor_cid']) as $cid) {
            if (empty($mentor_data[$cid])) {
                $mentor_data[$cid] = array('mentor_cids' => array(), 'protege_cids' => array());
            }
        }
        $mentor_data[$mentorship['cid']]['mentor_cids'][] = $mentorship['mentor_cid'];
        $mentor_data[$mentorship['mentor_cid']]['protege_cids'][] = $mentorship['cid'];
    }
    return $mentor_data;
}

/**
 * Implementation of hook_data_alter().
 * @param $type The type of the data being altered.
 * @param $data An array of structures of the given $type.
 * @param $opts An associative array of options.
 * @return An array of modified structures.
 */
function mentor_data_alter ($type, $data = array(), $opts = array()) {
    switch ($type) {
        case 'member':
            // Get cids of all members passed into $data
            $cids = array();
            foreach ($data as $member) {
                $cids[] = $member['cid'];
            }
            if (empty($cids)) {
                break;
            }
            // Add mentorship data to member array
            $mentor_data = mentor_data(array('cid' => $cids));
            foreach ($data as $i => $member) {
                $data[$i]['mentorships'] = isset($mentor_data[$member['cid']])
                    ? $mentor_data[$member['cid']]
                    : array('mentor_cids' => array(), 'protege_cids' => array());
            }
            break;
    }
    return $data;
}

/**
 * Save a mentorship. Both contacts must be members, and different.
 * @param $mentor An array with 'cid' (the protege) and 'mentor_cid'.
 * @return true if the mentorship exists after saving.
 */
function mentor_save ($mentor) {
    $cid = isset($mentor['cid']) ? trim((string)$mentor['cid']) : '';
    $mentor_cid = isset($mentor['mentor_cid']) ? trim((string)$mentor['mentor_cid']) : '';
    if (!ctype_digit($cid) || !ctype_digit($mentor_cid) || $cid == $mentor_cid) {
        error_register('Mentor not saved: choose a different member as mentor');
        return false;
    }
    if (function_exists('member_data') && count(member_data(array('cid' => array($cid, $mentor_cid)))) < 2) {
        error_register('Mentor not saved: mentors and proteges must be members');
        return false;
    }
    $added = crm_db_execute("
        INSERT IGNORE INTO `mentor`
        (`cid`, `mentor_cid`)
        VALUES
        (?, ?)
    ", array($cid, $mentor_cid));
    message_register($added > 0 ? 'Mentor added' : 'Mentor already assigned');
    return true;
}

/**
 * Delete a mentorship.
 * @param $mentor An array with 'cid' (the protege) and 'mentor_cid'.
 */
function mentor_delete ($mentor) {
    if (empty($mentor['cid']) || empty($mentor['mentor_cid'])) {
        return;
    }
    $deleted = crm_db_execute("
        DELETE FROM `mentor`
        WHERE `cid`=?
        AND `mentor_cid`=?
    ", array($mentor['cid'], $mentor['mentor_cid']));
    if ($deleted > 0) {
        message_register('Mentor deleted.');
    }
}

// Table data structures ///////////////////////////////////////////////////////

/**
 * Return a table structure for a member's mentors and proteges.
 * @param $opts Options; 'cid' is the member.
 * @return The table structure.
 */
function mentor_table ($opts = array()) {
    $table = array(
        'id' => ''
        , 'class' => ''
        , 'rows' => array()
        , 'columns' => array()
    );
    $cid = isset($opts['cid']) ? $opts['cid'] : '';
    if (empty($cid) || !(user_access('mentor_view') || $cid == user_id())) {
        return $table;
    }
    $export = !empty($opts['export']);
    $mentor_data = mentor_data(array('cid' => $cid));
    if (empty($mentor_data[$cid])) {
        return array();
    }
    $mentorships = $mentor_data[$cid];
    // Columns
    $show_ops = !$export && user_access('mentor_delete');
    $table['columns'][] = array('title' => 'Mentor Name', 'class' => '', 'id' => '');
    $table['columns'][] = array('title' => 'Protege Name', 'class' => '', 'id' => '');
    if ($show_ops) {
        $table['columns'][] = array('title' => 'Ops', 'class' => '');
    }
    // One row per mentorship: this contact's mentors, then their proteges
    $pairs = array();
    foreach ($mentorships['mentor_cids'] as $mentor_cid) {
        $pairs[] = array($mentor_cid, $cid);
    }
    foreach ($mentorships['protege_cids'] as $protege_cid) {
        $pairs[] = array($cid, $protege_cid);
    }
    foreach ($pairs as $pair) {
        list($mentor_cid, $protege_cid) = $pair;
        $row = array();
        $row[] = theme('contact_name', $mentor_cid, true);
        $row[] = theme('contact_name', $protege_cid, true);
        if ($show_ops) {
            $id = (int)$protege_cid . '-' . (int)$mentor_cid;
            $row[] = '<a href="' . crm_escape(crm_url('delete&type=mentor&id=' . $id)) . '">delete</a>';
        }
        $table['rows'][] = $row;
    }
    return $table;
}

// Forms ///////////////////////////////////////////////////////////////////////

/**
 * Return the form structure for adding a mentor to a member.
 * @param $cid The cid of the member (the protege).
 * @return The form structure.
 */
function mentor_add_form ($cid) {
    if (!mentor_user_can_edit($cid)) {
        error_register('User does not have permission: mentor_edit');
        return null;
    }
    return array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'mentor_add'
        , 'hidden' => array(
            'cid' => $cid
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Add Mentor Assignment'
                , 'fields' => array(
                    array(
                        'type' => 'text'
                        , 'label' => 'Mentor Name'
                        , 'name' => 'mentor_cid'
                        , 'autocomplete' => 'member_name'
                        , 'class' => 'focus'
                    )
                    , array(
                        'type' => 'submit'
                        , 'value' => 'Add'
                    )
                )
            )
        )
    );
}

/**
 * Return the delete mentor form structure.
 * @param $id The mentorship, as "protege cid-mentor cid".
 * @return The form structure.
 */
function mentor_delete_form ($id) {
    if (!user_access('mentor_delete')) {
        error_register('User does not have permission: mentor_delete');
        return null;
    }
    $parts = explode('-', (string)$id);
    if (count($parts) != 2 || !ctype_digit($parts[0]) || !ctype_digit($parts[1])) {
        return array();
    }
    list($cid, $mentor_cid) = $parts;
    $mentor_data = mentor_data(array('cid' => $cid, 'mentor_cid' => $mentor_cid));
    if (empty($mentor_data[$cid]) || !in_array($mentor_cid, $mentor_data[$cid]['mentor_cids'])) {
        return array();
    }
    $name = theme('contact_name', $mentor_cid) . ' mentoring ' . theme('contact_name', $cid);
    return array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'mentor_delete'
        , 'hidden' => array(
            'cid' => $cid
            , 'mentor_cid' => $mentor_cid
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Delete Mentor'
                , 'fields' => array(
                    array(
                        'type' => 'message'
                        , 'value' => '<p>Are you sure you want to delete the mentor assignment "' . $name . '"? This cannot be undone.</p>'
                    )
                    , array(
                        'type' => 'submit'
                        , 'value' => 'Delete'
                    )
                )
            )
        )
    );
}

// Request Handlers ////////////////////////////////////////////////////////////

/**
 * Command handler.
 * @param $command The name of the command to handle.
 * @param &$url A reference to the url to be loaded after completion.
 * @param &$params An associative array of query parameters for &$url.
 */
function mentor_command ($command, &$url, &$params) {
    switch ($command) {
        case 'member_add':
            $params['tab'] = 'mentor';
            break;
    }
}

/**
 * Handle mentor add request.
 * @return The url to display on completion.
 */
function command_mentor_add() {
    $cid = isset($_POST['cid']) ? (int)$_POST['cid'] : 0;
    if (!mentor_user_can_edit($cid)) {
        error_register('Permission denied: mentor_edit');
        return crm_url('contact&cid=' . $cid);
    }
    mentor_save(array('cid' => $cid, 'mentor_cid' => isset($_POST['mentor_cid']) ? $_POST['mentor_cid'] : ''));
    return crm_url('contact&cid=' . $cid . '&tab=mentor');
}

/**
 * Handle mentor delete request.
 * @return The url to display on completion.
 */
function command_mentor_delete() {
    $cid = isset($_POST['cid']) ? (int)$_POST['cid'] : 0;
    if (!user_access('mentor_delete')) {
        error_register('Permission denied: mentor_delete');
        return crm_url('contact&cid=' . $cid);
    }
    mentor_delete(array('cid' => $cid, 'mentor_cid' => isset($_POST['mentor_cid']) ? (int)$_POST['mentor_cid'] : 0));
    return crm_url('contact&cid=' . $cid . '&tab=mentor');
}

// Pages ///////////////////////////////////////////////////////////////////////

/**
 * @return An array of pages provided by this module.
 */
function mentor_page_list () {
    $pages = array();
    if (user_access('mentor_view')) {
        $pages[] = 'mentor';
    }
    return $pages;
}

/**
 * Page hook. Adds module content to a page before it is rendered.
 * @param &$page_data Reference to data about the page being rendered.
 * @param $page_name The name of the page being rendered.
 * @param $options The array of options passed to theme('page').
 */
function mentor_page (&$page_data, $page_name, $options) {
    switch ($page_name) {
        case 'contact':
            // Capture member cid
            $cid = isset($options['cid']) ? $options['cid'] : '';
            if (empty($cid)) {
                return;
            }
            // Add mentors tab
            if (user_subject_access($cid, 'member_member') && member_exists($cid)) {
                if (user_access('mentor_view') || $cid == user_id()) {
                    $mentorships = theme('table', crm_get_table('mentor', array('cid' => $cid)));
                    if (mentor_user_can_edit($cid)) {
                        $mentorships .= theme('form', crm_get_form('mentor_add', $cid));
                    }
                    page_add_content_bottom($page_data, $mentorships, 'Mentor');
                }
            }
            break;
    }
}
