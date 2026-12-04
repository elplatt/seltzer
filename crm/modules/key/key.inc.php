<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    key.inc.php - Key tracking module
    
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
function key_revision () {
    return 3;
}

/**
 * @return An array of the permissions provided by this module.
 */
function key_permissions () {
    return array(
        'key_view'
        , 'key_edit'
        , 'key_delete'
    );
}

/**
 * Install or upgrade this module.
 * @param $old_revision The last installed revision of this module, or 0 if the
 *   module has never been installed.
 */
function key_install($old_revision = 0) {
    global $db_connect;
    if ($old_revision < 1) {
        $sql = "
            CREATE TABLE IF NOT EXISTS `key` (
                `kid` mediumint(8) unsigned NOT NULL AUTO_INCREMENT
                , `cid` mediumint(8) unsigned NOT NULL
                , `start` date DEFAULT NULL
                , `end` date DEFAULT NULL
                , `serial` varchar(255) NOT NULL
                , `slot` mediumint(8) unsigned NOT NULL
                , PRIMARY KEY (`kid`)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8 AUTO_INCREMENT=1;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
    // Permissions moved to DB, set defaults on install/upgrade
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
            'director' => array('key_view', 'key_edit', 'key_delete')
            , 'webAdmin' => array('key_view', 'key_edit', 'key_delete')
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
            ALTER TABLE `key` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
}

// Utility functions ///////////////////////////////////////////////////////////

/**
 * Generate a descriptive string for a single key.
 * @param $kid The kid of the key to describe.
 * @return The description string, escaped for html.
 */
function key_description ($kid) {
    // Get key data
    $data = array();
    if (user_access('key_view')) {
        $data = crm_get_data('key', array('kid' => $kid));
    }
    if (empty($data)) {
        return '';
    }
    $key = $data[0];
    // Construct description
    $description = 'Key ';
    $description .= crm_escape($key['serial']);
    return $description;
}

/**
 * @param $date A date string.
 * @return true if $date is a real date in the format YYYY-MM-DD.
 */
function key_date_valid ($date) {
    $date = (string)$date;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    list($year, $month, $day) = array_map('intval', explode('-', $date));
    return checkdate($month, $day, $year);
}

// DB to Object mapping ////////////////////////////////////////////////////////

/**
 * Return data for one or more key card assignments.
 * @param $opts An associative array of options, possible keys are:
 *   'kid' If specified, returns a single member with the matching key id;
 *   'cid' If specified, returns all keys assigned to the contact with specified id;
 *   'filter' An array mapping filter names to filter values;
 *   'join' A list of tables to join to the key table.
 * @return An array with each element representing a single key card assignment.
 */
function key_data ($opts = array()) {
    // An empty list of cids matches no keys
    if (isset($opts['cid']) && is_array($opts['cid']) && empty($opts['cid'])) {
        return array();
    }
    $params = array();
    // Query database
    $sql = "
        SELECT
        `kid`
        , `cid`
        , `start`
        , `end`
        , `serial`
        , `slot`
        FROM `key`
        WHERE 1
    ";
    if (!empty($opts['kid'])) {
        $sql .= "
            AND `kid`=?
        ";
        $params[] = (string)$opts['kid'];
    }
    if (!empty($opts['cid'])) {
        if (is_array($opts['cid'])) {
            $sql .= "
                AND `cid` IN (" . implode(',', array_fill(0, count($opts['cid']), '?')) . ")
            ";
            foreach ($opts['cid'] as $cid) {
                $params[] = (string)$cid;
            }
        } else {
            $sql .= "
                AND `cid`=?
            ";
            $params[] = (string)$opts['cid'];
        }
    }
    if (!empty($opts['filter']) && is_array($opts['filter'])) {
        foreach ($opts['filter'] as $name => $param) {
            switch ($name) {
                case 'active':
                    // Current: started, and the end date (if any) not yet passed
                    if ($param) {
                        $sql .= "
                            AND (`start` IS NOT NULL AND `start` <= CURDATE() AND (`end` IS NULL OR `end` >= CURDATE()))
                        ";
                    } else {
                        $sql .= "
                            AND (`start` IS NULL OR `start` > CURDATE() OR `end` < CURDATE())
                        ";
                    }
                    break;
            }
        }
    }
    $sql .= "
        ORDER BY `start`, `kid` ASC
    ";
    // Contents of each row are kid, cid, start, end, serial, slot
    return crm_db_select($sql, $params);
}

/**
 * Implementation of hook_data_alter().
 * @param $type The type of the data being altered.
 * @param $data An array of structures of the given $type.
 * @param $opts An associative array of options.
 * @return An array of modified structures.
 */
function key_data_alter ($type, $data = array(), $opts = array()) {
    switch ($type) {
        case 'contact':
            // Get cids of all contacts passed into $data
            $cids = array();
            foreach ($data as $contact) {
                $cids[] = $contact['cid'];
            }
            // Add the cids to the options
            $key_opts = $opts;
            $key_opts['cid'] = $cids;
            // Get an array of key structures for each cid
            $key_data = crm_get_data('key', $key_opts);
            // Create a map from cid to an array of key structures
            $cid_to_keys = array();
            foreach ($key_data as $key) {
                $cid_to_keys[$key['cid']][] = $key;
            }
            // Add key structures to the contact structures
            foreach ($data as $i => $contact) {
                if (array_key_exists($contact['cid'], $cid_to_keys)) {
                    $keys = $cid_to_keys[$contact['cid']];
                    $data[$i]['keys'] = $keys;
                }
            }
            break;
    }
    return $data;
}

/**
 * Check a key structure's values against the key table.
 * @param $key The key structure.
 * @return true if the key can be saved; otherwise registers an error and
 *   returns false.
 */
function key_check ($key) {
    if (trim((string)$key['serial']) === '') {
        error_register('Key not saved: serial is required');
        return false;
    }
    if (strlen(trim((string)$key['serial'])) > 255) {
        error_register('Key not saved: serial must be 255 characters or fewer');
        return false;
    }
    if (!preg_match('/^\d{0,8}$/', trim((string)$key['slot'])) || (int)$key['slot'] > 16777215) {
        error_register('Key not saved: slot must be a whole number');
        return false;
    }
    foreach (array('start' => 'Start', 'end' => 'End') as $field => $label) {
        if ($key[$field] !== null && !key_date_valid($key[$field])) {
            error_register("Key not saved: $label must be a date in the format YYYY-MM-DD");
            return false;
        }
    }
    if ($key['start'] !== null && $key['end'] !== null && $key['end'] < $key['start']) {
        error_register('Key not saved: End must not be before Start');
        return false;
    }
    return true;
}

/**
 * Find another assignment of the same key that overlaps the given dates.
 * A key is only ever assigned to one person at a time. An assignment runs
 * through its end date, but one may end on the day the next starts (handover
 * day); two can't start on the same day; a blank start or end is open-ended.
 * @param $serial The key serial.
 * @param $start The start date, or null.
 * @param $end The end date, or null.
 * @param $kid The kid of the assignment being changed, or empty for a new one.
 * @return The clashing assignment's start, end and holder's name, or null.
 */
function key_clash ($serial, $start, $end, $kid = '') {
    $params = array(
        (string)$serial
        , $end === null ? '9999-12-31' : $end
        , $start === null ? '0000-01-01' : $start
        , $start
    );
    $sql = "
        SELECT `key`.`start`, `key`.`end`, `contact`.`firstName`, `contact`.`lastName`
        FROM `key`
        LEFT JOIN `contact` ON `contact`.`cid`=`key`.`cid`
        WHERE `key`.`serial`=?
        AND (
            ((`key`.`start` IS null OR `key`.`start` < ?) AND (`key`.`end` IS null OR `key`.`end` > ?))
            OR `key`.`start` = ?
        )
    ";
    if (!empty($kid)) {
        $sql .= "
            AND `key`.`kid`<>?
        ";
        $params[] = (string)$kid;
    }
    $rows = crm_db_select($sql, $params);
    return empty($rows) ? null : $rows[0];
}

/**
 * Save a key structure. If $key has a 'kid' element, an existing key will
 * be updated, otherwise a new key will be created.
 * @param $key The key structure
 * @return The key structure with as it now exists in the database, or null
 *   on failure.
 */
function key_save ($key) {
    // Blank dates are stored as NULL
    $values = array(
        'serial' => isset($key['serial']) ? trim((string)$key['serial']) : ''
        , 'slot' => isset($key['slot']) ? trim((string)$key['slot']) : ''
        , 'start' => (isset($key['start']) && trim((string)$key['start']) !== '') ? trim((string)$key['start']) : null
        , 'end' => (isset($key['end']) && trim((string)$key['end']) !== '') ? trim((string)$key['end']) : null
    );
    if (!key_check($values)) {
        return null;
    }
    $clash = key_clash($values['serial'], $values['start'], $values['end'], empty($key['kid']) ? '' : $key['kid']);
    if (!empty($clash)) {
        $who = trim("$clash[firstName] $clash[lastName]");
        $from = empty($clash['start']) ? '' : " from $clash[start]";
        $until = empty($clash['end']) ? ' with no end date' : " until $clash[end]";
        error_register('Key not saved: that key is already assigned to ' . crm_escape($who === '' ? 'another contact' : $who) . crm_escape($from . $until));
        return null;
    }
    $values['slot'] = (string)(int)$values['slot'];
    if (!empty($key['kid'])) {
        // Update existing key
        $existing = crm_get_one('key', array('kid' => $key['kid']));
        if (empty($existing)) {
            error_register('Key not found');
            return null;
        }
        $clauses = array();
        foreach (array_keys($values) as $col) {
            $clauses[] = "`$col`=?";
        }
        $params = array_values($values);
        $params[] = (string)$key['kid'];
        crm_db_execute("
            UPDATE `key`
            SET " . implode(', ', $clauses) . "
            WHERE `kid`=?
        ", $params);
        $kid = $key['kid'];
        message_register('Key updated');
    } else {
        // Insert new key for an existing contact
        if (empty($key['cid']) || !crm_get_one('contact', array('cid' => $key['cid']))) {
            error_register('Key not saved: contact not found');
            return null;
        }
        $values = array('cid' => (string)$key['cid']) + $values;
        crm_db_execute("
            INSERT INTO `key`
            (`" . implode('`, `', array_keys($values)) . "`)
            VALUES
            (?" . str_repeat(', ?', count($values) - 1) . ")
        ", array_values($values));
        $kid = crm_db_insert_id();
        message_register('Key added');
    }
    return crm_get_one('key', array('kid'=>$kid));
}

/**
 * Delete a key.
 * @param $key The key data structure to delete, must have a 'kid' element.
 */
function key_delete ($key) {
    if (empty($key['kid'])) {
        return;
    }
    $deleted = crm_db_execute("
        DELETE FROM `key`
        WHERE `kid`=?
    ", array((string)$key['kid']));
    if ($deleted > 0) {
        message_register('Key deleted.');
    }
}

// Table data structures ///////////////////////////////////////////////////////

/**
 * Return a table structure for a table of key assignments.
 * @param $opts The options to pass to key_data().
 * @return The table structure.
 */
function key_table ($opts = array()) {
    if (!is_array($opts)) {
        $opts = array();
    }
    // Users who cannot view keys only see their own
    if (!user_access('key_view')) {
        if (!user_id()) {
            return array();
        }
        $opts['cid'] = user_id();
    }
    // Determine settings
    $export = !empty($opts['export']);
    // Get key data
    $data = crm_get_data('key', $opts);
    if (count($data) < 1) {
        return array();
    }
    // Get contact info
    $contact_opts = array('cid' => array());
    foreach ($data as $row) {
        $contact_opts['cid'][] = $row['cid'];
    }
    $contact_data = crm_get_data('contact', $contact_opts);
    $cid_to_contact = crm_map($contact_data, 'cid');
    // Initialize table
    $table = array(
        "id" => ''
        , "class" => ''
        , "rows" => array()
        , "columns" => array()
    );
    // Add columns
    if ($export) {
        $table['columns'][] = array("title"=>'cid', 'class'=>'', 'id'=>'');
    }
    $table['columns'][] = array("title"=>'Name', 'class'=>'', 'id'=>'');
    $table['columns'][] = array("title"=>'Serial', 'class'=>'', 'id'=>'');
    $table['columns'][] = array("title"=>'Slot', 'class'=>'', 'id'=>'');
    $table['columns'][] = array("title"=>'Start', 'class'=>'', 'id'=>'');
    $table['columns'][] = array("title"=>'End', 'class'=>'', 'id'=>'');
    // Add ops column
    $show_ops = !$export && (user_access('key_edit') || user_access('key_delete'));
    if ($show_ops) {
        $table['columns'][] = array('title'=>'Ops','class'=>'');
    }
    // Add rows
    foreach ($data as $key) {
        // Add key data
        $row = array();
        if ($export) {
            $row[] = crm_escape($key['cid']);
        }
        $contact = isset($cid_to_contact[$key['cid']]) ? $cid_to_contact[$key['cid']] : array('cid' => $key['cid']);
        $row[] = theme('contact_name', $contact, !$export);
        $row[] = crm_escape($key['serial']);
        $row[] = crm_escape($key['slot']);
        $row[] = crm_escape($key['start']);
        $row[] = crm_escape($key['end']);
        if ($show_ops) {
            // Construct ops array
            $ops = array();
            // Add edit op
            if (user_access('key_edit')) {
                $ops[] = '<a href="' . crm_escape(crm_url('key&kid=' . $key['kid'] . '&tab=edit')) . '">edit</a>';
            }
            // Add delete op
            if (user_access('key_delete')) {
                $ops[] = '<a href="' . crm_escape(crm_url('delete&type=key&id=' . $key['kid'])) . '">delete</a>';
            }
            // Add ops row
            $row[] = join(' ', $ops);
        }
        $table['rows'][] = $row;
    }
    return $table;
}

// Forms ///////////////////////////////////////////////////////////////////////

/**
 * Return the form structure for the add key assignment form.
 * @param The cid of the contact to add a key assignment for.
 * @return The form structure.
 */
function key_add_form ($cid) {
    // Ensure user is allowed to edit keys
    if (!user_access('key_edit')) {
        return null;
    }
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'key_add'
        , 'hidden' => array(
            'cid' => $cid
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Add Key Assignment'
                , 'fields' => array(
                    array(
                        'type' => 'text'
                        , 'label' => 'Serial'
                        , 'name' => 'serial'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Slot'
                        , 'name' => 'slot'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Start'
                        , 'name' => 'start'
                        , 'value' => date("Y-m-d")
                        , 'class' => 'date'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'End'
                        , 'name' => 'end'
                        , 'class' => 'date'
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
 * Return the form structure for an edit key assignment form.
 * @param $kid The kid of the key assignment to edit.
 * @return The form structure.
 */
function key_edit_form ($kid) {
    // Ensure user is allowed to edit keys
    if (!user_access('key_edit')) {
        return null;
    }
    // Get key data
    $data = crm_get_data('key', array('kid'=>$kid));
    if (empty($kid) || empty($data)) {
        return null;
    }
    $key = $data[0];
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'key_edit'
        , 'hidden' => array(
            'kid' => $kid
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Edit Key Info'
                , 'fields' => array(
                    array(
                        'type' => 'readonly'
                        , 'label' => 'Name'
                        , 'value' => crm_escape(contact_plain_name($key['cid']))
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Start'
                        , 'name' => 'start'
                        , 'value' => $key['start']
                        , 'class' => 'date'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'End'
                        , 'name' => 'end'
                        , 'value' => $key['end']
                        , 'class' => 'date'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Serial'
                        , 'name' => 'serial'
                        , 'value' => $key['serial']
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Slot'
                        , 'name' => 'slot'
                        , 'value' => $key['slot']
                    )
                    , array(
                        'type' => 'submit'
                        , 'value' => 'Update'
                    )
                )
            )
        )
    );
    return $form;
}

/**
 * Return the delete key assignment form structure.
 * @param $kid The kid of the key assignment to delete.
 * @return The form structure.
 */
function key_delete_form ($kid) {
    // Ensure user is allowed to delete keys
    if (!user_access('key_delete')) {
        return null;
    }
    // Get key data
    $data = crm_get_data('key', array('kid'=>$kid));
    if (empty($kid) || empty($data)) {
        return null;
    }
    $key = $data[0];
    // Construct key name
    $key_name = crm_escape("key:{$key['kid']} serial:{$key['serial']} slot:{$key['slot']} {$key['start']} -- {$key['end']}");
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'key_delete'
        , 'hidden' => array(
            'kid' => $key['kid']
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Delete Key'
                , 'fields' => array(
                    array(
                        'type' => 'message'
                        , 'value' => '<p>Are you sure you want to delete the key assignment "' . $key_name . '"? This cannot be undone.</p>'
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

// Request Handlers ////////////////////////////////////////////////////////////

/**
 * Command handler.
 * @param $command The name of the command to handle.
 * @param &$url A reference to the url to be loaded after completion.
 * @param &$params An associative array of query parameters for &$url.
 */
function key_command ($command, &$url, &$params) {
    switch ($command) {
        case 'member_add':
            $params['tab'] = 'keys';
            break;
    }
}

/**
 * Handle key add request.
 * @return The url to display on completion.
 */
function command_key_add() {
    $cid = isset($_POST['cid']) ? (int)$_POST['cid'] : 0;
    // Verify permissions
    if (!user_access('key_edit')) {
        error_register('Permission denied: key_edit');
        return crm_url("contact&cid=$cid");
    }
    key_save(array(
        'cid' => $cid
        , 'serial' => isset($_POST['serial']) ? $_POST['serial'] : ''
        , 'slot' => isset($_POST['slot']) ? $_POST['slot'] : ''
        , 'start' => isset($_POST['start']) ? $_POST['start'] : ''
        , 'end' => isset($_POST['end']) ? $_POST['end'] : ''
    ));
    return crm_url("contact&cid=$cid&tab=keys");
}

/**
 * Handle key update request.
 * @return The url to display on completion.
 */
function command_key_edit() {
    $kid = isset($_POST['kid']) ? (int)$_POST['kid'] : 0;
    // Verify permissions
    if (!user_access('key_edit')) {
        error_register('Permission denied: key_edit');
        return crm_url("key&kid=$kid");
    }
    // Save key
    key_save(array(
        'kid' => $kid
        , 'serial' => isset($_POST['serial']) ? $_POST['serial'] : ''
        , 'slot' => isset($_POST['slot']) ? $_POST['slot'] : ''
        , 'start' => isset($_POST['start']) ? $_POST['start'] : ''
        , 'end' => isset($_POST['end']) ? $_POST['end'] : ''
    ));
    return crm_url("key&kid=$kid&tab=edit");
}

/**
 * Handle key delete request.
 * @return The url to display on completion.
 */
function command_key_delete() {
    $kid = isset($_POST['kid']) ? (int)$_POST['kid'] : 0;
    // Verify permissions
    if (!user_access('key_delete')) {
        error_register('Permission denied: key_delete');
        return crm_url("key&kid=$kid");
    }
    // Return to the key's contact
    $key = crm_get_one('key', array('kid' => $kid));
    if (empty($key)) {
        error_register('Key not found');
        return crm_url('keys');
    }
    key_delete($key);
    return crm_url("contact&cid={$key['cid']}&tab=keys");
}

// Pages ///////////////////////////////////////////////////////////////////////

/**
 * @return An array of pages provided by this module.
 */
function key_page_list () {
    $pages = array();
    if (user_access('key_view')) {
        $pages[] = 'keys';
    }
    return $pages;
}

/**
 * Page hook. Adds module content to a page before it is rendered.
 * @param &$page_data Reference to data about the page being rendered.
 * @param $page_name The name of the page being rendered.
 * @param $options The array of options passed to theme('page').
 */
function key_page (&$page_data, $page_name, $options) {
    switch ($page_name) {
        case 'contact':
            // Capture contact cid
            $cid = isset($options['cid']) ? $options['cid'] : '';
            if (empty($cid)) {
                return;
            }
            // Add keys tab
            if (user_access('key_view') || $cid == user_id()) {
                $keys = theme('table', crm_get_table('key', array('cid' => $cid)));
                if (user_access('key_edit')) {
                    $keys .= theme('form', crm_get_form('key_add', $cid));
                }
                page_add_content_bottom($page_data, $keys, 'Keys');
            }
            break;
        case 'keys':
            // Set page title
            page_set_title($page_data, 'Keys');
            // Add view tab
            if (user_access('key_view')) {
                $keys = theme('table', crm_get_table('key', array('join'=>array('contact', 'member'), 'show_export'=>true)));
                page_add_content_top($page_data, $keys, 'View');
            }
            break;
        case 'key':
            // Capture key id
            $kid = isset($options['kid']) ? $options['kid'] : '';
            if (empty($kid) || !user_access('key_view') || !crm_get_one('key', array('kid' => $kid))) {
                return;
            }
            // Set page title
            page_set_title($page_data, key_description($kid));
            // Add edit tab
            if (user_access('key_edit')) {
                page_add_content_top($page_data, theme('form', crm_get_form('key_edit', $kid)), 'Edit');
            }
            break;
    }
}
