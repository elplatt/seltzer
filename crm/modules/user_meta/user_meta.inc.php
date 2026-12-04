<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    Copyright 2013-2026 David "Buzz" Bussenschutt <davidbuzz@gmail.com>
    
    This file is part of the Seltzer CRM Project
    user_meta.inc.php - Meta-Tag tracking module
    
    This module is for associating arbitrary "meta data" with member/s.
    This can be useful for making arbitrary groupings of users that have special meaning to you.
    Examples:
    We have one called "Respected", which entitles a member to get a physical key to the building....
    Or one called "Machinist", which means they have passed basic safety assessment to permit them to use our Mill/Lathe.
    It's kinda like an extension to the Permissions system, but for managing things external to Seltzer.
    
    Seltzer is free software: you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation, either version 3 of the License, or
    any later version.
    
    Seltzer is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
    GNU General Public License for more details.
    
    You should have received a copy of the GNU General Public License
    along with Seltzer. If not, see <http://www.gnu.org/licenses/>.
*/

// Installation functions //////////////////////////////////////////////////////

/**
 * @return This module's revision number. Each new release should increment
 * this number.
 */
function user_meta_revision () {
    return 2;
}

/**
 * @return An array of the permissions provided by this module.
 */
function user_meta_permissions () {
    return array(
        'user_meta_view'
        , 'user_meta_edit'
        , 'user_meta_delete'
    );
}

/**
 * Install or upgrade this module.
 * @param $old_revision The last installed revision of this module, or 0 if the
 *   module has never been installed.
 */
function user_meta_install($old_revision = 0) {
    global $db_connect;
    if ($old_revision < 1) {
        $sql = "
            CREATE TABLE IF NOT EXISTS `user_meta` (
                `umid` mediumint(8) unsigned NOT NULL AUTO_INCREMENT
                , `cid` mediumint(8) unsigned NOT NULL
                , `start` date DEFAULT NULL
                , `end` date DEFAULT NULL
                , `tagstr` varchar(255) NOT NULL
                , PRIMARY KEY (`umid`)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8 AUTO_INCREMENT=1;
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
            'member' => array('user_meta_view')
            , 'director' => array('user_meta_view', 'user_meta_edit', 'user_meta_delete')
            , 'webAdmin' => array('user_meta_view', 'user_meta_edit', 'user_meta_delete')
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
            ALTER TABLE `user_meta` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
}

// Field definitions ///////////////////////////////////////////////////////////

/**
 * @return An array mapping user meta columns to form labels.
 */
function user_meta_field_labels () {
    return array(
        'tagstr' => 'Meta-Tag'
        , 'start' => 'Since'
        , 'end' => 'Until'
    );
}

/**
 * @return The hint shown in an empty Meta-Tag box, which is never saved as a tag.
 */
function user_meta_tag_hint () {
    return '[please enter a meaningful metatag here]';
}

// Utility functions ///////////////////////////////////////////////////////////

/**
 * Users with user_meta_edit see everyone's meta-tags; other users with
 * user_meta_view see only their own.
 * @param $cid The contact whose meta-tags are being viewed.
 * @return true if the current user may view them.
 */
function user_meta_user_can_view ($cid) {
    if (user_access('user_meta_edit')) {
        return true;
    }
    return user_access('user_meta_view') && !empty($cid) && user_id() == $cid;
}

/**
 * Generate a descriptive string for a single meta-tag assignment.
 * @param $umid The umid of the meta-tag to describe.
 * @return The description string (HTML-escaped).
 */
function user_meta_description ($umid) {
    $user_meta = empty($umid) ? array() : crm_get_one('user_meta', array('umid' => $umid));
    if (empty($user_meta) || !user_meta_user_can_view($user_meta['cid'])) {
        return '';
    }
    return crm_escape('Meta ' . $user_meta['tagstr']);
}

// DB to Object mapping ////////////////////////////////////////////////////////

/**
 * Return data for one or more meta-tag assignments.
 * @param $opts An associative array of options, possible keys are:
 *   'umid' If specified, returns the assignment with this id;
 *   'cid' If specified, returns the assignments of this contact (or contacts if an array);
 *   'filter' An array mapping filter names to filter values; 'active' true
 *     returns current assignments, false ended or unstarted ones;
 *   'join' A list of tables to join; 'contact' adds each contact's data.
 * @return An array with each element representing a single meta-tag assignment.
 */
function user_meta_data ($opts = array()) {
    // An empty list of cids matches no assignments
    if (isset($opts['cid']) && is_array($opts['cid']) && empty($opts['cid'])) {
        return array();
    }
    $sql = "
        SELECT `umid`, `cid`, `start`, `end`, `tagstr`
        FROM `user_meta`
        WHERE 1
    ";
    $params = array();
    if (!empty($opts['umid'])) {
        $sql .= " AND `umid`=? ";
        $params[] = $opts['umid'];
    }
    if (!empty($opts['cid'])) {
        $cids = is_array($opts['cid']) ? array_values($opts['cid']) : array($opts['cid']);
        $sql .= " AND `cid` IN (" . implode(',', array_fill(0, count($cids), '?')) . ") ";
        $params = array_merge($params, $cids);
    }
    if (isset($opts['filter']['active'])) {
        if ($opts['filter']['active']) {
            $sql .= " AND `start` IS NOT NULL AND `start` <= CURDATE() AND (`end` IS NULL OR `end` >= CURDATE()) ";
        } else {
            $sql .= " AND (`start` IS NULL OR `start` > CURDATE() OR `end` < CURDATE()) ";
        }
    }
    $sql .= " ORDER BY `tagstr`, `umid` ASC ";
    $user_metas = crm_db_select($sql, $params);
    // Join contacts
    if (!empty($opts['join']) && in_array('contact', $opts['join']) && !empty($user_metas)) {
        $cids = array();
        foreach ($user_metas as $user_meta) {
            $cids[$user_meta['cid']] = $user_meta['cid'];
        }
        $cid_to_contact = array();
        foreach (crm_get_data('contact', array('cid' => array_values($cids))) as $contact) {
            $cid_to_contact[$contact['cid']] = $contact;
        }
        foreach ($user_metas as $i => $user_meta) {
            if (array_key_exists($user_meta['cid'], $cid_to_contact)) {
                $user_metas[$i]['contact'] = $cid_to_contact[$user_meta['cid']];
            }
        }
    }
    return $user_metas;
}

/**
 * Implementation of hook_data_alter().
 * @param $type The type of the data being altered.
 * @param $data An array of structures of the given $type.
 * @param $opts An associative array of options.
 * @return An array of modified structures.
 */
function user_meta_data_alter ($type, $data = array(), $opts = array()) {
    switch ($type) {
        case 'contact':
            // Get cids of all contacts passed into $data
            $cids = array();
            foreach ($data as $contact) {
                $cids[] = $contact['cid'];
            }
            // Map each cid to its meta-tag assignments
            $cid_to_user_metas = array();
            foreach (crm_get_data('user_meta', array('cid' => $cids)) as $user_meta) {
                $cid_to_user_metas[$user_meta['cid']][] = $user_meta;
            }
            // Add the assignments to the contact structures
            foreach ($data as $i => $contact) {
                if (array_key_exists($contact['cid'], $cid_to_user_metas)) {
                    $data[$i]['user_metas'] = $cid_to_user_metas[$contact['cid']];
                }
            }
            break;
    }
    return $data;
}

/**
 * Remove a contact's meta-tags when the contact is deleted.
 * @param $contact The contact data array.
 * @param $op The operation being performed.
 * @return The contact data array.
 */
function user_meta_contact_api ($contact, $op) {
    if ($op === 'delete' && !empty($contact['cid'])) {
        crm_db_execute("DELETE FROM `user_meta` WHERE `cid`=?", array($contact['cid']));
    }
    return $contact;
}

/**
 * Validate and normalise meta-tag values before they are written.
 * @param $values An associative array of user meta columns to values.
 * @return The normalised array, or false if any value is invalid.
 */
function user_meta_normalise ($values) {
    $labels = user_meta_field_labels();
    $errors = array();
    if (array_key_exists('tagstr', $values)) {
        $values['tagstr'] = trim((string)$values['tagstr']);
        if ($values['tagstr'] === user_meta_tag_hint()) {
            $values['tagstr'] = '';
        }
        if ($values['tagstr'] === '') {
            $errors[] = "$labels[tagstr] is required";
        } else if (strlen($values['tagstr']) > 255) {
            $errors[] = "$labels[tagstr] must be 255 characters or fewer";
        }
    }
    foreach (array('start', 'end') as $field) {
        if (array_key_exists($field, $values)) {
            $date = trim((string)$values[$field]);
            if ($date === '') {
                $values[$field] = null;
                continue;
            }
            $parts = explode('-', $date);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
                $errors[] = "$labels[$field] must be a date (YYYY-MM-DD)";
            } else {
                $values[$field] = $date;
            }
        }
    }
    if (empty($errors) && !empty($values['start']) && !empty($values['end']) && $values['end'] < $values['start']) {
        $errors[] = "$labels[end] must not be before $labels[start]";
    }
    if (!empty($errors)) {
        foreach ($errors as $error) {
            error_register($error);
        }
        return false;
    }
    return $values;
}

/**
 * Save a meta-tag assignment. If $user_meta has a 'umid' element, an existing
 * assignment is updated (its contact never changes), otherwise a new one is
 * created for the contact in 'cid'.
 * @param $user_meta The user meta data structure.
 * @return The assignment as it now exists in the database, or null on failure.
 */
function user_meta_save ($user_meta) {
    $values = array();
    foreach (array_keys(user_meta_field_labels()) as $col) {
        if (array_key_exists($col, $user_meta)) {
            $values[$col] = $user_meta[$col];
        }
    }
    if (!empty($user_meta['umid'])) {
        // Update existing assignment
        $current = crm_get_one('user_meta', array('umid' => $user_meta['umid']));
        if (empty($current)) {
            error_register('Meta-tag not found');
            return null;
        }
        $values = user_meta_normalise(array_merge(array('start' => $current['start'], 'end' => $current['end']), $values));
        if ($values === false) {
            return null;
        }
        $clauses = array();
        foreach (array_keys($values) as $col) {
            $clauses[] = "`$col`=?";
        }
        $params = array_values($values);
        $params[] = $current['umid'];
        crm_db_execute("
            UPDATE `user_meta`
            SET " . implode(', ', $clauses) . "
            WHERE `umid`=?
        ", $params);
        $umid = $current['umid'];
        message_register('User Meta Data updated');
    } else {
        // Insert new assignment
        $cid = isset($user_meta['cid']) ? (int)$user_meta['cid'] : 0;
        if (empty($cid) || !crm_get_one('contact', array('cid' => $cid))) {
            error_register('Meta-tag not saved: contact not found');
            return null;
        }
        if (!array_key_exists('tagstr', $values)) {
            $values['tagstr'] = '';
        }
        $values = user_meta_normalise($values);
        if ($values === false) {
            return null;
        }
        $values['cid'] = $cid;
        $cols = array_keys($values);
        crm_db_execute("
            INSERT INTO `user_meta`
            (`" . implode('`, `', $cols) . "`)
            VALUES
            (" . implode(', ', array_fill(0, count($cols), '?')) . ")
        ", array_values($values));
        $umid = crm_db_insert_id();
        message_register('User Meta Data added');
    }
    return crm_get_one('user_meta', array('umid' => $umid));
}

/**
 * Delete a meta-tag assignment.
 * @param $user_meta The user meta data structure to delete, must have a 'umid' element.
 */
function user_meta_delete ($user_meta) {
    if (empty($user_meta['umid'])) {
        return;
    }
    $deleted = crm_db_execute("
        DELETE FROM `user_meta`
        WHERE `umid`=?
    ", array($user_meta['umid']));
    if ($deleted > 0) {
        message_register('User Meta Data deleted.');
    }
}

// Table data structures ///////////////////////////////////////////////////////

/**
 * Return a table with one row per contact and one column per meta-tag, ticked
 * where the contact has that tag. Users without user_meta_edit see only their
 * own row.
 * @param $opts The options to pass to user_meta_data().
 * @return The table structure.
 */
function user_meta_cross_table ($opts = array()) {
    $table = array(
        'id' => ''
        , 'class' => ''
        , 'rows' => array()
        , 'columns' => array()
    );
    if (!user_access('user_meta_view')) {
        return $table;
    }
    if (!user_access('user_meta_edit')) {
        $opts['cid'] = user_id();
    }
    $export = !empty($opts['export']);
    $opts['join'] = array('contact');
    $data = crm_get_data('user_meta', $opts);
    if (empty($data)) {
        return $table;
    }
    // One column per tag, and one row per contact
    $tags = array();
    $contacts = array();
    foreach ($data as $user_meta) {
        $tags[$user_meta['tagstr']] = true;
        if (!array_key_exists($user_meta['cid'], $contacts)) {
            $contacts[$user_meta['cid']] = array(
                'contact' => isset($user_meta['contact']) ? $user_meta['contact'] : array('cid' => $user_meta['cid'])
                , 'tags' => array()
            );
        }
        $contacts[$user_meta['cid']]['tags'][$user_meta['tagstr']] = true;
    }
    $tags = array_keys($tags);
    sort($tags);
    uasort($contacts, function ($a, $b) {
        return strcasecmp(contact_plain_name($a['contact']), contact_plain_name($b['contact']));
    });
    $show_ops = !$export && user_access('user_meta_edit');
    $table['columns'][] = array('title' => 'Name', 'class' => '', 'id' => '');
    foreach ($tags as $tag) {
        $table['columns'][] = array('title' => crm_escape($tag), 'class' => '', 'id' => '');
    }
    if ($show_ops) {
        $table['columns'][] = array('title' => 'Ops', 'class' => '');
    }
    foreach ($contacts as $cid => $entry) {
        $row = array();
        $row[] = $export ? contact_plain_name($entry['contact']) : theme('contact_name', $entry['contact'], true);
        foreach ($tags as $tag) {
            $has = array_key_exists($tag, $entry['tags']);
            if ($export) {
                $row[] = $has ? 'Yes' : '';
            } else {
                $row[] = $has ? '<input type="checkbox" value="1" checked="checked" disabled="disabled"/>' : '';
            }
        }
        if ($show_ops) {
            $row[] = '<a href="' . crm_escape(crm_url('contact&cid=' . (int)$cid . '&tab=meta-tags')) . '">edit</a>';
        }
        $table['rows'][] = $row;
    }
    return $table;
}

/**
 * Return a table of meta-tag assignments.
 * @param $opts The options to pass to user_meta_data(); 'cid' is normally the
 *   contact whose meta-tags are listed.
 * @return The table structure.
 */
function user_meta_table ($opts = array()) {
    $table = array(
        'id' => ''
        , 'class' => ''
        , 'rows' => array()
        , 'columns' => array()
    );
    $cid = isset($opts['cid']) && !is_array($opts['cid']) ? $opts['cid'] : '';
    if (!user_access('user_meta_edit') && !user_meta_user_can_view($cid)) {
        return $table;
    }
    $export = !empty($opts['export']);
    $show_name = !empty($opts['join']) && in_array('contact', $opts['join']);
    $data = crm_get_data('user_meta', $opts);
    if (empty($data)) {
        return $table;
    }
    // Columns
    $show_ops = !$export && (user_access('user_meta_edit') || user_access('user_meta_delete'));
    if ($show_name) {
        $table['columns'][] = array('title' => 'Name', 'class' => '', 'id' => '');
    }
    foreach (array('Meta-Tag', 'Since', 'Until') as $title) {
        $table['columns'][] = array('title' => $title, 'class' => '', 'id' => '');
    }
    if ($show_ops) {
        $table['columns'][] = array('title' => 'Ops', 'class' => '');
    }
    // Rows
    foreach ($data as $user_meta) {
        $row = array();
        if ($show_name) {
            $row[] = theme('contact_name', isset($user_meta['contact']) ? $user_meta['contact'] : $user_meta['cid'], true);
        }
        $row[] = crm_escape($user_meta['tagstr']);
        $row[] = crm_escape($user_meta['start']);
        $row[] = crm_escape($user_meta['end']);
        if ($show_ops) {
            $ops = array();
            if (user_access('user_meta_edit')) {
                $ops[] = '<a href="' . crm_escape(crm_url('user_meta&umid=' . (int)$user_meta['umid'] . '#tab-edit')) . '">edit</a>';
            }
            if (user_access('user_meta_delete')) {
                $ops[] = '<a href="' . crm_escape(crm_url('delete&type=user_meta&id=' . (int)$user_meta['umid'])) . '">delete</a>';
            }
            $row[] = join(' ', $ops);
        }
        $table['rows'][] = $row;
    }
    return $table;
}

// Autocomplete functions //////////////////////////////////////////////////////

/**
 * Return the meta-tags already in use that match a text fragment.
 * @param $fragment
 */
function meta_tag_autocomplete ($fragment) {
    $data = array();
    if (!user_access('user_meta_edit')) {
        return $data;
    }
    $like = '%' . addcslashes(trim((string)$fragment), '\\%_') . '%';
    $rows = crm_db_select("
        SELECT DISTINCT `tagstr`
        FROM `user_meta`
        WHERE `tagstr` LIKE ?
        ORDER BY `tagstr`
        LIMIT 20
    ", array($like));
    foreach ($rows as $row) {
        $data[] = array(
            'value' => $row['tagstr']
            , 'label' => $row['tagstr']
        );
    }
    return $data;
}

// Forms ///////////////////////////////////////////////////////////////////////

/**
 * Return the form structure for the add meta assignment form.
 * @param $cid The cid of the contact to add a meta assignment for.
 * @return The form structure.
 */
function user_meta_add_form ($cid) {
    if (!user_access('user_meta_edit')) {
        error_register('User does not have permission: user_meta_edit');
        return null;
    }
    return array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'user_meta_add'
        , 'hidden' => array(
            'cid' => $cid
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Add Meta-Tag Assignment'
                , 'fields' => array(
                    array(
                        'type' => 'text'
                        , 'label' => 'Meta-Tag'
                        , 'name' => 'tagstr'
                        , 'value' => user_meta_tag_hint()
                        , 'suggestion' => 'meta_tag'
                        , 'defaultClear' => true
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Since'
                        , 'name' => 'start'
                        , 'value' => date("Y-m-d")
                        , 'class' => 'date'
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Until'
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
}

/**
 * Return the form structure for an edit meta assignment form.
 * @param $umid The umid of the meta assignment to edit.
 * @return The form structure.
 */
function user_meta_edit_form ($umid) {
    if (!user_access('user_meta_edit')) {
        error_register('User does not have permission: user_meta_edit');
        return null;
    }
    $user_meta = empty($umid) ? array() : crm_get_one('user_meta', array('umid' => $umid));
    if (empty($user_meta)) {
        return array();
    }
    return array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'user_meta_update'
        , 'hidden' => array(
            'umid' => $user_meta['umid']
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Edit Meta-Tag Assignment'
                , 'fields' => array(
                    array(
                        'type' => 'readonly'
                        , 'label' => 'Name'
                        , 'value' => theme('contact_name', $user_meta['cid'], true)
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Meta-Tag'
                        , 'name' => 'tagstr'
                        , 'value' => $user_meta['tagstr']
                        , 'suggestion' => 'meta_tag'
                    )
                    , array(
                        'type' => 'text'
                        , 'class' => 'date'
                        , 'label' => 'Since'
                        , 'name' => 'start'
                        , 'value' => $user_meta['start']
                    )
                    , array(
                        'type' => 'text'
                        , 'class' => 'date'
                        , 'label' => 'Until'
                        , 'name' => 'end'
                        , 'value' => $user_meta['end']
                    )
                    , array(
                        'type' => 'submit'
                        , 'value' => 'Update'
                    )
                )
            )
        )
    );
}

/**
 * Return the delete meta assigment form structure.
 * @param $umid The umid of the meta assignment to delete.
 * @return The form structure.
 */
function user_meta_delete_form ($umid) {
    if (!user_access('user_meta_delete')) {
        error_register('User does not have permission: user_meta_delete');
        return null;
    }
    $user_meta = empty($umid) ? array() : crm_get_one('user_meta', array('umid' => $umid));
    if (empty($user_meta)) {
        return array();
    }
    $user_meta_name = crm_escape(contact_plain_name($user_meta['cid']) . ': ' . $user_meta['tagstr']
        . (empty($user_meta['start']) ? '' : ", since $user_meta[start]")
        . (empty($user_meta['end']) ? '' : ", until $user_meta[end]"));
    return array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'user_meta_delete'
        , 'hidden' => array(
            'umid' => $user_meta['umid']
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Delete Meta-Tag Assignment'
                , 'fields' => array(
                    array(
                        'type' => 'message'
                        , 'value' => '<p>Are you sure you want to delete the meta-tag assignment "' . $user_meta_name . '"? This cannot be undone.</p>'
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
 * Handle meta add request.
 * @return The url to display on completion.
 */
function command_user_meta_add() {
    $cid = isset($_POST['cid']) ? (int)$_POST['cid'] : 0;
    if (!user_access('user_meta_edit')) {
        error_register('Permission denied: user_meta_edit');
        return empty($cid) ? crm_url() : crm_url('contact&cid=' . $cid);
    }
    user_meta_save(array(
        'cid' => $cid
        , 'tagstr' => isset($_POST['tagstr']) ? $_POST['tagstr'] : ''
        , 'start' => isset($_POST['start']) ? $_POST['start'] : ''
        , 'end' => isset($_POST['end']) ? $_POST['end'] : ''
    ));
    return empty($cid) ? crm_url('user_metas') : crm_url('contact&cid=' . $cid . '&tab=meta-tags');
}

/**
 * Handle meta update request.
 * @return The url to display on completion.
 */
function command_user_meta_update() {
    $umid = isset($_POST['umid']) ? (int)$_POST['umid'] : 0;
    if (!user_access('user_meta_edit')) {
        error_register('Permission denied: user_meta_edit');
        return crm_url('user_meta&umid=' . $umid);
    }
    if (empty($umid)) {
        error_register('Meta-tag not found');
        return crm_url('user_metas');
    }
    $values = array('umid' => $umid);
    foreach (array_keys(user_meta_field_labels()) as $field) {
        $values[$field] = isset($_POST[$field]) ? $_POST[$field] : '';
    }
    user_meta_save($values);
    return crm_url('user_meta&umid=' . $umid . '&tab=edit');
}

/**
 * Handle meta delete request.
 * @return The url to display on completion.
 */
function command_user_meta_delete() {
    $umid = isset($_POST['umid']) ? (int)$_POST['umid'] : 0;
    if (!user_access('user_meta_delete')) {
        error_register('Permission denied: user_meta_delete');
        return crm_url('user_meta&umid=' . $umid);
    }
    $user_meta = empty($umid) ? array() : crm_get_one('user_meta', array('umid' => $umid));
    if (empty($user_meta)) {
        error_register('Meta-tag not found');
        return crm_url('user_metas');
    }
    user_meta_delete($user_meta);
    return crm_url('contact&cid=' . (int)$user_meta['cid'] . '&tab=meta-tags');
}

// Pages ///////////////////////////////////////////////////////////////////////

/**
 * @return An array of pages provided by this module.
 */
function user_meta_page_list () {
    $pages = array();
    if (user_access('user_meta_view')) {
        $pages[] = 'user_metas';
    }
    return $pages;
}

/**
 * Page hook. Adds module content to a page before it is rendered.
 * @param &$page_data Reference to data about the page being rendered.
 * @param $page_name The name of the page being rendered.
 * @param $options The array of options passed to theme('page').
 */
function user_meta_page (&$page_data, $page_name, $options) {
    switch ($page_name) {
        case 'contact':
            // Capture contact cid
            $cid = isset($options['cid']) ? $options['cid'] : '';
            if (empty($cid) || !user_meta_user_can_view($cid)) {
                return;
            }
            // Add meta-tags tab
            $user_metas = theme('table', crm_get_table('user_meta', array('cid' => $cid)));
            if (user_access('user_meta_edit')) {
                $user_metas .= theme('form', crm_get_form('user_meta_add', $cid));
            }
            page_add_content_bottom($page_data, $user_metas, 'Meta-Tags');
            break;
        case 'user_metas':
            if (!user_access('user_meta_view')) {
                return;
            }
            // Set page title
            page_set_title($page_data, 'User Meta-Tags');
            // Add view tab, with tags across the screen rather than down
            $user_metas = theme('table', crm_get_table('user_meta_cross', array('show_export' => true)));
            page_add_content_top($page_data, $user_metas, 'View');
            break;
        case 'user_meta':
            // Capture meta id
            $umid = isset($options['umid']) ? $options['umid'] : '';
            if (empty($umid) || !user_access('user_meta_edit')) {
                return;
            }
            // Set page title
            page_set_title($page_data, user_meta_description($umid));
            // Add edit tab
            page_add_content_top($page_data, theme('form', crm_get_form('user_meta_edit', $umid)), 'Edit');
            break;
    }
}
