<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    Copyright 2013-2026 David "Buzz" Bussenschutt <davidbuzz@gmail.com>
    
    This file is part of the Seltzer CRM Project
    plan_meta.inc.php - Meta-Tag tracking module
    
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
function plan_meta_revision () {
    return 2;
}

/**
 * @return An array of the permissions provided by this module.
 */
function plan_meta_permissions () {
    return array(
        'plan_meta_view'
        , 'plan_meta_edit'
        , 'plan_meta_delete'
    );
}

/**
 * Install or upgrade this module.
 * @param $old_revision The last installed revision of this module, or 0 if the
 * module has never been installed.
 */
function plan_meta_install($old_revision = 0) {
    global $db_connect;
    if ($old_revision < 1) {
        $sql = "
            CREATE TABLE IF NOT EXISTS `plan_meta` (
                `pmid` mediumint(8) unsigned NOT NULL AUTO_INCREMENT
                , `pid` mediumint(8) unsigned NOT NULL
                , `start` date DEFAULT NULL
                , `end` date DEFAULT NULL
                , `tagstr` varchar(255) NOT NULL
                , PRIMARY KEY (`pmid`)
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
            'member' => array('plan_meta_view')
            , 'director' => array('plan_meta_view', 'plan_meta_edit', 'plan_meta_delete')
            , 'webAdmin' => array('plan_meta_view', 'plan_meta_edit', 'plan_meta_delete')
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
            ALTER TABLE `plan_meta` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
}

// Utility functions ///////////////////////////////////////////////////////////

/**
 * @return An array mapping plan meta columns to form labels.
 */
function plan_meta_field_labels () {
    return array(
        'tagstr' => 'Meta-Tag'
        , 'start' => 'Since'
        , 'end' => 'Until'
    );
}

/**
 * @return The hint shown in an empty Meta-Tag box, which is never saved as a tag.
 */
function plan_meta_tag_hint () {
    return '[please enter a meaningful metatag here]';
}

/**
 * Generate a descriptive string for a single Meta-Tag .
 * @param $pmid The id of the meta-tag to describe.
 * @return The description string (HTML-escaped).
 */
function plan_meta_description ($pmid) {
    // Get meta data
    $plan_meta = empty($pmid) ? array() : crm_get_one('plan_meta', array('pmid' => $pmid));
    if (empty($plan_meta) || !user_access('plan_meta_view')) {
        return '';
    }
    return crm_escape('Meta ' . $plan_meta['tagstr']);
}

// DB to Object mapping ////////////////////////////////////////////////////////

/**
 * Return data for one or more meta-tag assignments.
 * @param $opts An associative array of options, possible metas are:
 * 'pmid' If specified, returns a single plan with the matching meta id;
 * 'pid' If specified, returns all metas assigned to the plan (or plans if an
 *   array) with specified id;
 * 'filter' An array mapping filter names to filter values;
 * 'join' A list of tables to join to the meta table; 'plan' adds each plan's data.
 * @return An array with each element representing a single meta-tag assignment.
 */
function plan_meta_data ($opts = array()) {
    // An empty list of pids matches no assignments
    if (isset($opts['pid']) && is_array($opts['pid']) && empty($opts['pid'])) {
        return array();
    }
    // Determine joins
    $join_plan = !empty($opts['join']) && is_array($opts['join']) && in_array('plan', $opts['join']);
    // Create map from pids to plans if necessary
    $pid_to_plan = array();
    if ($join_plan) {
        foreach (member_plan_data() as $plan) {
            $pid_to_plan[$plan['pid']] = $plan;
        }
    }
    $params = array();
    // Query database
    $sql = "
        SELECT
        `pmid`
        , `pid`
        , `start`
        , `end`
        , `tagstr`
        FROM `plan_meta`
        WHERE 1
    ";
    if (!empty($opts['pmid'])) {
        $sql .= "
            AND `pmid`=?
        ";
        $params[] = (string)$opts['pmid'];
    }
    if (!empty($opts['pid'])) {
        if (is_array($opts['pid'])) {
            $sql .= "
                AND `pid` IN (" . implode(',', array_fill(0, count($opts['pid']), '?')) . ")
            ";
            foreach ($opts['pid'] as $pid) {
                $params[] = (string)$pid;
            }
        } else {
            $sql .= "
                AND `pid`=?
            ";
            $params[] = (string)$opts['pid'];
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
        ORDER BY `tagstr` ASC
    ";
    // Store data
    $plan_metas = array();
    foreach (crm_db_select($sql, $params) as $row) {
        $plan_meta = array(
            'pmid' => $row['pmid']
            , 'pid' => $row['pid']
            , 'start' => $row['start']
            , 'end' => $row['end']
            , 'tagstr' => $row['tagstr']
        );
        if ($join_plan && array_key_exists($row['pid'], $pid_to_plan)) {
            $plan_meta['member_plan'] = $pid_to_plan[$row['pid']];
        }
        $plan_metas[] = $plan_meta;
    }
    // Return data
    return $plan_metas;
}

/**
 * Implementation of hook_data_alter().
 * @param $type The type of the data being altered.
 * @param $data An array of structures of the given $type.
 * @param $opts An associative array of options.
 * @return An array of modified structures.
 */
function plan_meta_data_alter ($type, $data = array(), $opts = array()) {
    switch ($type) {
        case 'member_plan':
            // Get pids of all plans passed into $data
            $pids = array();
            foreach ($data as $plan) {
                $pids[] = $plan['pid'];
            }
            // Get an array of plan meta data structures for each pid
            $plan_meta_data = crm_get_data('plan_meta', array('pid' => $pids));
            // Create a map from pid to an array of plan meta data structures
            $pid_to_plan_metas = array();
            foreach ($plan_meta_data as $plan_meta) {
                $pid_to_plan_metas[$plan_meta['pid']][] = $plan_meta;
            }
            // Add plan meta data structures to the plan structures
            foreach ($data as $i => $plan) {
                if (array_key_exists($plan['pid'], $pid_to_plan_metas)) {
                    $data[$i]['plan_metas'] = $pid_to_plan_metas[$plan['pid']];
                }
            }
            break;
    }
    return $data;
}

/**
 * Remove a plan's meta-tags when the plan is deleted.
 * @param $plan The plan data structure.
 * @param $op The operation being performed.
 * @return The plan data structure.
 */
function plan_meta_member_plan_api ($plan, $op) {
    if ($op == 'delete' && !empty($plan['pid'])) {
        crm_db_execute("
            DELETE FROM `plan_meta`
            WHERE `pid`=?
        ", array((string)$plan['pid']));
    }
    return $plan;
}

/**
 * Check and tidy plan meta values.
 * @param $values An array of plan meta columns to values.
 * @return The tidied values, or false after registering errors.
 */
function plan_meta_normalise ($values) {
    $labels = plan_meta_field_labels();
    $errors = array();
    if (array_key_exists('tagstr', $values)) {
        $values['tagstr'] = trim((string)$values['tagstr']);
        if ($values['tagstr'] === plan_meta_tag_hint()) {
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
 * Save a plan meta data structure. If $plan_meta has a 'pmid' element, an existing plan meta data will
 * be updated, otherwise a new plan meta data will be created.
 * @param $plan_meta The plan meta data structure
 * @return The plan meta data structure with as it now exists in the database,
 *   or null on failure.
 */
function plan_meta_save ($plan_meta) {
    $values = array();
    foreach (array_keys(plan_meta_field_labels()) as $col) {
        if (array_key_exists($col, $plan_meta)) {
            $values[$col] = $plan_meta[$col];
        }
    }
    if (!empty($plan_meta['pmid'])) {
        // Update existing plan meta data
        $current = crm_get_one('plan_meta', array('pmid' => $plan_meta['pmid']));
        if (empty($current)) {
            error_register('Meta-tag not found');
            return null;
        }
        $values = plan_meta_normalise(array_merge(array('start' => $current['start'], 'end' => $current['end']), $values));
        if ($values === false) {
            return null;
        }
        $clauses = array();
        foreach (array_keys($values) as $col) {
            $clauses[] = "`$col`=?";
        }
        $params = array_values($values);
        $params[] = $current['pmid'];
        crm_db_execute("
            UPDATE `plan_meta`
            SET " . implode(', ', $clauses) . "
            WHERE `pmid`=?
        ", $params);
        $pmid = $current['pmid'];
        message_register('Plan Meta Data updated');
    } else {
        // Insert new plan meta data for an existing plan
        $pid = isset($plan_meta['pid']) ? (int)$plan_meta['pid'] : 0;
        if (empty($pid) || !member_plan_data(array('pid' => $pid))) {
            error_register('Meta-tag not saved: plan not found');
            return null;
        }
        if (!array_key_exists('tagstr', $values)) {
            $values['tagstr'] = '';
        }
        $values = plan_meta_normalise($values);
        if ($values === false) {
            return null;
        }
        $values['pid'] = $pid;
        $cols = array_keys($values);
        crm_db_execute("
            INSERT INTO `plan_meta`
            (`" . implode('`, `', $cols) . "`)
            VALUES
            (" . implode(', ', array_fill(0, count($cols), '?')) . ")
        ", array_values($values));
        $pmid = crm_db_insert_id();
        message_register('Plan Meta Data added');
    }
    return crm_get_one('plan_meta', array('pmid' => $pmid));
}

/**
 * Delete a piece of plan meta data.
 * @param $plan_meta The plan meta data data structure to delete, must have a 'pmid' element.
 */
function plan_meta_delete ($plan_meta) {
    if (empty($plan_meta['pmid'])) {
        return;
    }
    $deleted = crm_db_execute("
        DELETE FROM `plan_meta`
        WHERE `pmid`=?
    ", array((string)$plan_meta['pmid']));
    if ($deleted > 0) {
        message_register('Plan Meta Data deleted.');
    }
}

// Table data structures ///////////////////////////////////////////////////////

/**
 * Return a table structure for a table of meta tag assignments, with one
 * row per plan and one column per tag.
 * @param $opts The options to pass to plan_meta_data().
 * @return The table structure.
 */
function plan_meta_cross_table ($opts = array()) {
    $table = array(
        'id' => ''
        , 'class' => ''
        , 'rows' => array()
        , 'columns' => array()
    );
    if (!user_access('plan_meta_view')) {
        return $table;
    }
    if (!is_array($opts)) {
        $opts = array();
    }
    $export = !empty($opts['export']);
    $opts['join'] = array('plan');
    $data = crm_get_data('plan_meta', $opts);
    if (empty($data)) {
        return $table;
    }
    // One column per tag, and one row per plan
    $tags = array();
    $plans = array();
    foreach ($data as $plan_meta) {
        $tags[$plan_meta['tagstr']] = true;
        if (!array_key_exists($plan_meta['pid'], $plans)) {
            $plans[$plan_meta['pid']] = array(
                'plan' => isset($plan_meta['member_plan']) ? $plan_meta['member_plan'] : array('pid' => $plan_meta['pid'], 'name' => '')
                , 'tags' => array()
            );
        }
        $plans[$plan_meta['pid']]['tags'][$plan_meta['tagstr']] = true;
    }
    $tags = array_keys($tags);
    sort($tags);
    uasort($plans, function ($a, $b) {
        return strcasecmp((string)$a['plan']['name'], (string)$b['plan']['name']);
    });
    $show_ops = !$export && user_access('plan_meta_edit');
    $table['columns'][] = array('title' => 'Name', 'class' => '', 'id' => '');
    foreach ($tags as $tag) {
        $table['columns'][] = array('title' => crm_escape($tag), 'class' => '', 'id' => '');
    }
    if ($show_ops) {
        $table['columns'][] = array('title' => 'Ops', 'class' => '');
    }
    foreach ($plans as $pid => $entry) {
        $row = array();
        $row[] = $export ? crm_escape($entry['plan']['name']) : theme('member_plan_name', $entry['plan'], user_access('member_plan_edit'));
        foreach ($tags as $tag) {
            $has = array_key_exists($tag, $entry['tags']);
            if ($export) {
                $row[] = $has ? 'Yes' : '';
            } else {
                $row[] = $has ? '<input type="checkbox" value="1" checked="checked" disabled="disabled"/>' : '';
            }
        }
        if ($show_ops) {
            $row[] = '<a href="' . crm_escape(crm_url('plan&pid=' . (int)$pid . '&tab=meta-tags')) . '">edit</a>';
        }
        $table['rows'][] = $row;
    }
    return $table;
}

/**
 * Return a normal table structure for a table of meta assignments.
 * @param $opts The options to pass to plan_meta_data().
 * @return The table structure.
 */
function plan_meta_table ($opts = array()) {
    $table = array(
        'id' => ''
        , 'class' => ''
        , 'rows' => array()
        , 'columns' => array()
    );
    if (!user_access('plan_meta_view')) {
        return $table;
    }
    if (!is_array($opts)) {
        $opts = array();
    }
    $export = !empty($opts['export']);
    $show_name = !empty($opts['join']) && is_array($opts['join']) && in_array('plan', $opts['join']);
    $data = crm_get_data('plan_meta', $opts);
    if (empty($data)) {
        return $table;
    }
    // Columns
    $show_ops = !$export && (user_access('plan_meta_edit') || user_access('plan_meta_delete'));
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
    foreach ($data as $plan_meta) {
        $row = array();
        if ($show_name) {
            $row[] = theme('member_plan_name', isset($plan_meta['member_plan']) ? $plan_meta['member_plan'] : $plan_meta['pid'], true);
        }
        $row[] = crm_escape($plan_meta['tagstr']);
        $row[] = crm_escape($plan_meta['start']);
        $row[] = crm_escape($plan_meta['end']);
        if ($show_ops) {
            $ops = array();
            if (user_access('plan_meta_edit')) {
                $ops[] = '<a href="' . crm_escape(crm_url('plan_meta&pmid=' . (int)$plan_meta['pmid'] . '&tab=edit')) . '">edit</a>';
            }
            if (user_access('plan_meta_delete')) {
                $ops[] = '<a href="' . crm_escape(crm_url('delete&type=plan_meta&id=' . (int)$plan_meta['pmid'])) . '">delete</a>';
            }
            $row[] = join(' ', $ops);
        }
        $table['rows'][] = $row;
    }
    return $table;
}

// Forms ///////////////////////////////////////////////////////////////////////

/**
 * Return the form structure for the add meta assignment form.
 * @param The pid of the plan to add a meta assignment for.
 * @return The form structure.
 */
function plan_meta_add_form ($pid) {
    // Ensure user is allowed to edit metas
    if (!user_access('plan_meta_edit')) {
        return null;
    }
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'plan_meta_add'
        , 'hidden' => array(
            'pid' => $pid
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
                        , 'value' => plan_meta_tag_hint()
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
    return $form;
}

/**
 * Return the form structure for an edit meta assignment form.
 * @param $pmid The id of the meta assignment to edit.
 * @return The form structure.
 */
function plan_meta_edit_form ($pmid) {
    // Ensure user is allowed to edit meta
    if (!user_access('plan_meta_edit')) {
        return null;
    }
    // Get meta data
    $plan_meta = empty($pmid) ? array() : crm_get_one('plan_meta', array('pmid' => $pmid, 'join' => array('plan')));
    if (empty($plan_meta)) {
        return null;
    }
    // Construct plan name
    $name = isset($plan_meta['member_plan']) ? $plan_meta['member_plan']['name'] : '';
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'plan_meta_update'
        , 'hidden' => array(
            'pmid' => $pmid
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Edit meta Info'
                , 'fields' => array(
                    array(
                        'type' => 'readonly'
                        , 'label' => 'Name'
                        , 'value' => crm_escape($name)
                    )
                    , array(
                        'type' => 'text'
                        , 'class' => 'date'
                        , 'label' => 'Since'
                        , 'name' => 'start'
                        , 'value' => $plan_meta['start']
                    )
                    , array(
                        'type' => 'text'
                        , 'class' => 'date'
                        , 'label' => 'Until'
                        , 'name' => 'end'
                        , 'value' => $plan_meta['end']
                    )
                    , array(
                        'type' => 'text'
                        , 'label' => 'Meta-Tag'
                        , 'name' => 'tagstr'
                        , 'value' => $plan_meta['tagstr']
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
 * Return the delete meta assigment form structure.
 * @param $pmid The pmid of the meta assignment to delete.
 * @return The form structure.
 */
function plan_meta_delete_form ($pmid) {
    // Ensure user is allowed to delete metas
    if (!user_access('plan_meta_delete')) {
        return null;
    }
    // Get meta data
    $plan_meta = empty($pmid) ? array() : crm_get_one('plan_meta', array('pmid' => $pmid));
    if (empty($plan_meta)) {
        return null;
    }
    // Construct meta name
    $plan_meta_name = crm_escape("meta:{$plan_meta['pmid']} tagstr:{$plan_meta['tagstr']} {$plan_meta['start']} -- {$plan_meta['end']}");
    // Create form structure
    $form = array(
        'type' => 'form'
        , 'method' => 'post'
        , 'command' => 'plan_meta_delete'
        , 'hidden' => array(
            'pmid' => $plan_meta['pmid']
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Delete Meta'
                , 'fields' => array(
                    array(
                        'type' => 'message'
                        , 'value' => '<p>Are you sure you want to delete the meta assignment "' . $plan_meta_name . '"? This cannot be undone.</p>'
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
function plan_meta_command ($command, &$url, &$params) {
    switch ($command) {
        case 'plan_add':
            $params['tab'] = 'plan_metas';
            break;
    }
}

/**
 * Handle meta add request.
 * @return The url to display on completion.
 */
function command_plan_meta_add() {
    $pid = isset($_POST['pid']) ? (int)$_POST['pid'] : 0;
    // Verify permissions
    if (!user_access('plan_meta_edit')) {
        error_register('Permission denied: plan_meta_edit');
        return empty($pid) ? crm_url() : crm_url('plan&pid=' . $pid);
    }
    // Save meta data
    plan_meta_save(array(
        'pid' => $pid
        , 'tagstr' => isset($_POST['tagstr']) ? $_POST['tagstr'] : ''
        , 'start' => isset($_POST['start']) ? $_POST['start'] : ''
        , 'end' => isset($_POST['end']) ? $_POST['end'] : ''
    ));
    return empty($pid) ? crm_url('plan_metas') : crm_url('plan&pid=' . $pid . '&tab=meta-tags');
}

/**
 * Handle meta update request.
 * @return The url to display on completion.
 */
function command_plan_meta_update() {
    $pmid = isset($_POST['pmid']) ? (int)$_POST['pmid'] : 0;
    // Verify permissions
    if (!user_access('plan_meta_edit')) {
        error_register('Permission denied: plan_meta_edit');
        return crm_url('plan_meta&pmid=' . $pmid);
    }
    if (empty($pmid)) {
        error_register('Meta-tag not found');
        return crm_url('plan_metas');
    }
    // Save meta data
    $values = array('pmid' => $pmid);
    foreach (array_keys(plan_meta_field_labels()) as $field) {
        $values[$field] = isset($_POST[$field]) ? $_POST[$field] : '';
    }
    plan_meta_save($values);
    return crm_url('plan_meta&pmid=' . $pmid . '&tab=edit');
}

/**
 * Handle meta delete request.
 * @return The url to display on completion.
 */
function command_plan_meta_delete() {
    $pmid = isset($_POST['pmid']) ? (int)$_POST['pmid'] : 0;
    // Verify permissions
    if (!user_access('plan_meta_delete')) {
        error_register('Permission denied: plan_meta_delete');
        return crm_url('plan_meta&pmid=' . $pmid);
    }
    $plan_meta = empty($pmid) ? array() : crm_get_one('plan_meta', array('pmid' => $pmid));
    if (empty($plan_meta)) {
        error_register('Meta-tag not found');
        return crm_url('plan_metas');
    }
    plan_meta_delete($plan_meta);
    return crm_url('plan&pid=' . (int)$plan_meta['pid'] . '&tab=meta-tags');
}

// Pages ///////////////////////////////////////////////////////////////////////

/**
 * @return An array of pages provided by this module.
 */
function plan_meta_page_list () {
    $pages = array();
    if (user_access('plan_meta_view')) {
        $pages[] = 'plan_metas';
    }
    return $pages;
}

/**
 * Page hook. Adds module content to a page before it is rendered.
 * @param &$page_data Reference to data about the page being rendered.
 * @param $page_name The name of the page being rendered.
 * @param $options The array of options passed to theme('page').
 */
function plan_meta_page (&$page_data, $page_name, $options) {
    switch ($page_name) {
        case 'plan':
            // Capture plan id
            $pid = isset($options['pid']) ? $options['pid'] : '';
            if (empty($pid) || !user_access('plan_meta_view') || !member_plan_data(array('pid' => $pid))) {
                return;
            }
            // Add meta-tags tab
            $plan_metas = theme('table', crm_get_table('plan_meta', array('pid' => $pid)));
            if (user_access('plan_meta_edit')) {
                $plan_metas .= theme('form', crm_get_form('plan_meta_add', $pid));
            }
            page_add_content_bottom($page_data, $plan_metas, 'Meta-Tags');
            break;
        case 'plan_metas':
            if (!user_access('plan_meta_view')) {
                return;
            }
            // Set page title
            page_set_title($page_data, 'Plan Meta-Tags');
            // Add view tab, with tags across the screen rather than down
            $plan_metas = theme('table', crm_get_table('plan_meta_cross', array('show_export' => true)));
            page_add_content_top($page_data, $plan_metas, 'View');
            break;
        case 'plan_meta':
            // Capture meta id
            $pmid = isset($options['pmid']) ? $options['pmid'] : '';
            if (empty($pmid) || !user_access('plan_meta_edit') || !crm_get_one('plan_meta', array('pmid' => $pmid))) {
                return;
            }
            // Set page title
            page_set_title($page_data, plan_meta_description($pmid));
            // Add edit tab
            page_add_content_top($page_data, theme('form', crm_get_form('plan_meta_edit', $pmid)), 'Edit');
            break;
    }
}
