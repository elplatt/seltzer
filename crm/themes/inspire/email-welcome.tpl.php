<?php
$org = crm_escape(get_org_name());
$site_url = crm_escape(protocol_security() . '://' . get_host() . base_path());
$org_url = crm_escape(protocol_security() . '://' . get_org_website());
$email_from = crm_escape(get_email_from());
$address = array();
foreach (array(get_address1(), get_address2(), get_address3(), get_town_city(), get_zipcode()) as $part) {
    if (trim((string)$part) !== '') {
        $address[] = crm_escape(trim((string)$part));
    }
}
?>
<html>
<p>Welcome to <?php print $org; ?>!</p>
<p>You are receiving this email because you have recently been entered into the <?php print $org; ?> membership management system, <?php print crm_escape(title()); ?>.</p>
<p>Your username is <?php print crm_escape($username); ?>. To confirm your email and set your password, visit <a href="<?php print crm_escape($confirm_url); ?>"><?php print crm_escape($confirm_url); ?></a>.</p>
<p>You may manage your contact info at: <a href="<?php print $site_url; ?>"><?php print $site_url; ?></a></p>
<p>Please ensure the information we have on file for you is complete and accurate.</p>
<?php if (!empty($address)) : ?>
<p>Our address is <?php print implode(', ', $address); ?>.</p>
<?php endif; ?>
<p>If you have any additional questions, please contact <a href="mailto:<?php print $email_from; ?>"><?php print $email_from; ?></a> or visit the website at <a href="<?php print $org_url; ?>"><?php print $org_url; ?></a>.</p>
</html>
