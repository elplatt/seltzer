<?php

/*
    Copyright 2009-2026 Edward L. Platt <ed@elplatt.com>
    Copyright 2013-2026 Matt J. Oehrlein <matt.oehrlein@gmail.com>
    
    This file is part of the Seltzer CRM Project
    profile_picture.inc.php - Defines contact entity
    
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
function profile_picture_revision () {
    return 3;
}

// Installation functions //////////////////////////////////////////////////////

/**
 * Install or upgrade this module.
 * @param $old_revision The last installed revision of this module, or 0 if the
 *   module has never been installed.
 */
function profile_picture_install ($old_revision = 0) {
    global $db_connect;
    if ($old_revision < 1) {
        // There is nothing to install. Do nothing
    }
    if ($old_revision < 2) {
        // Create a table to associate pictures with a CID
        $sql = "
            CREATE TABLE IF NOT EXISTS `profile_picture` (
                `cid` mediumint(8) unsigned NOT NULL
                , `filename` varchar(255) NOT NULL
                , PRIMARY KEY (`cid`)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8 AUTO_INCREMENT=1 ;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
        // Create folder directory if it does not exist to store uploaded profile pictures in.
        if (!file_exists('./files/profile_picture')) {
            if (!mkdir('./files/profile_picture/', 0775, true)) {
                error_register('Failed to create folder. Please check folder permissions.');
            }
        }
    }
    if ($old_revision < 3) {
        $sql = "
            ALTER TABLE `profile_picture` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4;
        ";
        $res = mysqli_query($db_connect, $sql);
        if (!$res) crm_error(mysqli_error($db_connect));
    }
}

// Pages ///////////////////////////////////////////////////////////////////////

/**
 * @return An array of pages provided by this module.
 */
function profile_picture_page_list () {
    $pages = array();
    return $pages;
}

/**
 * Page hook. Adds profile_picture module content to a page before it is rendered.
 * @param &$page_data Reference to data about the page being rendered.
 * @param $page_name The name of the page being rendered.
 */
function profile_picture_page (&$page_data, $page_name, $options = array()) {
    switch ($page_name) {
        case 'contact':
            // Capture contact id
            $cid = isset($options['cid']) ? $options['cid'] : '';
            if (empty($cid)) {
                return;
            }
            $contact_data = crm_get_data('contact', array('cid'=>$cid));
            if (empty($contact_data)) {
                return;
            }
            $contact = $contact_data[0];
            // Add view tab
            $view_content = '';
            if (user_access('contact_view')) {
                $view_content .= '<h3>Profile Picture</h3>';
                $opts = array(
                    'cid' => $cid
                    , 'ops' => false
                );
                $view_content .= theme('profile_picture', $contact);
            }
            //only allow users to upload photos for their OWN profile!
            // OR if they have contact_edit permission.
            if ($cid == user_id() || user_access('contact_edit')) {
                $view_content .= theme('form', crm_get_form('profile_picture_upload',  $cid));
            }
            if (!empty($view_content)) {
                page_add_content_top($page_data, $view_content, 'View');
            }
            break;
    }
}

/**
 * @return a profile picture upload form structure.
 */
function profile_picture_upload_form ($cid) {
    return array(
        'type' => 'form'
        , 'method' => 'post'
        , 'enctype' => 'multipart/form-data'
        , 'command' => 'profile_picture_upload'
        , 'hidden' => array(
            'cid' => $cid
        )
        , 'fields' => array(
            array(
                'type' => 'fieldset'
                , 'label' => 'Upload Picture'
                , 'fields' => array(
                    array(
                        'type' => 'message'
                        , 'value' => 'Use this form to upload a different profile picture'
                    )
                    , array(
                        'type' => 'file'
                        , 'label' => 'Picture'
                        , 'name' => 'profile-picture-file'
                    )
                    , array(
                        'type' => 'submit'
                        , 'value' => 'Upload'
                    )
                )
            )
        )
    );
}

/**
 * Handle profile picture upload request. The image is checked by reading it,
 * not by its name or the browser's description, and stored as
 * files/profile_picture/<cid>-<hash>.<ext> so no two contacts share a file.
 * @return The url to display on completion.
 */
function command_profile_picture_upload () {
    $cid = isset($_POST['cid']) ? (int)$_POST['cid'] : 0;
    $back = crm_url('contact&cid=' . $cid);
    // Same rule as the upload form: your own picture, or contact_edit
    if (!user_id() || ($cid != user_id() && !user_access('contact_edit'))) {
        error_register('Permission denied: contact_edit');
        return $back;
    }
    if (empty($cid) || !array_key_exists('profile-picture-file', $_FILES) || !is_uploaded_file($_FILES['profile-picture-file']['tmp_name'])) {
        error_register('No profile picture uploaded');
        return $back;
    }
    $file = $_FILES['profile-picture-file'];
    $invalid = 'Invalid file. Did you upload an image (gif, jpeg, jpg, png) smaller than 1MB?';
    if (!empty($file['error']) || $file['size'] >= 1000 * 1024) {
        error_register($invalid);
        return $back;
    }
    // Check the file really is an image of an allowed type
    $types = array(IMAGETYPE_GIF => 'gif', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png');
    $info = @getimagesize($file['tmp_name']);
    if ($info === false || !isset($types[$info[2]]) || $info[0] < 1 || $info[1] < 1) {
        error_register($invalid);
        return $back;
    }
    list($source_image_width, $source_image_height, $source_image_type) = $info;
    $extension = $types[$source_image_type];
    // Resize to a thumbnail of at most 120x120, saved as a JPEG
    if (extension_loaded('gd') && function_exists('gd_info')) {
        switch ($source_image_type) {
            case IMAGETYPE_GIF:
                $source_gd_image = @imagecreatefromgif($file['tmp_name']);
                break;
            case IMAGETYPE_JPEG:
                $source_gd_image = @imagecreatefromjpeg($file['tmp_name']);
                break;
            default:
                $source_gd_image = @imagecreatefrompng($file['tmp_name']);
                break;
        }
        if (empty($source_gd_image)) {
            error_register($invalid);
            return $back;
        }
        $max = 120;
        $scale = min(1, $max / $source_image_width, $max / $source_image_height);
        $thumbnail_image_width = max(1, (int)round($source_image_width * $scale));
        $thumbnail_image_height = max(1, (int)round($source_image_height * $scale));
        $thumbnail_gd_image = imagecreatetruecolor($thumbnail_image_width, $thumbnail_image_height);
        imagecopyresampled($thumbnail_gd_image, $source_gd_image, 0, 0, 0, 0, $thumbnail_image_width, $thumbnail_image_height, $source_image_width, $source_image_height);
        imagejpeg($thumbnail_gd_image, $file['tmp_name'], 90);
        imagedestroy($source_gd_image);
        imagedestroy($thumbnail_gd_image);
        $extension = 'jpg';
    } else {
        error_register('GD, the image library, is not installed, so the picture was saved without resizing.');
    }
    $destFileName = $cid . '-' . hash_file('md5', $file['tmp_name']) . '.' . $extension;
    $destFilePath = 'files/profile_picture/' . $destFileName;
    // Save the file first, so the database never points at a missing file
    if (!move_uploaded_file($file['tmp_name'], $destFilePath)) {
        error_register('Error saving the image on the server. Please check the files/profile_picture folder can be written to.');
        return $back;
    }
    // Replace any previous picture
    $old = crm_db_select("SELECT `filename` FROM `profile_picture` WHERE `cid`=?", array($cid));
    if (!empty($old) && $old[0]['filename'] === $destFileName) {
        message_register('Successfully uploaded new user profile picture');
        return $back;
    }
    profile_picture_delete($cid);
    crm_db_execute("
        INSERT INTO `profile_picture`
        (`cid`, `filename`)
        VALUES
        (?, ?)
    ", array($cid, $destFileName));
    message_register('Successfully uploaded new user profile picture');
    return $back;
}

// DB to Object mapping ////////////////////////////////////////////////////////

/**
 * Implementation of hook_contact_api(): remove a contact's picture when the
 * contact is deleted.
 * @param $contact The contact data structure.
 * @param $op The operation being performed.
 * @return The contact structure.
 */
function profile_picture_contact_api ($contact, $op) {
    if ($op == 'delete' && !empty($contact['cid'])) {
        profile_picture_delete($contact['cid']);
    }
    return $contact;
}

/**
 * Delete a contact's profile picture: the file and its database row. A file
 * that is already missing is not an error.
 * @param $cid the cid of the profile picture to delete
 * @return bool true if succeded, false if the file could not be removed.
 */
function profile_picture_delete ($cid) {
    $rows = crm_db_select("SELECT `filename` FROM `profile_picture` WHERE `cid`=?", array($cid));
    if (empty($rows)) {
        return true;
    }
    $path = 'files/profile_picture/' . basename($rows[0]['filename']);
    if (file_exists($path) && !unlink($path)) {
        error_register('Not able to remove the old profile picture file. Please check file permissions.');
        return false;
    }
    crm_db_execute("DELETE FROM `profile_picture` WHERE `cid`=?", array($cid));
    message_register('Existing profile picture removed');
    return true;
}

// Themeing ////////////////////////////////////////////////////////////////////

/**
 * Theme a contact's profile picture.
 * @param $contact The contact data structure or cid.
 * @return The html of the user's profile picture.
 */
function theme_profile_picture ($contact) {
    global $db_connect;
    if (!is_array($contact)) {
        $contact = crm_get_one('contact', array('cid'=>$contact));
    }
    if (empty($contact)) {
        return '';
    }
    //Attempt to fetch a picture filename in the database associated with this cid.
    $rows = crm_db_select("
        SELECT `cid`, `filename`
        FROM `profile_picture`
        WHERE `cid`=?
    ", array($contact['cid']));
    $row = empty($rows) ? null : $rows[0];
    if (!empty($row)) {
        // If a row exists in the database that associates this user's CID with a filename, return the HTML that
        // shows that user's profile picture.
        $html = '<div class="userimage"><img src="' . crm_escape("files/profile_picture/" . $row['filename']) . '"></div>';
    } else {
        //else, grab a gravatar associated with this email (if there is one).
        $email = $contact['email'];
        $size = 120; //default size of the gravatar
        $grav_url = "https://www.gravatar.com/avatar/" . md5(strtolower(trim($email)))."?d=retro&s=" .$size;
        $html = '<div class="userimage"><img src = "'.$grav_url.'"></div>';
    }
    return $html;
}
