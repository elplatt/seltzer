<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    table.inc.php - Member module - table structures
    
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
 * @param $opts Table options.
 * @param $column A member column that may be excluded.
 * @return true if the column should be shown.
 */
function member_table_shows ($opts, $column) {
    return !isset($opts['exclude']) || !is_array($opts['exclude']) || !in_array($column, $opts['exclude']);
}

/**
 * Return a table structure representing members.
 * @param $opts Options to pass to member_data().
 * @return The table structure.
 */
function member_table ($opts = array()) {
    // Ensure user is allowed to view members
    if (!user_access('member_view')) {
        return null;
    }
    if (!is_array($opts)) {
        $opts = array();
    }
    // Determine settings
    $export = !empty($opts['export']);
    // Get member data
    $members = member_data($opts);
    // Create table structure
    $table = array(
        'id' => ''
        , 'class' => ''
        , 'rows' => array()
    );
    // Add columns
    $table['columns'] = array();
    if (user_access('member_view')) {
        if ($export) {
            $table['columns'][] = array('title'=>'Contact ID','class'=>'');
            $table['columns'][] = array('title'=>'Last','class'=>'');
            $table['columns'][] = array('title'=>'First','class'=>'');
            $table['columns'][] = array('title'=>'Middle','class'=>'');
        } else {
            $table['columns'][] = array('title'=>'Name','class'=>'');
        }
        if (user_access('member_membership_view')) {
            $table['columns'][] = array('title'=>'Membership','class'=>'');
        }
        $table['columns'][] = array('title'=>'Role(s)','class'=>'');
        $table['columns'][] = array('title'=>'E-Mail','class'=>'');
        $table['columns'][] = array('title'=>'Phone','class'=>'');
        $table['columns'][] = array('title'=>'Created By','class'=>'');
        $table['columns'][] = array('title'=>'Created Date','class'=>'');
        $table['columns'][] = array('title'=>'Created Time','class'=>'');
        if (member_table_shows($opts, 'emergencyName')) {
            $table['columns'][] = array('title'=>'Emergency Contact','class'=>'');
        }
        if (member_table_shows($opts, 'emergencyPhone')) {
            $table['columns'][] = array('title'=>'Emergency Phone','class'=>'');
        }
        if (member_table_shows($opts, 'emergencyRelation')) {
            $table['columns'][] = array('title'=>'Emergency Relation','class'=>'');
        }
    }
    // Add ops column
    if (!$export && (user_access('member_edit') || user_access('member_delete'))) {
        $table['columns'][] = array('title'=>'Ops','class'=>'');
    }
    // Loop through member data
    foreach ($members as $member) {
        // Add user data
        $row = array();
        if ((user_access('member_view') && $member['contact']['cid'] == user_id()) || user_access('member_list')) {
            // Construct name
            $contact = $member['contact'];
            $name_link = theme('contact_name', $contact, true);
            // Construct membership info from the most recent membership
            $plan = '';
            if (!empty($member['membership'])) {
                $recentMembership = end($member['membership']);
                if (empty($recentMembership['end'])) {
                    $plan = $recentMembership['plan']['name'];
                }
            }
            // Construct role info
            $data = user_data(array('cid'=>$contact['cid']));
            $role = empty($data) ? '' : implode(", ", $data[0]['roles']);
            // Add cells
            if ($export) {
                $row[] = crm_escape($member['contact']['cid']);
                $row[] = crm_escape($member['contact']['lastName']);
                $row[] = crm_escape($member['contact']['firstName']);
                $row[] = crm_escape($member['contact']['middleName']);
            } else {
                $row[] = $name_link;
            }
            if (user_access('member_membership_view')) {
                $row[] = crm_escape($plan);
            }
            $row[] = crm_escape($role);
            $row[] = crm_escape($member['contact']['email']);
            $row[] = crm_escape($member['contact']['phone']);
            if (!($member['contact']['createdBy'] == "Self-Registration")) {
                $row[] = theme('contact_name', $member['contact']['createdBy'], true);
            } else {
                $row[] = crm_escape($member['contact']['createdBy']);
            }
            $row[] = crm_escape($member['contact']['createdDate']);
            $row[] = crm_escape($member['contact']['createdTime']);
            if (member_table_shows($opts, 'emergencyName')) {
                $row[] = crm_escape($member['member']['emergencyName']);
            }
            if (member_table_shows($opts, 'emergencyPhone')) {
                $row[] = crm_escape($member['member']['emergencyPhone']);
            }
            if (member_table_shows($opts, 'emergencyRelation')) {
                $row[] = crm_escape($member['member']['emergencyRelation']);
            }
            // Construct ops array
            $ops = array();
            // Add edit op
            if (user_access('member_edit')) {
                $ops[] = '<a href="' . crm_escape(crm_url('contact&cid=' . $member['cid'] . '&tab=edit')) . '">edit</a>';
            }
            // Add delete op
            if (user_access('member_delete')) {
                $ops[] = '<a href="' . crm_escape(crm_url('delete&type=contact&id=' . $member['cid'])) . '">delete</a>';
            }
            // Add ops row
            if (!$export && (user_access('member_edit') || user_access('member_delete'))) {
                $row[] = join(' ', $ops);
            }
            // Add row to table
            $table['rows'][] = $row;
        }
    }
    // Return table
    return $table;
}

/**
 * Return table structure for all active voting members.
 * @return The table structure.
 */
function member_voting_report_table () {
    // Ensure user is allowed to list members
    if (!user_access('member_list')) {
        return null;
    }
    // Get member data
    $members = member_data(array('filter'=>array('voting'=>true, 'active'=>true)));
    // Create table structure
    $table = array(
        'id' => ''
        , 'class' => 'member-voting-report'
        , 'rows' => array()
    );
    // Add columns
    $table['columns'] = array();
    $table['columns'][] = array('title'=>'Name','class'=>'name');
    $table['columns'][] = array('title'=>'Present','class'=>'check');
    $table['columns'][] = array('title'=>'A','class'=>'');
    $table['columns'][] = array('title'=>'B','class'=>'');
    $table['columns'][] = array('title'=>'C','class'=>'');
    $table['columns'][] = array('title'=>'D','class'=>'');
    $table['columns'][] = array('title'=>'E','class'=>'');
    // Loop through member data
    foreach ($members as $member) {
        // Add user data
        $row = array();
        $name = $member['contact']['lastName'] . ', ' . $member['contact']['firstName'];
        if (!empty($member['contact']['middleName'])) {
            $name .= ' ' . $member['contact']['middleName'];
        }
        $row[] = crm_escape($name);
        $row[] = ' ';
        $row[] = ' ';
        $row[] = ' ';
        $row[] = ' ';
        $row[] = ' ';
        $row[] = ' ';
        // Add row to table
        $table['rows'][] = $row;
    }
    // Return table
    return $table;
}

/**
 * Return a table structure representing membership plans.
 * @param $opts Options to pass to member_plan_data().
 * @return The table structure.
 */
function member_plan_table ($opts = array()) {
    // Ensure user is allowed to view membership plans
    if (!user_access('member_plan_view')) {
        return null;
    }
    // Get membership plan data
    $plans = member_plan_data(is_array($opts) ? $opts : array());
    // Create table structure
    $table = array(
        'id' => ''
        , 'class' => ''
        , 'rows' => array()
    );
    // Add columns
    $table['columns'] = array();
    $table['columns'][] = array('title'=>'Name','class'=>'');
    $table['columns'][] = array('title'=>'Price','class'=>'');
    $table['columns'][] = array('title'=>'Active','class'=>'');
    $table['columns'][] = array('title'=>'Voting','class'=>'');
    if (user_access('member_plan_edit')) {
        $table['columns'][] = array('title'=>'Ops','class'=>'');
    }
    // Loop through plan data
    foreach ($plans as $plan) {
        // Add plan data to table
        $row = array();
        $row[] = crm_escape($plan['name']);
        $row[] = crm_escape($plan['price']);
        $row[] = $plan['active'] ? 'Yes' : 'No';
        $row[] = $plan['voting'] ? 'Yes' : 'No';
        // Add ops row
        if (user_access('member_plan_edit')) {
            $ops = array();
            $ops[] = '<a href="' . crm_escape(crm_url('plan&pid=' . $plan['pid'] . '&tab=edit')) . '">edit</a>';
            $ops[] = '<a href="' . crm_escape(crm_url('delete&type=member_plan&id=' . $plan['pid'])) . '">delete</a>';
            $row[] = join(' ', $ops);
        }
        // Add row to table
        $table['rows'][] = $row;
    }
    // Return table
    return $table;
}

/**
 * Return a table structure representing a member's past and current memberships.
 * @param $opts Options to pass to member_membership_data().
 * @return The table structure.
 */
function member_membership_table ($opts = array()) {
    // Ensure user is allowed to view memberships
    if (!user_access('member_membership_view')) {
        return null;
    }
    if (!is_array($opts)) {
        $opts = array();
    }
    // Members see their own memberships; staff who list members see anyone's
    if (!user_access('member_list') && (empty($opts['cid']) || $opts['cid'] != user_id())) {
        return null;
    }
    // Get membership data
    $memberships = member_membership_data($opts);
    // Create table structure
    $table = array(
        'id' => ''
        , 'class' => ''
        , 'rows' => array()
    );
    // Add columns
    $table['columns'] = array();
    $table['columns'][] = array('title'=>'Start','class'=>'');
    $table['columns'][] = array('title'=>'End','class'=>'');
    $table['columns'][] = array('title'=>'Plan','class'=>'');
    $table['columns'][] = array('title'=>'Price','class'=>'');
    // Add ops column
    if (user_access('member_membership_edit')) {
        $table['columns'][] = array('title'=>'Ops','class'=>'');
    }
    // Loop through membership data
    foreach ($memberships as $membership) {
        // Add user data
        $row = array();
        $row[] = crm_escape($membership['start']);
        $row[] = crm_escape($membership['end']);
        $row[] = crm_escape($membership['plan']['name']);
        $row[] = crm_escape($membership['plan']['price']);
        // Add ops row
        if (user_access('member_membership_edit')) {
            $ops = array();
            $ops[] = '<a href="' . crm_escape(crm_url('membership&sid=' . $membership['sid'] . '&tab=edit')) . '">edit</a>';
            $ops[] = '<a href="' . crm_escape(crm_url('delete&type=member_membership&id=' . $membership['sid'])) . '">delete</a>';
            $row[] = join(' ', $ops);
        }
        // Add row to table
        $table['rows'][] = $row;
    }
    // Return table
    return $table;
}

/**
 * Return a table structure representing members' details.
 * @param $opts Options to pass to member_data().
 * @return The table structure.
 */
function member_details_table ($opts = array()) {
    // Ensure user is allowed to view members
    if (!user_access('member_view')) {
        return null;
    }
    if (!is_array($opts)) {
        $opts = array();
    }
    // Determine settings
    $export = !empty($opts['export']);
    // Get member data
    $members = member_data($opts);
    // Create table structure
    $table = array(
        'id' => ''
        , 'class' => ''
        , 'rows' => array()
    );
    // Add columns
    $table['columns'] = array();
    if (member_table_shows($opts, 'emergencyName')) {
        $table['columns'][] = array('title'=>'Emergency Contact','class'=>'');
    }
    if (member_table_shows($opts, 'emergencyPhone')) {
        $table['columns'][] = array('title'=>'Emergency Phone','class'=>'');
    }
    if (member_table_shows($opts, 'emergencyRelation')) {
        $table['columns'][] = array('title'=>'Emergency Relation','class'=>'');
    }
    $table['columns'][] = array('title'=>'Address 1','class'=>'');
    $table['columns'][] = array('title'=>'Address 2','class'=>'');
    $table['columns'][] = array('title'=>'Address 3','class'=>'');
    $table['columns'][] = array('title'=>'Town/City','class'=>'');
    $table['columns'][] = array('title'=>'Zip/Postal Code','class'=>'');
    // Add ops column
    if (!$export && user_access('member_edit')) {
        $table['columns'][] = array('title'=>'Ops','class'=>'');
    }
    // Loop through member data
    foreach ($members as $member) {
        // Only staff who list members, or the member themselves
        if (!user_access('member_list') && $member['cid'] != user_id()) {
            continue;
        }
        // Add user data
        $row = array();
        if (member_table_shows($opts, 'emergencyName')) {
            $row[] = crm_escape($member['member']['emergencyName']);
        }
        if (member_table_shows($opts, 'emergencyPhone')) {
            $row[] = crm_escape($member['member']['emergencyPhone']);
        }
        if (member_table_shows($opts, 'emergencyRelation')) {
            $row[] = crm_escape($member['member']['emergencyRelation']);
        }
        $row[] = crm_escape($member['member']['address1']);
        $row[] = crm_escape($member['member']['address2']);
        $row[] = crm_escape($member['member']['address3']);
        $row[] = crm_escape($member['member']['town_city']);
        $row[] = crm_escape($member['member']['zipcode']);
        // Add ops row
        if (!$export && user_access('member_edit')) {
            $row[] = '<a href="' . crm_escape(crm_url('contact&cid=' . $member['cid'] . '&tab=edit')) . '">edit</a>';
        }
        // Add row to table
        $table['rows'][] = $row;
    }
    // Return table
    return $table;
}
