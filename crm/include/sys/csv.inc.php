<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    
    This file is part of the Seltzer CRM Project
    csv.inc.php - Parses comma-separated variable files
    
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
 * Normalize line endings.  Converts all line endings to UNIX (\n) style.
 * @param $content
 * @return The $content string will all line endings converted to "\n".
 */
function csv_normalize ($content) {
    $content = csv_to_utf8($content);
    $content = remove_utf8_bom($content);
    $content = str_replace("\r\n", "\n", $content);
    $content = str_replace("\r", "\n", $content);
    return $content;
}

/**
 * Convert csv content that is not valid UTF-8 from Windows-1252, the encoding
 * Excel uses for "CSV (Comma delimited)" files on Windows.
 * @param $content
 * @return The content as UTF-8.
 */
function csv_to_utf8 ($content) {
    $content = (string)$content;
    if (preg_match('//u', $content)) {
        return $content;
    }
    if (function_exists('mb_convert_encoding')) {
        return mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
    if (function_exists('iconv')) {
        $converted = iconv('Windows-1252', 'UTF-8//IGNORE', $content);
        if ($converted !== false) {
            return $converted;
        }
    }
    return $content;
}

//Removes UTF8 Byte order mark
function remove_utf8_bom($text) {
    $bom = pack('H*','EFBBBF');
    $text = preg_replace("/^$bom/", '', $text);
    return $text;
}

/**
 * Converts csv data into a data structure.  The returned value is an array
 * with each element representing a row of the csv.  Each element is an array
 * with column names as keys and fields as values.
 * @param $csv_data The data.
 * @param $row_terminate The character represening a new row.
 * @param $field_terminate The character representing the end of a field.
 * @param $field_quote The character used to quote fields.
 * @param $field_escape The character used to escape special characters in the field content.
 * @return The data structure corresponding to the csv data.
 */
function csv_parse ($content, $row_terminate = "\n", $field_terminate = ",", $field_quote = '"', $field_escape = "\\") {
    $content = trim(csv_normalize($content)) . "\n";
    $result = array();
    $header = array();
    $row = array();
    $field = '';
    $is_quoted = false;
    $in_body = false;
    $field_index = 0;
    $index = 0;
    $length = strlen($content);
    while ($index < $length) {
        $char = $content[$index];
        if ($char == $field_escape) {
            // Escaped character
            $index++;
            $field .= $content[$index];
        } else if ($char == $field_quote) {
            if ($is_quoted) {
                // We've reached the end of a quoted field
                $is_quoted = false;
                while ($index < $length) {
                    if ($index == $length - 1) {
                        // End of content
                        $index++;
                        break;
                    }
                    $char = $content[$index + 1];
                    if ($char == $field_terminate) {
                        break;
                    }
                    if ($char == $row_terminate) {
                        break;
                    }
                    $index++;
                }
            } else {
                if (empty($field)) {
                    // We're starting a quoted field
                    $is_quoted = true;
                }
            }
        } else if ($char == $field_terminate && !$is_quoted) {
            // End field or header
            if ($in_body) {
                // Body
                $row[$header[$field_index]] = $field;
            } else {
                // Header
                $header[] = $field;
            }
            $field = '';
            $is_quoted = false;
            $field_index++;
        } else if (($char == $row_terminate && !$is_quoted) || $index === $length - 1) {
            // End field or header
            if ($in_body) {
                // Body
                $row[$header[$field_index]] = $field;
            } else {
                // Header
                $header[] = $field;
            }
            $field = '';
            $is_quoted = false;
            // End row
            $field_index = 0;
            if ($in_body) {
                $result[] = $row;
            }
            $in_body = true;
            $row = array();
        } else {
            // Add character to current field, but skip whitespace at
            // the beginning
            if (preg_match('/\S/', $char) || !empty($field)) {
                $field .= $char;
            }
        }
        $index++;
    }
    return $result;
}
