<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    data.inc.php - Member module - database to object mapping
    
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
 * Return data for one or more members.
 * @param $opts An associative array of options, possible keys are:
 *   'cid' If specified, return a member (or members if array) with the given id,
 *   'filter' An array mapping filter names to filter values
 * @return An array with each element representing a member.
 */
function member_data ($opts = array()) {
    // An empty list of cids matches no members
    if (isset($opts['cid']) && is_array($opts['cid']) && empty($opts['cid'])) {
        return array();
    }
    // Query database
    $params = array();
    $sql = "
        SELECT
        `member`.`cid`, `firstName`, `middleName`, `lastName`, `email`, `phone`, `createdBy`, `createdDate`, `createdTime`,
        `emergencyName`, `emergencyPhone`, `emergencyRelation`,
        `address1`, `address2`, `address3`, `town_city`, `zipcode`,
        `username`
        FROM `member`
        LEFT JOIN `contact` ON `member`.`cid`=`contact`.`cid`
        LEFT JOIN `user` ON `member`.`cid`=`user`.`cid`
        WHERE 1
    ";
    if (isset($opts['cid']) and !empty($opts['cid'])) {
        if (is_array($opts['cid'])) {
            $sql .= "
                AND `member`.`cid` IN (" . implode(',', array_fill(0, count($opts['cid']), '?')) . ")
            ";
            foreach ($opts['cid'] as $cid) {
                $params[] = (string)$cid;
            }
        } else {
            $sql .= "
                AND `member`.`cid`=?
            ";
            $params[] = (string)$opts['cid'];
        }
    }
    if (isset($opts['filter']) && is_array($opts['filter'])) {
        $filter = $opts['filter'];
        // A current membership has started and not ended; past and
        // future-dated memberships don't count
        $current_membership = "
            SELECT 1 FROM `membership`
            LEFT JOIN `plan` ON `plan`.`pid`=`membership`.`pid`
            WHERE `membership`.`cid`=`member`.`cid`
            AND `membership`.`start` <= CURDATE()
            AND (`membership`.`end` IS null OR `membership`.`end` >= CURDATE())
        ";
        if (isset($filter['active'])) {
            // Active: has a current membership. Inactive: has none
            if ($filter['active']) {
                $sql .= "
                    AND EXISTS ($current_membership)
                ";
            } else {
                $sql .= "
                    AND NOT EXISTS ($current_membership)
                ";
            }
        }
        if (isset($filter['voting'])) {
            // Voting: has a current membership on a voting plan
            $sql .= "
                AND EXISTS ($current_membership AND `plan`.`voting` <> 0)
            ";
        }
    }
    $sql .= "
        GROUP BY `member`.`cid`
    ";
    $sql .= "
        ORDER BY `lastName`, `firstName`, `middleName` ASC
    ";
    // Store data
    $members = array();
    $index_by_cid = array();
    foreach (crm_db_select($sql, $params) as $row) {
        $member = array(
            'cid' => $row['cid']
            , 'contact' => array(
                'cid' => $row['cid']
                , 'firstName' => $row['firstName']
                , 'middleName' => $row['middleName']
                , 'lastName' => $row['lastName']
                , 'email' => $row['email']
                , 'phone' => $row['phone']
                , 'createdBy' => $row['createdBy']
                , 'createdDate' => $row['createdDate']
                , 'createdTime' => $row['createdTime']
            )
            , 'user' => array(
                'cid' => $row['cid']
                , 'username' => $row['username']
            )
            , 'member' => array(
                'emergencyName' => $row['emergencyName']
                , 'emergencyPhone' => $row['emergencyPhone']
                , 'emergencyRelation' => $row['emergencyRelation']
                , 'address1' => $row['address1']
                , 'address2' => $row['address2']
                , 'address3' => $row['address3']
                , 'town_city' => $row['town_city']
                , 'zipcode' => $row['zipcode']
            )
            , 'membership' => array()
        );
        $index_by_cid[$row['cid']] = count($members);
        $members[] = $member;
    }
    if (empty($members)) {
        return $members;
    }
    // Add the memberships of every member found, oldest first
    $cids = array_map('strval', array_keys($index_by_cid));
    $sql = "
        SELECT
        `membership`.`sid`, `membership`.`cid`, `membership`.`start`, `membership`.`end`,
        `plan`.`pid`, `plan`.`name`, `plan`.`price`, `plan`.`active`, `plan`.`voting`
        FROM `membership`
        INNER JOIN `plan` ON `plan`.`pid` = `membership`.`pid`
        WHERE `membership`.`cid` IN (" . implode(',', array_fill(0, count($cids), '?')) . ")
        ORDER BY `membership`.`start` ASC, `membership`.`sid` ASC
    ";
    foreach (crm_db_select($sql, $cids) as $row) {
        $members[$index_by_cid[$row['cid']]]['membership'][] = array(
            'sid' => $row['sid']
            , 'cid' => $row['cid']
            , 'pid' => $row['pid']
            , 'start' => $row['start']
            , 'end' => $row['end']
            , 'plan' => array(
                'pid' => $row['pid']
                , 'name' => $row['name']
                , 'price' => $row['price']
                , 'active' => $row['active']
                , 'voting' => $row['voting']
            )
        );
    }
    // Return data
    return $members;
}

/**
 * Implementation of hook_data_alter().
 * @param $type The type of the data being altered.
 * @param $data An array of structures of the given $type.
 * @param $opts An associative array of options.
 * @return An array of modified structures.
 */
function member_data_alter ($type, $data = array(), $opts = array()) {
    switch ($type) {
        case 'contact':
            // Get cids of all contacts passed into $data
            $cids = array();
            foreach ($data as $contact) {
                $cids[] = $contact['cid'];
            }
            // Add the cids to the options
            $member_opts = $opts;
            $member_opts['cid'] = $cids;
            // Get an array of member structures for each cid
            $member_data = crm_get_data('member', $member_opts);
            // Create a map from cid to member structure
            $cid_to_member = array();
            foreach ($member_data as $member) {
                $cid_to_member[$member['cid']] = $member;
            }
            // Add member structures to the contact structures
            foreach ($data as $i => $contact) {
                if (array_key_exists($contact['cid'], $cid_to_member)) {
                    $member = $cid_to_member[$contact['cid']];
                    $data[$i]['member'] = $member;
                }
            }
            break;
    }
    return $data;
}

/**
 * Update member data when a contact is updated.
 * @param $contact The contact data array.
 * @param $op The operation being performed.
 */
function member_contact_api ($contact, $op) {
    // Check whether the contact is a member
    if (!isset($contact['member'])) {
        return $contact;
    }
    switch ($op) {
        case 'create':
            // Add member
            $values = array();
            foreach (member_detail_fields() as $field) {
                $values[$field] = isset($contact['member'][$field]) ? trim((string)$contact['member'][$field]) : '';
            }
            crm_db_execute("
                INSERT INTO `member`
                (`cid`, `" . implode('`, `', array_keys($values)) . "`)
                VALUES
                (?" . str_repeat(', ?', count($values)) . ")
            ", array_merge(array((string)$contact['cid']), array_values($values)));
            $contact['member']['cid'] = $contact['cid'];
            // Save memberships; a membership without a plan is skipped
            if (isset($contact['member']['membership']) && is_array($contact['member']['membership'])) {
                foreach ($contact['member']['membership'] as $i => $membership) {
                    if (empty($membership['pid'])) {
                        unset($contact['member']['membership'][$i]);
                        continue;
                    }
                    $membership['cid'] = $contact['cid'];
                    $saved = member_membership_save($membership);
                    if ($saved) {
                        $contact['member']['membership'][$i] = $saved;
                    } else {
                        unset($contact['member']['membership'][$i]);
                    }
                }
            }
            // Add role entry
            $rows = crm_db_select("
                SELECT `rid`
                FROM `role`
                WHERE `name`='member'
            ");
            if (!empty($rows)) {
                crm_db_execute("
                    INSERT IGNORE INTO `user_role`
                    (`cid`, `rid`)
                    VALUES
                    (?, ?)
                ", array((string)$contact['cid'], (string)$rows[0]['rid']));
            }
            break;
        case 'update':
            // Member details are saved with member_save()
            break;
        case 'delete':
            member_delete($contact['cid']);
            break;
    }
    return $contact;
}

/**
 * @return The member details columns a member or staff member may edit.
 */
function member_detail_fields () {
    return array_keys(member_detail_lengths());
}

/**
 * @return An array mapping member details columns to their maximum length.
 */
function member_detail_lengths () {
    return array(
        'emergencyName' => 255
        , 'emergencyPhone' => 16
        , 'emergencyRelation' => 255
        , 'address1' => 255
        , 'address2' => 255
        , 'address3' => 255
        , 'town_city' => 255
        , 'zipcode' => 255
    );
}

/**
 * Check member detail values against the member table.
 * @param $member An array of member detail columns to values.
 * @return true if every value fits; otherwise registers an error and returns false.
 */
function member_check_details ($member) {
    foreach (member_detail_lengths() as $field => $length) {
        if (isset($member[$field]) && strlen(trim((string)$member[$field])) > $length) {
            if ($length == 255) {
                error_register('Member details not saved: each field must be 255 characters or fewer');
            } else {
                error_register("Member details not saved: $field must be $length characters or fewer");
            }
            return false;
        }
    }
    return true;
}

/**
 * Save a member's details. Only the detail columns present in $member
 * are changed.
 * @param $member An array with 'cid' and member detail columns.
 * @return The member's details as now stored, or null on failure.
 */
function member_save ($member) {
    if (empty($member['cid']) || !member_data(array('cid' => $member['cid']))) {
        error_register('Member not found');
        return null;
    }
    if (!member_check_details($member)) {
        return null;
    }
    $values = array();
    foreach (member_detail_fields() as $field) {
        if (array_key_exists($field, $member)) {
            $values[$field] = trim((string)$member[$field]);
        }
    }
    if (!empty($values)) {
        $clauses = array();
        foreach (array_keys($values) as $col) {
            $clauses[] = "`$col`=?";
        }
        $params = array_values($values);
        $params[] = (string)$member['cid'];
        crm_db_execute("
            UPDATE `member`
            SET " . implode(', ', $clauses) . "
            WHERE `cid`=?
        ", $params);
    }
    $saved = member_data(array('cid' => $member['cid']));
    return $saved[0]['member'];
}

/**
 * Delete member and membership data for a contact.
 * @param $cid - The contact id.
 */
function member_delete ($cid) {
    $name = theme('contact_name', $cid);
    crm_db_execute("
        DELETE FROM `member`
        WHERE `cid`=?
    ", array((string)$cid));
    crm_db_execute("
        DELETE FROM `membership`
        WHERE `cid`=?
    ", array((string)$cid));
    message_register("Deleted membership info for: " . $name);
}

/**
 * Return data for one or more membership plans.
 * @param $opts An associative array of options, possible keys are:
 *   'pid' If specified, returns a single plan with the matching id,
 *   'filter' An array mapping filter names to filter values
 * @return An array with each element representing a membership plan.
 */
function member_plan_data ($opts = array()) {
    $params = array();
    // Construct query for plans
    $sql = "
        SELECT `pid`, `name`, `price`, `active`, `voting`
        FROM `plan`
        WHERE 1
    ";
    if (isset($opts['filter']) && is_array($opts['filter'])) {
        foreach ($opts['filter'] as $name => $param) {
            switch ($name) {
                case 'active':
                    if ($param) {
                        $sql .= "
                            AND `plan`.`active` <> 0
                        ";
                    } else {
                        $sql .= "
                            AND `plan`.`active` = 0
                        ";
                    }
                    break;
            }
        }
    }
    if (!empty($opts['pid'])) {
        $sql .= "
            AND `plan`.`pid`=?
        ";
        $params[] = (string)$opts['pid'];
    }
    $sql .= "
        ORDER BY `plan`.`name` ASC
    ";
    return crm_db_select($sql, $params);
}

/**
 * Generates an associative array mapping membership plan pids to
 * strings describing those membership plans.
 * @param $opts Options to be passed to member_plan_data().
 * @return The associative array of membership plan descriptions, escaped
 *   for use as select options.
 */
function member_plan_options ($opts = array()) {
    // Get plan data
    $plans = member_plan_data(is_array($opts) ? $opts : array());
    // Add option for each member plan
    $options = array();
    foreach ($plans as $plan) {
        $options[$plan['pid']] = crm_escape("{$plan['name']} - {$plan['price']}");
    }
    return $options;
}

/**
 * Check a membership plan's values against the plan table.
 * @param $plan The plan data structure.
 * @return true if the plan can be saved; otherwise registers an error and
 *   returns false.
 */
function member_plan_check ($plan) {
    if (!isset($plan['name']) || trim((string)$plan['name']) === '') {
        error_register('Plan name is required');
        return false;
    }
    if (strlen(trim((string)$plan['name'])) > 255) {
        error_register('Plan name must be 255 characters or fewer');
        return false;
    }
    if (isset($plan['price']) && strlen(trim((string)$plan['price'])) > 6) {
        error_register('Plan price must be 6 characters or fewer');
        return false;
    }
    return true;
}

/**
 * Saves or updates a membership plan. A plan with the pid of an existing
 * plan updates it; any other plan is added.
 * @param $plan The plan data structure.
 * @return The plan data structure with its pid, or null on failure.
 */
function member_plan_save ($plan) {
    if (!member_plan_check($plan)) {
        return null;
    }
    $values = array(
        'name' => trim((string)$plan['name'])
        , 'price' => isset($plan['price']) ? trim((string)$plan['price']) : ''
        , 'voting' => empty($plan['voting']) ? '0' : '1'
        , 'active' => empty($plan['active']) ? '0' : '1'
    );
    $exists = !empty($plan['pid']) && member_plan_data(array('pid' => $plan['pid']));
    if ($exists) {
        // Update
        $clauses = array();
        foreach (array_keys($values) as $col) {
            $clauses[] = "`$col`=?";
        }
        $params = array_values($values);
        $params[] = (string)$plan['pid'];
        crm_db_execute("
            UPDATE `plan`
            SET " . implode(', ', $clauses) . "
            WHERE `pid`=?
        ", $params);
        $plan = array_merge($plan, $values);
        $plan = module_invoke_api('member_plan', $plan, 'update');
    } else {
        // Insert, keeping a pid given for a plan that does not exist yet
        if (!empty($plan['pid'])) {
            $values = array('pid' => (string)$plan['pid']) + $values;
        }
        crm_db_execute("
            INSERT INTO `plan`
            (`" . implode('`, `', array_keys($values)) . "`)
            VALUES
            (?" . str_repeat(', ?', count($values) - 1) . ")
        ", array_values($values));
        $plan = array_merge($plan, $values);
        $plan['pid'] = crm_db_insert_id();
        $plan = module_invoke_api('member_plan', $plan, 'create');
    }
    return $plan;
}

/**
 * Deletes a membership plan
 * @param $pid The pid of the plan.
 */
function member_plan_delete ($pid) {
    $plan = crm_get_one('member_plan', array('pid'=>$pid));
    if (empty($plan)) {
        error_register('Plan not found');
        return;
    }
    $description = theme('member_plan_description', $pid);
    $plan = module_invoke_api('member_plan', $plan, 'delete');
    crm_db_execute("
        DELETE FROM `plan`
        WHERE `pid`=?
    ", array((string)$pid));
    message_register("Deleted plan: " . $description);
}

/**
 * Return data for one or more memberships.
 * @param $opts An associative array of options, possible keys are:
 *   'cid' If specified, returns memberships for the member with the cid,
 *   'sid' If specified, returns the membership with the sid,
 *   'filter' An array mapping filter names to filter values
 * @return An array with each element representing a membership.
 */
function member_membership_data ($opts = array()) {
    $params = array();
    // Query database
    $sql = "
        SELECT
        `membership`.`sid`, `membership`.`cid`, `membership`.`start`, `membership`.`end`,
        `plan`.`pid`, `plan`.`name`, `plan`.`price`, `plan`.`active`, `plan`.`voting`
        FROM `membership`
        INNER JOIN `plan`
        ON `membership`.`pid` = `plan`.`pid`
        WHERE 1
    ";
    // Add member id
    if (!empty($opts['cid'])) {
        $sql .= "
            AND `membership`.`cid`=?
        ";
        $params[] = (string)$opts['cid'];
    }
    // Add membership id
    if (!empty($opts['sid'])) {
        $sql .= "
            AND `membership`.`sid`=?
        ";
        $params[] = (string)$opts['sid'];
    }
    // Add filters
    if (isset($opts['filter']) && is_array($opts['filter'])) {
        foreach ($opts['filter'] as $name => $param) {
            switch ($name) {
                case 'active':
                    if ($param) {
                        $sql .= "
                            AND (`end` IS null OR `end` >= ?)
                        ";
                        $params[] = date('Y-m-d');
                    } else {
                        $sql .= "
                            AND (`end` IS NOT null)
                        ";
                    }
                    break;
                case 'starts_after':
                    $sql .= "
                        AND (`start` > ?)
                    ";
                    $params[] = (string)$param;
                    break;
                case 'ends_after':
                    $sql .= "
                        AND (`end` IS null OR `end` > ?)
                    ";
                    $params[] = (string)$param;
                    break;
                default:
                    break;
            }
        }
    }
    $sql .= "
        ORDER BY `start` DESC
    ";
    // Store data
    $memberships = array();
    foreach (crm_db_select($sql, $params) as $row) {
        $memberships[] = array(
            'cid' => $row['cid']
            , 'sid' => $row['sid']
            , 'pid' => $row['pid']
            , 'start' => $row['start']
            , 'end' => $row['end']
            , 'plan' => array(
                'pid' => $row['pid']
                , 'name' => $row['name']
                , 'price' => $row['price']
                , 'active' => $row['active']
                , 'voting' => $row['voting']
            )
        );
    }
    // Return data
    return $memberships;
}

/**
 * Save a membership. A membership represents a specific member's plan at
 * for a specific time period.
 * @param $membership The membership data structure; a start date of today is
 *   used when none is given.
 * @return $membership The saved membership, or null on failure.
 */
function member_membership_save ($membership) {
    $cid = isset($membership['cid']) ? (string)$membership['cid'] : '';
    $pid = isset($membership['pid']) ? (string)$membership['pid'] : '';
    $start = isset($membership['start']) ? trim((string)$membership['start']) : '';
    $end = isset($membership['end']) ? trim((string)$membership['end']) : '';
    if ($start === '') {
        $start = date('Y-m-d');
    }
    if (!member_exists($cid)) {
        error_register('Membership not saved: member not found');
        return null;
    }
    if (empty($pid) || !member_plan_data(array('pid' => $pid))) {
        error_register('Membership not saved: plan not found');
        return null;
    }
    if (!member_date_valid($start)) {
        error_register('Membership not saved: start date must be in the format YYYY-MM-DD');
        return null;
    }
    if ($end !== '' && !member_date_valid($end)) {
        error_register('Membership not saved: end date must be in the format YYYY-MM-DD');
        return null;
    }
    if ($end !== '' && $end < $start) {
        error_register('Membership not saved: end date must not be before the start date');
        return null;
    }
    $membership['cid'] = $cid;
    $membership['pid'] = $pid;
    $membership['start'] = $start;
    $membership['end'] = ($end === '') ? null : $end;
    if (!empty($membership['sid'])) {
        // Update
        $existing = member_membership_data(array('sid' => $membership['sid']));
        if (empty($existing)) {
            error_register('Membership not found');
            return null;
        }
        crm_db_execute("
            UPDATE `membership`
            SET `cid`=?, `pid`=?, `start`=?, `end`=?
            WHERE `sid`=?
        ", array($cid, $pid, $start, $membership['end'], (string)$membership['sid']));
        $membership = module_invoke_api('member_membership', $membership, 'update');
    } else {
        // Insert
        unset($membership['sid']);
        crm_db_execute("
            INSERT INTO `membership`
            (`cid`, `pid`, `start`, `end`)
            VALUES
            (?, ?, ?, ?)
        ", array($cid, $pid, $start, $membership['end']));
        $membership['sid'] = crm_db_insert_id();
        $membership = module_invoke_api('member_membership', $membership, 'add');
    }
    return $membership;
}

/**
 * Deletes a membership
 * @param $sid The sid of the membership.
 */
function member_membership_delete ($sid) {
    $membership = crm_get_one('member_membership', array('sid'=>$sid));
    if (empty($membership)) {
        error_register('Membership not found');
        return;
    }
    $membership = module_invoke_api('member_membership', $membership, 'delete');
    crm_db_execute("
        DELETE FROM `membership`
        WHERE `sid`=?
    ", array((string)$sid));
    message_register("Deleted membership");
}

// Autocomplete functions //////////////////////////////////////////////////////

/**
 * Return a list of members matching a text fragment.
 * @param $fragment
 */
function member_name_autocomplete ($fragment) {
    $data = array();
    if (!user_access('member_list') || strlen(trim((string)$fragment)) < 2) {
        return $data;
    }
    // Match names in the contact module, then keep only members
    $cids = array();
    foreach (crm_get_data('contact', array('filter'=>array('nameLike'=>$fragment))) as $contact) {
        $cids[] = $contact['cid'];
    }
    if (empty($cids)) {
        return $data;
    }
    foreach (member_data(array('cid'=>$cids)) as $member) {
        $data[] = array(
            'value' => $member['cid']
            , 'label' => contact_plain_name($member['contact'])
        );
    }
    return $data;
}

/**
 * @param $cid A contact id.
 * @return true if the contact has a member record.
 */
function member_exists ($cid) {
    if (empty($cid)) {
        return false;
    }
    $rows = crm_db_select("
        SELECT `cid`
        FROM `member`
        WHERE `cid`=?
    ", array((string)$cid));
    return !empty($rows);
}
