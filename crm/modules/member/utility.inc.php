<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    utility.inc.php - Member module - utility functions
    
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
 * Generate description for a membership plan.
 * @param $sid The sid of the membership.
 * @return The description string, escaped for html.
 */
function member_membership_description ($sid) {
    // Get membership data
    $data = member_membership_data(array('sid'=>$sid));
    if (empty($data)) {
        return '';
    }
    $membership = $data[0];
    // Construct description
    $description = 'Membership: ';
    $description .= theme_contact_name($membership['cid']);
    $description .= ' - Plan: ' . crm_escape($membership['plan']['name']);
    $description .= ' : Starting ' . crm_escape($membership['start']);
    return $description;
}

/**
 * @param $date A date string.
 * @return true if $date is a real date in the format YYYY-MM-DD.
 */
function member_date_valid ($date) {
    $date = (string)$date;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    list($year, $month, $day) = array_map('intval', explode('-', $date));
    return checkdate($month, $day, $year);
}
