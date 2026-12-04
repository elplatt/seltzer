<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    data.inc.php - Core data functionality
    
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
 * Get an array of data structures from the database, and allow all modules
 * to extend them.  This function will call hook_data() to get the data and
 * hook_data_alter() to allow modules to alter the data.
 * @param $type The type of data.
 * @param $opts An associative array of options.
 * @return An array of data structures.
 */
function crm_get_data ($type, $opts = array()) {
    // Get the base data
    $hook = "{$type}_data";
    if (!function_exists($hook)) {
        error_register('No such data type: ' . $type);
        die();
    }
    $data = call_user_func($hook, $opts);
    if (!empty($data)) {
        // Let other modules extend the data
        foreach (module_list() as $module) {
            // Make sure module is really installed
            $rev_hook = "{$module}_revision";
            $hook = "{$module}_data_alter";
            if (function_exists($hook)) {
                if (module_get_schema_revision($module) != call_user_func($rev_hook)) {
                    error_register("Database schema needs to be upgraded for module $module.");
                    continue;
                }
                $data = call_user_func($hook, $type, $data, $opts);
                // Make sure the hook actually returned data
                if (is_null($data)) {
                    error_register('Hook returned null: ' . $hook);
                }
            }
        }
    }
    return $data;
}

/**
 * Get a single data structure from the database, and allow all modules
 * to extend it.  This function will call hook_data() to get the data and
 * hook_data_alter() to allow modules to alter the data.
 * @param $type The type of data.
 * @param $opts An associative array of options.
 * @return An array of data structures.
 */
function crm_get_one ($type, $opts = array()) {
    $opts['limit'] = 1;
    $data = crm_get_data ($type, $opts);
    if (count($data) > 0) {
        return $data[0];
    }
    return array();
}

/**
 * Take an indexed array of data structures and create an associative array.
 * @param $data The list of data structures.
 * @param $key The key of the data strucutre to use as a key for the array.
 * @return The associative array.
 */
function crm_map ($data, $key) {
    $map = array();
    foreach ($data as $row) {
        $map[$row[$key]] = $row;
    }
    return $map;
}

/**
 * Prepare and execute a parameterised SQL statement.
 * Each ? placeholder in $sql is bound to the matching element of $params.
 * PHP null binds as SQL NULL; integers and floats keep their type and
 * everything else is bound as a string.
 * @param $sql The SQL statement.
 * @param $params The values to bind.
 * @return The executed mysqli_stmt.
 */
function crm_db_run ($sql, $params = array()) {
    global $db_connect;
    $stmt = mysqli_prepare($db_connect, $sql);
    if (!$stmt) crm_error(mysqli_error($db_connect));
    $params = array_values($params);
    if (!empty($params)) {
        $types = '';
        foreach ($params as $param) {
            if (is_int($param)) {
                $types .= 'i';
            } else if (is_float($param)) {
                $types .= 'd';
            } else {
                $types .= 's';
            }
        }
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    if (!mysqli_stmt_execute($stmt)) crm_error(mysqli_stmt_error($stmt));
    return $stmt;
}

/**
 * Run a parameterised SELECT statement.
 * @param $sql The SQL statement.
 * @param $params The values to bind.
 * @return An array of associative arrays, one per row.
 */
function crm_db_select ($sql, $params = array()) {
    $stmt = crm_db_run($sql, $params);
    $res = mysqli_stmt_get_result($stmt);
    $rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : array();
    mysqli_stmt_close($stmt);
    return $rows;
}

/**
 * Run a parameterised INSERT, UPDATE or DELETE statement.
 * @param $sql The SQL statement.
 * @param $params The values to bind.
 * @return The number of affected rows.
 */
function crm_db_execute ($sql, $params = array()) {
    $stmt = crm_db_run($sql, $params);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);
    return $affected;
}

/**
 * @return The AUTO_INCREMENT id generated by the last INSERT.
 */
function crm_db_insert_id () {
    global $db_connect;
    return mysqli_insert_id($db_connect);
}
